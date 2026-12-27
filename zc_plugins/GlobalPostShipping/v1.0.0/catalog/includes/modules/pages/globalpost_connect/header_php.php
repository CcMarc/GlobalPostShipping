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

// Stamps.com sends the browser here after a sign-in that was started in the admin.
require_once dirname(__DIR__, 3) . '/classes/GlobalPostConnection.php';
require DIR_WS_MODULES . zen_get_module_directory('require_languages.php');

$globalpostSent = static fn(string $name): string => is_string($_GET[$name] ?? null) ? mb_substr($_GET[$name], 0, 2000) : '';
$globalpostConnection = GlobalPostConnection::takeSignIn($globalpostSent('state'));
$globalpostBack = '';
if ($globalpostConnection === null) {
    http_response_code(404);
    $globalpostText = GLOBALPOST_CONNECT_UNKNOWN;
} else {
    $globalpostBack = $globalpostConnection->signInBack();
    try {
        if ($globalpostSent('code') === '') {
            throw new GlobalPostException($globalpostSent('error_description') ?: ($globalpostSent('error') ?: GLOBALPOST_CONNECT_NO_CODE));
        }
        $globalpostConnection->finishSignIn($globalpostSent('code'));
        $globalpostText = GLOBALPOST_CONNECT_DONE;
    } catch (GlobalPostException $e) {
        $globalpostConnection->signInFailed($e->getMessage());
        $globalpostText = GLOBALPOST_CONNECT_FAILED;
    }
}

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('Content-Type: text/html; charset=' . CHARSET);
$globalpostBack = zen_output_string_protected($globalpostBack);
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($globalpostBack !== '') { ?>
<meta http-equiv="refresh" content="1;url=<?php echo $globalpostBack; ?>">
<?php } ?>
<title><?php echo GLOBALPOST_CONNECT_TITLE; ?></title>
</head>
<body style="font: 1.1rem/1.5 system-ui, sans-serif; margin: 3rem auto; max-width: 34rem; padding: 0 1rem;">
<p><?php echo $globalpostText; ?></p>
<?php if ($globalpostBack !== '') { ?>
<p><a href="<?php echo $globalpostBack; ?>"><?php echo GLOBALPOST_CONNECT_BACK; ?></a></p>
<?php } ?>
</body>
</html>
<?php
require DIR_WS_INCLUDES . 'application_bottom.php';
exit;
