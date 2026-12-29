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

require_once __DIR__ . '/GlobalPostCodes.php';
require_once __DIR__ . '/GlobalPostConnection.php';
require_once __DIR__ . '/GlobalPostCountries.php';

/**
 * GlobalPost prices for an order. Weights in pounds, sizes in inches, money in US dollars.
 */
class GlobalPostRates
{
    /** 'duties': sold with duties and taxes paid. */
    public const SERVICES = [
        'plus' => ['setting' => 'Plus with duties and taxes included', 'type' => 'globalpost_plus_duties_and_taxes', 'days' => '5-8', 'duties' => true],
        'standard' => ['setting' => 'Standard', 'type' => 'globalpost_standard', 'days' => '6-10', 'duties' => false],
        'economy' => ['setting' => 'Economy', 'type' => 'globalpost_economy', 'days' => '7-14', 'duties' => false],
    ];

    /** Choices of the setting WITHOUT_DUTIES. */
    public const NOT_INCLUDED = 'Only where duties are not included';
    public const EVERYWHERE = 'Everywhere';

    /** The United States and all it sends domestic mail to. GlobalPost is international only. */
    public const DOMESTIC = ['US', 'PR', 'VI', 'GU', 'AS', 'MP', 'UM', 'FM', 'MH', 'PW'];

    public const POUNDS_PER_KILOGRAM = 2.2046226218;
    public const CM_PER_INCH = 2.54;
    private const REMEMBER_SECONDS = 900;

    /** @return string[] the services to ask for, for a customer in this country */
    public static function servicesFor(string $country): array
    {
        $country = strtoupper($country);
        if (!preg_match('/^[A-Z]{2}$/', $country) || in_array($country, self::DOMESTIC, true) || in_array($country, GlobalPostCountries::disabled(), true)) {
            return [];
        }
        $account = GlobalPostConnection::forCheckout()->account();
        $onlyPlus = self::isTicked('plus') && !self::isEverywhere() && in_array($country, GlobalPostCountries::included($account), true);
        $services = [];
        foreach (self::SERVICES as $service => $about) {
            if (self::isTicked($service) && ($about['duties'] ? GlobalPostCountries::isWorthAsking($account, $country) : !$onlyPlus)) {
                $services[] = $service;
            }
        }
        return $services;
    }

    public static function isTicked(string $service): bool
    {
        return in_array(self::SERVICES[$service]['setting'], array_map('trim', explode(',', self::setting('SERVICES'))), true);
    }

    /** Whether Standard and Economy are also offered where Plus includes the duties. */
    public static function isEverywhere(): bool
    {
        return self::setting('WITHOUT_DUTIES') === self::EVERYWHERE;
    }

    /**
     * Prices at checkout, in the store's default currency.
     *
     * @param string[] $services
     * @return array<string, array{cost:float, days:string}> by service
     */
    public static function forOrder(object $order, array $services): array
    {
        $rate = self::dollarRate();
        $connection = GlobalPostConnection::forCheckout();
        if ($services === [] || $rate <= 0 || $connection->state() !== 'connected') {
            return [];
        }
        $boxes = self::boxes($order);
        $goods = self::goods($order, $rate);
        if ($boxes === [] || $goods === []) {
            return [];
        }
        $shipment = ['to' => self::destination($order), 'boxes' => $boxes, 'goods' => $goods, 'services' => $services];

        $key = md5($connection->account() . date('Y-m-d') . json_encode($shipment));
        $known = $_SESSION['globalpost_prices'][$key] ?? null;
        if (!is_array($known) || $known['until'] < time()) {
            if ($connection->isPaused()) {
                return [];
            }
            $connection->allowSeconds((int)self::setting('TIMEOUT', '3'));
            $answer = self::ask($connection, $shipment);
            self::log($connection->account(), $shipment, $answer);
            $known = [
                'until' => time() + ($answer['offered'] === [] ? 60 : self::REMEMBER_SECONDS),
                'offered' => $answer['offered'],
                'country' => $shipment['to']['country_code'] ?? '',
                'boxes' => $boxes,
                'weight' => array_sum(array_column($goods, 'weight')),
            ];
        }
        $_SESSION['globalpost_prices'] = array_slice([$key => $known] + ($_SESSION['globalpost_prices'] ?? []), 0, 6, true);

        // A country that is not on the list yet can turn out to have the duties included.
        $offered = isset($known['offered']['plus']) && !self::isEverywhere() ? ['plus' => $known['offered']['plus']] : $known['offered'];
        return array_map(static fn(array $price): array => ['cost' => round($price['cost'] / $rate, 2), 'days' => $price['days']], $offered);
    }

    /** Keeps the boxes that the customer's price was for, so that the label starts with the same ones. */
    public static function keepBoxes(int $order, string $service, string $country): void
    {
        global $db;
        foreach ($_SESSION['globalpost_prices'] ?? [] as $known) {
            if (isset($known['offered'][$service], $known['weight']) && $known['country'] === strtoupper($country)) {
                $db->Execute(
                    "REPLACE INTO " . TABLE_GLOBALPOST_ORDERS . " (orders_id, service, goods_weight, boxes)
                     VALUES (" . $order . ", '" . zen_db_input($service) . "', " . round($known['weight'], 4) . ", '" . zen_db_input((string)json_encode($known['boxes'])) . "')"
                );
                return;
            }
        }
    }

    /** "5 to 8" for Stamps.com's "5-8". */
    public static function daysText(string $days): string
    {
        $parts = explode('-', $days);
        return count($parts) === 2 ? GlobalPostConnection::text('DAYS', ...$parts) : $days;
    }

    /**
     * Asks Stamps.com for the price of one shipment.
     *
     * @return array{offered:array, refused:array<string,string>, fees:array, raw:array, ms:int, boxes:int}
     */
    public static function ask(GlobalPostConnection $connection, array $shipment): array
    {
        $answer = ['offered' => [], 'refused' => [], 'fees' => [], 'raw' => [], 'ms' => 0, 'boxes' => count($shipment['boxes'])];
        $bodies = [];
        $wanted = [];
        // One request for each service: Stamps.com answers those in a third of the time.
        foreach (self::equalBoxes($shipment['boxes']) as [$box, $count]) {
            foreach ($shipment['services'] as $service) {
                $bodies[] = ['service_type' => self::SERVICES[$service]['type']] + self::requestBody($connection, $shipment, $box);
                $wanted[] = [$service, $count];
            }
        }

        try {
            $replies = $connection->post('rates?carriers=globalpost', $bodies);
        } catch (GlobalPostException $e) {
            $answer['refused'] = array_fill_keys($shipment['services'], $e->getMessage());
            return $answer;
        }

        $sum = [];
        $country = (string)($shipment['to']['country_code'] ?? '');
        foreach ($replies as $i => $reply) {
            [$service, $count] = $wanted[$i];
            $answer['ms'] = max($answer['ms'], $reply['ms']);
            $answer['raw'][] = $reply['body'];
            if (isset($answer['refused'][$service])) {
                continue;
            }
            $price = self::readPrice($reply, $service);
            if (is_string($price)) {
                $answer['refused'][$service] = $price;
                if ($service === 'plus') {
                    self::learnRefusal($connection->account(), $country, $reply);
                }
                continue;
            }
            $sum[$service]['cost'] = ($sum[$service]['cost'] ?? 0.0) + $price['cost'] * $count;
            $sum[$service]['duties'] = $price['duties'] === null ? null : ($sum[$service]['duties'] ?? 0.0) + $price['duties'] * $count;
            $sum[$service]['days'] = $price['days'];
            foreach ($price['fees'] as $name => $amount) {
                $answer['fees'][$service][$name] = ($answer['fees'][$service][$name] ?? 0.0) + $amount * $count;
            }
        }
        // Only services that take every box.
        foreach (array_diff_key($sum, $answer['refused']) as $service => $price) {
            $answer['offered'][$service] = [
                'cost' => round($price['cost'], 2),
                'duties' => $price['duties'] === null ? null : round($price['duties'], 2),
                'days' => $price['days'],
            ];
        }
        if (isset($answer['offered']['plus'])) {
            GlobalPostCountries::learn($connection->account(), $country, true);
        }
        return $answer;
    }

    private static function learnRefusal(string $account, string $country, array $reply): void
    {
        // Any other refusal can come from the box or the goods, so it does not count for a country on the list.
        if (self::isNotForCountry($reply) || (in_array($reply['status'], [200, 201, 400, 404, 422], true) && !in_array($country, GlobalPostCountries::included($account), true))) {
            GlobalPostCountries::learn($account, $country, false);
        }
    }

    /** Stamps.com says it in these two ways when it does not have a service for a country. */
    private static function isNotForCountry(array $reply): bool
    {
        return preg_match('/\b4522379\b|destination country/i', $reply['error']) === 1;
    }

    /** @return array{cost:float, duties:?float, days:string, fees:array<string,float>}|string the price, or why there is none */
    private static function readPrice(array $reply, string $service)
    {
        if (self::isNotForCountry($reply)) {
            return GlobalPostConnection::text('NOT_FOR_COUNTRY');
        }
        if ($reply['status'] !== 200 && $reply['status'] !== 201) {
            return $reply['error'] !== '' ? $reply['error'] : 'HTTP ' . $reply['status'];
        }
        $about = self::SERVICES[$service];
        $rates = isset($reply['body']['rates']) ? (array)$reply['body']['rates'] : $reply['body'];
        foreach ($rates as $rate) {
            if (!is_array($rate) || ($rate['service_type'] ?? '') !== $about['type'] || strpos((string)($rate['packaging_type'] ?? 'package'), 'package') === false) {
                continue;
            }
            $cost = (array)($rate['shipment_cost'] ?? []);
            $total = (float)($cost['total_amount'] ?? 0);
            if ($total <= 0) {
                return GlobalPostConnection::text('NO_PRICE');
            }
            if (strtolower((string)($cost['currency'] ?? 'usd')) !== 'usd') {
                return GlobalPostConnection::text('NOT_DOLLARS');
            }
            [$fees, $duties] = self::readFees($cost);
            // Duties count as included only with a line for them. The amount can be zero, as in Hong Kong.
            if ($about['duties'] && $duties === null) {
                return GlobalPostConnection::text('NO_DUTIES', self::feeList($fees));
            }
            $days = (string)($rate['estimated_delivery_days'] ?? '');
            return [
                'cost' => $total,
                'duties' => $about['duties'] ? $duties : null,
                'days' => preg_match('/^\d{1,2}(-\d{1,2})?$/', $days) ? $days : $about['days'],
                'fees' => $fees,
            ];
        }
        return GlobalPostConnection::text('NOT_AVAILABLE');
    }

    /** @return array{0:array<string,float>, 1:?float} the fees by name, and the duties and taxes among them, null without a line for them */
    public static function readFees(array $cost): array
    {
        $fees = [];
        $duties = null;
        foreach ((array)($cost['cost_details'] ?? []) as $fee) {
            $name = trim(($fee['fee_code'] ?? '') !== '' ? (string)$fee['fee_code'] : (string)($fee['fee_type'] ?? ''));
            $amount = (float)($fee['amount'] ?? 0);
            $fees[$name] = ($fees[$name] ?? 0.0) + $amount;
            // The service itself has "duties and taxes" in its name.
            if (($fee['fee_type'] ?? '') !== 'service' && preg_match('/duty|duties|tax|vat|gst/i', $name)) {
                $duties = ($duties ?? 0.0) + $amount;
            }
        }
        return [$fees, $duties];
    }

    private static function feeList(array $fees): string
    {
        $list = [];
        foreach ($fees as $name => $amount) {
            $list[] = $name . ' ' . number_format($amount, 2, '.', '');
        }
        return $list === [] ? GlobalPostConnection::text('NO_FEES') : implode(', ', $list);
    }

    /**
     * One box as Stamps.com wants it, for a price and for a label. A label also brings 'from', 'ship_date' and 'customs'.
     */
    public static function requestBody(GlobalPostConnection $connection, array $shipment, array $box): array
    {
        $share = $box['weight'] / array_sum(array_column($shipment['boxes'], 'weight'));
        $items = [];
        foreach ($shipment['goods'] as $goods) {
            $item = [
                'item_description' => $goods['description'],
                'quantity' => 1,
                'unit_value' => ['amount' => max(0.01, round($goods['value'] * $share, 2)), 'currency' => 'usd'],
                'item_weight' => max(0.01, round(min($goods['weight'] * $share, $box['weight']), 4)),
                'weight_unit' => 'pound',
                'country_of_origin' => $goods['origin'],
            ];
            if ($goods['hs_code'] !== '') {
                $item['harmonized_tariff_code'] = $goods['hs_code'];
            }
            $items[] = $item;
        }
        return [
            // Stamps.com requires one and refuses a day that is over, by its own clock. Tomorrow is right everywhere.
            'ship_date' => $shipment['ship_date'] ?? date('Y-m-d', strtotime('tomorrow')),
            'from_address' => $shipment['from'] ?? self::sender($connection),
            'to_address' => $shipment['to'],
            'package' => [
                'packaging_type' => 'package',
                'weight' => round($box['weight'], 4),
                'weight_unit' => 'pound',
                'length' => round($box['length'], 2),
                'width' => round($box['width'], 2),
                'height' => round($box['height'], 2),
                'dimension_unit' => 'inch',
            ],
            'customs' => ($shipment['customs'] ?? []) + [
                'contents_type' => 'merchandise',
                'contents_description' => $shipment['goods'][0]['description'],
                'non_delivery_option' => 'return_to_sender',
                'customs_items' => $items,
            ],
        ];
    }

    /** The account's own address when it has the store's ZIP code, otherwise the store's name and ZIP code. */
    public static function sender(GlobalPostConnection $connection): array
    {
        $zip = substr((string)preg_replace('/\D/', '', defined('SHIPPING_ORIGIN_ZIP') ? (string)SHIPPING_ORIGIN_ZIP : ''), 0, 5);
        $own = (array)($connection->info()['details']['address'] ?? []);
        $ownZip = substr((string)preg_replace('/\D/', '', (string)($own['postal_code'] ?? '')), 0, 5);
        if ($ownZip !== '' && ($zip === '' || $zip === $ownZip)) {
            return $own + ['country_code' => 'US'];
        }
        return ['company_name' => mb_substr(htmlspecialchars_decode(STORE_NAME), 0, 50), 'postal_code' => $zip, 'country_code' => 'US'];
    }

    private static function destination(object $order): array
    {
        $to = (array)$order->delivery;
        $country = (int)($to['country_id'] ?? $to['country']['id'] ?? 0);
        $zone = (int)($to['zone_id'] ?? 0);
        $state = $zone > 0 ? (string)zen_get_zone_code($country, $zone, '') : '';
        return array_filter([
            'city' => trim((string)($to['city'] ?? '')),
            'state_province' => $state !== '' ? $state : trim((string)($to['state'] ?? '')),
            'postal_code' => trim((string)($to['postcode'] ?? '')),
            'country_code' => strtoupper((string)($to['country']['iso_code_2'] ?? '')),
        ], static fn(string $value): bool => $value !== '');
    }

    /** The boxes of a box module ($packed_boxes), otherwise Zen Cart's own number of boxes and weight. */
    private static function boxes(object $order): array
    {
        global $shipping_num_boxes, $shipping_weight, $packed_boxes, $zco_notifier;
        $size = self::boxSize();
        $toPounds = defined('SHIPPING_WEIGHT_UNITS') && SHIPPING_WEIGHT_UNITS === 'kgs' ? self::POUNDS_PER_KILOGRAM : 1.0;
        $toInches = self::storeUsesCentimeters() ? 1 / self::CM_PER_INCH : 1.0;

        $boxes = [];
        foreach (is_array($packed_boxes) ? $packed_boxes : [] as $packed) {
            $weight = (float)($packed['weight'] ?? 0);
            if ($weight <= 0) {
                continue;
            }
            $sides = array_map(static fn(string $side): float => (float)($packed[$side] ?? 0), ['length', 'width', 'height']);
            if (min($sides) <= 0) {
                $sides = $size;
            }
            $boxes[] = ['weight' => $weight * $toPounds, 'length' => $sides[0] * $toInches, 'width' => $sides[1] * $toInches, 'height' => $sides[2] * $toInches];
        }
        if ($boxes === [] && (float)$shipping_weight > 0) {
            $box = ['weight' => (float)$shipping_weight * $toPounds, 'length' => $size[0] * $toInches, 'width' => $size[1] * $toInches, 'height' => $size[2] * $toInches];
            $boxes = array_fill(0, max(1, (int)$shipping_num_boxes), $box);
        }
        $zco_notifier->notify('NOTIFY_GLOBALPOST_BOXES', $order, $boxes);
        return array_values(array_filter((array)$boxes, static fn(array $box): bool => min($box['weight'], $box['length'], $box['width'], $box['height']) > 0));
    }

    /** @return float[] length, width and height, longest first */
    public static function boxSize(): array
    {
        preg_match_all('/\d+(?:\.\d+)?/', self::setting('BOX'), $numbers);
        $sides = array_map('floatval', array_slice($numbers[0], 0, 3));
        $sides = count($sides) === 3 && min($sides) > 0 ? $sides : [12.0, 9.0, 6.0];
        rsort($sides);
        return $sides;
    }

    /** One line for each HS code and country of origin. */
    public static function goods(object $order, float $rate): array
    {
        global $zco_notifier;
        $toPounds = defined('SHIPPING_WEIGHT_UNITS') && SHIPPING_WEIGHT_UNITS === 'kgs' ? self::POUNDS_PER_KILOGRAM : 1.0;
        $lines = [];
        foreach ((array)($order->products ?? []) as $product) {
            if (!empty($product['products_virtual']) || strncasecmp((string)($product['model'] ?? ''), 'GIFT', 4) === 0) {
                continue;
            }
            $quantity = (float)($product['qty'] ?? $product['quantity'] ?? 0);
            $code = GlobalPostCodes::forProduct((int)($product['id'] ?? 0), (array)($product['attributes'] ?? []));
            $name = html_entity_decode(strip_tags((string)($product['name'] ?? '')), ENT_QUOTES, CHARSET);
            $lines[] = [
                'product' => (int)($product['id'] ?? 0),
                'description' => mb_substr($code['description'] ?: $name, 0, 50),
                'value' => ((float)($product['final_price'] ?? $product['price'] ?? 0) * $quantity + (float)($product['onetime_charges'] ?? 0)) * $rate,
                'weight' => (float)($product['weight'] ?? $product['products_weight'] ?? 0) * $quantity * $toPounds,
                'hs_code' => $code['hs_code'],
                'origin' => $code['origin'],
                'pieces' => $quantity,
            ];
        }
        $zco_notifier->notify('NOTIFY_GLOBALPOST_GOODS', $order, $lines);

        $goods = [];
        foreach ((array)$lines as $line) {
            $key = $line['hs_code'] . '|' . $line['origin'];
            if (isset($goods[$key])) {
                $goods[$key]['value'] += $line['value'];
                $goods[$key]['weight'] += $line['weight'];
                $goods[$key]['pieces'] += $line['pieces'] ?? 1;
            } else {
                unset($line['product']);
                $goods[$key] = $line + ['pieces' => 1];
            }
        }
        return array_values($goods);
    }

    /** @return array<int, array{0:array, 1:int}> each different box, and how many there are of it */
    private static function equalBoxes(array $boxes): array
    {
        $equal = [];
        foreach ($boxes as $box) {
            $key = implode('|', array_map(static fn($n): string => number_format((float)$n, 4, '.', ''), $box));
            $equal[$key] = [$box, ($equal[$key][1] ?? 0) + 1];
        }
        return array_values($equal);
    }

    /** "12 x 9 x 6", or "18 x 12 x 12 (2), 12 x 9 x 6" for boxes of several sizes. */
    private static function sizes(array $boxes): string
    {
        $sizes = array_count_values(array_map(static fn(array $box): string => implode(' x ', [round($box['length'], 1), round($box['width'], 1), round($box['height'], 1)]), $boxes));
        $list = [];
        foreach ($sizes as $size => $count) {
            $list[] = $size . (count($sizes) > 1 && $count > 1 ? ' (' . $count . ')' : '');
        }
        return implode(', ', $list);
    }

    /** US dollars for one unit of the store's default currency, 0 when the store has no US dollar. */
    public static function dollarRate(): float
    {
        global $currencies;
        if (DEFAULT_CURRENCY === 'USD') {
            return 1.0;
        }
        return is_object($currencies) && $currencies->is_set('USD') ? (float)$currencies->get_value('USD') : 0.0;
    }

    public static function storeUsesCentimeters(): bool
    {
        return defined('SHIPPING_DIMENSION_UNITS') && stripos((string)SHIPPING_DIMENSION_UNITS, 'cent') === 0;
    }

    private static function setting(string $name, string $default = ''): string
    {
        $value = defined('MODULE_SHIPPING_GLOBALPOST_' . $name) ? trim(htmlspecialchars_decode((string)constant('MODULE_SHIPPING_GLOBALPOST_' . $name))) : '';
        return $value !== '' ? $value : $default;
    }

    /** One line for the admin page, without names or addresses. */
    public static function log(string $account, array $shipment, array $answer): void
    {
        global $db;
        $service = array_key_first($answer['offered']) ?? '';
        $price = $answer['offered'][$service] ?? ['cost' => 0, 'duties' => null];
        $texts = [GlobalPostConnection::text('BOX', self::sizes($shipment['boxes']))];
        foreach ($answer['refused'] as $name => $reason) {
            $texts[] = ucfirst($name) . ': ' . $reason;
        }
        $codes = array_unique(array_column($shipment['goods'], 'hs_code'));
        if ($codes !== [GlobalPostCodes::general()['hs_code']]) {
            $texts[] = GlobalPostConnection::text('HS_CODES', implode(', ', array_filter($codes)));
        }
        zen_db_perform(TABLE_GLOBALPOST_LOG, [
            'date_added' => 'now()',
            'account' => $account,
            'country' => $shipment['to']['country_code'] ?? '',
            'boxes' => $answer['boxes'],
            'weight' => round(array_sum(array_column($shipment['boxes'], 'weight')), 2),
            'goods_value' => round(array_sum(array_column($shipment['goods'], 'value')), 2),
            'service' => $service,
            'cost' => $price['cost'],
            'duties' => $price['duties'] ?? 0,
            'message' => mb_substr(implode(' | ', $texts), 0, 250),
            'ms' => $answer['ms'],
        ]);
        $db->Execute("DELETE FROM " . TABLE_GLOBALPOST_LOG . " WHERE date_added < DATE_SUB(now(), INTERVAL 90 DAY)");
    }
}
