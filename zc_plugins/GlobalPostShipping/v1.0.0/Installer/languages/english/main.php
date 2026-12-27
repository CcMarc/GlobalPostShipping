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

define('GLOBALPOST_INSTALL_NEEDS', 'GlobalPost Shipping needs: %s.');
define('GLOBALPOST_INSTALL_ZEN_CART', 'Zen Cart 2.1.0 or later');
define('GLOBALPOST_INSTALL_EXTENSION', 'the PHP extension %s');
