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

require 'includes/application_top.php';
require_once DIR_FS_CATALOG . DIR_WS_CLASSES . 'order.php';
if (!class_exists('currencies')) {
    require_once DIR_WS_CLASSES . 'currencies.php';
}
require_once __DIR__ . '/includes/classes/GlobalPostLabels.php';
require __DIR__ . '/includes/globalpost_shared.php';

$currencies = new currencies();
$gpRows = 50;
$gpMoney = static fn($amount): string => '$' . number_format((float)$amount, 2);
$gpText = static fn($html): string => $gpEsc(html_entity_decode(strip_tags((string)$html), ENT_QUOTES, CHARSET));
$gpServiceName = static fn(string $service): string => constant('GLOBALPOST_SERVICE_' . strtoupper($service));
$gpConnection = new GlobalPostConnection($gpCheckout);
$gpOrderId = (int)($_GET['oID'] ?? 0);
$gpNumber = max(0, min(99, (int)($_GET['box'] ?? 0)));

/** The shipment that the form sent, and what is missing in it. */
$gpShipment = static function () use ($gpSent, $gpPlain): array {
    $address = static fn(string $side): array => [
        'name' => $gpSent($side . '_name'),
        'company_name' => $gpSent($side . '_company'),
        'address_line1' => $gpSent($side . '_street'),
        'address_line2' => $gpSent($side . '_street2'),
        'city' => $gpSent($side . '_city'),
        'state_province' => $gpSent($side . '_state'),
        'postal_code' => $gpSent($side . '_postcode'),
        'phone' => $gpSent($side . '_phone'),
    ];
    $form = [
        'to' => $address('to') + ['country_code' => $gpSent('to_country'), 'email' => $gpSent('to_email')],
        'from' => $address('from'),
        'goods' => array_map(static fn($line): array => array_map($gpPlain, (array)$line), is_array($_POST['goods'] ?? null) ? $_POST['goods'] : []),
    ];
    foreach (['pounds', 'ounces', 'length', 'width', 'height', 'ship_date', 'contents', 'undelivered', 'tax_id'] as $field) {
        $form[$field] = $gpSent($field);
    }
    return GlobalPostLabels::shipment($form);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $gpAnswer = [];
    $gpLabel = GlobalPostLabels::find('label_id = ' . (int)$gpSent('label_id'));
    $gpLabelConnection = new GlobalPostConnection($gpLabel['account'] ?? $gpCheckout);
    try {
        switch ($gpSent('action')) {
            case 'balance':
                $balance = GlobalPostLabels::balance($gpConnection);
                $gpAnswer = ['balance' => $balance === null ? '' : sprintf(GLOBALPOST_BALANCE, $gpMoney($balance))];
                break;
            case 'prices':
                [$shipment, $missing] = $gpShipment();
                if ($missing !== '') {
                    throw new GlobalPostException($missing);
                }
                $prices = GlobalPostLabels::prices($gpConnection, $shipment);
                foreach (array_keys(GlobalPostRates::SERVICES) as $service) {
                    $price = $prices['offered'][$service] ?? null;
                    $gpAnswer['services'][$service] = $price === null ? ['reason' => $prices['refused'][$service] ?? ''] : [
                        'cost' => $price['cost'],
                        'price' => $gpMoney($price['cost']),
                        'duties' => $price['duties'] === null ? '' : sprintf(GLOBALPOST_OF_THAT, $gpMoney($price['duties'])),
                        'days' => sprintf(GLOBALPOST_DAYS, GlobalPostRates::daysText($price['days'])),
                    ];
                }
                break;
            case 'sample':
            case 'buy':
                [$shipment, $missing] = $gpShipment();
                if ($missing !== '' || !isset(GlobalPostRates::SERVICES[$gpSent('service')])) {
                    throw new GlobalPostException($missing ?: GLOBALPOST_MISSING_SERVICE);
                }
                if ($gpSent('action') === 'sample') {
                    $gpAnswer = ['documents' => GlobalPostLabels::sample($gpConnection, $shipment, $gpSent('service'), $gpSent('reference'))];
                    break;
                }
                $made = GlobalPostLabels::buy($gpConnection, $shipment, $gpSent('service'), $gpSent('reference'), (float)$gpSent('shown'), $gpSent('key'), [
                    'orders_id' => $gpOrderId,
                    'box' => $gpNumber,
                    'status' => (int)$gpSent('new_status'),
                    'email' => $gpSent('tell') === '1',
                ]);
                zen_record_admin_activity('GlobalPost Shipping: label ' . $made['label']['tracking'] . ' for order ' . $gpOrderId . '.', 'info');
                $messageStack->add_session(sprintf(GLOBALPOST_PRINTED, number_format((float)$made['label']['cost'], 2), $gpEsc($made['label']['tracking'])), 'success');
                $gpAnswer = ['documents' => $made['documents'], 'reload' => true];
                break;
            case 'ask_again':
                $gpAnswer = ['reload' => true];
                $made = GlobalPostLabels::askAgain($gpLabelConnection, (int)$gpSent('label_id'));
                $messageStack->add_session(sprintf(GLOBALPOST_PRINTED, number_format((float)$made['label']['cost'], 2), $gpEsc($made['label']['tracking'])), 'success');
                $gpAnswer = ['documents' => $made['documents'], 'reload' => true];
                break;
            case 'print_again':
                if ($gpLabel !== null) {
                    $gpAnswer = ['documents' => GlobalPostLabels::printAgain($gpLabelConnection, $gpLabel)];
                }
                break;
            case 'void':
                if ($gpLabel !== null && $gpLabel['state'] === GlobalPostLabels::MADE) {
                    GlobalPostLabels::void($gpLabelConnection, $gpLabel);
                    zen_record_admin_activity('GlobalPost Shipping: label ' . $gpLabel['tracking'] . ' voided.', 'warning');
                    $messageStack->add_session(GLOBALPOST_VOIDED, 'success');
                }
                $gpAnswer = ['reload' => true];
                break;
            case 'forget':
                if ($gpLabel !== null && !GlobalPostLabels::canAskAgain($gpLabel)) {
                    GlobalPostLabels::forget($gpLabel);
                    $messageStack->add_session(GLOBALPOST_FORGOTTEN, 'success');
                }
                $gpAnswer = ['reload' => true];
                break;
        }
    } catch (GlobalPostUnanswered $e) {
        $messageStack->add_session(sprintf(GLOBALPOST_UNANSWERED, $gpEsc($e->getMessage())), 'warning');
        $gpAnswer = ['reload' => true];
    } catch (GlobalPostException $e) {
        if (!empty($gpAnswer['reload']) || $e->getCode() === GlobalPostLabels::HAS_LABEL) {
            $messageStack->add_session($gpEsc($e->getMessage()), 'error');
            $gpAnswer = ['reload' => true];
        } else {
            // Stamps.com repeats a refusal too, so the next try gets a key of its own.
            $gpAnswer = ['problem' => $e->getMessage(), 'refresh' => $e->getCode() === GlobalPostLabels::NEW_PRICE, 'key' => GlobalPostConnection::uuid()];
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($gpAnswer, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$gpOrder = null;
$gpDraft = null;
$gpNotice = '';
$gpLabels = [];
$gpNext = 0;
if ($gpOrderId > 0) {
    $order = new order($gpOrderId);
    if ((int)($order->info['order_id'] ?? 0) === $gpOrderId) {
        $gpOrder = $order;
        $gpLabels = GlobalPostLabels::ofOrder($gpOrderId);
        $country = is_array($order->delivery) ? (string)($order->delivery['country']['iso_code_2'] ?? '') : '';
        if (!is_array($order->delivery)) {
            $gpNotice = GLOBALPOST_NO_ADDRESS;
        } elseif (in_array($country, GlobalPostRates::DOMESTIC, true)) {
            $gpNotice = GLOBALPOST_AT_HOME;
        } else {
            // A box has its label, or one is under way.
            $taken = [];
            foreach ($gpLabels as $label) {
                if ($label['state'] !== GlobalPostLabels::VOID && $label['account'] === $gpCheckout) {
                    $taken[(int)$label['box']] = true;
                }
            }
            $gpNext = 1;
            while (isset($taken[$gpNext])) {
                $gpNext++;
            }
            $gpDraft = GlobalPostLabels::draft($gpConnection, $order, $gpNumber ?: $gpNext);
            if (isset($taken[$gpDraft['number']]) || ($gpNumber === 0 && $gpNext > $gpDraft['boxes'])) {
                $gpBoxes = $gpDraft['boxes'];
                $gpDraft = null;
            }
        }
    } else {
        $messageStack->add(sprintf(GLOBALPOST_NO_ORDER, $gpOrderId), 'warning');
    }
}

$gpStates = [
    GlobalPostLabels::MADE => ['label-success', GLOBALPOST_LABEL_MADE],
    GlobalPostLabels::VOID => ['label-default', GLOBALPOST_LABEL_VOID],
    GlobalPostLabels::ASKED => ['label-danger', GLOBALPOST_LABEL_ASKED],
];
$gpAct = static fn(string $action, array $label, string $text, string $sure = ''): string => '<button type="button" class="btn btn-default btn-sm" data-do="' . $action . '" data-label="' . (int)$label['label_id'] . '"' . ($sure !== '' ? ' data-sure="' . $gpEsc($sure) . '"' : '') . '>' . $text . '</button>';
/** The table of labels, with or without the column for the order. */
$gpTable = static function (iterable $labels, bool $withOrder) use ($gpEsc, $gpMoney, $gpServiceName, $gpStates, $gpAct): string {
    $rows = '';
    foreach ($labels as $label) {
        [$class, $state] = $gpStates[$label['state']];
        $link = GlobalPostLabels::trackingLink($label['tracking']);
        $buttons = '';
        if ($label['state'] === GlobalPostLabels::MADE) {
            $buttons = $gpAct('print_again', $label, GLOBALPOST_PRINT_AGAIN) . ' ' . $gpAct('void', $label, GLOBALPOST_VOID, GLOBALPOST_VOID_SURE);
        } elseif ($label['state'] === GlobalPostLabels::ASKED) {
            $buttons = GlobalPostLabels::canAskAgain($label) ? $gpAct('ask_again', $label, GLOBALPOST_ASK_AGAIN) : $gpAct('forget', $label, GLOBALPOST_FORGET, GLOBALPOST_FORGET_SURE);
        }
        $rows .= '<tr' . ($label['state'] === GlobalPostLabels::VOID ? ' class="gp-gone"' : '') . '>'
            . '<td>' . $gpEsc(zen_datetime_short($label['date_added'])) . '</td>'
            . ($withOrder ? '<td><a href="' . zen_href_link(FILENAME_GLOBALPOST_LABELS, 'oID=' . (int)$label['orders_id']) . '">' . (int)$label['orders_id'] . '</a> ' . $gpEsc($label['country']) . '</td>' : '')
            . '<td>' . $gpEsc($gpServiceName($label['service'])) . '</td>'
            . '<td class="gp-tracking">' . ($link !== '' ? '<a href="' . $gpEsc($link) . '" target="_blank" rel="noopener noreferrer">' . $gpEsc($label['tracking']) . '</a>' : $gpEsc($label['tracking'])) . '</td>'
            . '<td class="gp-number">' . $gpMoney($label['cost']) . '</td>'
            . ($withOrder ? '<td class="gp-number">' . ((float)$label['duties'] > 0 ? $gpMoney($label['duties']) : '') . '</td>' : '')
            . '<td><span class="label ' . $class . '">' . $state . '</span>' . ($label['account'] === GlobalPostConnection::TEST ? ' <span class="label label-default">' . GLOBALPOST_TEST_ONE . '</span>' : '') . '</td>'
            . '<td class="gp-buttons">' . $buttons . '</td></tr>';
    }
    return '<div class="table-responsive"><table class="table gp-list"><thead><tr><th>' . GLOBALPOST_WHEN . '</th>' . ($withOrder ? '<th>' . sprintf(GLOBALPOST_ORDER, '') . '</th>' : '')
        . '<th>' . GLOBALPOST_SERVICE . '</th><th>' . GLOBALPOST_TRACKING . '</th><th class="gp-number">' . GLOBALPOST_COST . '</th>' . ($withOrder ? '<th class="gp-number">' . GLOBALPOST_DUTIES . '</th>' : '')
        . '<th>' . GLOBALPOST_STATE_OF . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
};

if ($gpOrder === null) {
    $gpSearch = $gpTyped('search');
    $gpShows = ['' => GLOBALPOST_SHOW_ALL, GlobalPostLabels::MADE => GLOBALPOST_SHOW_MADE, GlobalPostLabels::VOID => GLOBALPOST_SHOW_VOID, GlobalPostLabels::ASKED => GLOBALPOST_SHOW_ASKED];
    $gpShow = isset($gpShows[$gpTyped('show')]) ? $gpTyped('show') : '';
    $gpPage = max(1, (int)$gpTyped('page'));
    $where = " WHERE " . ($gpShow !== '' ? "state = '" . $gpShow . "'" : "1 = 1")
        . ($gpSearch !== '' ? " AND (tracking" . $gpLike($gpSearch) . " OR orders_id = '" . zen_db_input($gpSearch) . "')" : '');
    $gpSum = $db->Execute("SELECT COUNT(*) AS labels, COALESCE(SUM(cost), 0) AS cost FROM " . TABLE_GLOBALPOST_LABELS . $where . " AND state = '" . GlobalPostLabels::MADE . "' AND account = '" . GlobalPostConnection::LIVE . "'")->fields;
    $gpSql = "SELECT * FROM " . TABLE_GLOBALPOST_LABELS . $where . " ORDER BY label_id DESC";
    $gpTotal = 0;
    $gpSplit = new splitPageResults($gpPage, $gpRows, $gpSql, $gpTotal);
    $gpLabels = $db->Execute($gpSql);
}
$gpSignedIn = $gpConnection->state() === 'connected';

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
$gpGoodsRow = static function (int $i, array $line) use ($gpEsc): string {
    $line['value'] = ($line['value'] ?? 0) > 0 ? number_format((float)$line['value'], 2, '.', '') : '';
    $cell = static fn(string $name, string $text, string $attributes): string => '<td data-label="' . $gpEsc($text) . '"><input class="form-control" name="goods[' . $i . '][' . $name . ']" aria-label="' . $gpEsc($text) . '" value="' . $gpEsc($line[$name] ?? '') . '" ' . $attributes . '></td>';
    return '<tr>' . $cell('description', GLOBALPOST_DESCRIPTION, 'maxlength="100"') . $cell('hs_code', GLOBALPOST_HS_CODE, 'maxlength="20"') . $cell('origin', GLOBALPOST_ORIGIN, 'maxlength="2"')
        . $cell('weight', GLOBALPOST_LINE_WEIGHT, 'inputmode="decimal"') . $cell('value', GLOBALPOST_LINE_VALUE, 'inputmode="decimal"')
        . '<td><button type="button" class="btn btn-link gp-remove" title="' . $gpEsc(GLOBALPOST_REMOVE_LINE) . '" aria-label="' . $gpEsc(GLOBALPOST_REMOVE_LINE) . '"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></td></tr>';
};
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
<?php echo $gpStyle; ?>

.gp .label-success { background: #2b7a2b; }
.gp-gone td { color: #6b6b6b; }
.gp-tracking { font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.gp-buttons { text-align: right; white-space: nowrap; }
.gp-title { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 16px; margin: 4px 0 14px; }
.gp-title h2 { margin: 0; font-size: 20px; }
.gp-title span { color: #555; }
.gp-label { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 0 20px; align-items: start; }
.gp-card { margin-bottom: 18px; padding: 16px 18px; border: 1px solid #cfd4da; border-radius: 6px; background: #fff; }
.gp-card h3 { margin: 0 0 10px; font-size: 15px; font-weight: 600; }
.gp-card h3:not(:first-child) { margin-top: 20px; }
.gp-fields { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 10px 12px; }
.gp-field { grid-column: span 12; }
.gp-half { grid-column: span 6; }
.gp-third { grid-column: span 4; }
.gp-sizes { grid-column: span 5; }
.gp-day { grid-column: span 3; }
.gp-field label { display: block; margin: 0 0 3px; font-weight: 400; color: #444; }
.gp-label .form-control { height: 34px; font-size: 13px; }
.gp-unit { position: relative; display: inline-block; width: 78px; margin-right: 6px; }
.gp-unit:last-child { margin-right: 0; }
.gp-unit .form-control { padding-right: 26px; }
.gp-unit span { position: absolute; right: 9px; top: 7px; color: #666; }
.gp-services { margin: 0; padding: 0; list-style: none; border: 1px solid #cfd4da; border-radius: 4px; }
.gp-services li + li { border-top: 1px solid #e3e6ea; }
.gp-services label { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 1px 10px; align-items: baseline; margin: 0; padding: 9px 12px; font-weight: 400; cursor: pointer; }
.gp-services input { margin: 0; align-self: center; }
.gp-services li:has(input:checked) { background: #eef4fa; }
.gp-services strong { font-weight: 600; }
.gp-services small { grid-column: 2 / -1; color: #666; }
.gp-services li.gp-refused label { cursor: default; color: #6b6b6b; }
.gp-goods { width: 100%; }
.gp-goods th { padding: 0 6px 3px 0; font-weight: 400; color: #444; }
.gp-goods td { padding: 0 6px 6px 0; }
.gp-goods td:last-child { width: 26px; padding-right: 0; }
.gp-goods th:nth-child(2) { width: 19%; } .gp-goods th:nth-child(3) { width: 11%; } .gp-goods th:nth-child(4), .gp-goods th:nth-child(5) { width: 15%; }
.gp-goods .btn-link { padding: 4px; color: #777; }
.gp-label details { margin-top: 12px; }
.gp-label summary { display: list-item; cursor: pointer; }
.gp-label details[open] > .gp-fields { margin-top: 10px; }
.gp-order { margin: 0; padding: 0; list-style: none; }
.gp-order li { padding: 3px 0; }
.gp-order small { display: block; color: #666; }
.gp-bottom { position: sticky; bottom: 0; z-index: 5; margin-bottom: 18px; }
.gp-problem { padding: 10px 16px; border-radius: 6px 6px 0 0; background: #fbe9e7; color: #8f1d14; font-weight: 600; }
.gp-total { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; padding: 12px 16px; border-radius: 6px; background: #17233f; color: #fff; }
.gp-problem:not([hidden]) + .gp-total { border-radius: 0 0 6px 6px; }
.gp-total strong { font-size: 19px; }
.gp-total small { display: block; color: #cdd6e6; }
.gp-total > div:first-child { flex: 1 1 200px; }
.gp-total .btn { font-size: 14px; }
.gp-total .gp-plain { background: transparent; color: #fff; border: 1px solid #8fa0c0; }
.gp-total .gp-main { background: #fff; color: #17233f; font-weight: 600; }
.gp-viewer { width: min(760px, 96vw); height: min(860px, 94vh); padding: 0; border: 0; border-radius: 6px; box-shadow: 0 8px 40px rgba(0, 0, 0, .4); }
.gp-viewer[open] { display: flex; flex-direction: column; }
.gp-viewer::backdrop { background: rgba(0, 0, 0, .5); }
.gp-viewer iframe { flex: 1; width: 100%; border: 0; background: #e9e9e9; }
.gp-viewer div { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 14px; }
.gp-viewer div[hidden] { display: none; }
.gp-viewer .gp-close { margin-left: auto; }
@media (max-width: 991px) { .gp-label { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) {
    .gp-half, .gp-third, .gp-sizes, .gp-day { grid-column: span 12; }
    .gp-goods thead { display: none; }
    .gp-goods tr { display: grid; grid-template-columns: 1fr 1fr; gap: 0 10px; margin-bottom: 12px; }
    .gp-goods td { padding: 0 0 6px; }
    .gp-goods td:first-child { grid-column: span 2; }
    .gp-goods td[data-label]::before { content: attr(data-label); display: block; color: #444; }
    .gp-goods td:last-child { width: auto; align-self: end; text-align: right; }
    .gp-total .btn { flex: 1; }
}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid gp">
    <?php echo $gpHeading('labels'); ?>

    <?php if (!$gpSignedIn) { ?><div class="alert alert-warning" role="status"><?php echo GLOBALPOST_NO_SIGN_IN; ?> <a href="<?php echo zen_href_link(FILENAME_GLOBALPOST_CONSOLE, 'account=' . $gpCheckout); ?>"><?php echo $gpCheckout === GlobalPostConnection::TEST ? GLOBALPOST_TEST : GLOBALPOST_LIVE; ?></a></div><?php } elseif ($gpCheckout === GlobalPostConnection::TEST && $gpDraft !== null) { ?><div class="alert alert-warning" role="status"><?php echo GLOBALPOST_TEST_LABELS; ?></div><?php } ?>

<?php if ($gpOrder === null) { ?>
    <div class="gp-bar">
        <?php echo zen_draw_form('gp_search', FILENAME_GLOBALPOST_LABELS, '', 'get'); ?>
            <input type="search" class="form-control" name="search" maxlength="60" value="<?php echo $gpEsc($gpSearch); ?>" placeholder="<?php echo $gpEsc(GLOBALPOST_SEARCH_FOR); ?>" aria-label="<?php echo $gpEsc(GLOBALPOST_SEARCH_FOR); ?>">
            <select class="form-control" name="show" aria-label="<?php echo $gpEsc(GLOBALPOST_SHOW); ?>" onchange="this.form.submit()"><?php foreach ($gpShows as $show => $name) { ?><option value="<?php echo $show; ?>"<?php echo $show === $gpShow ? ' selected' : ''; ?>><?php echo $gpEsc($name); ?></option><?php } ?></select>
            <button type="submit" class="btn btn-default"><?php echo GLOBALPOST_SEARCH; ?></button>
        <?php echo '</form>'; ?>
        <?php if ((int)$gpSum['labels'] > 0) { ?><div><?php echo sprintf(GLOBALPOST_SUM, number_format((float)$gpSum['labels']), number_format((float)$gpSum['cost'], 2)); ?></div><?php } ?>
    </div>
    <?php if ($gpTotal === 0) { ?>
    <p class="text-muted"><?php echo $gpSearch === '' && $gpShow === '' ? GLOBALPOST_NONE : GLOBALPOST_NOTHING_FOUND; ?></p>
    <?php } else { ?>
    <?php echo $gpTable($gpLabels, true); ?>
    <div class="gp-bar"><div><?php echo $gpSplit->display_links($gpTotal, $gpRows, MAX_DISPLAY_PAGE_LINKS, $gpPage, http_build_query(array_filter(['search' => $gpSearch, 'show' => $gpShow]), '', '&', PHP_QUERY_RFC3986)); ?></div></div>
    <?php } ?>
<?php } else { ?>
    <div class="gp-title">
        <h2><?php echo sprintf(GLOBALPOST_ORDER, $gpOrderId); ?></h2>
        <?php if ($gpDraft !== null && max($gpDraft['boxes'], $gpDraft['number']) > 1) { ?><span><?php echo sprintf(GLOBALPOST_BOX_OF, $gpDraft['number'], max($gpDraft['boxes'], $gpDraft['number'])); ?></span><?php } ?>
        <a href="<?php echo zen_href_link(FILENAME_ORDERS, 'oID=' . $gpOrderId . '&action=edit'); ?>"><?php echo GLOBALPOST_BACK; ?></a>
    </div>
    <?php if (!empty($gpDraft['changed'])) { ?><div class="alert alert-info" role="status"><?php echo GLOBALPOST_CHANGED; ?></div><?php } ?>
    <?php if ($gpNotice !== '') { ?><div class="alert alert-info" role="status"><?php echo $gpNotice; ?></div><?php } ?>
    <?php if ($gpLabels !== []) { ?>
    <div class="gp-card">
        <h3><?php echo GLOBALPOST_LABELS; ?></h3>
        <?php echo $gpTable($gpLabels, false); ?>
        <?php if ($gpDraft === null && $gpNotice === '') { ?><a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_GLOBALPOST_LABELS, 'oID=' . $gpOrderId . '&box=' . $gpNext); ?>"><?php echo $gpNext <= $gpBoxes ? sprintf(GLOBALPOST_NEXT_BOX, $gpNext, $gpBoxes) : GLOBALPOST_ANOTHER; ?></a><?php } ?>
    </div>
    <?php } ?>
<?php } ?>

<?php if ($gpDraft !== null) {
    $pounds = floor($gpDraft['box']['weight']);
    $ounces = round(($gpDraft['box']['weight'] - $pounds) * 16, 1);
    [$pounds, $ounces] = $ounces >= 16 ? [$pounds + 1, 0] : [$pounds, $ounces];
    $from = $gpDraft['from'];
    $statuses = $db->Execute("SELECT orders_status_id, orders_status_name FROM " . TABLE_ORDERS_STATUS . " WHERE language_id = " . (int)$_SESSION['languages_id'] . " ORDER BY sort_order, orders_status_id");
?>
    <?php echo zen_draw_form('gp_label', FILENAME_GLOBALPOST_LABELS, 'oID=' . $gpOrderId . '&box=' . $gpDraft['number'], 'post', 'id="gpLabel" autocomplete="off" data-signed-in="' . (int)$gpSignedIn . '" data-paid="' . $gpEsc($gpDraft['service']) . '"') . zen_draw_hidden_field('key', GlobalPostConnection::uuid()); ?>
    <div class="gp-label">
        <div class="gp-card">
            <h3><?php echo GLOBALPOST_TO; ?></h3>
            <div class="gp-fields">
                <?php echo $gpAddress('to', $gpDraft['to']); ?>
                <div class="gp-field gp-third"><label for="gp_to_country"><?php echo GLOBALPOST_COUNTRY; ?></label><select class="form-control" id="gp_to_country" name="to_country"><option value=""></option><?php foreach (array_diff_key($gpCountryNames(), array_flip(GlobalPostRates::DOMESTIC)) as $code => $name) { ?><option value="<?php echo $gpEsc($code); ?>"<?php echo $code === $gpDraft['to']['country_code'] ? ' selected' : ''; ?>><?php echo $gpEsc($name); ?></option><?php } ?></select></div>
                <?php echo $gpField('to_phone', GLOBALPOST_PHONE, $gpDraft['to']['phone'], 'gp-third', 'maxlength="40" type="tel"'); ?>
                <?php echo $gpField('to_email', GLOBALPOST_EMAIL, $gpDraft['to']['email'], 'gp-third', 'maxlength="100"'); ?>
            </div>

            <h3><?php echo GLOBALPOST_SHIPMENT; ?></h3>
            <div class="gp-fields">
                <div class="gp-field gp-third"><label for="gp_pounds"><?php echo GLOBALPOST_WEIGHT; ?></label><span class="gp-unit"><input class="form-control" id="gp_pounds" name="pounds" inputmode="decimal" value="<?php echo $gpEsc($pounds); ?>"><span><?php echo GLOBALPOST_POUNDS; ?></span></span><span class="gp-unit"><input class="form-control" name="ounces" inputmode="decimal" aria-label="<?php echo $gpEsc(GLOBALPOST_OUNCES); ?>" value="<?php echo $gpEsc($ounces); ?>"><span><?php echo GLOBALPOST_OUNCES; ?></span></span></div>
                <div class="gp-field gp-sizes"><label for="gp_length"><?php echo GLOBALPOST_SIZE; ?></label><?php foreach (['length' => '', 'width' => GLOBALPOST_WIDTH, 'height' => GLOBALPOST_HEIGHT] as $side => $name) { ?><span class="gp-unit"><input class="form-control"<?php echo $name === '' ? ' id="gp_length"' : ' aria-label="' . $gpEsc($name) . '"'; ?> name="<?php echo $side; ?>" inputmode="decimal" value="<?php echo $gpEsc(round($gpDraft['box'][$side], 1)); ?>"><span><?php echo GLOBALPOST_INCHES; ?></span></span><?php } ?></div>
                <?php echo $gpField('ship_date', GLOBALPOST_SHIP_DATE, date('Y-m-d'), 'gp-day', 'type="date" min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+7 days')) . '"'); ?>
            </div>

            <h3><?php echo GLOBALPOST_SERVICE; ?></h3>
            <ul class="gp-services">
                <?php foreach (array_keys(GlobalPostRates::SERVICES) as $service) { ?>
                <li data-service="<?php echo $service; ?>"><label><input type="radio" name="service" value="<?php echo $service; ?>"<?php echo $service === $gpDraft['service'] ? ' checked' : ''; ?>><span><?php echo $gpEsc($gpServiceName($service)); ?><?php if ($service === $gpDraft['service']) { ?> <span class="label label-default"><?php echo GLOBALPOST_CUSTOMER_PAID; ?></span><?php } ?></span><strong></strong><small></small></label></li>
                <?php } ?>
            </ul>

            <h3><?php echo GLOBALPOST_CUSTOMS . $gpTip(GLOBALPOST_CUSTOMS_ABOUT); ?></h3>
            <table class="gp-goods" id="gpGoods">
                <thead><tr><th><?php echo GLOBALPOST_DESCRIPTION; ?></th><th><?php echo GLOBALPOST_HS_CODE; ?></th><th><?php echo GLOBALPOST_ORIGIN; ?></th><th><?php echo GLOBALPOST_LINE_WEIGHT; ?></th><th><?php echo GLOBALPOST_LINE_VALUE; ?></th><th></th></tr></thead>
                <tbody><?php foreach ($gpDraft['goods'] ?: [[]] as $i => $line) { echo $gpGoodsRow($i, $line); } ?></tbody>
            </table>
            <button type="button" class="btn btn-default btn-sm" id="gpAddLine"><?php echo GLOBALPOST_ADD_LINE; ?></button>
            <details>
                <summary><?php echo GLOBALPOST_MORE; ?></summary>
                <div class="gp-fields">
                    <?php foreach (['contents' => [GLOBALPOST_CONTENTS, GlobalPostLabels::CONTENTS], 'undelivered' => [GLOBALPOST_UNDELIVERED, GlobalPostLabels::UNDELIVERED]] as $field => [$text, $choices]) { ?>
                    <div class="gp-field gp-third"><label for="gp_<?php echo $field; ?>"><?php echo $text; ?></label><select class="form-control" id="gp_<?php echo $field; ?>" name="<?php echo $field; ?>"><?php foreach ($choices as $choice) { ?><option value="<?php echo $choice; ?>"><?php echo $gpEsc(constant('GLOBALPOST_' . strtoupper($field . '_' . $choice))); ?></option><?php } ?></select></div>
                    <?php } ?>
                    <?php echo $gpField('tax_id', GLOBALPOST_TAX_ID, '', 'gp-third', 'maxlength="50"', $gpTip(GLOBALPOST_TAX_ID_ABOUT)); ?>
                </div>
            </details>

            <details<?php echo ($from['address_line1'] ?? '') === '' ? ' open' : ''; ?>>
                <summary><strong><?php echo GLOBALPOST_FROM; ?></strong> <?php echo $gpEsc(implode(', ', array_filter([$from['company_name'] ?? $from['name'] ?? '', $from['address_line1'] ?? '', trim(($from['city'] ?? '') . ' ' . ($from['state_province'] ?? '') . ' ' . ($from['postal_code'] ?? ''))]))) . $gpTip(GLOBALPOST_FROM_ABOUT); ?></summary>
                <div class="gp-fields">
                    <?php echo $gpAddress('from', $from) . $gpField('from_phone', GLOBALPOST_PHONE, $from['phone'] ?? '', 'gp-third', 'maxlength="40" type="tel"'); ?>
                </div>
            </details>
        </div>

        <div>
            <div class="gp-card">
                <h3><?php echo GLOBALPOST_PAID; ?></h3>
                <?php echo $gpText($gpOrder->info['shipping_method']); ?>
                <?php foreach ($gpOrder->totals as $total) { if ($total['class'] === 'ot_shipping') { ?><strong><?php echo $gpText($total['text']); ?></strong><?php } } ?>
                <h3><?php echo GLOBALPOST_ITEMS; ?></h3>
                <ul class="gp-order">
                    <?php foreach ($gpOrder->products as $product) { ?>
                    <li><?php echo $gpEsc($product['qty']); ?> &times; <?php echo $gpText($product['name']); ?><?php if (!empty($product['attributes'])) { ?><small><?php echo $gpText(implode(', ', array_column($product['attributes'], 'value'))); ?></small><?php } ?></li>
                    <?php } ?>
                </ul>
            </div>
            <div class="gp-card">
                <h3><?php echo GLOBALPOST_AFTERWARDS; ?></h3>
                <div class="gp-fields">
                    <div class="gp-field"><label for="gp_new_status"><?php echo GLOBALPOST_STATUS; ?></label><select class="form-control" id="gp_new_status" name="new_status"><option value="0"><?php echo $gpEsc(sprintf(GLOBALPOST_STATUS_SAME, zen_get_order_status_name((int)$gpOrder->info['orders_status']))); ?></option><?php foreach ($statuses as $status) { ?><option value="<?php echo (int)$status['orders_status_id']; ?>"<?php echo (int)$status['orders_status_id'] === (int)$gpSetting('LABEL_STATUS') ? ' selected' : ''; ?>><?php echo $gpEsc($status['orders_status_name']); ?></option><?php } ?></select></div>
                    <div class="gp-field"><label><input type="checkbox" name="tell" value="1"<?php echo $gpSetting('LABEL_EMAIL') !== 'False' ? ' checked' : ''; ?>> <?php echo GLOBALPOST_TELL; ?></label></div>
                    <?php echo $gpField('reference', GLOBALPOST_REFERENCE, $gpDraft['reference'], '', 'maxlength="50"', $gpTip(GLOBALPOST_REFERENCE_ABOUT)); ?>
                </div>
            </div>
        </div>
    </div>

    <div class="gp-bottom">
        <div class="gp-problem" id="gpProblem" role="alert" hidden></div>
        <div class="gp-total">
            <div><?php echo GLOBALPOST_TOTAL; ?>: <strong id="gpTotal" aria-live="polite">&hellip;</strong><small id="gpOfThat"></small></div>
            <small id="gpBalance"></small>
            <button type="button" class="btn gp-plain" id="gpSample" title="<?php echo $gpEsc(GLOBALPOST_PRINT_SAMPLE_ABOUT); ?>" disabled><?php echo GLOBALPOST_PRINT_SAMPLE; ?></button>
            <button type="submit" class="btn gp-main" id="gpBuy" disabled><i class="fa-solid fa-print" aria-hidden="true"></i> <span><?php echo GLOBALPOST_PRINT; ?></span></button>
        </div>
    </div>
    <?php echo '</form>'; ?>
<?php } ?>

    <?php echo zen_draw_form('gp_act', FILENAME_GLOBALPOST_LABELS, '', 'post', 'id="gpAct"') . '</form>'; ?>
    <dialog class="gp-viewer" id="gpViewer" aria-label="<?php echo $gpEsc(GLOBALPOST_DOCUMENT_LABEL); ?>">
        <div id="gpFiles"></div>
        <iframe id="gpFrame" title="<?php echo $gpEsc(GLOBALPOST_DOCUMENT_LABEL); ?>"></iframe>
        <div>
            <button type="button" class="btn btn-primary" id="gpPrintFile"><i class="fa-solid fa-print" aria-hidden="true"></i> <?php echo GLOBALPOST_DOCUMENT_PRINT; ?></button>
            <a class="btn btn-default" id="gpOpenFile" target="_blank" rel="noopener"><?php echo GLOBALPOST_DOCUMENT_OPEN; ?></a>
            <button type="button" class="btn btn-default gp-close" id="gpCloseViewer"><?php echo GLOBALPOST_DOCUMENT_CLOSE; ?></button>
        </div>
    </dialog>
</div>
<script>
(function () {
    var texts = <?php echo json_encode(['over' => GLOBALPOST_SESSION_OVER, 'working' => GLOBALPOST_WORKING, 'dutiesPaid' => GLOBALPOST_DUTIES_PAID], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var get = function (id) { return document.getElementById(id); };
    var form = get('gpLabel'), viewer = get('gpViewer'), frame = get('gpFrame'), leaving = false;

    function send(from, action, more) {
        var data = new FormData(from);
        data.set('action', action);
        Object.keys(more || {}).forEach(function (name) { data.set(name, more[name]); });
        return fetch(from.getAttribute('action'), {method: 'POST', body: data, credentials: 'same-origin'})
            .then(function (answer) { return answer.json(); });
    }

    function printFrame() {
        try {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        } catch (e) {
            // This browser prints a PDF only from its own viewer.
        }
    }

    function open(file, printNow) {
        if (!file.address) {
            var bytes = Uint8Array.from(atob(file.data), function (letter) { return letter.charCodeAt(0); });
            file.address = URL.createObjectURL(new Blob([bytes], {type: file.type}));
        }
        frame.onload = printNow ? function () { setTimeout(printFrame, 400); } : null;
        frame.src = file.address + '#navpanes=0';
        get('gpOpenFile').href = file.address;
    }

    function show(files) {
        var tabs = get('gpFiles');
        tabs.textContent = '';
        tabs.hidden = files.length < 2;
        files.forEach(function (file, i) {
            var tab = document.createElement('button');
            tab.type = 'button';
            tab.className = 'btn btn-default btn-sm';
            tab.textContent = (i + 1) + '. ' + file.name;
            tab.onclick = function () { open(file, false); };
            tabs.appendChild(tab);
        });
        viewer.showModal();
        open(files[0], true);
    }

    function take(answer) {
        leaving = !!answer.reload;
        if (answer.documents && answer.documents.length) {
            show(answer.documents);
        } else if (leaving) {
            location.reload();
        }
        return answer;
    }

    get('gpPrintFile').addEventListener('click', printFrame);
    get('gpCloseViewer').addEventListener('click', function () { viewer.close(); });
    viewer.addEventListener('close', function () {
        frame.src = 'about:blank';
        if (leaving) location.reload();
    });

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-do]');
        if (!button || (button.dataset.sure && !confirm(button.dataset.sure))) return;
        button.disabled = true;
        send(get('gpAct'), button.dataset.do, {label_id: button.dataset.label}).then(take).then(function (answer) {
            button.disabled = false;
            if (answer.problem) alert(answer.problem);
        }).catch(function () { location.reload(); });
    });

    if (!form) return;

    var buy = get('gpBuy'), sample = get('gpSample'), problem = get('gpProblem'), prices = {}, asked = 0, timer = 0, waiting = false, busy = false;
    var priced = /^(to_(country|state|city|postcode)|from_(state|city|postcode)|pounds|ounces|length|width|height|ship_date|goods)/;

    function complain(text) {
        problem.textContent = text || '';
        problem.hidden = !text;
    }

    function chosen() {
        var service = form.querySelector('input[name="service"]:checked');
        return service ? service.value : '';
    }

    function paint() {
        var price = prices[chosen()];
        var ready = !!(price && price.price) && !busy;
        get('gpTotal').textContent = price && price.price ? price.price : (waiting ? '\u2026' : '\u2013');
        get('gpOfThat').textContent = (price && price.duties) || '';
        buy.disabled = sample.disabled = !ready;
        form.querySelectorAll('[data-service]').forEach(function (line) {
            var one = prices[line.dataset.service] || {};
            line.classList.toggle('gp-refused', !!one.reason);
            line.querySelector('input').disabled = !!one.reason;
            line.querySelector('strong').textContent = one.price || '';
            line.querySelector('small').textContent = one.reason || one.days || '';
        });
        if (ready && form.dataset.paid === 'plus' && chosen() !== 'plus') complain(texts.dutiesPaid);
        else if (problem.textContent === texts.dutiesPaid) complain('');
    }

    function ask(words) {
        var mine = ++asked;
        clearTimeout(timer);
        waiting = form.dataset.signedIn === '1';
        prices = {};
        paint();
        if (!waiting) return;
        send(form, 'prices').then(function (answer) {
            if (mine !== asked) return;
            waiting = false;
            prices = answer.services || {};
            if (!chosen()) {
                var first = Object.keys(prices).filter(function (service) { return prices[service].price; })[0];
                if (first) form.querySelector('input[name="service"][value="' + first + '"]').checked = true;
            }
            complain(answer.problem || words);
            paint();
        }).catch(function () {
            if (mine !== asked) return;
            waiting = false;
            complain(texts.over);
            paint();
        });
    }

    function later() {
        clearTimeout(timer);
        timer = setTimeout(function () { ask(); }, 700);
        asked++;
        waiting = form.dataset.signedIn === '1';
        prices = {};
        paint();
    }

    function work(button, action) {
        var label = button.querySelector('span') || button, text = label.textContent;
        busy = true;
        complain('');
        var shown = prices[chosen()].cost;
        paint();
        label.textContent = texts.working;
        return send(form, action, {shown: shown}).then(take).then(function (answer) {
            if (answer.reload) return;
            busy = false;
            label.textContent = text;
            if (answer.key) form.elements.key.value = answer.key;
            paint();
            complain(answer.problem);
            if (answer.refresh) ask(answer.problem);
        });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (buy.disabled) return;
        work(buy, 'buy').catch(function () { location.reload(); });
    });
    sample.addEventListener('click', function () {
        work(sample, 'sample').catch(function () { location.reload(); });
    });
    form.addEventListener('input', function (event) {
        if (event.target.name === 'service') paint();
        else if (priced.test(event.target.name)) later();
    });
    form.addEventListener('keydown', function (event) {
        // Enter in a field must not buy a label.
        if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault();
    });

    var goods = get('gpGoods').tBodies[0], lines = goods.rows.length;
    get('gpAddLine').addEventListener('click', function () {
        var line = goods.rows[goods.rows.length - 1].cloneNode(true);
        line.querySelectorAll('input').forEach(function (input) {
            input.name = input.name.replace(/\[\d+\]/, '[' + lines + ']');
            if (!/origin/.test(input.name)) input.value = '';
        });
        lines++;
        goods.appendChild(line);
        line.querySelector('input').focus();
    });
    goods.addEventListener('click', function (event) {
        if (!event.target.closest('.gp-remove')) return;
        var line = event.target.closest('tr');
        if (goods.rows.length > 1) line.remove();
        else line.querySelectorAll('input').forEach(function (input) { input.value = ''; });
        later();
    });

    ask();
    if (form.dataset.signedIn === '1') {
        send(form, 'balance').then(function (answer) { get('gpBalance').textContent = answer.balance || ''; }).catch(function () {});
    }
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
