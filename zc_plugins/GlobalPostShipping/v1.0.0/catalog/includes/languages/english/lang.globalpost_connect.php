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
    'GLOBALPOST_CONNECT_TITLE' => 'GlobalPost Shipping',
    'GLOBALPOST_CONNECT_DONE' => 'Your store is signed in to Stamps.com. Taking you back to your admin.',
    'GLOBALPOST_CONNECT_FAILED' => 'The sign-in did not work. Your admin shows why.',
    'GLOBALPOST_CONNECT_UNKNOWN' => 'This sign-in link is not valid or no longer valid. Start the sign-in in your store\'s admin.',
    'GLOBALPOST_CONNECT_NO_CODE' => 'Stamps.com sent no sign-in code.',
    'GLOBALPOST_CONNECT_BACK' => 'Back to the admin',
];
return $define;
