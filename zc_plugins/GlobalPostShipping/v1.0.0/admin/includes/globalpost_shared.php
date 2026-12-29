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

$gpEsc = static fn($text): string => htmlspecialchars((string)$text, ENT_QUOTES, CHARSET);
$gpTip = static fn(string $text): string => ' <span class="gp-tip" tabindex="0" role="note" title="' . $gpEsc($text) . '" aria-label="' . $gpEsc($text) . '">i</span>';
// Zen Cart encodes what an admin types before a page gets it.
$gpPlain = static fn($value, string $default = ''): string => is_scalar($value) ? trim(htmlspecialchars_decode((string)$value, ENT_COMPAT)) : $default;
$gpSent = static fn(string $name, string $default = ''): string => $gpPlain($_POST[$name] ?? null, $default);
$gpTyped = static fn(string $name): string => $gpPlain($_POST[$name] ?? $_GET[$name] ?? '');
$gpLike = static fn(string $words): string => " LIKE '%" . zen_db_input(addcslashes($words, '%_\\')) . "%'";
/** @return array<string, string> names by two-letter code */
$gpCountryNames = static function (string $where = '') use ($db): array {
    $names = [];
    foreach ($db->Execute("SELECT countries_iso_code_2, countries_name FROM " . TABLE_COUNTRIES . ($where !== '' ? " WHERE " . $where : '') . " ORDER BY countries_name") as $row) {
        $names[$row['countries_iso_code_2']] = $row['countries_name'];
    }
    return $names;
};
$gpSetting = static fn(string $name): string => defined('MODULE_SHIPPING_GLOBALPOST_' . $name) ? trim((string)constant('MODULE_SHIPPING_GLOBALPOST_' . $name)) : '';

$gpInstalled = $gpSetting('STATUS') !== '';
$gpPlus = !$gpInstalled || GlobalPostRates::isTicked('plus');
$gpWithoutDuties = GlobalPostRates::isTicked('standard') || GlobalPostRates::isTicked('economy');
$gpCheckout = $gpSetting('ACCOUNT') === 'Test' ? GlobalPostConnection::TEST : GlobalPostConnection::LIVE;
$gpModulePage = zen_href_link(FILENAME_MODULES, 'set=shipping&module=globalpost' . ($gpInstalled ? '&action=edit' : ''));

/** How many countries joined the list since the last look at it. */
$gpBadge = static function () use ($gpCheckout, $gpPlus): string {
    $new = $gpPlus ? GlobalPostCountries::unseen($gpCheckout) : 0;
    return $new > 0 ? ' <span class="gp-badge" title="' . sprintf(GLOBALPOST_COUNTRIES_NEW, $new) . '">' . $new . '</span>' : '';
};

/** The heading and the tabs. $active is an account, 'codes', 'countries', 'labels' or 'forms'. */
$gpHeading = static function (string $active) use ($gpEsc, $gpTip, $gpInstalled, $gpCheckout, $gpBadge): string {
    $tabs = [];
    foreach ([GlobalPostConnection::LIVE => GLOBALPOST_LIVE, GlobalPostConnection::TEST => GLOBALPOST_TEST] as $account => $name) {
        $tabs[$account] = [zen_href_link(FILENAME_GLOBALPOST_CONSOLE, 'account=' . $account), $name . ($gpInstalled && $account === $gpCheckout ? ' <span class="label label-default">' . GLOBALPOST_USED . '</span>' : '')];
    }
    $tabs['codes'] = [zen_href_link(FILENAME_GLOBALPOST_CODES), GLOBALPOST_CODES];
    $tabs['countries'] = [zen_href_link(FILENAME_GLOBALPOST_COUNTRIES), GLOBALPOST_COUNTRIES . $gpBadge()];
    $tabs['labels'] = [zen_href_link(FILENAME_GLOBALPOST_LABELS), GLOBALPOST_LABELS];
    $tabs['forms'] = [zen_href_link(FILENAME_GLOBALPOST_FORMS), GLOBALPOST_FORMS];
    $list = '';
    foreach ($tabs as $tab => [$address, $name]) {
        $list .= '<li' . ($tab === $active ? ' class="active"' : '') . '><a href="' . $address . '"' . ($tab === $active ? ' aria-current="page"' : '') . '>' . $name . '</a></li>';
        $list .= $tab === $active && $tab === GlobalPostConnection::TEST ? '<li class="gp-tab-tip">' . $gpTip(GLOBALPOST_TEST_ABOUT) . '</li>' : '';
    }
    return '<h1>' . HEADING_TITLE . ' <small>' . $gpEsc(basename(dirname(__DIR__, 2))) . '</small></h1>'
        . '<ul class="nav nav-tabs gp-tabs">' . $list . '</ul>';
};

$gpField = static fn(string $name, string $text, $value, string $class = '', string $attributes = '', string $tip = ''): string => '<div class="gp-field' . ($class !== '' ? ' ' . $class : '') . '"><label for="gp_' . $name . '">' . $text . $tip . '</label>'
    . '<input class="form-control" id="gp_' . $name . '" name="' . $name . '" value="' . $gpEsc($value) . '"' . ($attributes !== '' ? ' ' . $attributes : '') . '></div>';
$gpAddress = static function (string $side, array $address) use ($gpField): string {
    return $gpField($side . '_name', GLOBALPOST_NAME, $address['name'] ?? '', 'gp-half', 'maxlength="100"')
        . $gpField($side . '_company', GLOBALPOST_COMPANY, $address['company_name'] ?? '', 'gp-half', 'maxlength="100"')
        . $gpField($side . '_street', GLOBALPOST_STREET, $address['address_line1'] ?? '', 'gp-half', 'maxlength="100"')
        . $gpField($side . '_street2', GLOBALPOST_STREET2, $address['address_line2'] ?? '', 'gp-half', 'maxlength="100"')
        . $gpField($side . '_city', GLOBALPOST_CITY, $address['city'] ?? '', 'gp-third', 'maxlength="100"')
        . $gpField($side . '_state', GLOBALPOST_STATE, $address['state_province'] ?? '', 'gp-third', 'maxlength="50"')
        . $gpField($side . '_postcode', GLOBALPOST_POSTCODE, $address['postal_code'] ?? '', 'gp-third', 'maxlength="20"');
};
$gpAddressLine = static fn(array $address): string => implode(', ', array_filter([$address['company_name'] ?? $address['name'] ?? '', $address['address_line1'] ?? '', trim(($address['city'] ?? '') . ' ' . ($address['state_province'] ?? '') . ' ' . ($address['postal_code'] ?? ''))]));

$gpStyle = <<<'CSS'
.gp { max-width: 1180px; font-size: 13px; line-height: 1.5; }
.gp table, .gp th, .gp td, .gp a:not(.btn) { font-size: inherit; }
.gp h1 small { font-size: 14px; }
.gp small, .gp .label { font-size: 12px; }
.gp .label { padding: 2px 7px; font-weight: 600; vertical-align: 1px; }
.gp .label-default { background: #5a5a5a; }
.gp .label-danger { background: #c9302c; }
.gp .text-muted { color: #666; }
.gp a:not(.btn), .gp .btn-link { color: #286090; }
.gp-arrow { display: inline-block; margin-left: 5px; text-decoration: none; }
.gp-tabs { display: flex; flex-wrap: wrap; align-items: flex-end; margin-bottom: 16px; }
.gp-tab-tip { padding: 10px 4px; }
.gp-badge { display: inline-block; min-width: 18px; padding: 0 5px; border-radius: 9px; background: #c9302c; color: #fff; font-size: 12px; font-weight: 600; line-height: 18px; text-align: center; }
.gp-tip { display: inline-block; width: 17px; height: 17px; line-height: 16px; border-radius: 50%; border: 1px solid #8a8a8a; color: #555; font: italic 600 12px/15px Georgia, serif; text-align: center; cursor: help; }
.gp .panel-heading h2 { font-size: 16px; font-weight: 600; margin: 0; }
.gp .panel-heading h2 small { margin-left: 6px; color: #666; }
.gp-number { text-align: right; white-space: nowrap; }
.gp-bar { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 10px 16px; margin-bottom: 14px; }
.gp-bar form, .gp-bar div { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; }
.gp-bar .form-control { width: auto; }
.gp-bar input[type="search"] { width: 230px; }
.gp-list td, .gp-list th { vertical-align: middle !important; }
.gp-list td:first-child { overflow-wrap: anywhere; }
.gp-list small { display: block; color: #666; line-height: 1.4; }
.gp .label-success { background: #2b7a2b; }
.gp-tracking { font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.gp-buttons { text-align: right; white-space: nowrap; }
.gp-card { margin-bottom: 18px; padding: 16px 18px; border: 1px solid #cfd4da; border-radius: 6px; background: #fff; }
.gp-card h3 { margin: 0 0 10px; font-size: 15px; font-weight: 600; }
.gp-card h3:not(:first-child) { margin-top: 20px; }
.gp-fields { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 10px 12px; }
.gp-field { grid-column: span 12; }
.gp-half { grid-column: span 6; }
.gp-third { grid-column: span 4; }
.gp-day { grid-column: span 3; }
.gp-field label { display: block; margin: 0 0 3px; font-weight: 400; color: #444; }
.gp-bottom { position: sticky; bottom: 0; z-index: 5; margin-bottom: 18px; }
.gp-problem { padding: 10px 16px; border-radius: 6px 6px 0 0; background: #fbe9e7; color: #8f1d14; font-weight: 600; }
.gp-total { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; padding: 12px 16px; border-radius: 6px; background: #17233f; color: #fff; }
.gp-problem:not([hidden]) + .gp-total { border-radius: 0 0 6px 6px; }
.gp-total strong { font-size: 19px; }
.gp-total small { display: block; color: #cdd6e6; }
.gp-total > div:first-child { flex: 1 1 200px; }
.gp-total .btn { font-size: 14px; }
.gp-total .gp-main { background: #fff; color: #17233f; font-weight: 600; }
.gp-viewer { width: min(760px, 96vw); height: min(860px, 94vh); padding: 0; border: 0; border-radius: 6px; box-shadow: 0 8px 40px rgba(0, 0, 0, .4); }
.gp-viewer[open] { display: flex; flex-direction: column; }
.gp-viewer::backdrop { background: rgba(0, 0, 0, .5); }
.gp-viewer iframe { flex: 1; width: 100%; border: 0; background: #e9e9e9; }
.gp-viewer div { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 14px; }
.gp-viewer div[hidden] { display: none; }
.gp-viewer .gp-close { margin-left: auto; }
.gp-card .form-control { height: 34px; font-size: 13px; }
.gp-card details { margin-top: 12px; }
.gp-card summary { display: list-item; cursor: pointer; }
.gp-card details[open] > .gp-fields { margin-top: 10px; }
@media (max-width: 640px) {
    .gp input, .gp select { font-size: 16px !important; }
    .gp-half, .gp-third, .gp-day { grid-column: span 12; }
    .gp-total .btn { flex: 1; }
    .gp-list thead { display: none; }
    .gp-list tr { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 14px; padding: 9px 4px; border-top: 1px solid #ddd; }
    .gp-list td { border: 0 !important; padding: 0 !important; }
    .gp-list td:first-child { flex: 1 0 100%; }
    .gp-list td:last-child { margin-left: auto; }
}
CSS;
