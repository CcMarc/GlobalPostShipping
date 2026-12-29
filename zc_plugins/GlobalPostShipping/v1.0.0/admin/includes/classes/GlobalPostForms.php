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

require_once __DIR__ . '/GlobalPostPaper.php';

/**
 * SCAN forms, one barcode for all packages of a day.
 *
 * Stamps.com itself collects the labels: every one on the account with this ship date and ZIP code that is not on a
 * form yet. It gives a form only once, so a copy stays here for another print.
 */
class GlobalPostForms extends GlobalPostPaper
{
    protected const TABLE = TABLE_GLOBALPOST_FORMS;
    protected const ID = 'form_id';
    private const KEEP_DAYS = 30;
    /** Below what every database takes in one go. */
    private const COPY_BYTES = 700000;

    /** @return array<string, string> the address of the last form when it had one of its own, otherwise the one on the labels */
    public static function from(GlobalPostConnection $connection): array
    {
        global $db;
        $last = $db->Execute("SELECT sender FROM " . self::TABLE . " WHERE account = '" . $connection->account() . "' AND state = '" . self::MADE . "' ORDER BY form_id DESC LIMIT 1");
        return ($last->EOF ? [] : (array)json_decode((string)$last->fields['sender'], true)) ?: self::labelSender($connection);
    }

    private static function labelSender(GlobalPostConnection $connection): array
    {
        return array_diff_key(self::sender($connection), ['phone' => 1, 'email' => 1, 'country_code' => 1]);
    }

    /**
     * Makes the form for a day. The key stands for this one form: after a double click or a lost answer, the same key
     * gives the same form again.
     *
     * @return array{form:array, documents:array}
     */
    public static function make(GlobalPostConnection $connection, string $shipDate, array $from, string $key): array
    {
        global $db;
        $day = DateTime::createFromFormat('!Y-m-d', $shipDate);
        if ($day === false || $day->format('Y-m-d') !== $shipDate || $day < new DateTime('today')) {
            throw new GlobalPostException(GLOBALPOST_MISSING_DATE);
        }
        $from = array_filter(array_map(static fn($value): string => mb_substr(trim((string)$value), 0, 100), $from), static fn(string $value): bool => $value !== '');
        if (($from['name'] ?? $from['company_name'] ?? '') === '' || !isset($from['address_line1'], $from['city'], $from['state_province']) || !preg_match('/^\d{5}(-?\d{4})?$/', $from['postal_code'] ?? '') || !self::isKey($key)) {
            throw new GlobalPostException(GLOBALPOST_MISSING_FROM);
        }
        $account = $connection->account();
        self::lock('forms ' . $account);
        try {
            $form = self::find("request_key = '" . $key . "'");
            if ($form !== null) {
                return $form['state'] === self::ASKED ? self::send($connection, $form, false) : ['form' => $form, 'documents' => self::copyOf($form)];
            }
            $db->Execute("DELETE FROM " . self::TABLE . " WHERE date_added < '" . self::oldest() . "'");
            zen_db_perform(self::TABLE, [
                'account' => $account,
                'state' => self::ASKED,
                'date_added' => 'now()',
                'made_by' => mb_substr((string)zen_get_admin_name(), 0, 64),
                'ship_date' => $shipDate,
                'sender' => $from == self::labelSender($connection) ? '' : self::json($from),
                'request_key' => $key,
                'request' => self::json([
                    'carrier' => 'usps',
                    'ship_date' => $shipDate,
                    'from_address' => $from + ['country_code' => 'US'],
                    'label_options' => ['label_format' => 'pdf', 'print_instructions' => false],
                ]),
            ]);
            return self::send($connection, self::find("request_key = '" . $key . "'"), true);
        } finally {
            self::unlock('forms ' . $account);
        }
    }

    /** Asks again for a form whose answer was lost. */
    public static function askAgain(GlobalPostConnection $connection, int $formId): array
    {
        self::lock('forms ' . $connection->account());
        try {
            $form = self::find('form_id = ' . $formId);
            if ($form === null || ($form['state'] === self::ASKED && !self::canAskAgain($form))) {
                throw new GlobalPostException(GLOBALPOST_TOO_LATE);
            }
            return $form['state'] === self::ASKED ? self::send($connection, $form, false) : ['form' => $form, 'documents' => self::copyOf($form)];
        } finally {
            self::unlock('forms ' . $connection->account());
        }
    }

    private static function send(GlobalPostConnection $connection, array $form, bool $first): array
    {
        $reply = self::request($connection, 'manifests', $form, (array)json_decode((string)$form['request'], true), $first);
        $documents = self::documents($reply, ['labels' => GLOBALPOST_DOCUMENT_LABEL], false);
        if ($documents === []) {
            self::forget($form);
            throw new GlobalPostException(GLOBALPOST_NOTHING);
        }
        $form = [
            'state' => self::MADE,
            'request' => '',
            'stamps_id' => mb_substr((string)($reply['body']['manifest_id'] ?? ''), 0, 64),
            'packages' => (int)($reply['body']['number_of_items_in_manifest'] ?? 0),
            // The addresses first: if the page is cut off during the download, the form is not lost.
            'documents' => self::copy($documents),
        ] + $form;
        self::save($form, ['state', 'request', 'stamps_id', 'packages', 'documents']);
        $connection->allowSeconds(20);
        $documents = array_map(static function (array $document) use ($connection): array {
            $file = isset($document['address']) ? $connection->download($document['address']) : '';
            return self::isPdf($file) ? ['name' => $document['name'], 'type' => 'application/pdf', 'data' => base64_encode($file)] : $document;
        }, $documents);
        $copy = self::copy($documents);
        if ($copy !== '') {
            self::save(['documents' => $copy] + $form, ['documents']);
        }
        return ['form' => $form, 'documents' => $documents];
    }

    /** What is kept of the files, nothing when they are too big. */
    private static function copy(array $documents): string
    {
        $copy = self::json($documents);
        return strlen($copy) <= self::COPY_BYTES ? $copy : '';
    }

    private static function save(array $form, array $columns): void
    {
        zen_db_perform(self::TABLE, array_intersect_key($form, array_flip($columns)), 'update', 'form_id = ' . (int)$form['form_id']);
    }

    private static function json(array $data): string
    {
        return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** The form once more, from the copy. */
    public static function copyOf(array $form): array
    {
        return (array)json_decode((string)$form['documents'], true);
    }

    private static function oldest(): string
    {
        return date('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400);
    }

    /** @return array[] the forms of the last 30 days, the latest first, without their copies */
    public static function recent(): array
    {
        global $db;
        $forms = [];
        foreach ($db->Execute("SELECT form_id, account, state, date_added, made_by, ship_date, packages FROM " . self::TABLE . " WHERE date_added >= '" . self::oldest() . "' ORDER BY form_id DESC") as $form) {
            $forms[] = $form;
        }
        return $forms;
    }

    /** @return array<string, array<string, string>> when the last form was made, by account and ship date */
    public static function lastByDay(): array
    {
        global $db;
        $made = [];
        foreach ($db->Execute("SELECT account, ship_date, MAX(date_added) AS made FROM " . self::TABLE . " WHERE state = '" . self::MADE . "' GROUP BY account, ship_date") as $day) {
            $made[$day['account']][$day['ship_date']] = $day['made'];
        }
        return $made;
    }
}
