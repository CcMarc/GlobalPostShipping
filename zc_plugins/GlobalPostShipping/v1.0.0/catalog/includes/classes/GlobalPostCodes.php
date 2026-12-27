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
 * The HS code of a product in an order.
 *
 * The settings hold one for every product. The table holds the exceptions: for a product, a category or an
 * attribute, and for a product or a category with a certain attribute.
 */
class GlobalPostCodes
{
    /** @return array{hs_code:string, origin:string, description:string} the one from the settings */
    public static function general(): array
    {
        $code = self::setting('HS_CODE');
        return [
            'hs_code' => self::tidy($code) ?: $code,
            'origin' => strtoupper(self::setting('ORIGIN')) ?: 'US',
            'description' => self::setting('GOODS') ?: 'Merchandise',
        ];
    }

    /**
     * The closest one counts: attribute before product before category, a combination before its parts.
     *
     * @param array $attributes as in the order, each with option_id and value_id
     * @return array{hs_code:string, origin:string, description:string} with no description, the product's name is used
     */
    public static function forProduct(int $product, array $attributes): array
    {
        global $db;
        static $used = null;
        $used ??= $db->Execute(
            "SELECT EXISTS (SELECT 1 FROM " . TABLE_GLOBALPOST_CODES . ") AS codes,
                    EXISTS (SELECT 1 FROM " . TABLE_GLOBALPOST_CODES . " WHERE products_id = 0 AND categories_id > 0) AS categories"
        )->fields;
        $general = self::general();
        if (!$used['codes']) {
            return $general;
        }

        $options = ['options_id = 0'];
        foreach ($attributes as $attribute) {
            $option = (int)($attribute['option_id'] ?? 0);
            $value = (int)($attribute['value_id'] ?? 0);
            if ($option > 0 && $value > 0) {
                $options[] = '(options_id = ' . $option . ' AND options_values_id = ' . $value . ')';
            }
        }
        $categories = implode(', ', array_merge([0], $used['categories'] ? self::categoriesOf($product) : []));
        $code = $db->Execute(
            "SELECT hs_code, origin, description
               FROM " . TABLE_GLOBALPOST_CODES . "
              WHERE products_id IN (0, " . $product . ")
                AND categories_id IN (" . $categories . ")
                AND (" . implode(' OR ', $options) . ")
              ORDER BY (options_id > 0) * 3 + (products_id > 0) * 2 + (categories_id > 0) DESC, FIELD(categories_id, " . $categories . "), code_id
              LIMIT 1"
        );
        return $code->EOF ? $general : [
            'hs_code' => $code->fields['hs_code'],
            'origin' => $code->fields['origin'] ?: $general['origin'],
            'description' => $code->fields['description'],
        ];
    }

    /** @param array<int, array<string, int|string>> $codes all with the same columns */
    public static function save(array $codes): void
    {
        global $db;
        foreach (array_chunk($codes, 500) as $some) {
            $columns = array_keys($some[0]);
            $rows = [];
            foreach ($some as $code) {
                $rows[] = "('" . implode("', '", array_map(static fn($value): string => zen_db_input((string)$value), $code)) . "')";
            }
            $changes = [];
            foreach (array_intersect(['hs_code', 'origin', 'description'], $columns) as $column) {
                $changes[] = $column . ' = VALUES(' . $column . ')';
            }
            $db->Execute(
                "INSERT INTO " . TABLE_GLOBALPOST_CODES . " (" . implode(', ', $columns) . ")
                 VALUES " . implode(', ', $rows) . "
                 ON DUPLICATE KEY UPDATE " . implode(', ', $changes)
            );
        }
    }

    /** 6109.10.00 for 61091000, 6109 10 00 and the like, empty for anything that is no HS code. */
    public static function tidy(string $code): string
    {
        $digits = (string)preg_replace('/[.\s-]/', '', $code);
        if (!preg_match('/^(?!00)(?:\d\d){3,6}$/', $digits)) {
            return '';
        }
        return substr($digits, 0, 4) . '.' . implode('.', str_split(substr($digits, 4), 2));
    }

    /** @return int[] the product's own category and those above it, then the ones it is linked to */
    private static function categoriesOf(int $product): array
    {
        global $db;
        $categories = [];
        $links = $db->Execute(
            "SELECT link.categories_id
               FROM " . TABLE_PRODUCTS_TO_CATEGORIES . " link
                    INNER JOIN " . TABLE_PRODUCTS . " p ON p.products_id = link.products_id
              WHERE link.products_id = " . $product . "
              ORDER BY link.categories_id = p.master_categories_id DESC, link.categories_id"
        );
        foreach ($links as $link) {
            $above = [];
            zen_get_parent_categories($above, (int)$link['categories_id']);
            $categories = array_merge($categories, [(int)$link['categories_id']], array_map('intval', $above));
        }
        return array_values(array_unique($categories));
    }

    private static function setting(string $name): string
    {
        return defined('MODULE_SHIPPING_GLOBALPOST_' . $name) ? trim((string)constant('MODULE_SHIPPING_GLOBALPOST_' . $name)) : '';
    }
}
