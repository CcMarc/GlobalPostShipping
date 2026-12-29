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
    'MODULE_SHIPPING_GLOBALPOST_TEXT_TITLE' => 'GlobalPost',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_DESCRIPTION' => 'Live GlobalPost prices for orders that leave the United States. Sign in to Stamps.com under <a href="%s">Tools &gt; GlobalPost Shipping</a>.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_PLUS' => 'GlobalPost Plus, %s business days, Duties and Taxes Included',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_STANDARD' => 'GlobalPost Standard, %s business days, Duties and Taxes Not Included',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_ECONOMY' => 'GlobalPost Economy, %s business days, Duties and Taxes Not Included',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_DAYS' => '%1$s to %2$s',

    'MODULE_SHIPPING_GLOBALPOST_TEXT_NOT_AVAILABLE' => 'not available for this shipment',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NOT_FOR_COUNTRY' => 'not offered for this country',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NO_PRICE' => 'no price',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NOT_DOLLARS' => 'the price is not in US dollars',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NO_DUTIES' => 'the price does not show the duties and taxes (%s)',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NO_FEES' => 'no list of fees',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_BOX' => 'box %s in',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_HS_CODES' => 'HS codes %s',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NO_ANSWER' => 'no answer (%s)',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_BAD_ANSWER' => 'an answer that is not JSON',

    'MODULE_SHIPPING_GLOBALPOST_TEXT_KEYS_FIRST' => 'Save the client ID and the client secret first.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NOT_SIGNED_IN' => 'Not signed in to Stamps.com.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NO_REFRESH' => 'Stamps.com gave no lasting sign-in (refresh token).',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_SIGN_IN_FAILED' => 'Stamps.com sign-in: %s',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_RENEWING' => 'the sign-in is being renewed',

    'MODULE_SHIPPING_GLOBALPOST_TEXT_REFUSED' => 'Stamps.com said: %s',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_TOO_LATE' => 'It is too late to ask for this one. Look it up in your history at Stamps.com.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_LABEL_WAIT' => 'This label is being made right now. Look again in a moment.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_FORM' => 'SCAN form',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_FORM_WAIT' => 'A form is being made right now. Look again in a moment.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_FORM_DATE' => 'Choose today or a later day. There is no form for a day that is over.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_FORM_FROM' => 'The address needs a name, a street, a city, a state and a ZIP code.',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_FORM_NOTHING' => 'There was nothing to put on a form. Check the ship date and the ZIP code.',

    'MODULE_SHIPPING_GLOBALPOST_TEXT_LIVE_ACCOUNT' => 'live account',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_TEST_ACCOUNT' => 'test account',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NOTICE_SUBJECT' => 'GlobalPost Shipping: please sign in again',
    'MODULE_SHIPPING_GLOBALPOST_TEXT_NOTICE' => 'Your store is no longer signed in to Stamps.com (%1$s), so checkout offers no GlobalPost prices. Your other shipping methods work as usual.'
        . "\n\n" . 'To sign in again, open GlobalPost Shipping in the Tools menu of your admin.'
        . "\n\n" . 'Stamps.com said: %2$s',
];
return $define;
