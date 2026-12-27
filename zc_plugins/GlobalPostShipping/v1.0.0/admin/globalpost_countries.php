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

$gpNewDays = 30;
$gpNames = $gpCountryNames('status != 0');
$gpDomestic = array_flip(GlobalPostRates::DOMESTIC);
$gpIncluded = array_flip(GlobalPostCountries::included($gpCheckout));
$gpJoined = GlobalPostCountries::joined($gpCheckout);
$gpLearned = GlobalPostCountries::learned($gpCheckout);
$gpNew = array_filter($gpJoined, static fn(array $about): bool => strtotime($about['since']) > time() - $gpNewDays * 86400);
$gpDisabled = array_flip(GlobalPostCountries::disabled());

$gpShows = $gpPlus ? ['included' => GLOBALPOST_INCLUDED] : [];
if ($gpPlus && $gpNew !== []) {
    $gpShows['new'] = GLOBALPOST_NEW;
}
$gpShows += ['all' => GLOBALPOST_ALL, 'disabled' => GLOBALPOST_DISABLED];
$gpSearch = $gpTyped('search');
$gpShow = isset($gpShows[$gpTyped('show')]) ? $gpTyped('show') : ($gpPlus && !$gpWithoutDuties ? 'included' : 'all');
$gpRows = array_intersect_key($gpNames, ['included' => $gpIncluded, 'new' => $gpNew, 'all' => $gpNames, 'disabled' => $gpDisabled][$gpShow]);
if ($gpSearch !== '') {
    $gpFound = $gpCountryNames("status != 0 AND (countries_name" . $gpLike($gpSearch) . " OR countries_iso_code_2 = '" . zen_db_input($gpSearch) . "')");
    // Not in the list shown: look in all of them.
    [$gpRows, $gpShow] = array_intersect_key($gpRows, $gpFound) !== [] ? [array_intersect_key($gpRows, $gpFound), $gpShow] : [$gpFound, 'all'];
}
$gpSwitches = array_diff_key($gpRows, $gpDomestic);
$gpList = http_build_query(array_filter(['search' => $gpSearch, 'show' => $gpTyped('show')], 'strlen'), '', '&', PHP_QUERY_RFC3986);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $gpSent('action') === 'switch') {
    $gpCountry = $gpSent('country');
    // Without a script the button does not say which way.
    $gpActive = $gpSent('active') !== '' ? $gpSent('active') === '1' : isset($gpDisabled[$gpCountry]);
    GlobalPostCountries::setActive(array_keys($gpCountry === 'all' ? $gpSwitches : array_intersect_key(array_diff_key($gpNames, $gpDomestic), [$gpCountry => true])), $gpActive);
    if ($gpSent('from') === 'script') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['active' => !in_array($gpCountry, GlobalPostCountries::disabled(), true)]);
        exit;
    }
    $messageStack->add_session(GLOBALPOST_SAVED, 'success');
    zen_redirect(zen_href_link(FILENAME_GLOBALPOST_COUNTRIES, $gpList));
}
GlobalPostCountries::markSeen($gpCheckout);
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
<?php echo $gpStyle; ?>

.gp-countries { max-width: 820px; }
.gp-countries tbody > tr > td { padding: 3px 8px; }
.gp-countries tbody tr:hover { background: #f7f7f7; }
.gp-countries .gp-off td { color: #6b6b6b; }
.gp-never { height: 35px; color: #6b6b6b; }
.gp-switch { display: inline-flex; align-items: center; gap: 7px; min-width: 92px; min-height: 28px; padding: 2px 6px; border: 0; border-radius: 3px; background: none; color: inherit; font-size: 13px; }
.gp-switch:hover { background: #e6e6e6; }
.gp-switch:focus-visible { outline: 2px solid #286090; outline-offset: 1px; }
.gp-switch i { font-size: 17px; }
@media (max-width: 640px) {
    .gp-countries td[data-label]::before { content: attr(data-label) ": "; }
}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid gp">
    <?php echo $gpHeading('countries'); ?>

    <div class="gp-bar">
        <?php echo zen_draw_form('gp_search', FILENAME_GLOBALPOST_COUNTRIES, '', 'get'); ?>
            <input type="search" class="form-control" name="search" maxlength="60" value="<?php echo $gpEsc($gpSearch); ?>" placeholder="<?php echo $gpEsc(GLOBALPOST_SEARCH_FOR); ?>" aria-label="<?php echo $gpEsc(GLOBALPOST_SEARCH_FOR); ?>">
            <select class="form-control" name="show" aria-label="<?php echo $gpEsc(GLOBALPOST_SHOW); ?>" onchange="this.form.submit()"><?php foreach ($gpShows as $show => $name) { ?><option value="<?php echo $show; ?>"<?php echo $show === $gpShow ? ' selected' : ''; ?>><?php echo $gpEsc($name); ?></option><?php } ?></select>
            <button type="submit" class="btn btn-default"><?php echo GLOBALPOST_SEARCH; ?></button>
        <?php echo '</form>'; ?>
        <div>
            <?php foreach ([1 => [GLOBALPOST_ALL_ACTIVE, GLOBALPOST_ALL_ACTIVE_SURE], 0 => [GLOBALPOST_ALL_DISABLED, GLOBALPOST_ALL_DISABLED_SURE]] as $active => [$name, $sure]) { ?>
            <?php echo zen_draw_form('gp_all_' . $active, FILENAME_GLOBALPOST_COUNTRIES, $gpList, 'post', 'data-sure="' . $gpEsc(sprintf($sure, count($gpSwitches))) . '" onsubmit="return confirm(this.dataset.sure)"') . zen_draw_hidden_field('action', 'switch') . zen_draw_hidden_field('country', 'all') . zen_draw_hidden_field('active', (string)$active); ?><button type="submit" class="btn btn-default"<?php echo $gpSwitches === [] ? ' disabled' : ''; ?>><?php echo $name; ?></button><?php echo '</form>'; ?>
            <?php } ?>
            <a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_COUNTRIES); ?>" title="<?php echo $gpEsc(GLOBALPOST_ZEN_CART_ABOUT); ?>"><?php echo GLOBALPOST_ZEN_CART; ?></a>
        </div>
    </div>

    <?php echo zen_draw_form('gp_switch', FILENAME_GLOBALPOST_COUNTRIES, $gpList, 'post', 'data-active="' . $gpEsc(GLOBALPOST_ACTIVE) . '" data-disabled="' . $gpEsc(GLOBALPOST_DISABLED) . '"') . zen_draw_hidden_field('action', 'switch') . zen_draw_hidden_field('active', ''); ?>
    <table class="table gp-list gp-countries">
        <thead><tr><th><?php echo GLOBALPOST_COUNTRY; ?></th><th><?php echo GLOBALPOST_CODE; ?></th><?php if ($gpPlus) { ?><th><?php echo GLOBALPOST_INCLUDED . $gpTip(GLOBALPOST_INCLUDED_ABOUT); ?></th><?php } ?><th><?php echo GLOBALPOST_OFFERED . $gpTip(GLOBALPOST_OFFERED_ABOUT); ?></th></tr></thead>
        <tbody>
        <?php foreach ($gpRows as $code => $name) { $active = !isset($gpDisabled[$code]); ?>
        <tr<?php echo $active ? '' : ' class="gp-off"'; ?>>
            <td><?php echo $gpEsc($name); ?><?php if ($gpPlus && isset($gpNew[$code])) { ?> <span class="label label-danger"><?php echo GLOBALPOST_NEW; ?></span><?php } ?></td>
            <td><?php echo $gpEsc($code); ?></td>
            <?php if (isset($gpDomestic[$code])) { ?>
            <?php if ($gpPlus) { ?><td></td><?php } ?>
            <td class="gp-never"><?php echo GLOBALPOST_NEVER; ?></td>
            <?php } else { ?>
            <?php if ($gpPlus) { ?>
            <td data-label="<?php echo $gpEsc(GLOBALPOST_INCLUDED); ?>"><?php echo isset($gpIncluded[$code]) ? GLOBALPOST_YES : GLOBALPOST_NO; ?><?php if (isset($gpJoined[$code])) { ?> <small><?php echo sprintf(GLOBALPOST_SINCE, zen_date_short($gpJoined[$code]['since'])); ?></small><?php } elseif (!isset($gpIncluded[$code]) && isset($gpLearned[$code])) { ?> <small><?php echo sprintf(GLOBALPOST_ASKED, zen_date_short($gpLearned[$code]['asked'])); ?></small><?php } ?></td>
            <?php } ?>
            <td><button type="submit" class="gp-switch" name="country" value="<?php echo $gpEsc($code); ?>" role="switch" aria-checked="<?php echo $active ? 'true' : 'false'; ?>" aria-label="<?php echo $gpEsc($name); ?>"><i class="fa-solid fa-square txt-status-<?php echo $active ? 'on' : 'off'; ?>" aria-hidden="true"></i><span><?php echo $active ? GLOBALPOST_ACTIVE : GLOBALPOST_DISABLED; ?></span></button></td>
            <?php } ?>
        </tr>
        <?php } ?>
        <?php if ($gpRows === []) { ?><tr><td colspan="4" class="text-muted"><?php echo $gpSearch === '' ? GLOBALPOST_NONE : GLOBALPOST_NOTHING_FOUND; ?></td></tr><?php } ?>
        </tbody>
    </table>
    <?php echo '</form>'; ?>
</div>
<script>
(function () {
    var form = document.forms.gp_switch;
    form.addEventListener('click', function (event) {
        var button = event.target.closest('.gp-switch');
        if (!button) return;
        event.preventDefault();
        var data = new FormData(form);
        data.set('active', button.getAttribute('aria-checked') === 'true' ? '0' : '1');
        data.set('country', button.value);
        data.set('from', 'script');
        button.disabled = true;
        fetch(form.getAttribute('action'), {method: 'POST', body: data, credentials: 'same-origin'}).then(function (answer) { return answer.json(); }).then(function (country) {
            button.setAttribute('aria-checked', country.active ? 'true' : 'false');
            button.querySelector('i').className = 'fa-solid fa-square txt-status-' + (country.active ? 'on' : 'off');
            button.querySelector('span').textContent = country.active ? form.dataset.active : form.dataset.disabled;
            button.closest('tr').classList.toggle('gp-off', !country.active);
            button.disabled = false;
            button.focus();
        }).catch(function () { location.reload(); });
    });
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
