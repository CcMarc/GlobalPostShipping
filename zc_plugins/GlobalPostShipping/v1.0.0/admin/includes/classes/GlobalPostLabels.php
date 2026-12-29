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

require_once dirname(__DIR__, 3) . '/catalog/includes/classes/GlobalPostRates.php';

/** Stamps.com did not say whether it made the label. */
class GlobalPostUnanswered extends GlobalPostException
{
}

/**
 * GlobalPost labels for the store's orders.
 *
 * The label itself is not stored. It goes to the browser, and Stamps.com gives it again for another print.
 */
class GlobalPostLabels
{
    /** The states of a label: Stamps.com has been asked for it, it is made, it is voided. */
    public const ASKED = 'asked';
    public const MADE = 'made';
    public const VOID = 'void';

    public const CONTENTS = ['merchandise', 'gift', 'sample', 'documents', 'returned_goods', 'other'];
    public const UNDELIVERED = ['return_to_sender', 'treat_as_abandoned'];

    /** Codes of exceptions: the price is another one now, the box has a label. */
    public const NEW_PRICE = 1;
    public const HAS_LABEL = 2;

    private const MAX_POUNDS = 70;
    private const WAIT_SECONDS = 45;
    private const PRICE_SECONDS = 1800;
    /** Stamps.com repeats its answer to a request for a day. */
    private const REPEAT_SECONDS = 82800;

    /** What the form starts with for one box of an order. */
    public static function draft(GlobalPostConnection $connection, object $order, int $number): array
    {
        global $zco_notifier;
        $ordersId = (int)$order->info['order_id'];
        $to = is_array($order->delivery) ? $order->delivery : [];
        $rate = GlobalPostRates::dollarRate();
        $lines = GlobalPostRates::goods($order, $rate);
        [$service, $boxes, $changed] = self::boxes($order, $ordersId, array_sum(array_column($lines, 'weight')));
        $box = $boxes[$number - 1] ?? $boxes[0];
        $draft = [
            'number' => $number,
            'boxes' => count($boxes),
            'changed' => $changed,
            'service' => $service,
            'reference' => (string)$ordersId,
            'to' => array_map(static fn($value): string => trim(htmlspecialchars_decode((string)$value)), [
                'name' => $to['name'] ?? '',
                'company_name' => $to['company'] ?? '',
                'address_line1' => $to['street_address'] ?? '',
                'address_line2' => $to['suburb'] ?? '',
                'city' => $to['city'] ?? '',
                'state_province' => $to === [] ? '' : self::province($to),
                'postal_code' => $to['postcode'] ?? '',
                'country_code' => $to['country']['iso_code_2'] ?? '',
                'phone' => $to['telephone'] ?? $order->customer['telephone'] ?? '',
                'email' => $order->customer['email_address'] ?? '',
            ]),
            'from' => self::sender($connection),
            'box' => $box,
            'goods' => self::goods($lines, $rate > 0, $box, $boxes),
        ];
        $zco_notifier->notify('NOTIFY_GLOBALPOST_LABEL_DRAFT', $order, $draft);
        return $draft;
    }

    /**
     * @param float $goods what the goods weigh, in pounds
     * @return array{0:string, 1:array, 2:bool} the service that the customer paid for, the boxes in pounds and inches,
     *     and whether the goods are other ones than at checkout
     */
    private static function boxes(object $order, int $ordersId, float $goods): array
    {
        global $db;
        $kept = $db->Execute("SELECT service, goods_weight, boxes FROM " . TABLE_GLOBALPOST_ORDERS . " WHERE orders_id = " . $ordersId);
        $service = $kept->EOF ? '' : $kept->fields['service'];
        $changed = !$kept->EOF && abs($goods - (float)$kept->fields['goods_weight']) > 0.01;
        $boxes = $kept->EOF || $changed ? [] : array_values((array)json_decode((string)$kept->fields['boxes'], true));
        $method = (string)($order->info['shipping_method'] ?? '');
        if ($service === '' && ($order->info['shipping_module_code'] ?? '') === 'globalpost') {
            foreach (array_keys(GlobalPostRates::SERVICES) as $known) {
                $service = stripos($method, $known) !== false ? $known : $service;
            }
        } elseif ($service === '' && preg_match('/\bduties\b[^()]*\bincluded\b/i', $method) && !preg_match('/\bnot included\b/i', $method)) {
            // Paid to another carrier, but the customer expects nothing to pay at the door.
            $service = 'plus';
        }
        if ($boxes === []) {
            $toPounds = defined('SHIPPING_WEIGHT_UNITS') && SHIPPING_WEIGHT_UNITS === 'kgs' ? GlobalPostRates::POUNDS_PER_KILOGRAM : 1.0;
            $toInches = GlobalPostRates::storeUsesCentimeters() ? 1 / GlobalPostRates::CM_PER_INCH : 1.0;
            [$length, $width, $height] = GlobalPostRates::boxSize();
            $boxes[] = ['weight' => max($goods, (float)($order->info['order_weight'] ?? 0) * $toPounds), 'length' => $length * $toInches, 'width' => $width * $toInches, 'height' => $height * $toInches];
        }
        return [$service, $boxes, $changed];
    }

    /** The customs lines for one box. With several boxes, each takes its share by weight. */
    private static function goods(array $lines, bool $inDollars, array $box, array $boxes): array
    {
        $all = array_sum(array_column($boxes, 'weight'));
        $share = count($boxes) > 1 && $all > 0 ? $box['weight'] / $all : 1.0;
        $weight = array_sum(array_column($lines, 'weight')) * $share;
        // The goods cannot weigh more than their package.
        $fit = $weight > 0 && $box['weight'] > 0 ? min(1.0, $box['weight'] / $weight) : 1.0;
        $goods = [];
        foreach ($lines as $line) {
            $pieces = $share === 1.0 ? (float)$line['pieces'] : 1.0;
            $goods[] = [
                'description' => $pieces > 1 ? sprintf(GLOBALPOST_PIECES, $line['description'], $pieces) : $line['description'],
                'hs_code' => $line['hs_code'],
                'origin' => $line['origin'],
                'weight' => max(0.01, floor(round($line['weight'] * $share * $fit * 100, 4)) / 100),
                'value' => $inDollars ? max(0.01, round($line['value'] * $share, 2)) : 0,
            ];
        }
        return $goods;
    }

    /** The province, where it belongs in an address of that country. */
    private static function province(array $to): string
    {
        global $db;
        $format = $db->Execute("SELECT address_format FROM " . TABLE_ADDRESS_FORMAT . " WHERE address_format_id = " . (int)($to['format_id'] ?? 0));
        if (!$format->EOF && strpos($format->fields['address_format'], '$state') === false) {
            return '';
        }
        $code = (int)($to['zone_id'] ?? 0) > 0 ? (string)zen_get_zone_code((int)$to['country']['id'], (int)$to['zone_id'], '') : '';
        return $code !== '' ? $code : (string)($to['state'] ?? '');
    }

    /** The one of the last label, otherwise the address of the Stamps.com account. */
    private static function sender(GlobalPostConnection $connection): array
    {
        $sender = $connection->sender() ?: GlobalPostRates::sender($connection);
        $phone = defined('STORE_TELEPHONE_CUSTSERVICE') ? trim((string)STORE_TELEPHONE_CUSTSERVICE) : '';
        return $sender + ($phone !== '' ? ['phone' => $phone] : []);
    }

    /**
     * What the form sent, as one shipment.
     *
     * @return array{0:array, 1:string} the shipment, and what is missing in it
     */
    public static function shipment(array $form): array
    {
        $number = static fn($value): float => is_numeric($value = str_replace(',', '.', (string)$value)) ? (float)$value : 0.0;
        $address = static fn(array $fields): array => array_filter(array_map(static fn($value): string => mb_substr(trim((string)$value), 0, 100), $fields), static fn(string $value): bool => $value !== '');
        $goods = [];
        foreach ($form['goods'] as $line) {
            $line = array_map('trim', array_map('strval', $line)) + ['description' => '', 'hs_code' => '', 'origin' => '', 'weight' => '', 'value' => ''];
            if (implode('', $line) !== $line['origin']) {
                $goods[] = [
                    'description' => mb_substr($line['description'], 0, 100),
                    'hs_code' => GlobalPostCodes::tidy($line['hs_code']) ?: $line['hs_code'],
                    'origin' => strtoupper($line['origin']),
                    'weight' => $number($line['weight']),
                    'value' => $number($line['value']),
                ];
            }
        }
        $shipment = [
            'to' => $address($form['to']),
            'from' => $address($form['from']) + ['country_code' => 'US'],
            'ship_date' => $form['ship_date'],
            'boxes' => [[
                'weight' => $number($form['pounds']) + $number($form['ounces']) / 16,
                'length' => $number($form['length']),
                'width' => $number($form['width']),
                'height' => $number($form['height']),
            ]],
            'goods' => $goods,
            'customs' => [
                'contents_type' => in_array($form['contents'], self::CONTENTS, true) ? $form['contents'] : self::CONTENTS[0],
                'non_delivery_option' => in_array($form['undelivered'], self::UNDELIVERED, true) ? $form['undelivered'] : self::UNDELIVERED[0],
            ] + ($form['tax_id'] !== '' ? ['recipient_info' => ['tax_id' => mb_substr($form['tax_id'], 0, 50)]] : []),
        ];
        return [$shipment, self::missing($shipment)];
    }

    private static function missing(array $shipment): string
    {
        $country = $shipment['to']['country_code'] ?? '';
        if (!preg_match('/^[A-Z]{2}$/', $country) || in_array($country, GlobalPostRates::DOMESTIC, true)) {
            return GLOBALPOST_MISSING_COUNTRY;
        }
        if (min($shipment['boxes'][0]) <= 0 || $shipment['boxes'][0]['weight'] > self::MAX_POUNDS) {
            return GLOBALPOST_MISSING_BOX;
        }
        foreach ($shipment['goods'] as $line) {
            if ($line['description'] === '' || $line['weight'] <= 0 || $line['value'] <= 0 || !preg_match('/^[A-Z]{2}$/', $line['origin'])) {
                return GLOBALPOST_MISSING_GOODS;
            }
        }
        if ($shipment['goods'] === []) {
            return GLOBALPOST_MISSING_GOODS;
        }
        if (round(array_sum(array_column($shipment['goods'], 'weight')) - $shipment['boxes'][0]['weight'], 2) > 0) {
            return GLOBALPOST_TOO_HEAVY;
        }
        $day = DateTime::createFromFormat('!Y-m-d', $shipment['ship_date']);
        if ($day === false || $day->format('Y-m-d') !== $shipment['ship_date'] || $day < new DateTime('today')) {
            return GLOBALPOST_MISSING_DATE;
        }
        return '';
    }

    /** What a label needs on top of a price. */
    private static function missingAddress(array $shipment): string
    {
        foreach (['to' => GLOBALPOST_MISSING_TO, 'from' => GLOBALPOST_MISSING_FROM] as $side => $text) {
            $address = $shipment[$side];
            if (($address['name'] ?? $address['company_name'] ?? '') === '' || ($address['address_line1'] ?? '') === '' || ($address['city'] ?? '') === '' || ($address['phone'] ?? '') === '') {
                return $text;
            }
        }
        return !preg_match('/^\d{5}(-?\d{4})?$/', $shipment['from']['postal_code'] ?? '') || ($shipment['from']['state_province'] ?? '') === '' ? GLOBALPOST_MISSING_FROM : '';
    }

    /** The prices of all services for this shipment, as from GlobalPostRates::ask(). */
    public static function prices(GlobalPostConnection $connection, array $shipment): array
    {
        $connection->allowSeconds(20);
        $answer = GlobalPostRates::ask($connection, $shipment + ['services' => array_keys(GlobalPostRates::SERVICES)]);
        $_SESSION['globalpost_label_prices'] = array_slice(
            [self::mark($connection, $shipment) => ['until' => time() + self::PRICE_SECONDS, 'offered' => $answer['offered']]] + ($_SESSION['globalpost_label_prices'] ?? []),
            0,
            10,
            true
        );
        return $answer;
    }

    private static function mark(GlobalPostConnection $connection, array $shipment): string
    {
        return md5($connection->account() . json_encode(GlobalPostRates::requestBody($connection, $shipment, $shipment['boxes'][0])));
    }

    /** @return array<int, array{name:string, type:string, data:string}|array{name:string, address:string}> a label that is not valid for shipping and costs nothing */
    public static function sample(GlobalPostConnection $connection, array $shipment, string $service, string $reference): array
    {
        $missing = self::missingAddress($shipment);
        if ($missing !== '') {
            throw new GlobalPostException($missing);
        }
        $connection->allowSeconds(self::WAIT_SECONDS);
        $reply = $connection->postOnce('labels', self::request($connection, $shipment, $service, $reference, true), GlobalPostConnection::uuid());
        return self::documents($reply);
    }

    /**
     * Buys a label. The key stands for this one label: with the same key again, after a double click or a lost answer,
     * it is not paid for twice. A box gets only one label at a time, also from two open pages.
     *
     * @param array{orders_id:int, box:int, status:int, email:bool} $for the order, and what happens to it afterwards
     * @return array{label:array, documents:array} the documents are empty when an earlier request has made the label
     */
    public static function buy(GlobalPostConnection $connection, array $shipment, string $service, string $reference, float $shown, string $key, array $for): array
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $key) || !isset(GlobalPostRates::SERVICES[$service])) {
            throw new GlobalPostException(GLOBALPOST_MISSING_SERVICE);
        }
        $box = $for['orders_id'] . '-' . $for['box'];
        self::lock($box);
        try {
            $label = self::find("request_key = '" . $key . "'");
            if ($label !== null) {
                return $label['state'] === self::ASKED ? self::send($connection, $label, false) : ['label' => $label, 'documents' => []];
            }
            if (self::find("orders_id = " . (int)$for['orders_id'] . " AND box = " . (int)$for['box'] . " AND account = '" . $connection->account() . "' AND state != '" . self::VOID . "'") !== null) {
                throw new GlobalPostException(GLOBALPOST_HAS_LABEL, self::HAS_LABEL);
            }
            $missing = self::missingAddress($shipment);
            if ($missing !== '') {
                throw new GlobalPostException($missing);
            }
            $price = self::shownPrice($connection, $shipment, $service, $shown);
            $size = $shipment['boxes'][0];
            zen_db_perform(TABLE_GLOBALPOST_LABELS, [
                'orders_id' => $for['orders_id'],
                'box' => $for['box'],
                'account' => $connection->account(),
                'state' => self::ASKED,
                'date_added' => 'now()',
                'made_by' => mb_substr((string)zen_get_admin_name(), 0, 64),
                'ship_date' => $shipment['ship_date'],
                'country' => $shipment['to']['country_code'],
                'service' => $service,
                'weight' => round($size['weight'], 2),
                'size' => implode(' x ', array_map(static fn(string $side): string => (string)round($size[$side], 1), ['length', 'width', 'height'])),
                'goods_value' => round(array_sum(array_column($shipment['goods'], 'value')), 2),
                'cost' => $price['cost'],
                'duties' => $price['duties'] ?? 0,
                'request_key' => $key,
                'request' => (string)json_encode(
                    ['body' => self::request($connection, $shipment, $service, $reference, false), 'status' => $for['status'], 'email' => $for['email']],
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION
                ),
            ]);
            $connection->saveSender(array_diff_key($shipment['from'], ['country_code' => 1]));
            return self::send($connection, self::find("request_key = '" . $key . "'"), true);
        } finally {
            self::unlock($box);
        }
    }

    /** Asks again for a label whose answer was lost. */
    public static function askAgain(GlobalPostConnection $connection, int $labelId): array
    {
        $label = self::find('label_id = ' . $labelId);
        if ($label === null || !self::canAskAgain($label)) {
            throw new GlobalPostException(GLOBALPOST_TOO_LATE);
        }
        $box = $label['orders_id'] . '-' . $label['box'];
        self::lock($box);
        try {
            $label = self::find('label_id = ' . $labelId);
            if ($label === null) {
                throw new GlobalPostException(GLOBALPOST_NOT_MADE);
            }
            return $label['state'] === self::ASKED ? self::send($connection, $label, false) : ['label' => $label, 'documents' => []];
        } finally {
            self::unlock($box);
        }
    }

    public static function canAskAgain(array $label): bool
    {
        return $label['state'] === self::ASKED && strtotime($label['date_added']) > time() - self::REPEAT_SECONDS;
    }

    /** The price that the page showed for exactly this shipment. Any other one has to be shown first. */
    private static function shownPrice(GlobalPostConnection $connection, array $shipment, string $service, float $shown): array
    {
        $known = $_SESSION['globalpost_label_prices'][self::mark($connection, $shipment)] ?? null;
        $reason = '';
        if ($known === null || $known['until'] < time()) {
            $answer = self::prices($connection, $shipment);
            $known = $answer;
            $reason = $answer['refused'][$service] ?? '';
        }
        $price = $known['offered'][$service] ?? null;
        if ($price === null) {
            throw new GlobalPostException(sprintf(GLOBALPOST_NO_PRICE, $reason));
        }
        if (abs($price['cost'] - $shown) >= 0.005) {
            throw new GlobalPostException(sprintf(GLOBALPOST_NEW_PRICE, number_format($price['cost'], 2)), self::NEW_PRICE);
        }
        return $price;
    }

    private static function request(GlobalPostConnection $connection, array $shipment, string $service, string $reference, bool $sample): array
    {
        global $zco_notifier;
        $request = ['service_type' => GlobalPostRates::SERVICES[$service]['type']]
            + GlobalPostRates::requestBody($connection, $shipment, $shipment['boxes'][0])
            + ['label_options' => self::options(), 'is_test_label' => $sample];
        if ($reference !== '') {
            $request['references'] = ['reference1' => mb_substr($reference, 0, 50)];
        }
        $zco_notifier->notify('NOTIFY_GLOBALPOST_LABEL_REQUEST', $shipment, $request);
        return $request;
    }

    private static function options(): array
    {
        $letter = defined('MODULE_SHIPPING_GLOBALPOST_LABEL_SIZE') && MODULE_SHIPPING_GLOBALPOST_LABEL_SIZE === 'Letter';
        return ['label_size' => $letter ? 'letter' : '4x6', 'label_format' => 'pdf', 'label_output_type' => 'base64'];
    }

    /** @param bool $first whether this is the first time that Stamps.com gets this request */
    private static function send(GlobalPostConnection $connection, array $label, bool $first): array
    {
        $connection->allowSeconds(self::WAIT_SECONDS);
        ignore_user_abort(true);
        $request = (array)json_decode((string)$label['request'], true);
        try {
            $reply = $connection->postOnce('labels', $request['body'], $label['request_key']);
        } catch (GlobalPostException $e) {
            // Nothing went out this time.
            if (!$first) {
                throw new GlobalPostUnanswered($e->getMessage());
            }
            self::forget($label);
            throw $e;
        }

        $made = $reply['body'];
        if (in_array($reply['status'], [200, 201], true) && is_string($made['label_id'] ?? null) && $made['label_id'] !== '') {
            [, $duties] = GlobalPostRates::readFees((array)($made['shipment_cost'] ?? []));
            $label = [
                'state' => self::MADE,
                'request' => '',
                'stamps_id' => mb_substr($made['label_id'], 0, 64),
                'tracking' => mb_substr((string)($made['tracking_number'] ?? ''), 0, 64),
                'cost' => (float)($made['shipment_cost']['total_amount'] ?? $label['cost']),
                'duties' => $duties ?? (float)$label['duties'],
            ] + $label;
            zen_db_perform(TABLE_GLOBALPOST_LABELS, array_intersect_key($label, array_flip(['state', 'request', 'stamps_id', 'tracking', 'cost', 'duties'])), 'update', 'label_id = ' . (int)$label['label_id']);
            self::tellOrder($label, (int)$request['status'], (bool)$request['email']);
            return ['label' => $label, 'documents' => self::documents($reply, false)];
        }

        $refused = $reply['status'] >= 400 && $reply['status'] < 500 && !in_array($reply['status'], [408, 409, 425, 429], true);
        if ($refused && ($first || !in_array($reply['status'], [401, 403], true))) {
            self::forget($label);
            throw new GlobalPostException(sprintf(GLOBALPOST_REFUSED, $reply['error']));
        }
        throw new GlobalPostUnanswered($reply['error'] !== '' ? $reply['error'] : GlobalPostConnection::text('BAD_ANSWER'));
    }

    /** The label once more. Stamps.com allows it for a while, and not without end. */
    public static function printAgain(GlobalPostConnection $connection, array $label): array
    {
        $connection->allowSeconds(self::WAIT_SECONDS);
        return self::documents($connection->get('labels/' . rawurlencode($label['stamps_id']) . '?' . http_build_query(self::options(), '', '&', PHP_QUERY_RFC3986)));
    }

    public static function void(GlobalPostConnection $connection, array $label): void
    {
        global $zco_notifier;
        $connection->allowSeconds(self::WAIT_SECONDS);
        $reply = $connection->put('labels/' . rawurlencode($label['stamps_id']) . '/void');
        if (!in_array($reply['status'], [200, 201, 202, 204], true)) {
            // Stamps.com does not find a label that is only a moment old.
            $new = strtotime($label['date_added']) > time() - 300 ? ' ' . GLOBALPOST_VOID_WAIT : '';
            throw new GlobalPostException(sprintf(GLOBALPOST_REFUSED, $reply['error'] !== '' ? $reply['error'] : 'HTTP ' . $reply['status']) . $new);
        }
        zen_db_perform(TABLE_GLOBALPOST_LABELS, [
            'state' => self::VOID,
            'voided_at' => 'now()',
            'voided_by' => mb_substr((string)zen_get_admin_name(), 0, 64),
        ], 'update', 'label_id = ' . (int)$label['label_id']);
        if (self::orderExists((int)$label['orders_id'])) {
            zen_update_orders_history((int)$label['orders_id'], sprintf(GLOBALPOST_HISTORY_VOID, $label['tracking']), null, -1, -1);
        }
        $zco_notifier->notify('NOTIFY_GLOBALPOST_LABEL_VOIDED', ['state' => self::VOID] + $label);
    }

    /** Puts the tracking number into the order's history. A customer never hears of a label of the test account. */
    private static function tellOrder(array $label, int $status, bool $email): void
    {
        global $zco_notifier;
        $live = $label['account'] === GlobalPostConnection::LIVE;
        if (self::orderExists((int)$label['orders_id'])) {
            $text = $live ? ($label['tracking'] !== '' ? GLOBALPOST_HISTORY : GLOBALPOST_HISTORY_NO_NUMBER) : GLOBALPOST_HISTORY_TEST;
            $link = $live ? self::trackingLink($label['tracking']) : '';
            zen_update_orders_history((int)$label['orders_id'], sprintf($text, $label['tracking']) . ($link !== '' ? "\n" . $link : ''), null, $live && $status > 0 ? $status : -1, $live ? (int)$email : -1);
        }
        $zco_notifier->notify('NOTIFY_GLOBALPOST_LABEL_MADE', $label);
    }

    private static function orderExists(int $ordersId): bool
    {
        global $db;
        return !$db->Execute("SELECT orders_id FROM " . TABLE_ORDERS . " WHERE orders_id = " . $ordersId)->EOF;
    }

    public static function trackingLink(string $number): string
    {
        $page = defined('MODULE_SHIPPING_GLOBALPOST_TRACKING') ? trim(htmlspecialchars_decode((string)MODULE_SHIPPING_GLOBALPOST_TRACKING)) : '';
        return $number !== '' && preg_match('#^https?://#i', $page) ? str_replace('{number}', rawurlencode($number), $page) : '';
    }

    /** @return float|null what is left on the Stamps.com account, in US dollars */
    public static function balance(GlobalPostConnection $connection): ?float
    {
        try {
            $connection->allowSeconds(10);
            $left = $connection->get('balance')['body']['amount_available'] ?? null;
        } catch (GlobalPostException $e) {
            return null;
        }
        return is_numeric($left) ? (float)$left : null;
    }

    /** @return array[] the labels of an order, the latest first */
    public static function ofOrder(int $ordersId): array
    {
        global $db;
        $labels = [];
        foreach ($db->Execute("SELECT * FROM " . TABLE_GLOBALPOST_LABELS . " WHERE orders_id = " . $ordersId . " ORDER BY label_id DESC") as $label) {
            $labels[] = $label;
        }
        return $labels;
    }

    public static function find(string $where): ?array
    {
        global $db;
        $label = $db->ExecuteNoCache("SELECT * FROM " . TABLE_GLOBALPOST_LABELS . " WHERE " . $where . " LIMIT 1");
        return $label->EOF ? null : $label->fields;
    }

    /** Only a line without a label. */
    public static function forget(array $label): void
    {
        global $db;
        $db->Execute("DELETE FROM " . TABLE_GLOBALPOST_LABELS . " WHERE label_id = " . (int)$label['label_id'] . " AND state = '" . self::ASKED . "'");
    }

    /** The label and the customs forms in an answer. Each comes as a file in base64 or as an address. */
    private static function documents(array $reply, bool $needed = true): array
    {
        $documents = [];
        foreach (['labels' => GLOBALPOST_DOCUMENT_LABEL, 'forms' => GLOBALPOST_DOCUMENT_FORM] as $part => $name) {
            foreach ((array)($reply['body'][$part] ?? []) as $document) {
                $document = array_filter((array)$document, 'is_string');
                foreach ($document as $value) {
                    $file = (string)base64_decode($value, true);
                    if (strncmp($file, '%PDF', 4) === 0) {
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
            throw new GlobalPostException(sprintf(GLOBALPOST_REFUSED, $reply['error'] !== '' ? $reply['error'] : GlobalPostConnection::text('BAD_ANSWER')));
        }
        return $documents;
    }

    /** @param string $box the order and the number of its box */
    private static function lock(string $box): void
    {
        global $db;
        if ((int)$db->ExecuteNoCache("SELECT GET_LOCK('" . self::lockName($box) . "', " . (self::WAIT_SECONDS + 10) . ") AS taken")->fields['taken'] !== 1) {
            throw new GlobalPostUnanswered(GLOBALPOST_STILL_ASKING);
        }
    }

    private static function unlock(string $box): void
    {
        global $db;
        $db->ExecuteNoCache("SELECT RELEASE_LOCK('" . self::lockName($box) . "') AS released");
    }

    private static function lockName(string $box): string
    {
        return 'globalpost_label_' . substr(md5(DB_DATABASE . DB_PREFIX . $box), 0, 24);
    }
}
