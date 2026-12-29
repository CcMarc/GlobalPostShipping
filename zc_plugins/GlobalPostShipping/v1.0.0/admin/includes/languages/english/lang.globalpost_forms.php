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

    'GLOBALPOST_NO_SIGN_IN' => 'Not signed in to Stamps.com, so there is no SCAN form yet.',
    'GLOBALPOST_TEST_FORMS' => 'Test account: this form is not valid for shipping.',

    'GLOBALPOST_FORM' => 'SCAN form',
    'GLOBALPOST_FORM_FOR' => 'One barcode for all USPS packages of the day. The carrier scans it instead of every package.',
    'GLOBALPOST_FORM_ABOUT' => 'Every label on your Stamps.com account with this ship date and ZIP code goes on it, no matter where you printed it: here, at stamps.com or in other software. Voided labels are left out, and so are those on an earlier form.',
    'GLOBALPOST_FROM' => 'Ship from',
    'GLOBALPOST_FROM_ABOUT' => 'The ZIP code has to be the one that your labels were printed with. After a change, the next form starts with the new address.',
    'GLOBALPOST_STATE' => 'State',
    'GLOBALPOST_POSTCODE' => 'ZIP code',

    'GLOBALPOST_DAY_NONE' => 'No form for this day yet',
    'GLOBALPOST_DAY_HINT' => 'First void any label that you will not use. Afterwards it is too late.',
    'GLOBALPOST_DAY_PACKAGES' => 'Packages: %s',
    'GLOBALPOST_DAY_ONE' => 'on the form of %s',
    'GLOBALPOST_DAY_MORE' => 'on %1$s forms, the last one of %2$s',
    'GLOBALPOST_PRINT' => 'Print SCAN form',
    'GLOBALPOST_ANOTHER' => 'Print another form',
    'GLOBALPOST_ANOTHER_SURE' => 'There is a form for this day already. Make another one for the labels printed since then? For the same form once more, use "Print again" below.',
    'GLOBALPOST_OPEN_SURE' => 'Stamps.com has not answered for the last form yet. "Ask again" below gives you that one, if it was made. Make a new one all the same?',

    'GLOBALPOST_MISSING_DATE' => 'Choose today or a later day. There is no form for a day that is over.',
    'GLOBALPOST_MISSING_FROM' => 'The address needs a name, a street, a city, a state and a ZIP code.',
    'GLOBALPOST_NOTHING' => 'There was nothing to put on a form. Check the ship date and the ZIP code.',
    'GLOBALPOST_NO_COPY' => 'There is no copy of this form here. Print it in your history at Stamps.com.',
    'GLOBALPOST_STILL_ASKING' => 'A form is being made right now. Look again in a moment.',
    'GLOBALPOST_UNANSWERED' => 'Stamps.com did not answer (%s), so the form may or may not have been made. Press "Ask again" below. If it was made, you get it.',
    'GLOBALPOST_PRINTED' => 'The SCAN form is made. Packages on it: %s',
    'GLOBALPOST_FORGET_SURE' => 'Remove this line? First look at Stamps.com whether the form was made.',

    'GLOBALPOST_DOCUMENT_LABEL' => 'SCAN form',

    'GLOBALPOST_RECENT' => 'The last 30 days',
    'GLOBALPOST_PACKAGES' => 'Packages',
    'GLOBALPOST_MADE_BY' => 'Printed by',
    'GLOBALPOST_NONE' => 'No forms yet.',
];
return $define;
