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
    'HEADING_TITLE' => 'GlobalPost Shipping',

    'GLOBALPOST_ORDER' => 'Order %s',
    'GLOBALPOST_BOX_OF' => 'Box %1$s of %2$s',
    'GLOBALPOST_BACK' => 'Back to the order',
    'GLOBALPOST_NO_ORDER' => 'There is no order %s.',
    'GLOBALPOST_NO_ADDRESS' => 'This order has no delivery address.',
    'GLOBALPOST_AT_HOME' => 'This order stays in the United States. GlobalPost is for other countries.',
    'GLOBALPOST_NO_SIGN_IN' => 'Not signed in to Stamps.com, so there are no prices and no labels yet.',
    'GLOBALPOST_TEST_LABELS' => 'Test account: these labels cost nothing and are not valid for shipping.',
    'GLOBALPOST_CHANGED' => 'The items of this order were changed after checkout. Please check the weight and the size of the box.',
    'GLOBALPOST_PAID' => 'Paid for',
    'GLOBALPOST_ITEMS' => 'Items',

    'GLOBALPOST_TO' => 'Ship to',
    'GLOBALPOST_FROM' => 'From',
    'GLOBALPOST_FROM_ABOUT' => 'It starts with the address of your Stamps.com account. After a change, the next label starts with the new one.',
    'GLOBALPOST_STATE' => 'Province/State',
    'GLOBALPOST_POSTCODE' => 'Postal code',
    'GLOBALPOST_COUNTRY' => 'Country',
    'GLOBALPOST_PHONE' => 'Phone',
    'GLOBALPOST_EMAIL' => 'Email',

    'GLOBALPOST_SHIPMENT' => 'Shipment',
    'GLOBALPOST_WEIGHT' => 'Weight',
    'GLOBALPOST_POUNDS' => 'lb',
    'GLOBALPOST_OUNCES' => 'oz',
    'GLOBALPOST_INCHES' => 'in',
    'GLOBALPOST_SIZE' => 'Length x width x height',
    'GLOBALPOST_WIDTH' => 'Width',
    'GLOBALPOST_HEIGHT' => 'Height',
    'GLOBALPOST_SERVICE' => 'Service',
    'GLOBALPOST_DAYS' => '%s business days',
    'GLOBALPOST_CUSTOMER_PAID' => 'paid by the customer',
    'GLOBALPOST_DUTIES_PAID' => 'The customer paid for duties and taxes included.',

    'GLOBALPOST_CUSTOMS' => 'Customs form',
    'GLOBALPOST_CUSTOMS_ABOUT' => 'One line for each HS code, with the weight and the value of all pieces together. Keep the values that the customer paid, then the label costs what checkout charged.',
    'GLOBALPOST_DESCRIPTION' => 'Description',
    'GLOBALPOST_PIECES' => '%1$s, %2$s pcs',
    'GLOBALPOST_HS_CODE' => 'HS code',
    'GLOBALPOST_ORIGIN' => 'Made in',
    'GLOBALPOST_LINE_WEIGHT' => 'Weight, lb',
    'GLOBALPOST_LINE_VALUE' => 'Value, US$',
    'GLOBALPOST_ADD_LINE' => 'Add a line',
    'GLOBALPOST_REMOVE_LINE' => 'Remove this line',
    'GLOBALPOST_MORE' => 'More for customs',
    'GLOBALPOST_CONTENTS' => 'Contents',
    'GLOBALPOST_CONTENTS_MERCHANDISE' => 'Merchandise',
    'GLOBALPOST_CONTENTS_GIFT' => 'Gift',
    'GLOBALPOST_CONTENTS_SAMPLE' => 'Sample',
    'GLOBALPOST_CONTENTS_DOCUMENTS' => 'Documents',
    'GLOBALPOST_CONTENTS_RETURNED_GOODS' => 'Returned goods',
    'GLOBALPOST_CONTENTS_OTHER' => 'Other',
    'GLOBALPOST_UNDELIVERED' => 'If it cannot be delivered',
    'GLOBALPOST_UNDELIVERED_RETURN_TO_SENDER' => 'Return to sender',
    'GLOBALPOST_UNDELIVERED_TREAT_AS_ABANDONED' => 'Treat as abandoned',
    'GLOBALPOST_TAX_ID' => 'Tax number of the recipient',
    'GLOBALPOST_TAX_ID_ABOUT' => 'Some countries ask for it, such as Brazil.',

    'GLOBALPOST_AFTERWARDS' => 'After printing',
    'GLOBALPOST_STATUS' => 'Order status',
    'GLOBALPOST_STATUS_SAME' => 'Leave as it is (%s)',
    'GLOBALPOST_TELL' => 'Email the tracking number to the customer',
    'GLOBALPOST_REFERENCE' => 'Reference number',
    'GLOBALPOST_REFERENCE_ABOUT' => 'For your reports at Stamps.com.',

    'GLOBALPOST_TOTAL' => 'Total',
    'GLOBALPOST_OF_THAT' => 'duties and taxes %s of that',
    'GLOBALPOST_BALANCE' => 'Balance %s',
    'GLOBALPOST_PRINT_SAMPLE' => 'Print sample',
    'GLOBALPOST_PRINT_SAMPLE_ABOUT' => 'A label to try your printer. It costs nothing and is not valid for shipping.',
    'GLOBALPOST_PRINT' => 'Print label',
    'GLOBALPOST_ANOTHER' => 'Another label',
    'GLOBALPOST_NEXT_BOX' => 'Box %1$s of %2$s',

    'GLOBALPOST_MISSING_COUNTRY' => 'Choose a country outside the United States.',
    'GLOBALPOST_MISSING_BOX' => 'Fill in the weight, up to 70 lb, and the size of the box.',
    'GLOBALPOST_MISSING_GOODS' => 'Each customs line needs a description, a weight, a value and the country where it was made.',
    'GLOBALPOST_TOO_HEAVY' => 'The goods on the customs form weigh more than the package.',
    'GLOBALPOST_MISSING_DATE' => 'The ship date is over or not a date.',
    'GLOBALPOST_MISSING_SERVICE' => 'Choose a service.',
    'GLOBALPOST_MISSING_TO' => 'The recipient needs a name, an address, a city and a phone number.',
    'GLOBALPOST_MISSING_FROM' => 'The sender needs a name, an address, a city, a state, a ZIP code and a phone number.',
    'GLOBALPOST_NO_PRICE' => 'No price for this service: %s',
    'GLOBALPOST_NEW_PRICE' => 'The price is $%s now. Press the button again if that is fine.',
    'GLOBALPOST_HAS_LABEL' => 'This box has a label already.',
    'GLOBALPOST_STILL_ASKING' => 'This label is being made right now. Look again in a moment.',
    'GLOBALPOST_UNANSWERED' => 'Stamps.com did not answer (%s), so the label may or may not have been made. Press "Ask again" below. If it was made, you get it, and it is not paid for twice.',
    'GLOBALPOST_NOT_MADE' => 'This label was not made.',
    'GLOBALPOST_PRINTED' => 'The label is made and cost $%1$s. Tracking number: %2$s',

    'GLOBALPOST_HISTORY' => 'Shipped with GlobalPost. Tracking number: %s',
    'GLOBALPOST_HISTORY_NO_NUMBER' => 'Shipped with GlobalPost.',
    'GLOBALPOST_HISTORY_TEST' => 'GlobalPost test label printed, not valid for shipping: %s',
    'GLOBALPOST_HISTORY_VOID' => 'GlobalPost label voided: %s',

    'GLOBALPOST_DOCUMENT_LABEL' => 'Label',
    'GLOBALPOST_DOCUMENT_FORM' => 'Customs form',

    'GLOBALPOST_FORGET_SURE' => 'Remove this line? First look at Stamps.com whether the label was made.',
    'GLOBALPOST_VOID' => 'Void',
    'GLOBALPOST_VOID_SURE' => 'Void this label and ask for the money back? A voided label must not be used.',
    'GLOBALPOST_VOIDED' => 'The label is voided. The refund can take two to three weeks.',
    'GLOBALPOST_VOID_SURE_FORM' => 'This label may be on the SCAN form of its day. Voiding it can make that form invalid. Void it all the same? A voided label must not be used.',
    'GLOBALPOST_VOID_WAIT' => 'A new label can be voided after a few minutes.',

    'GLOBALPOST_TRACKING' => 'Tracking number',
    'GLOBALPOST_COST' => 'Cost',
    'GLOBALPOST_DUTIES' => 'Of that, duties and taxes',
    'GLOBALPOST_SEARCH' => 'Search',
    'GLOBALPOST_SEARCH_FOR' => 'Order or tracking number',
    'GLOBALPOST_SHOW' => 'Show',
    'GLOBALPOST_SHOW_ALL' => 'All',
    'GLOBALPOST_SHOW_MADE' => 'Printed',
    'GLOBALPOST_SHOW_VOID' => 'Voided',
    'GLOBALPOST_SHOW_ASKED' => 'No answer yet',
    'GLOBALPOST_NONE' => 'No labels yet. Open an order that goes abroad and press "GlobalPost label".',
    'GLOBALPOST_NOTHING_FOUND' => 'Nothing found.',
    'GLOBALPOST_SUM' => '%1$s printed labels, $%2$s',
];
return $define;
