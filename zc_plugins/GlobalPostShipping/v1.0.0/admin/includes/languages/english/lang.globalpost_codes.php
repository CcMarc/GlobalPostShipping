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

    'GLOBALPOST_FOR' => 'For',
    'GLOBALPOST_FOR_ABOUT' => 'A category includes the ones below it. Only active products are counted. If two codes fit, the attribute goes before the product, the product before the category, and last comes the one from the settings.',
    'GLOBALPOST_HS_CODE' => 'HS code',
    'GLOBALPOST_HS_CODE_ABOUT' => 'The customs tariff number, 6 digits or more. The first 6 are the same in every country.',
    'GLOBALPOST_HS_MISSING' => 'missing, the duties may come out wrong',
    'GLOBALPOST_MADE_IN' => 'Made in',
    'GLOBALPOST_DESCRIPTION' => 'Description for customs',
    'GLOBALPOST_PRODUCT_NAME' => 'the product\'s name',

    'GLOBALPOST_EVERYTHING_ELSE' => 'Everything else',
    'GLOBALPOST_PRODUCTS' => 'Products: %s',
    'GLOBALPOST_ONLY_WITH' => 'only with %s',
    'GLOBALPOST_PRODUCT_ID' => 'product ID %s',
    'GLOBALPOST_CATEGORY_ID' => 'category ID %s',
    'GLOBALPOST_ATTRIBUTE_ID' => 'option ID %1$s, value ID %2$s',
    'GLOBALPOST_GONE' => 'no longer in the store',
    'GLOBALPOST_NO_CODES' => 'No others yet. Add one for products that differ.',
    'GLOBALPOST_NOTHING_FOUND' => 'Nothing found.',

    'GLOBALPOST_SEARCH' => 'Search',
    'GLOBALPOST_SEARCH_FOR' => 'Name, model or HS code',
    'GLOBALPOST_SHOW' => 'Show',
    'GLOBALPOST_SHOW_ALL' => 'All codes',
    'GLOBALPOST_SHOW_ATTRIBUTES' => 'Attributes',
    'GLOBALPOST_SHOW_CATEGORIES' => 'Categories',
    'GLOBALPOST_SHOW_PRODUCTS' => 'Products',
    'GLOBALPOST_SHOW_LEFT' => 'Products without their own',
    'GLOBALPOST_SHOW_GONE' => 'No longer in the store (%s)',
    'GLOBALPOST_SHOWN' => '%1$s to %2$s of %3$s',

    'GLOBALPOST_ADD' => 'Add a code',
    'GLOBALPOST_EDIT' => 'Change',
    'GLOBALPOST_REMOVE' => 'Remove',
    'GLOBALPOST_REMOVE_SURE' => 'Remove this code?',
    'GLOBALPOST_SETTINGS' => 'Settings',
    'GLOBALPOST_ONE_PRODUCT' => 'A product',
    'GLOBALPOST_ONE_CATEGORY' => 'A category',
    'GLOBALPOST_ALL_PRODUCTS' => 'All products',
    'GLOBALPOST_PRODUCT' => 'Product',
    'GLOBALPOST_PRODUCT_HINT' => 'Choose, or type part of the name or model',
    'GLOBALPOST_CATEGORY' => 'Category',
    'GLOBALPOST_ATTRIBUTE' => 'With the attribute',
    'GLOBALPOST_ATTRIBUTE_ANY' => 'any',
    'GLOBALPOST_CHOOSE' => 'Please choose',
    'GLOBALPOST_AS_SETTINGS' => 'as in the settings (%s)',
    'GLOBALPOST_SAVE' => 'Save',
    'GLOBALPOST_CANCEL' => 'Cancel',
    'GLOBALPOST_SAVED' => 'Saved.',
    'GLOBALPOST_REMOVED' => 'Removed.',
    'GLOBALPOST_BAD_CODE' => 'An HS code has 6, 8 or 10 digits.',
    'GLOBALPOST_BAD_FOR' => 'Please choose what the code is for: a product, a category or all products.',
    'GLOBALPOST_BAD_PRODUCT' => 'Please choose a product from the list.',
    'GLOBALPOST_BAD_CATEGORY' => 'Please choose a category.',
    'GLOBALPOST_BAD_ATTRIBUTE' => 'Please choose an attribute. The code for all products is in the settings.',

    'GLOBALPOST_LOOKUP_ABOUT' => 'The free search of the U.S. Census Bureau. Describe the product, and it leads you to the code.',

    'GLOBALPOST_SHEET' => 'Import and export',
    'GLOBALPOST_SHEET_ABOUT' => 'A row without a code changes nothing. Products are found by product_id, or by model where that is empty. A row with only a category_id or an attribute, such as Material: Cotton, is for all of those products.',
    'GLOBALPOST_SHEET_DOWNLOAD' => 'Download all products',
    'GLOBALPOST_SHEET_FILL' => 'Fill in the column hs_code and save it as a CSV or text file.',
    'GLOBALPOST_SHEET_FILE' => 'CSV or text file',
    'GLOBALPOST_SHEET_UPLOAD' => 'Upload',
    'GLOBALPOST_SHEET_SAVED' => 'HS codes saved: %s',
    'GLOBALPOST_SHEET_PROBLEMS' => 'These rows were not used:',
    'GLOBALPOST_SHEET_MORE' => 'and %s more',
    'GLOBALPOST_SHEET_ROW' => 'Row %1$s: %2$s',
    'GLOBALPOST_SHEET_NO_FILE' => 'Please choose a file first.',
    'GLOBALPOST_SHEET_TOO_BIG' => 'The file is larger than your server takes (%s).',
    'GLOBALPOST_SHEET_WORKBOOK' => 'This is a workbook. Please save it as a CSV file first.',
    'GLOBALPOST_SHEET_NO_COLUMNS' => 'The first row has to name the columns: hs_code, and at least one of product_id, model, category_id and attribute. All of them: %s.',
    'GLOBALPOST_SHEET_NO_CODE' => '"%s" is not an HS code',
    'GLOBALPOST_SHEET_NO_COUNTRY' => '"%s" is not a two-letter country code',
    'GLOBALPOST_SHEET_NO_PRODUCT' => 'no product "%s"',
    'GLOBALPOST_SHEET_NO_CATEGORY' => 'no category "%s"',
    'GLOBALPOST_SHEET_NO_ATTRIBUTE' => 'no attribute "%s"',
    'GLOBALPOST_SHEET_FOR_NOTHING' => 'no product, category or attribute',
];
return $define;
