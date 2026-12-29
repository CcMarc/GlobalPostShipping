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

require_once __DIR__ . '/GlobalPostRates.php';

/** Stamps.com said no. */
class GlobalPostRefused extends GlobalPostException
{
}

/** Stamps.com did not say whether it made the label or the form. */
class GlobalPostUnanswered extends GlobalPostException
{
}

/**
 * What Stamps.com makes once for a request: a label or a SCAN form.
 *
 * Each has a line in a table, from before the request goes out. So an answer that got lost can be asked for again.
 */
abstract class GlobalPostPaper
{
    /** The states of a line: Stamps.com has been asked, it has made it. */
    public const ASKED = 'asked';
    public const MADE = 'made';

    protected const TABLE = '';
    protected const ID = '';
    /** The text for one that is being made by somebody else. */
    protected const WAIT = '';
    protected const WAIT_SECONDS = 45;
    /** Stamps.com repeats its answer to a request for a day. */
    private const REPEAT_SECONDS = 82800;

    public static function find(string $where): ?array
    {
        global $db;
        $line = $db->ExecuteNoCache("SELECT * FROM " . static::TABLE . " WHERE " . $where . " LIMIT 1");
        return $line->EOF ? null : $line->fields;
    }

    public static function canAskAgain(array $line): bool
    {
        return $line['state'] === self::ASKED && strtotime($line['date_added']) > time() - self::REPEAT_SECONDS;
    }

    /** Only a line that nothing came of. */
    public static function forget(array $line): void
    {
        global $db;
        $db->Execute("DELETE FROM " . static::TABLE . " WHERE " . static::ID . " = " . (int)$line[static::ID] . " AND state = '" . self::ASKED . "'");
    }

    protected static function isKey(string $key): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $key) === 1;
    }

    /** The one of the last label, otherwise the address of the Stamps.com account. */
    protected static function sender(GlobalPostConnection $connection): array
    {
        $sender = $connection->sender() ?: GlobalPostRates::sender($connection);
        $phone = defined('STORE_TELEPHONE_CUSTSERVICE') ? trim((string)STORE_TELEPHONE_CUSTSERVICE) : '';
        return $sender + ($phone !== '' ? ['phone' => $phone] : []);
    }

    /**
     * Sends the request of a line. When Stamps.com refuses it, the line goes. When it stays silent, the line stays.
     *
     * @param bool $first whether this is the first time that Stamps.com gets this request
     * @param string $made the part of the answer that has to be there, or any
     */
    protected static function request(GlobalPostConnection $connection, string $path, array $line, array $body, bool $first, string $made = ''): array
    {
        $connection->allowSeconds(self::WAIT_SECONDS);
        ignore_user_abort(true);
        try {
            $reply = $connection->postOnce($path, $body, $line['request_key']);
        } catch (GlobalPostException $e) {
            // Nothing went out this time.
            if (!$first) {
                throw new GlobalPostUnanswered($e->getMessage());
            }
            static::forget($line);
            throw $e;
        }
        if (in_array($reply['status'], [200, 201], true) && ($made === '' ? $reply['body'] !== [] : !empty($reply['body'][$made]))) {
            return $reply;
        }
        $refused = $reply['status'] >= 400 && $reply['status'] < 500 && !in_array($reply['status'], [408, 409, 425, 429], true);
        if ($refused && ($first || !in_array($reply['status'], [401, 403], true))) {
            static::forget($line);
            throw new GlobalPostRefused(GlobalPostConnection::text('REFUSED', $reply['error']));
        }
        throw new GlobalPostUnanswered($reply['error'] !== '' ? $reply['error'] : GlobalPostConnection::text('BAD_ANSWER'));
    }

    /**
     * The files in an answer. Each comes in base64 or as an address.
     *
     * @param array<string, string> $names the parts of the answer that hold files, and what to call them
     * @return array<int, array{name:string, type:string, data:string}|array{name:string, address:string}>
     */
    protected static function documents(array $reply, array $names, bool $needed = true): array
    {
        $documents = [];
        foreach ($names as $part => $name) {
            foreach ((array)($reply['body'][$part] ?? []) as $document) {
                $document = array_filter((array)$document, 'is_string');
                foreach ($document as $value) {
                    if (self::isPdf((string)base64_decode($value, true))) {
                        $documents[] = ['name' => $name, 'type' => 'application/pdf', 'data' => $value];
                        continue 2;
                    }
                }
                if (strncmp($document['href'] ?? '', 'https://', 8) === 0) {
                    $documents[] = ['name' => $name, 'address' => $document['href']];
                }
            }
        }
        if ($documents === [] && $needed) {
            throw new GlobalPostRefused(GlobalPostConnection::text('REFUSED', $reply['error'] !== '' ? $reply['error'] : GlobalPostConnection::text('BAD_ANSWER')));
        }
        return $documents;
    }

    protected static function isPdf(string $file): bool
    {
        return strncmp($file, '%PDF', 4) === 0;
    }

    /** @param string $what a box of an order, or the forms of an account */
    protected static function lock(string $what): void
    {
        global $db;
        if ((int)$db->ExecuteNoCache("SELECT GET_LOCK('" . self::lockName($what) . "', " . (self::WAIT_SECONDS + 10) . ") AS taken")->fields['taken'] !== 1) {
            throw new GlobalPostUnanswered(GlobalPostConnection::text(static::WAIT));
        }
    }

    protected static function unlock(string $what): void
    {
        global $db;
        $db->ExecuteNoCache("SELECT RELEASE_LOCK('" . self::lockName($what) . "') AS released");
    }

    private static function lockName(string $what): string
    {
        return 'globalpost_label_' . substr(md5(DB_DATABASE . DB_PREFIX . $what), 0, 24);
    }
}
