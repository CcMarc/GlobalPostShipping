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
require_once __DIR__ . '/includes/classes/GlobalPostCodeSheet.php';
require __DIR__ . '/includes/globalpost_shared.php';

$gpLanguage = (int)$_SESSION['languages_id'];
$gpRows = 50;
$gpProductsAtOnce = 1000;
/** Adds the ID where two names are the same. */
$gpTellApart = static function (array $names): array {
    $times = array_count_values($names);
    foreach ($names as $id => $name) {
        $names[$id] = $times[$name] > 1 ? $name . ' ID# ' . $id : $name;
    }
    return $names;
};
/** @return array<int, string> "Name [model]" by product */
$gpProductNames = static function (iterable $products) use ($gpTellApart): array {
    $names = [];
    foreach ($products as $product) {
        $names[(int)$product['products_id']] = GlobalPostCodeSheet::plain($product['products_name']) . ((string)$product['products_model'] !== '' ? ' [' . $product['products_model'] . ']' : '');
    }
    return $gpTellApart($names);
};
$gpProductSql = "SELECT p.products_id, p.products_model, pd.products_name
                   FROM " . TABLE_PRODUCTS . " p
                        LEFT JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd ON pd.products_id = p.products_id AND pd.language_id = " . $gpLanguage;

$gpSearch = $gpTyped('search');
$gpShow = $gpTyped('show');
$gpPage = max(1, (int)$gpTyped('page'));
$gpList = static fn(array $changes = []): string => http_build_query(array_filter($changes + ['search' => $gpSearch, 'show' => $gpShow, 'page' => $gpPage > 1 ? $gpPage : ''], static fn($value): bool => (string)$value !== ''), '', '&', PHP_QUERY_RFC3986);
$gpUrl = static fn(array $changes = []): string => zen_href_link(FILENAME_GLOBALPOST_CODES, $gpList($changes));

switch ($gpTyped('action')) {
    case 'find':
        $words = $gpTyped('term');
        $found = $db->Execute(
            $gpProductSql . "
              WHERE CONCAT(pd.products_name, ' [', p.products_model, ']')" . $gpLike($words) . "
              ORDER BY p.products_model = '" . zen_db_input($words) . "' DESC, p.products_status DESC, pd.products_name
              LIMIT 30"
        );
        $names = $gpProductNames($found);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_map(null, array_keys($names), $names), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    case 'download':
        zen_set_time_limit(300);
        GlobalPostCodeSheet::download();
        exit;
}

$gpForm = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($gpSent('action')) {
        case 'save':
            $gpForm = [];
            foreach (['code_id', 'kind', 'products_id', 'product', 'categories_id', 'attribute', 'hs_code', 'origin', 'description'] as $field) {
                $gpForm[$field] = $gpTyped($field);
            }
            $values = [
                'hs_code' => GlobalPostCodes::tidy($gpForm['hs_code']),
                'origin' => preg_match('/^[A-Z]{2}$/', $gpForm['origin']) ? $gpForm['origin'] : '',
                'description' => mb_substr($gpForm['description'], 0, 50),
            ];
            $for = ['products_id' => 0, 'categories_id' => 0, 'options_id' => 0, 'options_values_id' => 0];
            $problem = '';
            $code = $db->Execute("SELECT " . implode(', ', array_keys($for)) . " FROM " . TABLE_GLOBALPOST_CODES . " WHERE code_id = " . (int)$gpForm['code_id']);
            if (!$code->EOF) {
                $for = $code->fields;
            } else {
                if (preg_match('/^(\d+)-(\d+)$/', $gpForm['attribute'], $pair)) {
                    $for = $db->Execute(
                        "SELECT products_options_id AS options_id, products_options_values_id AS options_values_id
                           FROM " . TABLE_PRODUCTS_OPTIONS_VALUES_TO_PRODUCTS_OPTIONS . "
                          WHERE products_options_id = " . (int)$pair[1] . " AND products_options_values_id = " . (int)$pair[2] . "
                          LIMIT 1"
                    )->fields + $for;
                }
                if ($gpForm['kind'] === 'product') {
                    $product = $db->Execute(
                        "SELECT products_id FROM " . TABLE_PRODUCTS . "
                          WHERE " . ((int)$gpForm['products_id'] > 0 ? "products_id = " . (int)$gpForm['products_id'] : "products_model = '" . zen_db_input($gpForm['product']) . "' AND products_model != ''") . "
                          LIMIT 2"
                    );
                    $for = $product->RecordCount() === 1 ? $product->fields + $for : $for;
                } elseif ($gpForm['kind'] === 'category') {
                    $for = $db->Execute("SELECT categories_id FROM " . TABLE_CATEGORIES . " WHERE categories_id = " . (int)$gpForm['categories_id'])->fields + $for;
                }
                if (!in_array($gpForm['kind'], ['product', 'category', 'all'], true)) {
                    $problem = GLOBALPOST_BAD_FOR;
                } elseif ($gpForm['kind'] === 'product' && (int)$for['products_id'] === 0) {
                    $problem = GLOBALPOST_BAD_PRODUCT;
                } elseif ($gpForm['kind'] === 'category' && (int)$for['categories_id'] === 0) {
                    $problem = GLOBALPOST_BAD_CATEGORY;
                } elseif ((int)$for['options_id'] === 0 && ($gpForm['attribute'] !== '' || $gpForm['kind'] === 'all')) {
                    $problem = GLOBALPOST_BAD_ATTRIBUTE;
                }
            }
            if ($problem === '' && $values['hs_code'] === '') {
                $problem = GLOBALPOST_BAD_CODE;
            }
            if ($problem !== '') {
                $messageStack->add($problem, 'error');
                break;
            }
            GlobalPostCodes::save([$for + $values]);
            $messageStack->add_session(GLOBALPOST_SAVED, 'success');
            zen_redirect($gpUrl());
            break;
        case 'remove':
            $db->Execute("DELETE FROM " . TABLE_GLOBALPOST_CODES . " WHERE code_id = " . (int)$gpSent('code_id'));
            $messageStack->add_session(GLOBALPOST_REMOVED, 'success');
            zen_redirect($gpUrl());
            break;
        case 'upload':
            $sheet = $_FILES['sheet'] ?? ['error' => UPLOAD_ERR_NO_FILE];
            if (in_array($sheet['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                $messageStack->add_session(sprintf(GLOBALPOST_SHEET_TOO_BIG, ini_get('upload_max_filesize')), 'error');
            } elseif ($sheet['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($sheet['tmp_name'])) {
                $messageStack->add_session(GLOBALPOST_SHEET_NO_FILE, 'error');
            } else {
                zen_set_time_limit(300);
                $result = GlobalPostCodeSheet::upload($sheet['tmp_name']);
                if ($result['error'] !== '') {
                    $messageStack->add_session($gpEsc($result['error']), 'error');
                } else {
                    $messageStack->add_session(sprintf(GLOBALPOST_SHEET_SAVED, number_format($result['saved'])), $result['saved'] > 0 ? 'success' : 'warning');
                    $_SESSION['globalpost_sheet'] = $result;
                    zen_record_admin_activity('GlobalPost Shipping: ' . $result['saved'] . ' HS codes imported.', 'info');
                }
            }
            zen_redirect($gpUrl(['sheet' => 1]));
            break;
        case '':
            if ($_POST === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                // PHP drops the whole form when it is larger than post_max_size.
                $messageStack->add_session(sprintf(GLOBALPOST_SHEET_TOO_BIG, ini_get('post_max_size')), 'error');
                zen_redirect($gpUrl(['sheet' => 1]));
            }
            break;
    }
}

$gpNames = "LEFT JOIN " . TABLE_PRODUCTS . " p ON p.products_id = c.products_id
            LEFT JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd ON pd.products_id = c.products_id AND pd.language_id = " . $gpLanguage . "
            LEFT JOIN " . TABLE_CATEGORIES . " cat ON cat.categories_id = c.categories_id
            LEFT JOIN " . TABLE_CATEGORIES_DESCRIPTION . " cd ON cd.categories_id = c.categories_id AND cd.language_id = " . $gpLanguage . "
            LEFT JOIN " . TABLE_PRODUCTS_OPTIONS . " o ON o.products_options_id = c.options_id AND o.language_id = " . $gpLanguage . "
            LEFT JOIN " . TABLE_PRODUCTS_OPTIONS_VALUES . " v ON v.products_options_values_id = c.options_values_id AND v.language_id = " . $gpLanguage;
$gpCodeSql = "SELECT c.*, p.products_id AS found_product, p.products_model, pd.products_name, cat.categories_id AS found_category, o.products_options_name, v.products_options_values_name
                FROM " . TABLE_GLOBALPOST_CODES . " c " . $gpNames;
$gpGoneSql = "(c.products_id > 0 AND p.products_id IS NULL) OR (c.categories_id > 0 AND cat.categories_id IS NULL) OR (c.options_id > 0 AND (o.products_options_id IS NULL OR v.products_options_values_id IS NULL))";

/** What a code is for: the name, and a line with how many products it takes in and the IDs. Both as HTML. */
$gpFor = static function (array $code) use ($gpEsc): array {
    $gone = '<span class="text-danger">' . GLOBALPOST_GONE . '</span>';
    $attribute = GlobalPostCodeSheet::attributeName($code);
    $attribute = $attribute !== '' ? $gpEsc($attribute) : $gone;
    $only = $ids = [];
    if ((int)$code['options_id'] > 0) {
        $only[] = sprintf(GLOBALPOST_ONLY_WITH, '<strong>' . $attribute . '</strong>');
        $ids[] = sprintf(GLOBALPOST_ATTRIBUTE_ID, (int)$code['options_id'], (int)$code['options_values_id']);
    }
    if ((int)$code['products_id'] > 0) {
        $name = $code['found_product'] === null ? $gone : $gpEsc(GlobalPostCodeSheet::plain($code['products_name']));
        $about = array_merge(array_filter([$gpEsc($code['products_model'])]), $only);
        array_unshift($ids, sprintf(GLOBALPOST_PRODUCT_ID, (int)$code['products_id']));
    } elseif ((int)$code['categories_id'] > 0) {
        $name = $code['found_category'] === null ? $gone : $gpEsc(GlobalPostCodeSheet::categoryName((int)$code['categories_id']));
        $about = array_merge([sprintf(GLOBALPOST_PRODUCTS, number_format(GlobalPostCodeSheet::productsOf($code)))], $only);
        array_unshift($ids, sprintf(GLOBALPOST_CATEGORY_ID, (int)$code['categories_id']));
    } else {
        $name = $attribute;
        $about = [sprintf(GLOBALPOST_PRODUCTS, number_format(GlobalPostCodeSheet::productsOf($code)))];
    }
    return [$name, implode(' &middot; ', array_merge($about, [implode(', ', $ids)]))];
};

$gpEdit = $gpTyped('edit');
if ($gpForm === null && $gpEdit !== '') {
    $gpForm = ['code_id' => '0', 'kind' => '', 'products_id' => '', 'product' => '', 'categories_id' => '0', 'attribute' => '', 'hs_code' => '', 'origin' => '', 'description' => ''];
    if ((int)$gpEdit > 0) {
        $code = $db->Execute("SELECT code_id, hs_code, origin, description FROM " . TABLE_GLOBALPOST_CODES . " WHERE code_id = " . (int)$gpEdit);
        $gpForm = $code->EOF ? null : $code->fields + $gpForm;
    } elseif ((int)$gpTyped('product') > 0) {
        foreach ($gpProductNames($db->Execute($gpProductSql . " WHERE p.products_id = " . (int)$gpTyped('product'))) as $id => $name) {
            $gpForm = ['kind' => 'product', 'products_id' => (string)$id, 'product' => $name] + $gpForm;
        }
    }
}
$gpEdited = $gpForm !== null && (int)$gpForm['code_id'] > 0 ? $db->Execute($gpCodeSql . " WHERE c.code_id = " . (int)$gpForm['code_id'])->fields : [];

$gpProducts = [];
$gpAttributes = [];
$gpCategories = [];
$gpCountries = [];
if ($gpForm !== null) {
    // All products at once as long as the list stays light. With more, the page asks while you type.
    $products = $db->Execute($gpProductSql . " ORDER BY pd.products_name, p.products_id LIMIT " . ($gpProductsAtOnce + 1));
    $gpProducts = $products->RecordCount() > $gpProductsAtOnce ? [] : $gpProductNames($products);
    $attributes = $db->Execute(
        "SELECT o.products_options_id, o.products_options_name, v.products_options_values_id, v.products_options_values_name
           FROM " . TABLE_PRODUCTS_OPTIONS_VALUES_TO_PRODUCTS_OPTIONS . " link
                INNER JOIN " . TABLE_PRODUCTS_OPTIONS . " o ON o.products_options_id = link.products_options_id AND o.language_id = " . $gpLanguage . "
                INNER JOIN " . TABLE_PRODUCTS_OPTIONS_VALUES . " v ON v.products_options_values_id = link.products_options_values_id AND v.language_id = " . $gpLanguage . "
          WHERE v.products_options_values_id > 0
          ORDER BY o.products_options_name, o.products_options_id, v.products_options_values_sort_order, v.products_options_values_name"
    );
    foreach ($attributes as $row) {
        $gpAttributes[rtrim(GlobalPostCodeSheet::plain($row['products_options_name']), ': ')][$row['products_options_id'] . '-' . $row['products_options_values_id']] = GlobalPostCodeSheet::attributeName($row);
    }
    $gpAttributes = array_map($gpTellApart, $gpAttributes);
    $gpCategories = array_slice(zen_get_category_tree(), 1);
    $gpCountries = $gpCountryNames();
}

$gpGeneral = GlobalPostCodes::general();
$gpGone = (int)$db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_GLOBALPOST_CODES . " c " . $gpNames . " WHERE " . $gpGoneSql)->fields['total'];

// Products that no line for a product or a category covers.
$covered = [];
foreach ($db->Execute("SELECT categories_id FROM " . TABLE_GLOBALPOST_CODES . " WHERE products_id = 0 AND categories_id > 0 AND options_id = 0") as $row) {
    $covered[] = (int)$row['categories_id'];
    zen_get_subcategories($covered, (int)$row['categories_id']);
}
$gpLeftSql = GlobalPostCodeSheet::shipped() . "
    AND NOT EXISTS (SELECT 1 FROM " . TABLE_GLOBALPOST_CODES . " own WHERE own.products_id = p.products_id AND own.options_id = 0)"
    . ($covered === [] ? '' : " AND NOT EXISTS (SELECT 1 FROM " . TABLE_PRODUCTS_TO_CATEGORIES . " link WHERE link.products_id = p.products_id AND link.categories_id IN (" . implode(', ', array_map('intval', $covered)) . "))");
$gpLeft = (int)$db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_PRODUCTS . " p WHERE " . $gpLeftSql)->fields['total'];

$gpShows = ['' => GLOBALPOST_SHOW_ALL, 'attributes' => GLOBALPOST_SHOW_ATTRIBUTES, 'categories' => GLOBALPOST_SHOW_CATEGORIES, 'products' => GLOBALPOST_SHOW_PRODUCTS, 'left' => GLOBALPOST_SHOW_LEFT];
if ($gpGone > 0) {
    $gpShows['gone'] = sprintf(GLOBALPOST_SHOW_GONE, number_format($gpGone));
}
$gpShow = isset($gpShows[$gpShow]) ? $gpShow : '';

$where = [];
if ($gpSearch !== '') {
    $fields = ['pd.products_name', 'p.products_model'];
    if ($gpShow !== 'left') {
        array_push($fields, 'cd.categories_name', 'o.products_options_name', 'v.products_options_values_name', 'c.description', 'c.hs_code');
    }
    $words = implode(' OR ', array_map(static fn(string $field): string => $field . $gpLike($gpSearch), $fields));
    $where[] = '(' . $words . (ctype_digit($gpSearch) && $gpShow !== 'left' ? " OR REPLACE(c.hs_code, '.', '') LIKE '" . $gpSearch . "%'" : '') . ')';
}
if ($gpShow === 'left') {
    $gpSql = $gpProductSql . " WHERE " . implode(' AND ', array_merge($where, [$gpLeftSql])) . " ORDER BY pd.products_name, p.products_id";
} else {
    $kinds = ['attributes' => 'c.options_id > 0', 'categories' => 'c.categories_id > 0', 'products' => 'c.products_id > 0', 'gone' => '(' . $gpGoneSql . ')'];
    if (isset($kinds[$gpShow])) {
        $where[] = $kinds[$gpShow];
    }
    $gpSql = $gpCodeSql . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . " ORDER BY c.products_id > 0, c.categories_id > 0, cd.categories_name, pd.products_name, o.products_options_name, v.products_options_values_name, c.code_id";
}
$gpTotal = 0;
$gpSplit = new splitPageResults($gpPage, $gpRows, $gpSql, $gpTotal);
$gpLines = $db->Execute($gpSql);

$gpSheet = $_SESSION['globalpost_sheet'] ?? null;
unset($_SESSION['globalpost_sheet']);
$gpLookup = '<a href="' . GLOBALPOST_LOOKUP_ADDRESS . '" target="_blank" rel="noopener noreferrer"%s>' . GLOBALPOST_LOOKUP . '<span class="gp-arrow" aria-hidden="true">&#8599;</span></a>';
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
<?php echo $gpStyle; ?>

.gp-codes .gp-else { background: #f5f5f5; }
.gp-codes .btn-link { padding: 2px 6px; font-size: 13px; }
.gp-code { white-space: nowrap; font-weight: 600; }
.gp-fields { display: grid; grid-template-columns: max-content minmax(0, 460px); gap: 12px 18px; align-items: center; }
.gp-fields label, .gp-fields .gp-label { font-weight: 400; color: #555; margin: 0; }
.gp-fields .radio-inline { display: inline-flex; align-items: center; gap: 7px; padding: 0; color: #222; }
.gp-fields .radio-inline input { position: static; margin: 0; }
.gp-fields .gp-own { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; }
.gp-fields .gp-own .form-control { width: 170px; }
.gp-steps { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; margin: 0; padding-left: 20px; }
.gp-steps form { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; }
.gp-steps input[type="file"] { max-width: 100%; font-size: 13px; }
.gp [hidden] { display: none !important; }
@media (max-width: 640px) {
    .gp-fields { grid-template-columns: minmax(0, 1fr); gap: 4px; }
    .gp-fields > :nth-child(even) { margin-bottom: 10px; }
}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid gp">
    <?php echo $gpHeading('codes'); ?>

    <div class="gp-bar">
        <?php echo zen_draw_form('gp_search', FILENAME_GLOBALPOST_CODES, '', 'get'); ?>
            <input type="search" class="form-control" name="search" maxlength="60" value="<?php echo $gpEsc($gpSearch); ?>" placeholder="<?php echo $gpEsc(GLOBALPOST_SEARCH_FOR); ?>" aria-label="<?php echo $gpEsc(GLOBALPOST_SEARCH_FOR); ?>">
            <select class="form-control" name="show" aria-label="<?php echo $gpEsc(GLOBALPOST_SHOW); ?>" onchange="this.form.submit()"><?php foreach ($gpShows as $show => $name) { ?><option value="<?php echo $show; ?>"<?php echo $show === $gpShow ? ' selected' : ''; ?>><?php echo $gpEsc($name); ?></option><?php } ?></select>
            <button type="submit" class="btn btn-default"><?php echo GLOBALPOST_SEARCH; ?></button>
        <?php echo '</form>'; ?>
        <div>
            <a class="btn btn-primary" href="<?php echo $gpUrl(['edit' => 'new']); ?>"><?php echo GLOBALPOST_ADD; ?></a>
            <a class="btn btn-default" href="<?php echo $gpUrl(['sheet' => 1]); ?>"><?php echo GLOBALPOST_SHEET; ?></a>
            <?php echo sprintf($gpLookup, ' class="btn btn-default" title="' . $gpEsc(GLOBALPOST_LOOKUP_ABOUT) . '"'); ?>
        </div>
    </div>

    <?php if ($gpForm !== null) { ?>
    <div class="panel panel-default" id="gpCode">
        <div class="panel-heading"><h2><?php echo $gpEdited === [] ? GLOBALPOST_ADD : vsprintf('%s <small>%s</small>', $gpFor($gpEdited)); ?></h2></div>
        <div class="panel-body">
            <?php echo zen_draw_form('gp_save', FILENAME_GLOBALPOST_CODES, $gpList(), 'post', 'autocomplete="off" data-find="' . ($gpProducts === [] ? zen_href_link(FILENAME_GLOBALPOST_CODES, 'action=find&term=') : '') . '"'); ?>
            <?php echo zen_draw_hidden_field('action', 'save') . zen_draw_hidden_field('code_id', (string)(int)$gpForm['code_id']); ?>
            <div class="gp-fields">
                <?php if ($gpEdited === []) { ?>
                <span class="gp-label"><?php echo GLOBALPOST_FOR; ?></span>
                <div role="radiogroup" aria-label="<?php echo $gpEsc(GLOBALPOST_FOR); ?>">
                    <?php foreach (['product' => GLOBALPOST_ONE_PRODUCT, 'category' => GLOBALPOST_ONE_CATEGORY, 'all' => GLOBALPOST_ALL_PRODUCTS] as $kind => $name) { ?>
                    <label class="radio-inline"><input type="radio" name="kind" required value="<?php echo $kind; ?>"<?php echo $gpForm['kind'] === $kind ? ' checked' : ''; ?>> <?php echo $name; ?></label>
                    <?php } ?>
                </div>
                <label for="gpProduct" data-kind="product"><?php echo GLOBALPOST_PRODUCT; ?></label>
                <div data-kind="product"><input class="form-control" id="gpProduct" name="product" maxlength="200" list="gpProducts" placeholder="<?php echo $gpEsc(GLOBALPOST_PRODUCT_HINT); ?>" value="<?php echo $gpEsc($gpForm['product']); ?>"><datalist id="gpProducts"><?php foreach ($gpProducts as $id => $name) { ?><option data-id="<?php echo $id; ?>" value="<?php echo $gpEsc($name); ?>"></option><?php } ?></datalist><?php echo zen_draw_hidden_field('products_id', $gpForm['products_id']); ?></div>
                <label for="gpCategory" data-kind="category"><?php echo GLOBALPOST_CATEGORY; ?></label>
                <div data-kind="category"><?php echo zen_draw_pull_down_menu('categories_id', array_merge([['id' => '0', 'text' => GLOBALPOST_CHOOSE]], array_map(static fn(array $category): array => ['id' => $category['id'], 'text' => str_replace('&nbsp;', "\u{a0}", (string)$category['text'])], $gpCategories)), $gpForm['categories_id'], 'class="form-control" id="gpCategory"'); ?></div>
                <label for="gpAttribute"><?php echo GLOBALPOST_ATTRIBUTE; ?></label>
                <div><select class="form-control" id="gpAttribute" name="attribute"><option value=""><?php echo GLOBALPOST_ATTRIBUTE_ANY; ?></option><?php foreach ($gpAttributes as $option => $values) { ?><optgroup label="<?php echo $gpEsc($option); ?>"><?php foreach ($values as $pair => $name) { ?><option value="<?php echo $pair; ?>"<?php echo $pair === $gpForm['attribute'] ? ' selected' : ''; ?>><?php echo $gpEsc($name); ?></option><?php } ?></optgroup><?php } ?></select></div>
                <?php } ?>
                <label for="gpHsCode"><?php echo GLOBALPOST_HS_CODE . $gpTip(GLOBALPOST_HS_CODE_ABOUT); ?></label>
                <div class="gp-own"><input class="form-control" id="gpHsCode" name="hs_code" maxlength="20" inputmode="decimal" value="<?php echo $gpEsc($gpForm['hs_code']); ?>"><?php echo sprintf($gpLookup, ''); ?></div>
                <label for="gpOrigin"><?php echo GLOBALPOST_MADE_IN; ?></label>
                <div><select class="form-control" id="gpOrigin" name="origin"><option value=""><?php echo $gpEsc(sprintf(GLOBALPOST_AS_SETTINGS, $gpGeneral['origin'])); ?></option><?php foreach ($gpCountries as $country => $name) { ?><option value="<?php echo $gpEsc($country); ?>"<?php echo $country === $gpForm['origin'] ? ' selected' : ''; ?>><?php echo $gpEsc($name); ?></option><?php } ?></select></div>
                <label for="gpDescription"><?php echo GLOBALPOST_DESCRIPTION; ?></label>
                <div><input class="form-control" id="gpDescription" name="description" maxlength="50" placeholder="<?php echo $gpEsc(GLOBALPOST_PRODUCT_NAME); ?>" value="<?php echo $gpEsc($gpForm['description']); ?>"></div>
                <span></span>
                <div><button type="submit" class="btn btn-primary"><?php echo GLOBALPOST_SAVE; ?></button> <a class="btn btn-default" href="<?php echo $gpUrl(); ?>"><?php echo GLOBALPOST_CANCEL; ?></a></div>
            </div>
            <?php echo '</form>'; ?>
        </div>
    </div>
    <?php } elseif ($gpTyped('sheet') !== '') { ?>
    <div class="panel panel-default" id="gpSheet">
        <div class="panel-heading"><h2><?php echo GLOBALPOST_SHEET . $gpTip(GLOBALPOST_SHEET_ABOUT); ?></h2></div>
        <div class="panel-body">
            <?php if (!empty($gpSheet['problems'])) { ?>
            <div class="alert alert-warning" role="status"><?php echo GLOBALPOST_SHEET_PROBLEMS; ?>
                <ul><?php foreach ($gpSheet['problems'] as $problem) { ?><li><?php echo $gpEsc($problem); ?></li><?php } ?><?php if ($gpSheet['more'] > 0) { ?><li><?php echo sprintf(GLOBALPOST_SHEET_MORE, number_format($gpSheet['more'])); ?></li><?php } ?></ul>
            </div>
            <?php } ?>
            <ol class="gp-steps">
                <li><a href="<?php echo zen_href_link(FILENAME_GLOBALPOST_CODES, 'action=download'); ?>"><?php echo GLOBALPOST_SHEET_DOWNLOAD; ?></a></li>
                <li><?php echo GLOBALPOST_SHEET_FILL; ?></li>
                <li>
                    <?php echo zen_draw_form('gp_upload', FILENAME_GLOBALPOST_CODES, $gpList(['page' => '']), 'post', 'enctype="multipart/form-data"') . zen_draw_hidden_field('action', 'upload'); ?>
                        <input type="file" name="sheet" accept=".csv,.txt,.tsv,text/csv,text/plain" required aria-label="<?php echo $gpEsc(GLOBALPOST_SHEET_FILE); ?>">
                        <button type="submit" class="btn btn-primary"><?php echo GLOBALPOST_SHEET_UPLOAD; ?></button>
                    <?php echo '</form>'; ?>
                </li>
            </ol>
        </div>
    </div>
    <?php } ?>

    <?php echo zen_draw_form('gp_remove', FILENAME_GLOBALPOST_CODES, $gpList(), 'post', 'data-sure="' . $gpEsc(GLOBALPOST_REMOVE_SURE) . '" onsubmit="return confirm(this.dataset.sure)"') . zen_draw_hidden_field('action', 'remove'); ?>
    <table class="table gp-list gp-codes">
        <thead><tr><th><?php echo GLOBALPOST_FOR . $gpTip(GLOBALPOST_FOR_ABOUT); ?></th><th><?php echo GLOBALPOST_HS_CODE; ?></th><th><?php echo GLOBALPOST_MADE_IN; ?></th><th><?php echo GLOBALPOST_DESCRIPTION; ?></th><th></th></tr></thead>
        <tbody>
        <?php if ($gpSearch === '' && $gpShow === '') { ?>
        <tr class="gp-else">
            <td><?php echo GLOBALPOST_EVERYTHING_ELSE; ?><small><a href="<?php echo $gpUrl(['show' => 'left', 'page' => '']); ?>"><?php echo sprintf(GLOBALPOST_PRODUCTS, number_format($gpLeft)); ?></a></small></td>
            <td class="gp-code"><?php echo $gpGeneral['hs_code'] !== '' ? $gpEsc($gpGeneral['hs_code']) : '<span class="text-danger">' . GLOBALPOST_HS_MISSING . '</span>'; ?></td>
            <td><?php echo $gpEsc($gpGeneral['origin']); ?></td>
            <td><?php echo $gpEsc($gpGeneral['description']); ?></td>
            <td class="gp-number"><a class="btn btn-link btn-sm" href="<?php echo $gpModulePage; ?>"><?php echo GLOBALPOST_SETTINGS; ?></a></td>
        </tr>
        <?php } ?>
        <?php foreach ($gpLines as $line) { ?>
        <?php if ($gpShow === 'left') { ?>
        <tr>
            <td><?php echo $gpEsc(GlobalPostCodeSheet::plain($line['products_name'])); ?><small><?php echo implode(' &middot; ', array_filter([$gpEsc($line['products_model']), sprintf(GLOBALPOST_PRODUCT_ID, (int)$line['products_id'])])); ?></small></td>
            <td class="text-muted"><?php echo $gpEsc($gpGeneral['hs_code']); ?></td>
            <td class="text-muted"><?php echo $gpEsc($gpGeneral['origin']); ?></td>
            <td class="text-muted"><?php echo $gpEsc($gpGeneral['description']); ?></td>
            <td class="gp-number"><a class="btn btn-link btn-sm" href="<?php echo $gpUrl(['edit' => 'new', 'product' => (int)$line['products_id']]); ?>"><?php echo GLOBALPOST_ADD; ?></a></td>
        </tr>
        <?php } else { [$name, $about] = $gpFor($line); ?>
        <tr>
            <td><?php echo $name; ?><small><?php echo $about; ?></small></td>
            <td class="gp-code"><?php echo $gpEsc($line['hs_code']); ?></td>
            <td><?php echo $line['origin'] !== '' ? $gpEsc($line['origin']) : '<span class="text-muted">' . $gpEsc($gpGeneral['origin']) . '</span>'; ?></td>
            <td><?php echo $line['description'] !== '' ? $gpEsc($line['description']) : '<span class="text-muted">' . GLOBALPOST_PRODUCT_NAME . '</span>'; ?></td>
            <td class="gp-number">
                <a class="btn btn-link btn-sm" href="<?php echo $gpUrl(['edit' => (int)$line['code_id']]); ?>"><?php echo GLOBALPOST_EDIT; ?></a>
                <button type="submit" class="btn btn-link btn-sm" name="code_id" value="<?php echo (int)$line['code_id']; ?>"><?php echo GLOBALPOST_REMOVE; ?></button>
            </td>
        </tr>
        <?php } ?>
        <?php } ?>
        <?php if ($gpTotal === 0) { ?><tr><td colspan="5" class="text-muted"><?php echo $gpSearch === '' && $gpShow === '' ? GLOBALPOST_NO_CODES : GLOBALPOST_NOTHING_FOUND; ?></td></tr><?php } ?>
        </tbody>
    </table>
    <?php echo '</form>'; ?>
    <?php if ($gpTotal > $gpRows) { ?>
    <div class="gp-bar">
        <span><?php echo $gpSplit->display_count($gpTotal, $gpRows, $gpPage, GLOBALPOST_SHOWN); ?></span>
        <div><?php echo $gpSplit->display_links($gpTotal, $gpRows, MAX_DISPLAY_PAGE_LINKS, $gpPage, $gpList(['page' => ''])); ?></div>
    </div>
    <?php } ?>
</div>
<script>
(function () {
    var form = document.forms.gp_save, product = form && form.elements.product, names = document.getElementById('gpProducts'), timer;
    if (!product) return;
    var show = function () {
        form.querySelectorAll('[data-kind]').forEach(function (part) { part.hidden = part.dataset.kind !== form.elements.kind.value; });
    };
    form.querySelectorAll('[name="kind"]').forEach(function (kind) { kind.addEventListener('change', show); });
    show();
    var choose = function () {
        var chosen = Array.prototype.find.call(names.options, function (option) { return option.value === product.value; });
        form.elements.products_id.value = chosen ? chosen.dataset.id : '';
        return chosen;
    };
    product.addEventListener('input', function () {
        clearTimeout(timer);
        var words = product.value.trim();
        if (choose() || !form.dataset.find || words.length < 2) return;
        timer = setTimeout(function () {
            fetch(form.dataset.find + encodeURIComponent(words), {credentials: 'same-origin'}).then(function (answer) { return answer.json(); }).then(function (found) {
                names.replaceChildren.apply(names, found.map(function (row) {
                    var option = document.createElement('option');
                    option.dataset.id = row[0];
                    option.value = row[1];
                    return option;
                }));
                choose();
            }).catch(function () {});
        }, 200);
    });
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
