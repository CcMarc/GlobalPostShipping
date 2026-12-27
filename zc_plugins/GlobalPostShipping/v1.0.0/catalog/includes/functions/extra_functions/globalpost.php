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
 * The countries where checkout sells GlobalPost with duties and taxes included right now,
 * for a page of the store such as shipping information.
 *
 * @return string[] two-letter codes
 */
function globalpost_duties_countries(): array
{
    if (!defined('MODULE_SHIPPING_GLOBALPOST_STATUS') || MODULE_SHIPPING_GLOBALPOST_STATUS !== 'True') {
        return [];
    }
    require_once dirname(__DIR__, 2) . '/classes/GlobalPostRates.php';
    $connection = GlobalPostConnection::forCheckout();
    return GlobalPostRates::isTicked('plus') && $connection->state() === 'connected' ? GlobalPostCountries::offered($connection->account()) : [];
}

/**
 * Whether GlobalPost stands in for another shipping module, such as 'uspsr', for customers in a country right now.
 * Customers there see the other one only when GlobalPost has no price for their order.
 */
function globalpost_replaces(string $module, string $country): bool
{
    if (!defined('MODULE_SHIPPING_GLOBALPOST_STATUS') || MODULE_SHIPPING_GLOBALPOST_STATUS !== 'True') {
        return false;
    }
    require_once dirname(__DIR__, 2) . '/classes/GlobalPostRates.php';
    return in_array($module, array_map('trim', explode(',', (string)MODULE_SHIPPING_GLOBALPOST_REPLACES)), true)
        && GlobalPostConnection::forCheckout()->state() === 'connected'
        && (in_array($country, globalpost_duties_countries(), true) || array_diff(GlobalPostRates::servicesFor($country), ['plus']) !== []);
}
