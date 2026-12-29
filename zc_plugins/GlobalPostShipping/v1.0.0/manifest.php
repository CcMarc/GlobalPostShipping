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

return [
    'pluginVersion'     => 'v1.0.0',
    'pluginName'        => 'GlobalPost Shipping',
    'pluginDescription' => 'Live GlobalPost prices at checkout for orders that leave the United States, with the duties and taxes included where GlobalPost sells it that way, its labels from the order page, and the SCAN form for the end of the day. Uses the store\'s own Stamps.com or Endicia account.',
    'pluginAuthor'      => 'Marcopolo',
    'pluginId'          => 0,
    'zcVersions'        => ['v210', 'v211', 'v222', 'v223'],
    'minZcVersion'      => '2.1.0',
    'changelog'         => 'https://github.com/CcMarc/GlobalPostShipping/blob/main/CHANGELOG.md',
    'github_repo'       => 'https://github.com/CcMarc/GlobalPostShipping',
    'pluginGroups'      => [],
];
