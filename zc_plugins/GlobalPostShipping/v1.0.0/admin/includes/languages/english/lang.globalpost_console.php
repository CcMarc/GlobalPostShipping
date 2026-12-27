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

    'GLOBALPOST_STATUS_ON' => 'Checkout offers GlobalPost prices.',
    'GLOBALPOST_STATUS_ON_TEST' => 'Checkout offers prices from the test system. They are not real: switch to the live account before customers order.',
    'GLOBALPOST_STATUS_PAUSED' => 'Stamps.com did not answer a moment ago. Checkout asks again within two minutes.',
    'GLOBALPOST_STATUS_OFF' => 'Switched off in the settings.',
    'GLOBALPOST_STATUS_KEYS' => 'Not in use yet. Next: the keys from Stamps.com.',
    'GLOBALPOST_STATUS_SIGN_IN' => 'Not in use yet. Next: sign in to Stamps.com.',
    'GLOBALPOST_STATUS_MODULE' => 'Not in use yet. Next: install it under Modules > Shipping.',
    'GLOBALPOST_STATUS_COPY' => 'This sign-in came with a copy of another store\'s database and is not used here. Sign in for this store.',
    'GLOBALPOST_STATUS_UNREADABLE' => 'The saved keys can no longer be read, because the database password has changed. Please enter them again.',
    'GLOBALPOST_STATUS_NO_DOLLAR' => 'GlobalPost prices are in US dollars. Add the US dollar under Localization > Currencies.',

    'GLOBALPOST_KEYS' => 'Keys',
    'GLOBALPOST_KEYS_ABOUT' => 'Stamps.com developer support gives you a client ID and a client secret. The secret is stored encrypted and is not shown again.',
    'GLOBALPOST_CLIENT_ID' => 'Client ID',
    'GLOBALPOST_CLIENT_SECRET' => 'Client secret',
    'GLOBALPOST_SECRET_SAVED' => 'saved',
    'GLOBALPOST_SECRET_KEEP' => 'Leave empty to keep the saved one',
    'GLOBALPOST_RETURN' => 'Return address',
    'GLOBALPOST_RETURN_ABOUT' => 'Give Stamps.com this address when you ask for the keys. They call it redirect URI. It has to be the same here and there, to the letter.',
    'GLOBALPOST_COPY' => 'Copy',
    'GLOBALPOST_COPIED' => 'Copied',
    'GLOBALPOST_CHANGE' => 'Change',
    'GLOBALPOST_SAVE' => 'Save',
    'GLOBALPOST_REMOVE' => 'Remove the keys',
    'GLOBALPOST_REMOVE_SURE' => 'Remove the keys and the sign-in of this account?',
    'GLOBALPOST_SAVED' => 'Saved.',
    'GLOBALPOST_REMOVED' => 'The keys and the sign-in are removed.',
    'GLOBALPOST_BAD_RETURN' => 'The return address has to start with https:// and be a complete address.',
    'GLOBALPOST_NO_KEYS' => 'Please enter both the client ID and the client secret.',

    'GLOBALPOST_SIGN_IN' => 'Sign-in',
    'GLOBALPOST_SIGN_IN_ABOUT' => 'You sign in on Stamps.com\'s own page with your Stamps.com or Endicia account. Your password stays there. The sign-in renews itself.',
    'GLOBALPOST_SIGN_IN_BUTTON' => 'Sign in to Stamps.com',
    'GLOBALPOST_SIGN_IN_AGAIN' => 'Sign in again',
    'GLOBALPOST_SIGN_OUT' => 'Sign out',
    'GLOBALPOST_SIGNED_OUT' => 'Signed out. Checkout goes on with your other shipping methods.',
    'GLOBALPOST_SIGNED_IN' => 'Signed in',
    'GLOBALPOST_SIGNED_IN_AS' => 'Signed in as %s',
    'GLOBALPOST_SINCE' => 'since %1$s, by %2$s',
    'GLOBALPOST_NOT_SIGNED_IN' => 'Not signed in.',
    'GLOBALPOST_LAST_REASON' => 'Stamps.com said: %s',
    'GLOBALPOST_NO_PLUS' => 'Stamps.com does not list GlobalPost Plus for this account. Ask them to turn it on.',

    'GLOBALPOST_CHECKOUT' => 'Checkout',
    'GLOBALPOST_SERVICES' => 'Services',
    'GLOBALPOST_SERVICE_PLUS' => 'Plus with duties and taxes included',
    'GLOBALPOST_SERVICE_STANDARD' => 'Standard',
    'GLOBALPOST_SERVICE_ECONOMY' => 'Economy',
    'GLOBALPOST_COUNTRIES_COUNT' => '%s countries',
    'GLOBALPOST_COUNTRIES_ONE' => '1 country',
    'GLOBALPOST_COUNTRIES_OTHER' => 'all other countries',
    'GLOBALPOST_COUNTRIES_EVERY' => 'all countries',
    'GLOBALPOST_COUNTRIES_OFF' => 'Disabled',
    'GLOBALPOST_INSTEAD_OF' => 'Shown instead of',
    'GLOBALPOST_NOTHING' => 'nothing',
    'GLOBALPOST_HS_CODE' => 'HS code',
    'GLOBALPOST_HS_MISSING' => 'missing, the duties may come out wrong',
    'GLOBALPOST_HS_OTHERS' => 'and %s more',
    'GLOBALPOST_SETTINGS' => 'Settings',
    'GLOBALPOST_INSTALL' => 'Modules > Shipping',

    'GLOBALPOST_TRY' => 'Try a price',
    'GLOBALPOST_TRY_ABOUT' => 'Asks Stamps.com for a price, as checkout does. Nothing is bought.',
    'GLOBALPOST_COUNTRY' => 'Country',
    'GLOBALPOST_POSTCODE' => 'Postal code',
    'GLOBALPOST_CITY' => 'City',
    'GLOBALPOST_STATE' => 'Province',
    'GLOBALPOST_WEIGHT' => 'Weight, lb',
    'GLOBALPOST_BOX' => 'Box, in',
    'GLOBALPOST_WIDTH' => 'Width',
    'GLOBALPOST_HEIGHT' => 'Height',
    'GLOBALPOST_VALUE' => 'Goods, US$',
    'GLOBALPOST_GET_PRICE' => 'Get price',
    'GLOBALPOST_SERVICE' => 'Service',
    'GLOBALPOST_PRICE' => 'Price',
    'GLOBALPOST_DUTIES' => 'Of that, duties and taxes',
    'GLOBALPOST_FEES' => 'Made up of',
    'GLOBALPOST_NO_PRICE' => 'No price: %s',
    'GLOBALPOST_ANSWER' => 'The answer as it came',
    'GLOBALPOST_TRY_MISSING' => 'Please fill in the country, the weight, the box and the value of the goods.',

    'GLOBALPOST_LOG' => 'Last prices at checkout',
    'GLOBALPOST_LOG_NONE' => 'None yet.',
    'GLOBALPOST_WHEN' => 'When',
    'GLOBALPOST_BOXES' => 'Boxes',
    'GLOBALPOST_RESULT' => 'Result',
    'GLOBALPOST_TIME' => 'Time',
];
return $define;
