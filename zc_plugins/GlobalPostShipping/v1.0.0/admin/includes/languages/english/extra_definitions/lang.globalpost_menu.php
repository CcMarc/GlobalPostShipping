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

$define = [
    'BOX_GLOBALPOST_CONSOLE' => 'GlobalPost Shipping',
    'BOX_GLOBALPOST_CODES' => 'GlobalPost Shipping, HS codes',
    'BOX_GLOBALPOST_COUNTRIES' => 'GlobalPost Shipping, countries',
    'BOX_GLOBALPOST_LABELS' => 'GlobalPost Shipping, labels',
    'BOX_GLOBALPOST_FORMS' => 'GlobalPost Shipping, end of day',

    'GLOBALPOST_LIVE' => 'Live account',
    'GLOBALPOST_TEST' => 'Test account',
    'GLOBALPOST_TEST_ABOUT' => 'The Stamps.com test system. Free, and its prices are not real. It has keys of its own.',
    'GLOBALPOST_USED' => 'used at checkout',
    'GLOBALPOST_CODES' => 'HS codes',
    'GLOBALPOST_LOOKUP' => 'Look up a code',
    'GLOBALPOST_LOOKUP_ADDRESS' => 'https://uscensus.prod.3ceonline.com/',
    'GLOBALPOST_CODES_NONE' => 'By product, category or attribute',
    'GLOBALPOST_CODES_SOME' => 'By product, category or attribute (%s)',
    'GLOBALPOST_COUNTRIES' => 'Countries',
    'GLOBALPOST_COUNTRIES_ALL' => 'Choose the countries',
    'GLOBALPOST_COUNTRIES_SOME' => 'Choose the countries (disabled: %s)',
    'GLOBALPOST_COUNTRIES_NEW' => 'New: %s',
    'GLOBALPOST_LABELS' => 'Labels',
    'GLOBALPOST_FORMS' => 'End of day',
    'GLOBALPOST_LABEL_BUTTON' => 'GlobalPost label',
    'GLOBALPOST_LABEL_MADE' => 'printed',
    'GLOBALPOST_LABEL_VOID' => 'voided',
    'GLOBALPOST_LABEL_ASKED' => 'no answer yet',
    'GLOBALPOST_SERVICE_PLUS' => 'Plus with duties and taxes included',
    'GLOBALPOST_SERVICE_STANDARD' => 'Standard',
    'GLOBALPOST_SERVICE_ECONOMY' => 'Economy',
    'GLOBALPOST_INCLUDED' => 'Duties included',
    'GLOBALPOST_INCLUDED_ABOUT' => 'Countries where the price of GlobalPost Plus includes the duties and taxes. The list keeps itself up to date: it starts with the ones known to have it, and any other joins when a customer from there gets such a price. In the rest, customers see Standard and Economy if you offer them, or your other shipping methods.',

    'GLOBALPOST_NAME' => 'Name',
    'GLOBALPOST_COMPANY' => 'Company',
    'GLOBALPOST_STREET' => 'Address',
    'GLOBALPOST_STREET2' => 'Address, second line',
    'GLOBALPOST_CITY' => 'City',
    'GLOBALPOST_SHIP_DATE' => 'Ship date',
    'GLOBALPOST_WHEN' => 'When',
    'GLOBALPOST_STATE_OF' => 'State',
    'GLOBALPOST_TEST_ONE' => 'test',
    'GLOBALPOST_WORKING' => 'One moment',
    'GLOBALPOST_SESSION_OVER' => 'Your admin session has ended. Please reload the page and sign in again.',
    'GLOBALPOST_REFUSED' => 'Stamps.com said: %s',
    'GLOBALPOST_TOO_LATE' => 'It is too late to ask for this one. Look it up in your history at Stamps.com.',
    'GLOBALPOST_PRINT_AGAIN' => 'Print again',
    'GLOBALPOST_ASK_AGAIN' => 'Ask again',
    'GLOBALPOST_FORGET' => 'Remove this line',
    'GLOBALPOST_FORGOTTEN' => 'The line is removed.',
    'GLOBALPOST_DOCUMENT_PRINT' => 'Print',
    'GLOBALPOST_DOCUMENT_OPEN' => 'Open in a new tab',
    'GLOBALPOST_DOCUMENT_CLOSE' => 'Close',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_STATUS' => 'Offer GlobalPost at checkout',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_STATUS' => 'Only for addresses outside the United States. Prices show while the store is signed in to Stamps.com, see Tools > GlobalPost Shipping.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_ACCOUNT' => 'Stamps.com account',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_ACCOUNT' => 'Test uses the Stamps.com test system. Its prices are not real.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_SERVICES' => 'Services',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_SERVICES' => 'With Standard and Economy the customer pays the duties and taxes on delivery.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_WITHOUT_DUTIES' => 'Where to offer Standard and Economy',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_WITHOUT_DUTIES' => 'Everywhere: customers in the countries with duties included can choose them too, and then pay the duties on delivery.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_COUNTRIES' => 'Countries',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_COUNTRIES' => 'Disable the ones where you do not want to offer GlobalPost.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_REPLACES' => 'Show instead of',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_REPLACES' => 'Where GlobalPost has a price, these are not shown. Everywhere else they work as before. Shipping modules that you install later join this list by themselves.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_TITLE' => 'Heading at checkout',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_TITLE' => 'The service, such as GlobalPost Plus, stands below it.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_BOX' => 'Box size',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_BOX' => 'Length x width x height. Used for boxes whose size is not known from a box module.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_GOODS' => 'What you sell, for customs',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_GOODS' => 'A few plain words, for example Cotton T-shirts.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_HS_CODE' => 'HS code',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_HS_CODE' => 'The customs tariff number of your goods, 6 digits or more. Duties are worked out from it. <a href="%%GLOBALPOST_LOOKUP_ADDRESS%%" target="_blank" rel="noopener noreferrer">%%GLOBALPOST_LOOKUP%%</a>',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_CODES' => 'Other HS codes',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_CODES' => 'For products that differ: by product, category or attribute.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_ORIGIN' => 'Made in',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_ORIGIN' => 'Country of origin of your goods, two letters.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_HANDLING' => 'Handling fee',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_HANDLING' => 'Added to the price: an amount such as 2.50, or a percentage such as 3%.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_HANDLING_METHOD' => 'Handling fee for each',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_HANDLING_METHOD' => 'An amount can be added once for the order or once for each box.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_LABEL_SIZE' => 'Label size',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_LABEL_SIZE' => '4 x 6 for a label printer, Letter for plain paper.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_LABEL_STATUS' => 'Order status after a label',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_LABEL_STATUS' => 'The status that an order gets when its label is printed. Default leaves it as it is.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_LABEL_EMAIL' => 'Email the tracking number',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_LABEL_EMAIL' => 'The customer gets your order update email when the label is printed. You can decide otherwise for each label.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_TRACKING' => 'Tracking page',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_TRACKING' => 'The link for your customers. {number} stands for the tracking number.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_TIMEOUT' => 'Longest wait for a price',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_TIMEOUT' => 'In seconds. After that, checkout goes on with your other shipping methods. One Page Checkout itself gives up after 5, so stay below that.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_NOTICE' => 'Email when the sign-in ends',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_NOTICE' => 'One email to the store owner when Stamps.com ends the sign-in.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_TAX_CLASS' => 'Tax class',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_TAX_CLASS' => 'Tax on the shipping price.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_TAX_BASIS' => 'Tax basis',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_TAX_BASIS' => 'The address that decides the shipping tax.',

    'CFGTITLE_MODULE_SHIPPING_GLOBALPOST_SORT_ORDER' => 'Sort order',
    'CFGDESC_MODULE_SHIPPING_GLOBALPOST_SORT_ORDER' => 'Lowest first. Ahead of the modules it is shown instead of, those are not even asked for a price.',
];
return $define;
