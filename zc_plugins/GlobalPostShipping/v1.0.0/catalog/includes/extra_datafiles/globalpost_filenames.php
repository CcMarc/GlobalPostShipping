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

define('TABLE_GLOBALPOST_ACCOUNTS', DB_PREFIX . 'globalpost_accounts');
define('TABLE_GLOBALPOST_CODES', DB_PREFIX . 'globalpost_codes');
define('TABLE_GLOBALPOST_COUNTRIES', DB_PREFIX . 'globalpost_countries');
define('TABLE_GLOBALPOST_DISABLED', DB_PREFIX . 'globalpost_disabled');
define('TABLE_GLOBALPOST_FORMS', DB_PREFIX . 'globalpost_forms');
define('TABLE_GLOBALPOST_LOG', DB_PREFIX . 'globalpost_log');
define('TABLE_GLOBALPOST_ORDERS', DB_PREFIX . 'globalpost_orders');
