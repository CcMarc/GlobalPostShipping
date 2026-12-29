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

class GlobalPostException extends Exception
{
}

/**
 * The sign-in to Stamps.com and the requests to its shipping API (SERA).
 *
 * The client secret and the tokens are stored encrypted, with a key made from the
 * database password in configure.php.
 */
class GlobalPostConnection
{
    public const LIVE = 'live';
    public const TEST = 'test';

    private const SIGN_IN_SERVER = [
        self::LIVE => 'https://signin.stampsendicia.com',
        self::TEST => 'https://signin.testing.stampsendicia.com',
    ];
    private const API_SERVER = [
        self::LIVE => 'https://api.stampsendicia.com/sera/v1/',
        self::TEST => 'https://api.testing.stampsendicia.com/sera/v1/',
    ];
    private const SIGN_IN_SECONDS = 900;
    private const PAUSE_SECONDS = 120;
    private const IDLE_SECONDS = 86400;

    private string $account;
    private array $row;
    private float $until;

    public function __construct(string $account)
    {
        $this->account = $account === self::TEST ? self::TEST : self::LIVE;
        $this->allowSeconds(20);
        $this->load();
    }

    public static function forCheckout(): self
    {
        static $connection = null;
        return $connection ??= new self(defined('MODULE_SHIPPING_GLOBALPOST_ACCOUNT') && MODULE_SHIPPING_GLOBALPOST_ACCOUNT === 'Test' ? self::TEST : self::LIVE);
    }

    public function account(): string
    {
        return $this->account;
    }

    /** Time limit for all requests from now on together. */
    public function allowSeconds(int $seconds): void
    {
        $this->until = microtime(true) + max(2, min(60, $seconds));
    }

    private function secondsLeft(): float
    {
        return max(0.5, $this->until - microtime(true));
    }

    /** A text from the shipping module's language file, which is not loaded on every page. */
    public static function text(string $name, string ...$values): string
    {
        global $languageLoader;
        if (!defined('MODULE_SHIPPING_GLOBALPOST_TEXT_TITLE')) {
            $languageLoader->loadModuleLanguageFile('globalpost.php', 'shipping');
        }
        return sprintf(constant('MODULE_SHIPPING_GLOBALPOST_TEXT_' . $name), ...$values);
    }

    public function clientId(): string
    {
        return (string)($this->row['client_id'] ?? '');
    }

    /** @return string '' (none), 'saved' or 'unreadable' (the database password has changed) */
    public function secretState(): string
    {
        if (($this->row['client_secret'] ?? '') === '') {
            return '';
        }
        return $this->secret() === '' ? 'unreadable' : 'saved';
    }

    /** An empty secret keeps the saved one. New keys end the sign-in. */
    public function saveKeys(string $clientId, string $clientSecret): void
    {
        $changed = $clientId !== $this->clientId() || $clientSecret !== '';
        $data = ['client_id' => $clientId];
        if ($clientSecret !== '') {
            $data['client_secret'] = self::seal($clientSecret);
        }
        $this->save($data);
        if ($changed) {
            $this->disconnect();
        }
    }

    public function removeKeys(): void
    {
        $this->disconnect();
        $this->save(['client_id' => '', 'client_secret' => '']);
    }

    private function secret(): string
    {
        return self::open((string)($this->row['client_secret'] ?? ''));
    }

    /** The redirect URI. It has to match the registered one to the letter, so no link rewriter may touch it. */
    public function returnAddress(): string
    {
        $own = (string)($this->row['return_address'] ?? '');
        return $own !== '' ? $own : self::defaultReturnAddress();
    }

    public static function defaultReturnAddress(): string
    {
        $base = ENABLE_SSL_CATALOG === 'true'
            ? HTTPS_CATALOG_SERVER . DIR_WS_HTTPS_CATALOG
            : HTTP_CATALOG_SERVER . DIR_WS_CATALOG;
        return $base . 'index.php?main_page=globalpost_connect';
    }

    /** An empty address goes back to the default. */
    public function saveReturnAddress(string $address): void
    {
        $this->save(['return_address' => $address === self::defaultReturnAddress() ? '' : $address]);
    }

    /** @return string the Stamps.com page to send the browser to */
    public function beginSignIn(string $backTo, string $adminName): string
    {
        if ($this->clientId() === '' || $this->secret() === '') {
            throw new GlobalPostException(self::text('KEYS_FIRST'));
        }
        $state = bin2hex(random_bytes(32));
        $this->save([
            'signin_state' => hash('sha256', $state),
            'signin_until' => time() + self::SIGN_IN_SECONDS,
            'signin_address' => $this->returnAddress(),
            'signin_back' => $backTo,
            'signin_by' => $adminName,
        ]);
        return self::SIGN_IN_SERVER[$this->account] . '/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->returnAddress(),
            'scope' => 'offline_access',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** The account that waits for this state. A state works once, for 15 minutes. */
    public static function takeSignIn(string $state): ?self
    {
        global $db;
        if (!preg_match('/^[0-9a-f]{64}$/', $state)) {
            return null;
        }
        $hash = hash('sha256', $state);
        foreach ([self::LIVE, self::TEST] as $account) {
            $connection = new self($account);
            if (!hash_equals($hash, (string)($connection->row['signin_state'] ?? ''))) {
                continue;
            }
            $db->Execute(
                "UPDATE " . TABLE_GLOBALPOST_ACCOUNTS . "
                    SET signin_state = ''
                  WHERE account = '" . $account . "'
                    AND signin_state = '" . $hash . "'"
            );
            $taken = $db->affectedRows() === 1 && (int)$connection->row['signin_until'] >= time();
            return $taken ? $connection : null;
        }
        return null;
    }

    /** The admin page that the sign-in started from. */
    public function signInBack(): string
    {
        return (string)($this->row['signin_back'] ?? '');
    }

    public function finishSignIn(string $code): void
    {
        $tokens = self::tokens($this->send([$this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => (string)$this->row['signin_address'],
        ])])[0]);
        if ($tokens['refresh_token'] === '') {
            throw new GlobalPostException(self::text('NO_REFRESH'));
        }
        $this->saveTokens($tokens + ['connected_at' => date('Y-m-d H:i:s'), 'connected_by' => (string)$this->row['signin_by'], 'store_host' => self::storeHost()]);
        $this->save(['ended_reason' => '', 'pause_until' => 0, 'signin_back' => '']);
        $this->readAccount();
    }

    public function signInFailed(string $reason): void
    {
        $this->save(['ended_reason' => mb_substr($reason, 0, 250)]);
    }

    /** Forgets the sign-in. The keys stay. */
    public function disconnect(string $reason = ''): void
    {
        $this->save([
            'access_token' => '', 'access_until' => 0, 'refresh_token' => '',
            'connected_at' => '0001-01-01 00:00:00', 'connected_by' => '', 'store_host' => '',
            'account_name' => '', 'account_details' => '',
            'signin_state' => '', 'ended_reason' => mb_substr($reason, 0, 250), 'pause_until' => 0,
        ]);
    }

    /** @return string 'connected', 'none' or 'copy' (it came with a copy of another store's database) */
    public function state(): string
    {
        if (self::open((string)($this->row['refresh_token'] ?? '')) === '') {
            return 'none';
        }
        return $this->row['store_host'] === self::storeHost() ? 'connected' : 'copy';
    }

    /** Why the last sign-in ended or failed. */
    public function endedReason(): string
    {
        return (string)($this->row['ended_reason'] ?? '');
    }

    /** @return array{name:string, since:string, by:string, details:array} */
    public function info(): array
    {
        return [
            'name' => (string)($this->row['account_name'] ?? ''),
            'since' => (string)($this->row['connected_at'] ?? ''),
            'by' => (string)($this->row['connected_by'] ?? ''),
            'details' => (array)json_decode((string)($this->row['account_details'] ?? ''), true),
        ];
    }

    /** @return array<string, string> the sender of the last label, empty before the first one */
    public function sender(): array
    {
        return (array)json_decode((string)($this->row['sender'] ?? ''), true);
    }

    public function saveSender(array $address): void
    {
        $this->save(['sender' => json_encode($address, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    }

    /** True for two minutes after Stamps.com did not answer. */
    public function isPaused(): bool
    {
        return (int)($this->row['pause_until'] ?? 0) > time();
    }

    private function readAccount(): void
    {
        try {
            $reply = $this->get('account');
        } catch (GlobalPostException $e) {
            return;
        }
        $account = (array)($reply['body']['account'] ?? $reply['body']);
        $customer = (array)($account['customer_details'] ?? []);
        $address = array_filter((array)($customer['address'] ?? $account['meter_details']['meter_address'] ?? []), static fn($value): bool => is_string($value) && $value !== '');
        $capabilities = array_values(array_filter((array)($account['capabilities'] ?? []), 'is_string'));
        if ($reply['status'] === 200) {
            $this->save([
                'account_name' => mb_substr((string)($customer['username'] ?? ''), 0, 190),
                'account_details' => json_encode(['address' => $address, 'capabilities' => $capabilities]),
            ]);
        }
    }

    /** @return array{status:int, body:array, error:string, ms:int} */
    public function get(string $path): array
    {
        return $this->call([['method' => 'GET', 'path' => $path, 'body' => null]])[0];
    }

    /**
     * Sends one request per body, all at once. The replies keep the order.
     *
     * @return array<int, array{status:int, body:array, error:string, ms:int}>
     */
    public function post(string $path, array $bodies): array
    {
        return $this->call(array_map(static fn(array $body): array => ['method' => 'POST', 'path' => $path, 'body' => $body], array_values($bodies)));
    }

    /**
     * A request that may count only once, such as buying a label. Sent again with the same key within a day,
     * Stamps.com repeats its first answer.
     */
    public function postOnce(string $path, array $body, string $key): array
    {
        return $this->call([['method' => 'POST', 'path' => $path, 'body' => $body, 'key' => $key]])[0];
    }

    public function put(string $path): array
    {
        return $this->call([['method' => 'PUT', 'path' => $path, 'body' => null]])[0];
    }

    /** @return string a file whose address came with an answer, or nothing. The token stays here. */
    public function download(string $address): string
    {
        $handle = curl_init($address);
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_MAXFILESIZE => 10000000,
        ] + $this->options($this->secondsLeft()));
        $file = curl_exec($handle);
        return is_string($file) && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200 ? $file : '';
    }

    private function call(array $requests): array
    {
        global $zco_notifier;
        foreach ($requests as $request) {
            $refusal = '';
            $zco_notifier->notify('NOTIFY_GLOBALPOST_REQUEST', ['method' => $request['method'], 'path' => $request['path']], $refusal);
            if ($refusal !== '') {
                throw new GlobalPostException($refusal);
            }
        }
        $token = $this->accessToken();
        $build = fn(array $request, string $token): array => [
            'method' => $request['method'],
            'url' => self::API_SERVER[$this->account] . $request['path'],
            'body' => $request['body'],
            'headers' => array_merge(
                ['Authorization: Bearer ' . $token],
                $request['method'] === 'POST' ? ['Idempotency-Key: ' . ($request['key'] ?? self::uuid())] : []
            ),
        ];
        $replies = $this->send(array_map(static fn(array $r): array => $build($r, $token), $requests));

        $refused = array_filter($replies, static fn(array $reply): bool => $reply['status'] === 401);
        if ($refused) {
            $token = $this->accessToken($token);
            $again = $this->send(array_map(static fn(int $i): array => $build($requests[$i], $token), array_keys($refused)));
            $replies = array_combine(array_keys($refused), $again) + $replies;
            ksort($replies);
        }

        // Trouble with a label is no reason to stop asking for prices at checkout.
        if (strncmp($requests[0]['path'], 'rates', 5) === 0) {
            $down = array_filter($replies, static fn(array $reply): bool => $reply['status'] === 0 || $reply['status'] === 429 || $reply['status'] >= 500);
            if ($down) {
                $this->save(['pause_until' => time() + self::PAUSE_SECONDS]);
            } elseif ((int)($this->row['pause_until'] ?? 0) > 0) {
                $this->save(['pause_until' => 0]);
            }
        }
        return $replies;
    }

    /** @param string $refused a token that Stamps.com just turned down */
    private function accessToken(string $refused = ''): string
    {
        $current = fn(): string => (int)($this->row['access_until'] ?? 0) > time() + 60 ? self::open((string)$this->row['access_token']) : '';
        $token = $current();
        if ($token !== '' && $token !== $refused) {
            return $token;
        }
        if ($this->state() !== 'connected') {
            throw new GlobalPostException(self::text('NOT_SIGNED_IN'));
        }

        // One renewal at a time, because a refresh token may work only once.
        $alone = $this->lock();
        try {
            $this->load();
            $token = $current();
            if ($token !== '' && $token !== $refused) {
                return $token;
            }
            if (!$alone) {
                throw new GlobalPostException(self::text('RENEWING'));
            }
            return $this->renew();
        } finally {
            $this->unlock();
        }
    }

    private function lock(): bool
    {
        global $db;
        return (int)$db->ExecuteNoCache("SELECT GET_LOCK('" . $this->lockName() . "', " . (int)ceil($this->secondsLeft()) . ") AS taken")->fields['taken'] === 1;
    }

    private function unlock(): void
    {
        global $db;
        $db->ExecuteNoCache("SELECT RELEASE_LOCK('" . $this->lockName() . "') AS released");
    }

    private function lockName(): string
    {
        return 'globalpost_' . substr(md5(DB_DATABASE . DB_PREFIX . $this->account), 0, 24);
    }

    /** @return string the new access token */
    private function renew(): string
    {
        $request = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => self::open((string)$this->row['refresh_token'])]);
        // Stamps.com can have used up the refresh token before its answer is here. So a slow answer is not given up:
        // PHP waits for it once the page is sent. Without PHP-FPM the browser waits along, so only for a moment.
        $seconds = function_exists('fastcgi_finish_request') ? 10 : 5;
        [$multi, $handles] = $this->start([$request], max($seconds, $this->secondsLeft()));
        if (!self::wait($multi, $this->until)) {
            return $this->takeRenewal(self::replies($multi, $handles)[0]);
        }

        $this->lock();
        register_shutdown_function(function () use ($multi, $handles): void {
            ignore_user_abort(true);
            session_write_close();
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            self::wait($multi);
            try {
                $this->takeRenewal(self::replies($multi, $handles)[0]);
            } catch (GlobalPostException $e) {
                return;
            } finally {
                $this->unlock();
            }
        });
        $this->save(['pause_until' => time() + $seconds]);
        throw new GlobalPostException(self::text('RENEWING'));
    }

    private function takeRenewal(array $reply): string
    {
        try {
            $tokens = self::tokens($reply);
            $this->saveTokens($tokens + ['pause_until' => 0]);
            return $tokens['access_token'];
        } catch (GlobalPostException $e) {
            if (in_array($reply['status'], [400, 401, 403], true)) {
                $this->disconnect($e->getMessage());
                $this->tellOwner($e->getMessage());
            } else {
                $this->save(['pause_until' => time() + self::PAUSE_SECONDS]);
            }
            throw new GlobalPostException(self::text('SIGN_IN_FAILED', $e->getMessage()));
        }
    }

    /** Renews a sign-in that was idle for a day, so that it does not run out unused. */
    public static function keepAlive(): void
    {
        foreach ([self::LIVE, self::TEST] as $account) {
            $connection = new self($account);
            if ($connection->state() !== 'connected' || $connection->isPaused() || (int)$connection->row['access_until'] > time() - self::IDLE_SECONDS) {
                continue;
            }
            $connection->allowSeconds(4);
            try {
                $connection->accessToken();
            } catch (GlobalPostException $e) {
                continue;
            }
        }
    }

    private function tokenRequest(array $fields): array
    {
        return [
            'method' => 'POST',
            'url' => self::SIGN_IN_SERVER[$this->account] . '/oauth/token',
            'headers' => [],
            'body' => ['client_id' => $this->clientId(), 'client_secret' => $this->secret()] + $fields,
        ];
    }

    /** @return array{access_token:string, refresh_token:string, expires_in:int} */
    private static function tokens(array $reply): array
    {
        $token = (string)($reply['body']['access_token'] ?? '');
        if ($reply['status'] !== 200 || $token === '') {
            throw new GlobalPostException($reply['error'] !== '' ? $reply['error'] : 'HTTP ' . $reply['status']);
        }
        return [
            'access_token' => $token,
            'refresh_token' => (string)($reply['body']['refresh_token'] ?? ''),
            'expires_in' => max(60, (int)($reply['body']['expires_in'] ?? 600)),
        ];
    }

    private function saveTokens(array $tokens): void
    {
        $data = [
            'access_token' => self::seal($tokens['access_token']),
            'access_until' => time() + $tokens['expires_in'],
        ];
        if ($tokens['refresh_token'] !== '') {
            $data['refresh_token'] = self::seal($tokens['refresh_token']);
        }
        $this->save($data + array_diff_key($tokens, ['access_token' => 1, 'refresh_token' => 1, 'expires_in' => 1]));
    }

    private function tellOwner(string $reason): void
    {
        if (!defined('MODULE_SHIPPING_GLOBALPOST_NOTICE') || MODULE_SHIPPING_GLOBALPOST_NOTICE !== 'True' || !function_exists('zen_mail')) {
            return;
        }
        $text = self::text('NOTICE', self::text($this->account === self::TEST ? 'TEST_ACCOUNT' : 'LIVE_ACCOUNT'), $reason);
        zen_mail(STORE_NAME, STORE_OWNER_EMAIL_ADDRESS, self::text('NOTICE_SUBJECT'), $text, STORE_NAME, EMAIL_FROM, ['EMAIL_MESSAGE_HTML' => nl2br(zen_output_string_protected($text), false)], 'globalpost_notice');
    }

    /** @return array<int, array{status:int, body:array, error:string, ms:int}> */
    private function send(array $requests): array
    {
        [$multi, $handles] = $this->start($requests, $this->secondsLeft());
        self::wait($multi);
        return self::replies($multi, $handles);
    }

    /** @return array{0:CurlMultiHandle, 1:CurlHandle[]} */
    private function start(array $requests, float $seconds): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($requests as $i => $request) {
            $headers = array_merge($request['headers'], ['Accept: application/json']);
            $handle = curl_init($request['url']);
            $options = $this->options($seconds);
            if ($request['method'] === 'POST') {
                $headers[] = 'Content-Type: application/json';
                $options[CURLOPT_POST] = true;
                $options[CURLOPT_POSTFIELDS] = json_encode($request['body'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
            } elseif ($request['method'] !== 'GET') {
                $options[CURLOPT_CUSTOMREQUEST] = $request['method'];
            }
            $options[CURLOPT_HTTPHEADER] = $headers;
            curl_setopt_array($handle, $options);
            curl_multi_add_handle($multi, $handle);
            $handles[$i] = $handle;
        }
        return [$multi, $handles];
    }

    private function options(float $seconds): array
    {
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => (int)ceil($this->secondsLeft() * 1000),
            CURLOPT_TIMEOUT_MS => (int)ceil($seconds * 1000),
            CURLOPT_USERAGENT => 'Zen Cart GlobalPostShipping',
        ];
        if (defined('CURL_PROXY_REQUIRED') && CURL_PROXY_REQUIRED === 'True') {
            $options[CURLOPT_HTTPPROXYTUNNEL] = !defined('CURL_PROXY_TUNNEL_FLAG') || strtoupper((string)CURL_PROXY_TUNNEL_FLAG) !== 'FALSE';
            $options[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
            $options[CURLOPT_PROXY] = CURL_PROXY_SERVER_DETAILS;
        }
        return $options;
    }

    /** @return bool whether a request is still under way */
    private static function wait(CurlMultiHandle $multi, float $until = INF): bool
    {
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, max(0.0, min(1.0, $until - microtime(true))));
            }
        } while ($running && $status === CURLM_OK && microtime(true) < $until);
        return $running > 0;
    }

    private static function replies(CurlMultiHandle $multi, array $handles): array
    {
        $failed = [];
        while ($done = curl_multi_info_read($multi)) {
            if ($done['result'] !== CURLE_OK) {
                $failed[spl_object_id($done['handle'])] = curl_error($done['handle']) ?: (string)curl_strerror($done['result']);
            }
        }
        $replies = [];
        foreach ($handles as $i => $handle) {
            $error = $failed[spl_object_id($handle)] ?? '';
            $code = $error !== '' ? 0 : (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $text = $error !== '' ? '' : (string)curl_multi_getcontent($handle);
            $body = json_decode($text, true);
            if ($error !== '') {
                $error = self::text('NO_ANSWER', $error);
            } elseif (!is_array($body) && ($text !== '' || $code >= 300)) {
                $error = self::text('BAD_ANSWER');
            } elseif ($code >= 400) {
                $error = self::errorText($body);
            }
            $replies[$i] = [
                'status' => $code,
                'body' => is_array($body) ? $body : [],
                'error' => $error,
                'ms' => (int)round(curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000),
            ];
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);
        return $replies;
    }

    private static function errorText(array $body): string
    {
        $texts = [];
        foreach ((array)($body['errors'] ?? []) as $error) {
            $text = is_array($error) ? ($error['error_message'] ?? $error['message'] ?? $error['description'] ?? '') : $error;
            $code = is_array($error) ? ($error['error_code'] ?? $error['code'] ?? '') : '';
            if (is_string($text) && $text !== '') {
                $text = trim(preg_replace('/^Encountered exception when calling GPAPI to get rates: |\s*Check your shipment details to ensure they are accurate and try again\.|\s*Account exception\s*$/', '', $text));
                $texts[] = trim($code . ' ' . $text);
            }
        }
        foreach (['error_description', 'message', 'error_message', 'error'] as $key) {
            if ($texts === [] && is_string($body[$key] ?? null) && $body[$key] !== '') {
                $texts[] = $body[$key];
            }
        }
        return mb_substr(implode(' ', $texts), 0, 400);
    }

    private function load(): void
    {
        global $db;
        $row = $db->ExecuteNoCache("SELECT * FROM " . TABLE_GLOBALPOST_ACCOUNTS . " WHERE account = '" . $this->account . "' LIMIT 1");
        $this->row = $row->EOF ? [] : $row->fields;
    }

    private function save(array $data): void
    {
        global $db;
        if ($this->row === []) {
            $db->Execute("INSERT IGNORE INTO " . TABLE_GLOBALPOST_ACCOUNTS . " (account) VALUES ('" . $this->account . "')");
            $this->load();
        }
        $columns = [];
        foreach ($data as $column => $value) {
            $columns[] = $column . " = '" . zen_db_input((string)$value) . "'";
        }
        $db->Execute("UPDATE " . TABLE_GLOBALPOST_ACCOUNTS . " SET " . implode(', ', $columns) . " WHERE account = '" . $this->account . "'");
        $this->row = array_merge($this->row, $data);
    }

    /** The store's host name, the same in catalog and admin. */
    private static function storeHost(): string
    {
        $address = IS_ADMIN_FLAG === true && defined('HTTP_CATALOG_SERVER') ? HTTP_CATALOG_SERVER : HTTP_SERVER;
        return preg_replace('/^www\./', '', strtolower((string)parse_url($address, PHP_URL_HOST)));
    }

    private static function cipherKey(): string
    {
        return hash_hkdf('sha256', DB_SERVER_PASSWORD . "\n" . DB_DATABASE, 32, 'GlobalPostShipping');
    }

    private static function seal(string $plain): string
    {
        $iv = random_bytes(12);
        $sealed = openssl_encrypt($plain, 'aes-256-gcm', self::cipherKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return bin2hex($iv . $tag . $sealed);
    }

    private static function open(string $sealed): string
    {
        $raw = ctype_xdigit($sealed) && strlen($sealed) % 2 === 0 ? (string)hex2bin($sealed) : '';
        if (strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::cipherKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    /** A key for a request, a random UUID. */
    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
