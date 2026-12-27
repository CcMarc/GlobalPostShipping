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

$define = [
    'HEADING_TITLE' => 'GlobalPost Shipping',

    'GLOBALPOST_COUNTRY' => 'Country',
    'GLOBALPOST_CODE' => 'Code',
    'GLOBALPOST_YES' => 'Yes',
    'GLOBALPOST_NO' => 'No',
    'GLOBALPOST_NEW' => 'New',
    'GLOBALPOST_SINCE' => 'since %s',
    'GLOBALPOST_ASKED' => 'asked on %s',
    'GLOBALPOST_OFFERED' => 'GlobalPost',
    'GLOBALPOST_OFFERED_ABOUT' => 'Click to change. Active: customers there get GlobalPost whenever it has a price. Disabled: they see your other shipping methods.',
    'GLOBALPOST_ACTIVE' => 'Active',
    'GLOBALPOST_DISABLED' => 'Disabled',
    'GLOBALPOST_NEVER' => 'never, international only',
    'GLOBALPOST_NONE' => 'None.',
    'GLOBALPOST_NOTHING_FOUND' => 'Nothing found.',
    'GLOBALPOST_SAVED' => 'Saved.',

    'GLOBALPOST_SEARCH' => 'Search',
    'GLOBALPOST_SEARCH_FOR' => 'Country or code',
    'GLOBALPOST_SHOW' => 'Show',
    'GLOBALPOST_ALL' => 'All countries',
    'GLOBALPOST_ALL_ACTIVE' => 'Activate all',
    'GLOBALPOST_ALL_ACTIVE_SURE' => 'Activate every country in this list (%s)?',
    'GLOBALPOST_ALL_DISABLED' => 'Disable all',
    'GLOBALPOST_ALL_DISABLED_SURE' => 'Disable every country in this list (%s)?',
    'GLOBALPOST_ZEN_CART' => 'Zen Cart\'s countries',
    'GLOBALPOST_ZEN_CART_ABOUT' => 'A country that is switched off there cannot be chosen for an address in your store.',
];
return $define;
