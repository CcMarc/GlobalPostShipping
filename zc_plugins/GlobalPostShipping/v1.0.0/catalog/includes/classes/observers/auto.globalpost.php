<?php
/**
 * Module: GlobalPostShipping
 *
 * @requires    Zen Cart 2.1.0 or later, PHP 8.0+ with cURL and OpenSSL
 * @author      Marcopolo
 * @copyright   2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     1.0.0
 * @updated     12-26-2026
 * @github      https://github.com/CcMarc/GlobalPostShipping
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

/**
 * Takes the shipping modules that GlobalPost replaces out of the list, and switches them back on.
 */
class zcObserverGlobalpost extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_SHIPPING_MODULE_GET_ALL_QUOTES']);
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
