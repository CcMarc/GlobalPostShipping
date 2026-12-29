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

/**
 * Takes the shipping modules that GlobalPost replaces out of the list, and switches them back on.
 * Keeps the boxes of an order that goes by GlobalPost.
 */
class zcObserverGlobalpost extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_SHIPPING_MODULE_GET_ALL_QUOTES', 'NOTIFY_ORDER_DURING_CREATE_ADDED_ORDER_HEADER']);
    }

    public function updateNotifyOrderDuringCreateAddedOrderHeader(&$class, $eventID, $header)
    {
        [$module, $service] = explode('_', (string)($_SESSION['shipping']['id'] ?? ''), 2) + ['', ''];
        if ($module === 'globalpost' && ($header['shipping_module_code'] ?? '') === $module) {
            require_once dirname(__DIR__) . '/GlobalPostRates.php';
            GlobalPostRates::keepBoxes((int)$header['orders_id'], $service, (string)($class->delivery['country']['iso_code_2'] ?? ''));
        }
    }

    public function updateNotifyShippingModuleGetAllQuotes(&$class, $eventID, $unused, &$quotes)
    {
        if (!class_exists('globalpost', false) || !is_array($quotes)) {
            return;
        }
        $replaced = globalpost::$replaced;
        globalpost::$replaced = [];
        foreach ($replaced as $code => $enabled) {
            $GLOBALS[$code]->quotes = [];
            $GLOBALS[$code]->enabled = $enabled;
        }
        // Zen Cart 2.1 keeps a module's empty answer in the list.
        $quotes = array_values(array_filter($quotes, static fn($quote): bool => !empty($quote) && !isset($replaced[$quote['id'] ?? ''])));
    }
}
