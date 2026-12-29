<?php
/**
 * Module: GlobalPostShipping
 *
 * @requires    Zen Cart 2.1.0 or later, PHP 8.0+ with cURL and OpenSSL
 * @author      Marcopolo
 * @copyright   2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     1.0.0
 * @updated     12-29-2026
 * @github      https://github.com/CcMarc/GlobalPostShipping
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

require_once dirname(__DIR__, 2) . '/classes/GlobalPostRates.php';

class globalpost extends ZenShipping
{
    /** Shipping modules switched off for this round of prices => what they were before. */
    public static array $replaced = [];

    public function __construct()
    {
        $this->code = 'globalpost';
        $this->title = MODULE_SHIPPING_GLOBALPOST_TEXT_TITLE;
        $this->description = IS_ADMIN_FLAG === true ? sprintf(MODULE_SHIPPING_GLOBALPOST_TEXT_DESCRIPTION, zen_href_link(FILENAME_GLOBALPOST_CONSOLE)) : '';
        $this->icon = '';
        $this->enabled = false;
        $this->quotes = [];
        $this->sort_order = defined('MODULE_SHIPPING_GLOBALPOST_SORT_ORDER') ? (int)MODULE_SHIPPING_GLOBALPOST_SORT_ORDER : null;
        if ($this->sort_order === null) {
            return;
        }
        $this->tax_class = MODULE_SHIPPING_GLOBALPOST_TAX_CLASS;
        $this->tax_basis = MODULE_SHIPPING_GLOBALPOST_TAX_BASIS;
        $this->enabled = MODULE_SHIPPING_GLOBALPOST_STATUS === 'True';
        $this->update_status();
    }

    public function update_status()
    {
        global $order;
        if ($this->enabled === false || IS_ADMIN_FLAG === true) {
            return;
        }
        $this->enabled = zen_get_shipping_enabled($this->code)
            && GlobalPostRates::servicesFor($this->country()) !== []
            && GlobalPostConnection::forCheckout()->state() === 'connected';
        if ($this->enabled) {
            $this->notify('NOTIFY_SHIPPING_GLOBALPOST_UPDATE_STATUS', [], $this->enabled);
        }
    }

    public function quote($method = ''): array
    {
        global $order, $shipping_num_boxes;
        $this->quotes = [];
        $methods = [];
        $prices = GlobalPostRates::forOrder($order, GlobalPostRates::servicesFor($this->country()));
        foreach ($prices as $service => $price) {
            if ($method !== '' && $method !== $service) {
                continue;
            }
            $methods[] = [
                'id' => $service,
                'title' => sprintf(constant('MODULE_SHIPPING_GLOBALPOST_TEXT_' . strtoupper($service)), GlobalPostRates::daysText($price['days'])),
                'cost' => $price['cost'] + $this->handling($price['cost'], (int)$shipping_num_boxes),
            ];
        }
        if ($methods === []) {
            return [];
        }
        $this->quotes = [
            'id' => $this->code,
            'module' => trim(MODULE_SHIPPING_GLOBALPOST_TITLE) !== '' ? MODULE_SHIPPING_GLOBALPOST_TITLE : $this->title,
            'methods' => $methods,
        ];
        if ($this->tax_class > 0) {
            $this->quotes['tax'] = zen_get_tax_rate($this->tax_class, $order->delivery['country']['id'], $order->delivery['zone_id']);
        }
        $this->replaceOthers();
        return $this->quotes;
    }

    private function country(): string
    {
        global $order;
        return is_object($order) ? (string)($order->delivery['country']['iso_code_2'] ?? '') : '';
    }

    private function handling(float $cost, int $boxes): float
    {
        $fee = trim((string)MODULE_SHIPPING_GLOBALPOST_HANDLING);
        $amount = substr($fee, -1) === '%' ? $cost * (float)$fee / 100 : (float)$fee * (MODULE_SHIPPING_GLOBALPOST_HANDLING_METHOD === 'Box' ? max(1, $boxes) : 1);
        return round(max(0.0, $amount), 2);
    }

    /** Switches the modules in "Show instead of" off for this round. The observer switches them back on. */
    private function replaceOthers(): void
    {
        foreach (array_map('trim', explode(',', (string)MODULE_SHIPPING_GLOBALPOST_REPLACES)) as $code) {
            if ($code !== $this->code && is_object($GLOBALS[$code] ?? null) && isset($GLOBALS[$code]->enabled)) {
                self::$replaced[$code] = self::$replaced[$code] ?? $GLOBALS[$code]->enabled;
                $GLOBALS[$code]->enabled = false;
            }
        }
    }

    /** What is still missing, for Modules > Shipping. */
    public function get_configuration_errors(): string
    {
        if (GlobalPostConnection::forCheckout()->state() === 'connected') {
            return '';
        }
        return '<span class="text-danger">' . MODULE_SHIPPING_GLOBALPOST_TEXT_NOT_SIGNED_IN . '</span>';
    }

    public function check()
    {
        global $db;
        if (!isset($this->_check)) {
            $check = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'MODULE_SHIPPING_GLOBALPOST_STATUS' LIMIT 1");
            $this->_check = $check->RecordCount();
        }
        return $this->_check;
    }

    public function keys(): array
    {
        return array_map(static fn(string $name): string => 'MODULE_SHIPPING_GLOBALPOST_' . $name, array_keys(self::settings()));
    }

    public function install(): void
    {
        self::addMissingSettings();
    }

    /** Adds new settings and updates the wording of the others. Values stay. */
    public static function addMissingSettings(): void
    {
        global $db;
        foreach (self::settings() as $name => $setting) {
            $key = 'MODULE_SHIPPING_GLOBALPOST_' . $name;
            $found = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = '" . $key . "' LIMIT 1");
            if (!$found->EOF) {
                zen_db_perform(TABLE_CONFIGURATION, [
                    'configuration_title' => $setting['title'],
                    'configuration_description' => $setting['about'],
                    'set_function' => $setting['input'] ?? '',
                ], 'update', "configuration_key = '" . $key . "'");
                continue;
            }
            zen_db_perform(TABLE_CONFIGURATION, [
                'configuration_title' => $setting['title'],
                'configuration_key' => $key,
                'configuration_value' => $setting['value'],
                'configuration_description' => $setting['about'],
                'configuration_group_id' => 6,
                'sort_order' => 0,
                'use_function' => $setting['show'] ?? '',
                'set_function' => $setting['input'] ?? '',
                'date_added' => 'now()',
            ]);
        }
    }

    private static function settings(): array
    {
        $services = implode("', '", array_column(GlobalPostRates::SERVICES, 'setting'));
        return [
            'STATUS' => ['title' => 'Offer GlobalPost at checkout', 'value' => 'True', 'about' => 'Only for addresses outside the United States. Prices show while the store is signed in to Stamps.com, see Tools > GlobalPost Shipping.', 'input' => "zen_cfg_select_option(array('True', 'False'), "],
            'ACCOUNT' => ['title' => 'Stamps.com account', 'value' => 'Live', 'about' => 'Test uses the Stamps.com test system. Its prices are not real.', 'input' => "zen_cfg_select_option(array('Live', 'Test'), "],
            'SERVICES' => ['title' => 'Services', 'value' => GlobalPostRates::SERVICES['plus']['setting'], 'about' => 'With Standard and Economy the customer pays the duties and taxes on delivery.', 'input' => "zen_cfg_select_multioption(array('" . $services . "'), "],
            'WITHOUT_DUTIES' => ['title' => 'Where to offer Standard and Economy', 'value' => GlobalPostRates::NOT_INCLUDED, 'about' => 'Everywhere: customers in the countries with duties included can choose them too, and then pay the duties on delivery.', 'input' => "zen_cfg_select_option(array('" . GlobalPostRates::NOT_INCLUDED . "', '" . GlobalPostRates::EVERYWHERE . "'), "],
            'COUNTRIES' => ['title' => 'Countries', 'value' => '', 'about' => 'Disable the ones where you do not want to offer GlobalPost.', 'show' => 'zen_cfg_globalpost_countries', 'input' => 'zen_cfg_globalpost_countries('],
            'REPLACES' => ['title' => 'Show instead of', 'value' => self::postalModules(), 'about' => 'Where GlobalPost has a price, these are not shown. Everywhere else they work as before.', 'input' => 'zen_cfg_globalpost_modules('],
            'TITLE' => ['title' => 'Heading at checkout', 'value' => 'International Shipping', 'about' => 'The service, such as GlobalPost Plus, stands below it.'],
            'BOX' => ['title' => 'Box size', 'value' => '12 x 9 x 6', 'about' => 'Length x width x height. Used for boxes whose size is not known from a box module.'],
            'GOODS' => ['title' => 'What you sell, for customs', 'value' => 'Merchandise', 'about' => 'A few plain words, for example Cotton T-shirts.'],
            'HS_CODE' => ['title' => 'HS code', 'value' => self::knownHsCode(), 'about' => 'The customs tariff number of your goods, 6 digits or more. Duties are worked out from it.'],
            'CODES' => ['title' => 'Other HS codes', 'value' => '', 'about' => 'For products that differ: by product, category or attribute.', 'show' => 'zen_cfg_globalpost_codes', 'input' => 'zen_cfg_globalpost_codes('],
            'ORIGIN' => ['title' => 'Made in', 'value' => 'US', 'about' => 'Country of origin of your goods, two letters.'],
            'HANDLING' => ['title' => 'Handling fee', 'value' => '0', 'about' => 'Added to the price: an amount such as 2.50, or a percentage such as 3%.'],
            'HANDLING_METHOD' => ['title' => 'Handling fee for each', 'value' => 'Order', 'about' => 'An amount can be added once for the order or once for each box.', 'input' => "zen_cfg_select_option(array('Order', 'Box'), "],
            'LABEL_SIZE' => ['title' => 'Label size', 'value' => '4 x 6', 'about' => '4 x 6 for a label printer, Letter for plain paper.', 'input' => "zen_cfg_select_option(array('4 x 6', 'Letter'), "],
            'LABEL_STATUS' => ['title' => 'Order status after a label', 'value' => '0', 'about' => 'The status that an order gets when its label is printed. Default leaves it as it is.', 'show' => 'zen_get_order_status_name', 'input' => 'zen_cfg_pull_down_order_statuses('],
            'LABEL_EMAIL' => ['title' => 'Email the tracking number', 'value' => 'True', 'about' => 'The customer gets your order update email when the label is printed. You can decide otherwise for each label.', 'input' => "zen_cfg_select_option(array('True', 'False'), "],
            'TRACKING' => ['title' => 'Tracking page', 'value' => 'https://www.goglobalpost.com/track-detail/?t={number}', 'about' => 'The link for your customers. {number} stands for the tracking number.'],
            'TIMEOUT' => ['title' => 'Longest wait for a price', 'value' => '3', 'about' => 'In seconds. After that, checkout goes on with your other shipping methods. One Page Checkout itself gives up after 5, so stay below that.'],
            'NOTICE' => ['title' => 'Email when the sign-in ends', 'value' => 'True', 'about' => 'One email to the store owner when Stamps.com ends the sign-in.', 'input' => "zen_cfg_select_option(array('True', 'False'), "],
            'TAX_CLASS' => ['title' => 'Tax class', 'value' => '0', 'about' => 'Tax on the shipping price.', 'show' => 'zen_get_tax_class_title', 'input' => 'zen_cfg_pull_down_tax_classes('],
            'TAX_BASIS' => ['title' => 'Tax basis', 'value' => 'Shipping', 'about' => 'The address that decides the shipping tax.', 'input' => "zen_cfg_select_option(array('Shipping', 'Billing', 'Store'), "],
            'SORT_ORDER' => ['title' => 'Sort order', 'value' => self::firstPlace(), 'about' => 'Lowest first. Ahead of the modules it is shown instead of, those are not even asked for a price.'],
        ];
    }

    /** The store's USPS modules, because customers would take GlobalPost for the same post office. */
    private static function postalModules(): string
    {
        $installed = defined('MODULE_SHIPPING_INSTALLED') ? explode(';', str_replace('.php', '', MODULE_SHIPPING_INSTALLED)) : [];
        return implode(', ', array_intersect(['usps', 'uspsr'], $installed)) ?: '--none--';
    }

    private static function knownHsCode(): string
    {
        return defined('MODULE_SHIPPING_USPSR_HSTARIFF_NUMBER') ? (string)MODULE_SHIPPING_USPSR_HSTARIFF_NUMBER : '';
    }

    private static function firstPlace(): string
    {
        $places = [];
        foreach (['USPS', 'USPSR'] as $module) {
            if (defined('MODULE_SHIPPING_' . $module . '_SORT_ORDER') && is_numeric(constant('MODULE_SHIPPING_' . $module . '_SORT_ORDER'))) {
                $places[] = (int)constant('MODULE_SHIPPING_' . $module . '_SORT_ORDER') - 1;
            }
        }
        return (string)($places === [] ? 0 : max(0, min($places)));
    }
}
