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
require_once dirname(__DIR__) . '/catalog/includes/classes/GlobalPostForms.php';
require __DIR__ . '/includes/globalpost_shared.php';

$gpHere = FILENAME_GLOBALPOST_FORMS;
$gpConnection = new GlobalPostConnection($gpCheckout);
$gpPrinted = static fn(array $form): string => sprintf(GLOBALPOST_PRINTED, number_format((float)$form['packages']));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $gpAnswer = [];
    $gpForm = GlobalPostForms::find('form_id = ' . (int)$gpSent('id'));
    try {
        switch ($gpSent('action')) {
            case 'make':
                $made = GlobalPostForms::make($gpConnection, $gpSent('ship_date'), [
                    'name' => $gpSent('from_name'),
                    'company_name' => $gpSent('from_company'),
                    'address_line1' => $gpSent('from_street'),
                    'address_line2' => $gpSent('from_street2'),
                    'city' => $gpSent('from_city'),
                    'state_province' => $gpSent('from_state'),
                    'postal_code' => $gpSent('from_postcode'),
                ], $gpSent('key'), (string)zen_get_admin_name());
                zen_record_admin_activity('GlobalPost Shipping: SCAN form for ' . $made['form']['ship_date'] . ', packages: ' . (int)$made['form']['packages'] . '.', 'info');
                $messageStack->add_session($gpPrinted($made['form']), 'success');
                $gpAnswer = ['documents' => $made['documents'], 'reload' => true];
                break;
            case 'ask_again':
                $gpAnswer = ['reload' => true];
                $made = GlobalPostForms::askAgain(new GlobalPostConnection($gpForm['account'] ?? $gpCheckout), (int)$gpSent('id'));
                $messageStack->add_session($gpPrinted($made['form']), 'success');
                $gpAnswer = ['documents' => $made['documents'], 'reload' => true];
                break;
            case 'print_again':
                $gpCopy = $gpForm === null ? [] : GlobalPostForms::copyOf($gpForm);
                $gpAnswer = $gpCopy === [] ? ['problem' => GLOBALPOST_NO_COPY] : ['documents' => $gpCopy];
                break;
            case 'forget':
                if ($gpForm !== null && !GlobalPostForms::canAskAgain($gpForm)) {
                    GlobalPostForms::forget($gpForm);
                    $messageStack->add_session(GLOBALPOST_FORGOTTEN, 'success');
                }
                $gpAnswer = ['reload' => true];
                break;
        }
    } catch (GlobalPostUnanswered $e) {
        $messageStack->add_session(sprintf(GLOBALPOST_UNANSWERED, $gpEsc($e->getMessage())), 'warning');
        $gpAnswer = ['reload' => true];
    } catch (GlobalPostException $e) {
        if (!empty($gpAnswer['reload'])) {
            $messageStack->add_session($gpEsc($e->getMessage()), 'error');
        } else {
            // Stamps.com repeats a refusal too, so the next try gets a key of its own.
            $gpAnswer = ['problem' => $e->getMessage(), 'key' => GlobalPostConnection::uuid()];
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($gpAnswer, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$gpForms = GlobalPostForms::recent();
$gpFrom = GlobalPostForms::from($gpConnection);
$gpSignedIn = $gpConnection->state() === 'connected';
$gpOpen = array_filter($gpForms, static fn(array $form): bool => $form['account'] === $gpCheckout && GlobalPostForms::canAskAgain($form)) !== [];

/** What there is for each ship date: the packages, and on how many forms. */
$gpDays = [];
foreach (array_reverse($gpForms) as $form) {
    if ($form['state'] === GlobalPostForms::MADE && $form['account'] === $gpCheckout) {
        $before = $gpDays[$form['ship_date']] ?? ['forms' => 0, 'packages' => 0];
        $gpDays[$form['ship_date']] = ['forms' => $before['forms'] + 1, 'packages' => $before['packages'] + (int)$form['packages'], 'last' => zen_datetime_short($form['date_added'])];
    }
}
$gpDays = array_map(static fn(array $day): array => [
    'packages' => sprintf(GLOBALPOST_DAY_PACKAGES, number_format($day['packages'])),
    'about' => $day['forms'] === 1 ? sprintf(GLOBALPOST_DAY_ONE, $day['last']) : sprintf(GLOBALPOST_DAY_MORE, $day['forms'], $day['last']),
], $gpDays);
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
<?php echo $gpStyle; ?>

.gp-end { max-width: 820px; }
.gp-end .gp-card { margin-bottom: 0; }
.gp-end .gp-card p { margin: 0 0 14px; }
.gp-end .gp-bottom { position: static; margin: 10px 0 28px; }
.gp-end h3 { font-size: 15px; font-weight: 600; }
@media (max-width: 640px) {
    .gp-end td[data-label]:not(:empty)::before { content: attr(data-label) ": "; }
}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid gp">
    <?php echo $gpHeading('forms'); ?>

    <?php if (!$gpSignedIn) { ?><div class="alert alert-warning" role="status"><?php echo GLOBALPOST_NO_SIGN_IN; ?> <a href="<?php echo zen_href_link(FILENAME_GLOBALPOST_CONSOLE, 'account=' . $gpCheckout); ?>"><?php echo $gpCheckout === GlobalPostConnection::TEST ? GLOBALPOST_TEST : GLOBALPOST_LIVE; ?></a></div><?php } elseif ($gpCheckout === GlobalPostConnection::TEST) { ?><div class="alert alert-warning" role="status"><?php echo GLOBALPOST_TEST_FORMS; ?></div><?php } ?>

    <div class="gp-end">
        <?php echo zen_draw_form('gp_form', $gpHere, '', 'post', 'id="gpForm" autocomplete="off"') . zen_draw_hidden_field('key', GlobalPostConnection::uuid()); ?>
        <div class="gp-card">
            <h3><?php echo GLOBALPOST_FORM . $gpTip(GLOBALPOST_FORM_ABOUT); ?></h3>
            <p><?php echo GLOBALPOST_FORM_FOR; ?></p>
            <div class="gp-fields">
                <?php echo $gpField('ship_date', GLOBALPOST_SHIP_DATE, date('Y-m-d'), 'gp-day', 'type="date" min="' . date('Y-m-d') . '"'); ?>
            </div>
            <details<?php echo ($gpFrom['address_line1'] ?? '') === '' ? ' open' : ''; ?>>
                <summary><strong><?php echo GLOBALPOST_FROM; ?></strong> <?php echo $gpEsc($gpAddressLine($gpFrom)) . $gpTip(GLOBALPOST_FROM_ABOUT); ?></summary>
                <div class="gp-fields"><?php echo $gpAddress('from', $gpFrom); ?></div>
            </details>
        </div>
        <div class="gp-bottom">
            <div class="gp-problem" id="gpProblem" role="alert" hidden></div>
            <div class="gp-total">
                <div aria-live="polite"><strong id="gpDay"></strong><small id="gpDayAbout"></small></div>
                <button type="submit" class="btn gp-main" id="gpMake"<?php echo $gpSignedIn ? '' : ' disabled'; ?>><i class="fa-solid fa-print" aria-hidden="true"></i> <span><?php echo GLOBALPOST_PRINT; ?></span></button>
            </div>
        </div>
        <?php echo '</form>'; ?>

        <h3><?php echo GLOBALPOST_RECENT; ?></h3>
        <?php if ($gpForms === []) { ?>
        <p class="text-muted"><?php echo GLOBALPOST_NONE; ?></p>
        <?php } else { ?>
        <table class="table gp-list">
            <thead><tr><th><?php echo GLOBALPOST_WHEN; ?></th><th><?php echo GLOBALPOST_SHIP_DATE; ?></th><th class="gp-number"><?php echo GLOBALPOST_PACKAGES; ?></th><th><?php echo GLOBALPOST_MADE_BY; ?></th><th><?php echo GLOBALPOST_STATE_OF; ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($gpForms as $form) { $made = $form['state'] === GlobalPostForms::MADE; $again = !$made && GlobalPostForms::canAskAgain($form); ?>
            <tr>
                <td><?php echo $gpEsc(zen_datetime_short($form['date_added'])); ?></td>
                <td data-label="<?php echo $gpEsc(GLOBALPOST_SHIP_DATE); ?>"><?php echo $gpEsc(zen_date_short($form['ship_date'])); ?></td>
                <td class="gp-number" data-label="<?php echo $gpEsc(GLOBALPOST_PACKAGES); ?>"><?php echo $made ? number_format((float)$form['packages']) : ''; ?></td>
                <td><?php echo $gpEsc($form['made_by']); ?></td>
                <td><span class="label <?php echo $made ? 'label-success' : 'label-danger'; ?>"><?php echo $made ? GLOBALPOST_LABEL_MADE : GLOBALPOST_LABEL_ASKED; ?></span><?php if ($form['account'] === GlobalPostConnection::TEST) { ?> <span class="label label-default"><?php echo GLOBALPOST_TEST_ONE; ?></span><?php } ?></td>
                <td class="gp-buttons"><button type="button" class="btn btn-default btn-sm" data-do="<?php echo $made ? 'print_again' : ($again ? 'ask_again' : 'forget'); ?>" data-id="<?php echo (int)$form['form_id']; ?>"<?php echo $made || $again ? '' : ' data-sure="' . $gpEsc(GLOBALPOST_FORGET_SURE) . '"'; ?>><?php echo $made ? GLOBALPOST_PRINT_AGAIN : ($again ? GLOBALPOST_ASK_AGAIN : GLOBALPOST_FORGET); ?></button></td>
            </tr>
            <?php } ?>
            </tbody>
        </table>
        <?php } ?>
    </div>

    <?php require __DIR__ . '/includes/globalpost_papers.php'; ?>
</div>
<script>
(function () {
    var texts = <?php echo json_encode(['none' => GLOBALPOST_DAY_NONE, 'hint' => GLOBALPOST_DAY_HINT, 'print' => GLOBALPOST_PRINT, 'another' => GLOBALPOST_ANOTHER, 'sure' => GLOBALPOST_ANOTHER_SURE, 'open' => $gpOpen ? GLOBALPOST_OPEN_SURE : '', 'working' => GLOBALPOST_WORKING], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var days = <?php echo json_encode((object)$gpDays, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var get = function (id) { return document.getElementById(id); };
    var form = get('gpForm'), button = get('gpMake'), text = button.querySelector('span'), problem = get('gpProblem');

    function complain(words) {
        problem.textContent = words || '';
        problem.hidden = !words;
    }

    function paint() {
        var day = days[form.elements.ship_date.value];
        get('gpDay').textContent = day ? day.packages : texts.none;
        get('gpDayAbout').textContent = day ? day.about : texts.hint;
        text.textContent = day ? texts.another : texts.print;
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var sure = texts.open || (days[form.elements.ship_date.value] ? texts.sure : '');
        if (button.disabled || (sure && !confirm(sure))) return;
        complain('');
        button.disabled = true;
        text.textContent = texts.working;
        gpPapers.send(form, 'make').then(gpPapers.take).then(function (answer) {
            if (answer.reload) return;
            form.elements.key.value = answer.key;
            button.disabled = false;
            paint();
            complain(answer.problem);
        }).catch(function () { location.reload(); });
    });
    form.addEventListener('input', function () {
        complain('');
        paint();
    });
    form.addEventListener('keydown', function (event) {
        // Enter in a field must not make a form.
        if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault();
    });
    paint();
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
