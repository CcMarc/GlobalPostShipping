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
 * The countries that GlobalPost Plus delivers to with duties and taxes included, and the ones the store owner
 * has disabled.
 *
 * The list starts with the ones known to have it. Any other country is asked for when a customer from there checks
 * out, and joins the list when the price includes the duties. If it does not, it is asked for again after a week.
 */
class GlobalPostCountries
{
    /** The European Union without Slovakia, Canada, Hong Kong, Israel and New Zealand. */
    public const NAMED = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI',
        'CA', 'HK', 'IL', 'NZ',
    ];

    private const ASK_AGAIN_DAYS = 7;

    /** One refusal can come from the box. A country leaves the list after refusals on this many days without a price in between. */
    private const REFUSED_DAYS = 5;

    private static array $learned = [];
    private static ?array $disabled = null;

    /** @return string[] two-letter codes */
    public static function included(string $account): array
    {
        $learned = self::learned($account);
        $all = array_unique(array_merge(self::NAMED, array_keys($learned)));
        return array_values(array_filter($all, static fn(string $country): bool => $learned[$country]['duties'] ?? true));
    }

    /** @return string[] the ones on the list that checkout sells to */
    public static function offered(string $account): array
    {
        return array_values(array_diff(self::included($account), self::disabled()));
    }

    /** @return array<string, array> the countries that joined the list, by code, as in learned() */
    public static function joined(string $account): array
    {
        return array_diff_key(array_filter(self::learned($account), static fn(array $about): bool => $about['duties']), array_flip(self::NAMED));
    }

    /** How many joined since the store owner last looked at the list. */
    public static function unseen(string $account): int
    {
        return count(array_filter(self::joined($account), static fn(array $about): bool => !$about['seen']));
    }

    public static function markSeen(string $account): void
    {
        global $db;
        if (self::unseen($account) > 0) {
            $db->Execute("UPDATE " . TABLE_GLOBALPOST_COUNTRIES . " SET seen = 1 WHERE account = '" . zen_db_input($account) . "' AND duties = 1");
            unset(self::$learned[$account]);
        }
    }

    /** @return string[] countries that get no GlobalPost at all, whatever the account */
    public static function disabled(): array
    {
        global $db;
        if (self::$disabled === null) {
            self::$disabled = [];
            foreach ($db->ExecuteNoCache("SELECT country FROM " . TABLE_GLOBALPOST_DISABLED) as $row) {
                self::$disabled[] = $row['country'];
            }
        }
        return self::$disabled;
    }

    /** @param string[] $countries two-letter codes */
    public static function setActive(array $countries, bool $active): void
    {
        global $db;
        $countries = preg_grep('/^[A-Z]{2}$/', $countries);
        if ($countries === []) {
            return;
        }
        $db->Execute(
            $active
                ? "DELETE FROM " . TABLE_GLOBALPOST_DISABLED . " WHERE country IN ('" . implode("', '", $countries) . "')"
                : "INSERT IGNORE INTO " . TABLE_GLOBALPOST_DISABLED . " (country) VALUES ('" . implode("'), ('", $countries) . "')"
        );
        self::$disabled = null;
    }

    public static function isWorthAsking(string $account, string $country): bool
    {
        $known = self::learned($account)[$country] ?? null;
        return $known === null || $known['duties'] || $known['days'] >= self::ASK_AGAIN_DAYS;
    }

    /** Takes in what Stamps.com answered: a price with duties, or none for this country. */
    public static function learn(string $account, string $country, bool $duties): void
    {
        global $db;
        $known = self::learned($account)[$country] ?? ['refused' => 0, 'days' => 1];
        $included = in_array($country, self::included($account), true);
        if ($duties && $included && $known['refused'] === 0) {
            return;
        }
        $refused = $duties ? 0 : $known['refused'] + ($known['refused'] === 0 || $known['days'] > 0 ? 1 : 0);
        $stays = $duties || ($included && $refused < self::REFUSED_DAYS) ? 1 : 0;
        $db->Execute(
            "INSERT INTO " . TABLE_GLOBALPOST_COUNTRIES . " (account, country, duties, refused, date_asked, date_added)
             VALUES ('" . zen_db_input($account) . "', '" . zen_db_input($country) . "', " . $stays . ", " . $refused . ", now(), now())
             ON DUPLICATE KEY UPDATE
                date_added = IF(duties < " . $stays . ", now(), date_added), seen = IF(duties < " . $stays . ", 0, seen),
                duties = " . $stays . ", refused = " . $refused . ", date_asked = now()"
        );
        unset(self::$learned[$account]);
    }

    /** @return array<string, array{duties:bool, refused:int, days:int, since:string, asked:string, seen:bool}> what Stamps.com answered, by country */
    public static function learned(string $account): array
    {
        global $db;
        if (!isset(self::$learned[$account])) {
            self::$learned[$account] = [];
            $rows = $db->ExecuteNoCache("SELECT country, duties, refused, seen, date_added, date_asked, DATEDIFF(now(), date_asked) AS days FROM " . TABLE_GLOBALPOST_COUNTRIES . " WHERE account = '" . zen_db_input($account) . "' ORDER BY country");
            foreach ($rows as $row) {
                self::$learned[$account][$row['country']] = [
                    'duties' => (int)$row['duties'] === 1,
                    'refused' => (int)$row['refused'],
                    'days' => (int)$row['days'],
                    'since' => (string)$row['date_added'],
                    'asked' => (string)$row['date_asked'],
                    'seen' => (int)$row['seen'] === 1,
                ];
            }
        }
        return self::$learned[$account];
    }
}
