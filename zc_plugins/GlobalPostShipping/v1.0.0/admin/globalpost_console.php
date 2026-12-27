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

require 'includes/application_top.php';
require_once dirname(__DIR__) . '/catalog/includes/classes/GlobalPostRates.php';
require __DIR__ . '/includes/globalpost_shared.php';

$gpMoney = static fn($amount): string => '$' . number_format((float)$amount, 2);
$gpAccount = in_array($_GET['account'] ?? '', [GlobalPostConnection::LIVE, GlobalPostConnection::TEST], true) ? $_GET['account'] : $gpCheckout;
$gpConnection = new GlobalPostConnection($gpAccount);
$gpUrl = static fn(string $account): string => zen_href_link(FILENAME_GLOBALPOST_CONSOLE, 'account=' . $account, 'SSL');
$gpGoods = GlobalPostCodes::general();

$gpAnswer = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($gpSent('action')) {
        case 'save_keys':
            // The field is named password so that every Zen Cart version keeps it out of the admin activity log.
            $id = $gpSent('client_id');
            $secret = $gpSent('password');
            $address = $gpSent('return_address', $gpConnection->returnAddress());
            if ($id === '' || mb_strlen($id) > 190 || strlen($secret) > 1000 || ($secret === '' && $gpConnection->secretState() !== 'saved')) {
                $messageStack->add_session(GLOBALPOST_NO_KEYS, 'error');
            } elseif (filter_var($address, FILTER_VALIDATE_URL) === false || strlen($address) > 250 || (strpos($address, 'https://') !== 0 && $address !== GlobalPostConnection::defaultReturnAddress())) {
                $messageStack->add_session(GLOBALPOST_BAD_RETURN, 'error');
            } else {
                $gpConnection->saveKeys($id, $secret);
                $gpConnection->saveReturnAddress($address);
                zen_record_admin_activity('GlobalPost Shipping: keys of the ' . $gpAccount . ' account saved.', 'warning');
                $messageStack->add_session(GLOBALPOST_SAVED, 'success');
            }
            zen_redirect($gpUrl($gpAccount));
            break;
        case 'remove_keys':
            $gpConnection->removeKeys();
            zen_record_admin_activity('GlobalPost Shipping: keys of the ' . $gpAccount . ' account removed.', 'warning');
            $messageStack->add_session(GLOBALPOST_REMOVED, 'success');
            zen_redirect($gpUrl($gpAccount));
            break;
        case 'sign_in':
            try {
                $address = $gpConnection->beginSignIn(html_entity_decode($gpUrl($gpAccount)), zen_get_admin_name());
                zen_record_admin_activity('GlobalPost Shipping: sign-in to the ' . $gpAccount . ' account started.', 'info');
                zen_redirect($address);
            } catch (GlobalPostException $e) {
                $messageStack->add_session($gpEsc($e->getMessage()), 'error');
                zen_redirect($gpUrl($gpAccount));
            }
            break;
        case 'sign_out':
            $gpConnection->disconnect();
            zen_record_admin_activity('GlobalPost Shipping: signed out of the ' . $gpAccount . ' account.', 'warning');
            $messageStack->add_session(GLOBALPOST_SIGNED_OUT, 'success');
            zen_redirect($gpUrl($gpAccount));
            break;
        case 'try_price':
            $gpWeight = (float)$gpSent('weight');
            $gpSides = array_map(static fn(string $side): float => (float)$gpSent($side), ['length', 'width', 'height']);
            $gpValue = (float)$gpSent('value');
            if (!preg_match('/^[A-Z]{2}$/', $gpSent('country')) || $gpWeight <= 0 || min($gpSides) <= 0 || $gpValue <= 0) {
                $messageStack->add(GLOBALPOST_TRY_MISSING, 'error');
                break;
            }
            $gpAnswer = GlobalPostRates::ask($gpConnection, [
                'to' => array_filter(['country_code' => $gpSent('country'), 'postal_code' => $gpSent('postcode'), 'city' => $gpSent('city'), 'state_province' => $gpSent('state')]),
                'boxes' => [['weight' => $gpWeight, 'length' => $gpSides[0], 'width' => $gpSides[1], 'height' => $gpSides[2]]],
                'goods' => [['hs_code' => GlobalPostCodes::tidy($gpSent('hs_code')) ?: $gpSent('hs_code'), 'value' => $gpValue, 'weight' => $gpWeight] + $gpGoods],
                'services' => array_keys(GlobalPostRates::SERVICES),
            ]);
            break;
    }
}

$gpState = $gpConnection->state();
$gpInfo = $gpConnection->info();
$gpSecret = $gpConnection->secretState();
$gpHasKeys = $gpSecret === 'saved' && $gpConnection->clientId() !== '';
$gpDollar = DEFAULT_CURRENCY === 'USD' || zen_currency_exists('USD') === 'USD';

[$gpLight, $gpStatus] = (static function () use ($gpConnection, $gpSecret, $gpState, $gpInstalled, $gpSetting, $gpDollar, $gpAccount, $gpCheckout): array {
    if ($gpSecret === 'unreadable') {
        return ['danger', GLOBALPOST_STATUS_UNREADABLE];
    }
    if ($gpConnection->clientId() === '' || $gpSecret === '') {
        return ['warning', GLOBALPOST_STATUS_KEYS];
    }
    if ($gpState === 'copy') {
        return ['danger', GLOBALPOST_STATUS_COPY];
    }
    if ($gpState === 'none') {
        return ['warning', GLOBALPOST_STATUS_SIGN_IN];
    }
    if (!$gpInstalled) {
        return ['warning', GLOBALPOST_STATUS_MODULE];
    }
    if (!$gpDollar) {
        return ['danger', GLOBALPOST_STATUS_NO_DOLLAR];
    }
    if ($gpSetting('STATUS') !== 'True') {
        return ['warning', GLOBALPOST_STATUS_OFF];
    }
    if ($gpAccount !== $gpCheckout) {
        return ['', ''];
    }
    if ($gpConnection->isPaused()) {
        return ['warning', GLOBALPOST_STATUS_PAUSED];
    }
    return $gpAccount === GlobalPostConnection::TEST ? ['warning', GLOBALPOST_STATUS_ON_TEST] : ['success', GLOBALPOST_STATUS_ON];
})();

$gpForm = static fn(string $action, string $extra = ''): string => zen_draw_form('gp_' . $action, FILENAME_GLOBALPOST_CONSOLE, 'account=' . $gpAccount, 'post', $extra, true) . zen_draw_hidden_field('action', $action);
$gpPlusListed = $gpInfo['details']['capabilities'] ?? [];
$gpBox = GlobalPostRates::boxSize();
$gpDisabled = count(GlobalPostCountries::disabled());
$gpLog = $db->Execute("SELECT * FROM " . TABLE_GLOBALPOST_LOG . " WHERE account = '" . $gpAccount . "' ORDER BY log_id DESC LIMIT 25");
$gpReplaced = [];
foreach (array_intersect(globalpost_other_modules(), array_map('trim', explode(',', $gpSetting('REPLACES')))) as $code) {
    $gpReplaced[] = $gpEsc(globalpost_module_name($code)) . ' <small class="text-muted">' . $code . '</small>';
}
$gpCount = static fn(int $countries): string => $countries === 1 ? GLOBALPOST_COUNTRIES_ONE : sprintf(GLOBALPOST_COUNTRIES_COUNT, $countries);
$gpServiceName = static fn(string $service): string => constant('GLOBALPOST_SERVICE_' . strtoupper($service));
$gpServices = array_filter(array_keys(GlobalPostRates::SERVICES), [GlobalPostRates::class, 'isTicked']);
$gpCodes = (int)$db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_GLOBALPOST_CODES)->fields['total'];
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
<?php echo $gpStyle; ?>

.gp-columns { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 0 20px; }
.gp dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 16px; margin: 0; }
.gp dt { font-weight: 400; color: #555; }
.gp dd { overflow-wrap: anywhere; }
.gp details > summary { display: list-item; list-style-position: inside; cursor: pointer; }
.gp-address { font-family: Menlo, Consolas, monospace; font-size: 13px; }
.gp-try { display: flex; flex-wrap: wrap; gap: 10px 14px; align-items: end; }
.gp-try label { display: block; font-weight: 400; color: #555; margin: 0; }
.gp-try input, .gp-try select { height: 32px; padding: 3px 7px; border: 1px solid #aaa; border-radius: 3px; background: #fff; color: #222; font-size: 14px; }
.gp-try .gp-medium { width: 106px; }
.gp-try .gp-short { width: 74px; }
.gp-try .gp-side { width: 54px; }
.gp-try select { max-width: 170px; }
.gp-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
.gp-actions form { margin: 0; }
.gp pre { max-height: 340px; font-size: 12px; }
@media (max-width: 640px) {
    .gp dl { grid-template-columns: minmax(0, 9fr) minmax(0, 11fr); }
}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid gp">
    <?php echo $gpHeading($gpAccount); ?>
    <?php if ($gpStatus !== '') { ?><div class="alert alert-<?php echo $gpLight; ?>" role="status"><?php echo $gpStatus; ?></div><?php } ?>

    <div class="gp-columns">
        <div>
            <div class="panel panel-default">
                <div class="panel-heading"><h2>1. <?php echo GLOBALPOST_KEYS . $gpTip(GLOBALPOST_KEYS_ABOUT); ?></h2></div>
                <div class="panel-body">
                    <dl>
                        <?php if ($gpConnection->clientId() !== '') { ?>
                        <dt><?php echo GLOBALPOST_CLIENT_ID; ?></dt><dd>&hellip;<?php echo $gpEsc(substr($gpConnection->clientId(), -4)); ?></dd>
                        <?php } ?>
                        <?php if ($gpSecret === 'saved') { ?>
                        <dt><?php echo GLOBALPOST_CLIENT_SECRET; ?></dt><dd><?php echo GLOBALPOST_SECRET_SAVED; ?></dd>
                        <?php } ?>
                        <dt><?php echo GLOBALPOST_RETURN . $gpTip(GLOBALPOST_RETURN_ABOUT); ?></dt>
                        <dd><span class="gp-address" id="gpAddress"><?php echo $gpEsc($gpConnection->returnAddress()); ?></span> <button type="button" class="btn btn-default btn-xs" id="gpCopy" data-done="<?php echo $gpEsc(GLOBALPOST_COPIED); ?>"><?php echo GLOBALPOST_COPY; ?></button></dd>
                    </dl>
                    <?php if ($gpHasKeys) { ?>
                    <details style="margin-top:12px">
                        <summary><?php echo GLOBALPOST_CHANGE; ?></summary>
                    <?php } ?>
                        <?php echo $gpForm('save_keys', 'autocomplete="off" style="margin-top:16px"'); ?>
                            <div class="form-group"><label for="gpClientId"><?php echo GLOBALPOST_CLIENT_ID; ?></label><input class="form-control" id="gpClientId" name="client_id" maxlength="190" required value="<?php echo $gpEsc($gpConnection->clientId()); ?>"></div>
                            <div class="form-group"><label for="gpClientSecret"><?php echo GLOBALPOST_CLIENT_SECRET; ?></label><input class="form-control" id="gpClientSecret" name="password" type="password" maxlength="1000" autocomplete="new-password"<?php echo $gpHasKeys ? ' placeholder="' . $gpEsc(GLOBALPOST_SECRET_KEEP) . '"' : ' required'; ?>></div>
                            <?php if ($gpHasKeys) { ?>
                            <div class="form-group"><label for="gpReturn"><?php echo GLOBALPOST_RETURN; ?></label><input class="form-control gp-address" id="gpReturn" name="return_address" maxlength="250" value="<?php echo $gpEsc($gpConnection->returnAddress()); ?>"></div>
                            <?php } ?>
                            <button type="submit" class="btn btn-primary"><?php echo GLOBALPOST_SAVE; ?></button>
                        <?php echo '</form>'; ?>
                    <?php if ($gpHasKeys) { ?>
                        <?php echo $gpForm('remove_keys', 'style="margin-top:10px" onsubmit="return confirm(this.dataset.sure)" data-sure="' . $gpEsc(GLOBALPOST_REMOVE_SURE) . '"'); ?><button type="submit" class="btn btn-link btn-sm" style="padding-left:0"><?php echo GLOBALPOST_REMOVE; ?></button><?php echo '</form>'; ?>
                    </details>
                    <?php } ?>
                </div>
            </div>
        </div>
        <div>
            <div class="panel panel-default">
                <div class="panel-heading"><h2>2. <?php echo GLOBALPOST_SIGN_IN . $gpTip(GLOBALPOST_SIGN_IN_ABOUT); ?></h2></div>
                <div class="panel-body">
                    <?php if ($gpState === 'connected') { ?>
                    <strong><?php echo $gpInfo['name'] !== '' ? sprintf(GLOBALPOST_SIGNED_IN_AS, $gpEsc($gpInfo['name'])) : GLOBALPOST_SIGNED_IN; ?></strong>
                    <div class="text-muted"><?php echo sprintf(GLOBALPOST_SINCE, $gpEsc(zen_datetime_short($gpInfo['since'])), $gpEsc($gpInfo['by'])); ?></div>
                    <?php if ($gpPlusListed !== [] && !in_array('globalpost_plus', $gpPlusListed, true)) { ?><div class="text-danger" style="margin-top:8px"><?php echo GLOBALPOST_NO_PLUS; ?></div><?php } ?>
                    <?php } else { ?>
                    <?php echo GLOBALPOST_NOT_SIGNED_IN; ?>
                    <?php if ($gpConnection->endedReason() !== '') { ?><div class="text-danger" style="margin-top:8px"><?php echo sprintf(GLOBALPOST_LAST_REASON, $gpEsc($gpConnection->endedReason())); ?></div><?php } ?>
                    <?php } ?>
                    <?php if ($gpHasKeys) { ?>
                    <div class="gp-actions">
                        <?php echo $gpForm('sign_in'); ?><button type="submit" class="btn <?php echo $gpState === 'connected' ? 'btn-default' : 'btn-primary'; ?>"><?php echo $gpState === 'connected' ? GLOBALPOST_SIGN_IN_AGAIN : GLOBALPOST_SIGN_IN_BUTTON; ?></button><?php echo '</form>'; ?>
                        <?php if ($gpState !== 'none') { ?><?php echo $gpForm('sign_out'); ?><button type="submit" class="btn btn-default"><?php echo GLOBALPOST_SIGN_OUT; ?></button><?php echo '</form>'; ?><?php } ?>
                    </div>
                    <?php } ?>
                </div>
            </div>
            <div class="panel panel-default">
                <div class="panel-heading"><h2>3. <?php echo GLOBALPOST_CHECKOUT; ?></h2></div>
                <div class="panel-body">
                    <?php if ($gpInstalled) { ?>
                    <dl>
                        <?php if ($gpServices === []) { ?>
                        <dt><?php echo GLOBALPOST_SERVICES; ?></dt><dd><?php echo GLOBALPOST_NOTHING; ?></dd>
                        <?php } ?>
                        <?php foreach ($gpServices as $service) { ?>
                        <?php if (GlobalPostRates::SERVICES[$service]['duties']) { ?>
                        <dt><?php echo $gpServiceName($service) . $gpTip(GLOBALPOST_INCLUDED_ABOUT); ?></dt>
                        <dd><a href="<?php echo zen_href_link(FILENAME_GLOBALPOST_COUNTRIES, 'show=included'); ?>"><?php echo $gpCount(count(GlobalPostCountries::offered($gpCheckout))); ?></a><?php echo $gpBadge(); ?></dd>
                        <?php } else { ?>
                        <dt><?php echo $gpServiceName($service); ?></dt>
                        <dd><a href="<?php echo zen_href_link(FILENAME_GLOBALPOST_COUNTRIES, 'show=all'); ?>"><?php echo $gpPlus && !GlobalPostRates::isEverywhere() ? GLOBALPOST_COUNTRIES_OTHER : GLOBALPOST_COUNTRIES_EVERY; ?></a></dd>
                        <?php } ?>
                        <?php } ?>
                        <?php if ($gpDisabled > 0) { ?>
                        <dt><?php echo GLOBALPOST_COUNTRIES_OFF; ?></dt><dd><a href="<?php echo zen_href_link(FILENAME_GLOBALPOST_COUNTRIES, 'show=disabled'); ?>"><?php echo $gpCount($gpDisabled); ?></a></dd>
                        <?php } ?>
                        <dt><?php echo GLOBALPOST_INSTEAD_OF; ?></dt><dd><?php echo implode('<br>', $gpReplaced) ?: GLOBALPOST_NOTHING; ?></dd>
                        <dt><?php echo GLOBALPOST_HS_CODE; ?></dt>
                        <dd>
                            <?php echo $gpGoods['hs_code'] !== '' ? $gpEsc($gpGoods['hs_code']) : '<span class="text-danger">' . GLOBALPOST_HS_MISSING . '</span>'; ?>
                            <?php if ($gpCodes > 0) { ?><a href="<?php echo zen_href_link(FILENAME_GLOBALPOST_CODES); ?>"><?php echo sprintf(GLOBALPOST_HS_OTHERS, number_format($gpCodes)); ?></a><?php } ?>
                        </dd>
                    </dl>
                    <?php } ?>
                    <div class="gp-actions"<?php echo $gpInstalled ? '' : ' style="margin-top:0"'; ?>><a class="btn btn-<?php echo $gpInstalled ? 'default' : 'primary'; ?>" href="<?php echo $gpModulePage; ?>"><?php echo $gpInstalled ? GLOBALPOST_SETTINGS : GLOBALPOST_INSTALL; ?></a></div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($gpState === 'connected') { ?>
    <div class="panel panel-default" id="gpTry">
        <div class="panel-heading"><h2><?php echo GLOBALPOST_TRY . $gpTip(GLOBALPOST_TRY_ABOUT); ?></h2></div>
        <div class="panel-body">
            <?php echo $gpForm('try_price', 'class="gp-try"'); ?>
                <div><label for="gpCountry"><?php echo GLOBALPOST_COUNTRY; ?></label><select id="gpCountry" name="country"><?php foreach (array_diff_key($gpCountryNames(), array_flip(GlobalPostRates::DOMESTIC)) as $code => $name) { ?><option value="<?php echo $gpEsc($code); ?>"<?php echo $code === $gpSent('country', 'DE') ? ' selected' : ''; ?>><?php echo $gpEsc($name); ?></option><?php } ?></select></div>
                <div><label for="gpPostcode"><?php echo GLOBALPOST_POSTCODE; ?></label><input id="gpPostcode" name="postcode" class="gp-medium" maxlength="12" value="<?php echo $gpEsc($gpSent('postcode', '10115')); ?>"></div>
                <div><label for="gpCity"><?php echo GLOBALPOST_CITY; ?></label><input id="gpCity" name="city" class="gp-medium" maxlength="40" value="<?php echo $gpEsc($gpSent('city', 'Berlin')); ?>"></div>
                <div><label for="gpState"><?php echo GLOBALPOST_STATE; ?></label><input id="gpState" name="state" class="gp-side" maxlength="20" value="<?php echo $gpEsc($gpSent('state')); ?>"></div>
                <div><label for="gpWeight"><?php echo GLOBALPOST_WEIGHT; ?></label><input id="gpWeight" name="weight" class="gp-short" inputmode="decimal" value="<?php echo $gpEsc($gpSent('weight', '5')); ?>"></div>
                <div><label for="gpLength"><?php echo GLOBALPOST_BOX; ?></label><?php foreach (['length', 'width', 'height'] as $i => $side) { ?><input<?php echo $i === 0 ? ' id="gpLength"' : ' aria-label="' . $gpEsc($i === 1 ? GLOBALPOST_WIDTH : GLOBALPOST_HEIGHT) . '"'; ?> name="<?php echo $side; ?>" class="gp-side" inputmode="decimal" value="<?php echo $gpEsc($gpSent($side, (string)$gpBox[$i])); ?>"><?php echo $i < 2 ? ' &times; ' : ''; ?><?php } ?></div>
                <div><label for="gpValue"><?php echo GLOBALPOST_VALUE; ?></label><input id="gpValue" name="value" class="gp-short" inputmode="decimal" value="<?php echo $gpEsc($gpSent('value', '75')); ?>"></div>
                <div><label for="gpHsCode"><?php echo GLOBALPOST_HS_CODE; ?></label><input id="gpHsCode" name="hs_code" class="gp-medium" maxlength="20" value="<?php echo $gpEsc($gpSent('hs_code', $gpGoods['hs_code'])); ?>"></div>
                <button type="submit" class="btn btn-primary"><?php echo GLOBALPOST_GET_PRICE; ?></button>
            <?php echo '</form>'; ?>
            <?php if ($gpAnswer !== null) { ?>
            <div class="table-responsive" style="margin-top:16px">
            <table class="table" id="gpAnswer">
                <thead><tr><th><?php echo GLOBALPOST_SERVICE; ?></th><th class="gp-number"><?php echo GLOBALPOST_PRICE; ?></th><th class="gp-number"><?php echo GLOBALPOST_DUTIES; ?></th><th><?php echo GLOBALPOST_FEES; ?></th></tr></thead>
                <tbody>
                <?php foreach (array_keys(GlobalPostRates::SERVICES) as $service) { ?>
                <tr>
                    <td><?php echo $gpEsc($gpServiceName($service)); ?></td>
                    <?php if (isset($gpAnswer['offered'][$service])) { $price = $gpAnswer['offered'][$service]; ?>
                    <td class="gp-number"><strong><?php echo $gpMoney($price['cost']); ?></strong></td>
                    <td class="gp-number"><?php echo $price['duties'] === null ? '' : $gpMoney($price['duties']); ?></td>
                    <td><?php $fees = []; foreach ($gpAnswer['fees'][$service] ?? [] as $name => $amount) { $fees[] = $gpEsc($name) . ' ' . $gpMoney($amount); } echo implode(', ', $fees); ?></td>
                    <?php } else { ?>
                    <td colspan="3" class="text-muted"><?php echo sprintf(GLOBALPOST_NO_PRICE, $gpEsc($gpAnswer['refused'][$service] ?? '')); ?></td>
                    <?php } ?>
                </tr>
                <?php } ?>
                </tbody>
            </table>
            </div>
            <details><summary><?php echo GLOBALPOST_ANSWER; ?> (<?php echo number_format($gpAnswer['ms'] / 1000, 1); ?> s)</summary><pre><?php echo $gpEsc(mb_substr((string)json_encode($gpAnswer['raw'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 20000)); ?></pre></details>
            <?php } ?>
        </div>
    </div>
    <?php } ?>

    <details class="panel panel-default" id="gpLog">
        <summary class="panel-heading"><?php echo GLOBALPOST_LOG; ?></summary>
        <?php if ($gpLog->EOF) { ?>
        <div class="panel-body"><?php echo GLOBALPOST_LOG_NONE; ?></div>
        <?php } else { ?>
        <div class="table-responsive">
        <table class="table table-condensed">
            <thead><tr><th><?php echo GLOBALPOST_WHEN; ?></th><th><?php echo GLOBALPOST_COUNTRY; ?></th><th class="gp-number"><?php echo GLOBALPOST_BOXES; ?></th><th class="gp-number"><?php echo GLOBALPOST_WEIGHT; ?></th><th class="gp-number"><?php echo GLOBALPOST_VALUE; ?></th><th class="gp-number"><?php echo GLOBALPOST_PRICE; ?></th><th class="gp-number"><?php echo GLOBALPOST_DUTIES; ?></th><th><?php echo GLOBALPOST_RESULT; ?></th><th class="gp-number"><?php echo GLOBALPOST_TIME; ?></th></tr></thead>
            <tbody>
            <?php foreach ($gpLog as $line) { ?>
            <tr>
                <td style="white-space:nowrap"><?php echo $gpEsc(zen_datetime_short($line['date_added'])); ?></td>
                <td><?php echo $gpEsc($line['country']); ?></td>
                <td class="gp-number"><?php echo (int)$line['boxes']; ?></td>
                <td class="gp-number"><?php echo $gpEsc(round((float)$line['weight'], 2)); ?></td>
                <td class="gp-number"><?php echo $gpMoney($line['goods_value']); ?></td>
                <td class="gp-number"><?php echo $line['service'] !== '' ? $gpMoney($line['cost']) : ''; ?></td>
                <td class="gp-number"><?php echo (float)$line['duties'] > 0 ? $gpMoney($line['duties']) : ''; ?></td>
                <td><?php echo $gpEsc(implode(', ', array_filter([$line['service'] !== '' ? $gpServiceName($line['service']) : '', $line['message']]))); ?></td>
                <td class="gp-number"><?php echo number_format($line['ms'] / 1000, 1); ?> s</td>
            </tr>
            <?php } ?>
            </tbody>
        </table>
        </div>
        <?php } ?>
    </details>
</div>
<script>
document.getElementById('gpCopy').addEventListener('click', function () {
    var button = this, address = document.getElementById('gpAddress'), label = button.textContent;
    var done = function () { button.textContent = button.dataset.done; setTimeout(function () { button.textContent = label; }, 1500); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(address.textContent).then(done);
        return;
    }
    var range = document.createRange();
    range.selectNodeContents(address);
    getSelection().removeAllRanges();
    getSelection().addRange(range);
    if (document.execCommand('copy')) done();
});
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
