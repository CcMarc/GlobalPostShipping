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
 * All products with their HS codes as a file for a spreadsheet, and that file back into the store.
 */
class GlobalPostCodeSheet
{
    private const COLUMNS = ['product_id', 'model', 'name', 'category_id', 'attribute', 'hs_code', 'made_in', 'description'];
    private const PROBLEMS_SHOWN = 50;

    public static function download(): void
    {
        global $db;
        $language = (int)$_SESSION['languages_id'];
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="hs-codes-' . date('Y-m-d') . '.csv"');
        $file = fopen('php://output', 'wb');
        // Without this mark, Excel reads the file in a local character set.
        fwrite($file, "\xEF\xBB\xBF");
        // A spreadsheet takes a cell that starts like this for a formula and would run it.
        $safe = static fn(string $cell): string => preg_match('/^[=+\-@\t\r]/', $cell) ? "'" . $cell : $cell;
        $write = static fn(array $cells) => fputcsv($file, array_map(static fn(string $column): string => $safe((string)($cells[$column] ?? '')), self::COLUMNS), ',', '"', '');
        $write(array_combine(self::COLUMNS, self::COLUMNS));
        $code = static fn(array $row): array => ['hs_code' => $row['hs_code'], 'made_in' => $row['origin'], 'description' => $row['description']];

        $attribute = "LEFT JOIN " . TABLE_PRODUCTS_OPTIONS . " o ON o.products_options_id = c.options_id AND o.language_id = " . $language . "
                      LEFT JOIN " . TABLE_PRODUCTS_OPTIONS_VALUES . " v ON v.products_options_values_id = c.options_values_id AND v.language_id = " . $language;
        $others = $db->Execute(
            "SELECT c.*, o.products_options_name, v.products_options_values_name
               FROM " . TABLE_GLOBALPOST_CODES . " c " . $attribute . "
              WHERE c.products_id = 0
              ORDER BY c.categories_id, c.options_id, c.options_values_id"
        );
        foreach ($others as $row) {
            $write(['name' => self::categoryName((int)$row['categories_id']), 'category_id' => $row['categories_id'] ?: '', 'attribute' => self::attributeName($row)] + $code($row));
        }

        $products = $db->Execute(
            "SELECT p.products_id AS product, p.products_model, pd.products_name, c.*, o.products_options_name, v.products_options_values_name
               FROM " . TABLE_PRODUCTS . " p
                    LEFT JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd ON pd.products_id = p.products_id AND pd.language_id = " . $language . "
                    LEFT JOIN " . TABLE_GLOBALPOST_CODES . " c ON c.products_id = p.products_id " . $attribute . "
              WHERE " . self::shipped() . " OR c.code_id IS NOT NULL
              ORDER BY pd.products_name, p.products_id, c.options_id, c.options_values_id"
        );
        $last = 0;
        foreach ($products as $row) {
            $about = ['product_id' => $row['product'], 'model' => $row['products_model'], 'name' => self::plain($row['products_name'])];
            if ((int)$row['options_id'] > 0 && $last !== (int)$row['product']) {
                $write($about);
            }
            $last = (int)$row['product'];
            $write($about + ['attribute' => self::attributeName($row)] + $code($row));
        }
        fclose($file);
    }

    /**
     * Takes the codes of a CSV or text file. A row without a code changes nothing.
     *
     * @return array{saved:int, problems:string[], more:int, error:string}
     */
    public static function upload(string $path): array
    {
        $result = ['saved' => 0, 'problems' => [], 'more' => 0, 'error' => ''];
        $text = self::utf8((string)file_get_contents($path));
        if (strncmp($text, "PK\x03\x04", 4) === 0) {
            return ['error' => GLOBALPOST_SHEET_WORKBOOK] + $result;
        }
        $first = (string)strtok($text, "\n");
        $separators = [];
        foreach ([',', ';', "\t"] as $separator) {
            $separators[$separator] = substr_count($first, $separator);
        }
        arsort($separators);
        $separator = (string)array_key_first($separators);

        $places = [];
        foreach (str_getcsv($first, $separator, '"', '') as $place => $name) {
            $name = trim((string)preg_replace('/[^a-z]+/', '_', strtolower((string)$name)), '_');
            if (in_array($name, self::COLUMNS, true)) {
                $places[$name] = $place;
            }
        }
        if (!isset($places['hs_code']) || array_intersect_key($places, array_flip(['product_id', 'model', 'category_id', 'attribute'])) === []) {
            return ['error' => sprintf(GLOBALPOST_SHEET_NO_COLUMNS, implode(', ', self::COLUMNS))] + $result;
        }

        $known = self::known();
        $codes = [];
        $file = fopen('php://temp', 'w+b');
        fwrite($file, $text);
        rewind($file);
        fgetcsv($file, 0, $separator, '"', '');
        for ($row = 2; ($cells = fgetcsv($file, 0, $separator, '"', '')) !== false; $row++) {
            $cell = static fn(string $name): string => isset($places[$name]) ? (string)preg_replace("/^'(?=[=+\-@])/", '', trim((string)($cells[$places[$name]] ?? ''))) : '';
            if ($cell('hs_code') === '') {
                continue;
            }
            $values = ['hs_code' => self::fromSheet($cell('hs_code'))];
            if (isset($places['made_in'])) {
                $values['origin'] = strtoupper($cell('made_in'));
            }
            if (isset($places['description'])) {
                $values['description'] = mb_substr($cell('description'), 0, 50);
            }
            $found = self::find($cell, $known);
            if ($values['hs_code'] === '') {
                $problem = sprintf(GLOBALPOST_SHEET_NO_CODE, $cell('hs_code'));
            } elseif (($values['origin'] ?? '') !== '' && !isset($known['countries'][$values['origin']])) {
                $problem = sprintf(GLOBALPOST_SHEET_NO_COUNTRY, $cell('made_in'));
            } elseif (is_string($found)) {
                $problem = $found;
            } else {
                foreach ($found as $for) {
                    $codes[] = $for + $values;
                }
                continue;
            }
            if (count($result['problems']) < self::PROBLEMS_SHOWN) {
                $result['problems'][] = sprintf(GLOBALPOST_SHEET_ROW, $row, $problem);
            } else {
                $result['more']++;
            }
        }
        fclose($file);
        GlobalPostCodes::save($codes);
        $result['saved'] = count($codes);
        return $result;
    }

    /** Products that can go into a box and are for sale. */
    public static function shipped(): string
    {
        return "(p.products_status = 1 AND p.products_virtual = 0 AND p.products_model NOT LIKE 'GIFT%')";
    }

    /** How many of them a code for a category or an attribute takes in. */
    public static function productsOf(array $code): int
    {
        global $db;
        $where = [self::shipped()];
        if ((int)$code['categories_id'] > 0) {
            $categories = [(int)$code['categories_id']];
            zen_get_subcategories($categories, (int)$code['categories_id']);
            $where[] = "EXISTS (SELECT 1 FROM " . TABLE_PRODUCTS_TO_CATEGORIES . " link WHERE link.products_id = p.products_id AND link.categories_id IN (" . implode(', ', array_map('intval', $categories)) . "))";
        }
        if ((int)$code['options_id'] > 0) {
            $where[] = "EXISTS (SELECT 1 FROM " . TABLE_PRODUCTS_ATTRIBUTES . " has WHERE has.products_id = p.products_id AND has.options_id = " . (int)$code['options_id'] . " AND has.options_values_id = " . (int)$code['options_values_id'] . ")";
        }
        return (int)$db->Execute("SELECT COUNT(*) AS total FROM " . TABLE_PRODUCTS . " p WHERE " . implode(' AND ', $where))->fields['total'];
    }

    /** "Material: Cotton", empty when the store has no such attribute */
    public static function attributeName(array $row): string
    {
        $option = rtrim(self::plain($row['products_options_name'] ?? ''), ': ');
        $value = self::plain($row['products_options_values_name'] ?? '');
        return $option === '' || $value === '' ? '' : $option . ': ' . $value;
    }

    /** "Clothing > Shirts" */
    public static function categoryName(int $category): string
    {
        $path = $category > 0 ? zen_generate_category_path($category) : [];
        return implode(' > ', array_reverse(array_map([self::class, 'plain'], array_column($path[0] ?? [], 'text'))));
    }

    public static function plain($name): string
    {
        return trim(html_entity_decode(strip_tags((string)$name), ENT_QUOTES, CHARSET));
    }

    /**
     * What a row is for.
     *
     * @return array<int, array<string, int>>|string or why there is nothing
     */
    private static function find(callable $cell, array $known)
    {
        $products = [0];
        $category = 0;
        $attributes = [[0, 0]];
        if ($cell('product_id') !== '') {
            $products = [(int)$cell('product_id')];
            if (!isset($known['products'][$products[0]])) {
                return sprintf(GLOBALPOST_SHEET_NO_PRODUCT, $cell('product_id'));
            }
        } elseif ($cell('model') !== '') {
            $products = $known['models'][mb_strtolower($cell('model'))] ?? [];
            if ($products === []) {
                return sprintf(GLOBALPOST_SHEET_NO_PRODUCT, $cell('model'));
            }
        } elseif ($cell('category_id') !== '') {
            $category = (int)$cell('category_id');
            if (!isset($known['categories'][$category])) {
                return sprintf(GLOBALPOST_SHEET_NO_CATEGORY, $cell('category_id'));
            }
        }
        if ($cell('attribute') !== '') {
            $attributes = $known['attributes'][self::sameWords($cell('attribute'))] ?? [];
            if ($attributes === []) {
                return sprintf(GLOBALPOST_SHEET_NO_ATTRIBUTE, $cell('attribute'));
            }
        } elseif ($products === [0] && $category === 0) {
            return GLOBALPOST_SHEET_FOR_NOTHING;
        }
        $found = [];
        foreach ($products as $product) {
            foreach ($attributes as [$option, $value]) {
                $found[] = ['products_id' => $product, 'categories_id' => $category, 'options_id' => $option, 'options_values_id' => $value];
            }
        }
        return $found;
    }

    /** What the store has, to look up the rows. Attributes in each of its languages. */
    private static function known(): array
    {
        global $db;
        $known = ['products' => [], 'models' => [], 'categories' => [], 'attributes' => [], 'countries' => []];
        foreach ($db->Execute("SELECT products_id, products_model FROM " . TABLE_PRODUCTS) as $row) {
            $known['products'][(int)$row['products_id']] = true;
            $known['models'][mb_strtolower(trim((string)$row['products_model']))][] = (int)$row['products_id'];
        }
        foreach ($db->Execute("SELECT categories_id FROM " . TABLE_CATEGORIES) as $row) {
            $known['categories'][(int)$row['categories_id']] = true;
        }
        foreach ($db->Execute("SELECT countries_iso_code_2 FROM " . TABLE_COUNTRIES) as $row) {
            $known['countries'][strtoupper($row['countries_iso_code_2'])] = true;
        }
        $attributes = $db->Execute(
            "SELECT o.products_options_id, o.products_options_name, v.products_options_values_id, v.products_options_values_name
               FROM " . TABLE_PRODUCTS_OPTIONS_VALUES_TO_PRODUCTS_OPTIONS . " link
                    INNER JOIN " . TABLE_PRODUCTS_OPTIONS . " o ON o.products_options_id = link.products_options_id
                    INNER JOIN " . TABLE_PRODUCTS_OPTIONS_VALUES . " v ON v.products_options_values_id = link.products_options_values_id AND v.language_id = o.language_id
              WHERE v.products_options_values_id > 0"
        );
        foreach ($attributes as $row) {
            $pair = [(int)$row['products_options_id'], (int)$row['products_options_values_id']];
            $known['attributes'][self::sameWords(self::attributeName($row))][implode('-', $pair)] = $pair;
        }
        return $known;
    }

    private static function sameWords(string $attribute): string
    {
        return mb_strtolower((string)preg_replace(['/\s*:\s*/', '/\s+/'], [': ', ' '], trim($attribute)));
    }

    /** A spreadsheet takes 0805.10 for a number and drops the outer zeros. */
    private static function fromSheet(string $code): string
    {
        if (preg_match('/^(\d{3,4})\.(\d{1,2})$/', $code, $part)) {
            $code = str_pad($part[1], 4, '0', STR_PAD_LEFT) . str_pad($part[2], 2, '0');
        } elseif (preg_match('/^\d(?:\d\d){2,5}$/', $code)) {
            $code = '0' . $code;
        }
        return GlobalPostCodes::tidy($code);
    }

    private static function utf8(string $text): string
    {
        if (strncmp($text, "\xFF\xFE", 2) === 0) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE');
        } elseif (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
            $text = substr($text, 3);
        } elseif (!mb_check_encoding($text, 'UTF-8') && strncmp($text, 'PK', 2) !== 0) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        return str_replace(["\r\n", "\r"], "\n", $text);
    }
}
