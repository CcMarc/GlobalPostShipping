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

/**
 * Renews an idle sign-in to Stamps.com. Looks once an hour in each admin session.
 */
class zcObserverGlobalpostAdmin extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_FOOTER_END']);
    }

    public function updateNotifyAdminFooterEnd(&$class, $eventID): void
    {
        if (empty($_SESSION['admin_id']) || (int)($_SESSION['globalpost_looked'] ?? 0) > time() - 3600) {
            return;
        }
        $_SESSION['globalpost_looked'] = time();
        require_once dirname(__DIR__, 4) . '/catalog/includes/classes/GlobalPostConnection.php';
        GlobalPostConnection::keepAlive();
    }
}
