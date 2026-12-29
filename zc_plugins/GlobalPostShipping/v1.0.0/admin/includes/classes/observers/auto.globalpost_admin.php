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

/**
 * Renews an idle sign-in to Stamps.com. Looks once an hour in each admin session.
 * Adds the way to the label, and the labels that were printed, to the page of an order.
 */
class zcObserverGlobalpostAdmin extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_FOOTER_END', 'NOTIFY_ADMIN_ORDERS_UPPER_BUTTONS', 'NOTIFY_ADMIN_ORDERS_CONTENT_UNDER_PRODUCTS', 'NOTIFIER_ADMIN_ZEN_REMOVE_ORDER']);
    }

    public function updateNotifyAdminOrdersUpperButtons(&$class, $eventID, $oID, &$left, &$right): void
    {
        global $order;
        $country = is_object($order) && is_array($order->delivery) ? (string)($order->delivery['country']['iso_code_2'] ?? '') : '';
        if ($country === '' || !$this->isAllowed() || in_array($country, GlobalPostRates::DOMESTIC, true)) {
            return;
        }
        $right .= ' <a role="button" class="btn btn-primary" href="' . zen_href_link(FILENAME_GLOBALPOST_LABELS, 'oID=' . (int)$oID) . '"><i class="fa-solid fa-print" aria-hidden="true"></i> ' . GLOBALPOST_LABEL_BUTTON . '</a>';
    }

    public function updateNotifyAdminOrdersContentUnderProducts(&$class, $eventID, $about, &$content): void
    {
        $labels = $this->isAllowed() ? GlobalPostLabels::ofOrder((int)$about['oID']) : [];
        if ($labels === []) {
            return;
        }
        $states = [GlobalPostLabels::MADE => GLOBALPOST_LABEL_MADE, GlobalPostLabels::VOID => GLOBALPOST_LABEL_VOID, GlobalPostLabels::ASKED => GLOBALPOST_LABEL_ASKED];
        $rows = '';
        foreach ($labels as $label) {
            $number = zen_output_string_protected($label['tracking']);
            $link = GlobalPostLabels::trackingLink($label['tracking']);
            $rows .= '<tr><td>' . zen_datetime_short($label['date_added']) . '</td>'
                . '<td>GlobalPost ' . constant('GLOBALPOST_SERVICE_' . strtoupper($label['service'])) . '</td>'
                . '<td>' . ($link !== '' ? '<a href="' . zen_output_string_protected($link) . '" target="_blank" rel="noopener noreferrer">' . $number . '</a>' : $number) . '</td>'
                . '<td class="text-right">$' . number_format((float)$label['cost'], 2) . '</td>'
                . '<td>' . $states[$label['state']] . ($label['account'] === GlobalPostConnection::TEST ? ' (' . GLOBALPOST_TEST . ')' : '') . '</td></tr>';
        }
        $content .= '<div class="row noprint"><table class="table table-condensed" style="width:auto">' . $rows . '</table></div>';
    }

    /** Whether this admin may use the page with the labels. */
    private function isAllowed(): bool
    {
        if (!defined('MODULE_SHIPPING_GLOBALPOST_STATUS') || (!zen_is_superuser() && !check_page(FILENAME_GLOBALPOST_LABELS))) {
            return false;
        }
        require_once dirname(__DIR__) . '/GlobalPostLabels.php';
        return true;
    }

    public function updateNotifierAdminZenRemoveOrder(&$class, $eventID, $unused, $oID): void
    {
        global $db;
        $db->Execute("DELETE FROM " . TABLE_GLOBALPOST_ORDERS . " WHERE orders_id = " . (int)$oID);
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
