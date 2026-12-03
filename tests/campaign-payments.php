<?php
// Reuse the standalone WordPress stubs and existing outbox security assertions.
require __DIR__ . '/donations-security.php';

function home_url(string $path): string
{
    return 'https://example.test' . $path;
}

final class WP_Error
{
    public function __construct(public string $code, public string $message) {}
}

function is_wp_error($value): bool
{
    return $value instanceof WP_Error;
}

function get_option(string $key, $default = false)
{
    return $GLOBALS['campaign_test_options'][$key] ?? $default;
}

function update_option(string $key, $value, bool $autoload = false): bool
{
    $GLOBALS['campaign_test_options'][$key] = $value;
    return true;
}

function wp_remote_request(string $url, array $args)
{
    donations_security_assert($args['method'] === 'GET', 'Reconciler tried creating a charge');
    $GLOBALS['campaign_test_requests'][] = $url;
    $GLOBALS['campaign_test_timeouts'][] = $args['timeout'];
    return $GLOBALS['campaign_test_responses'][$url] ?? new WP_Error('missing_fixture', 'Missing test response');
}

function wp_remote_retrieve_response_code(array $response): int
{
    return $response['status'];
}

function wp_remote_retrieve_body(array $response): string
{
    return json_encode($response['body']);
}

final class CampaignPaymentRejected extends RuntimeException
{
    public function __construct(public int $status) { parent::__construct('Rejected'); }
}

function wp_die(string $message, string $title = '', array $args = []): void
{
    throw new CampaignPaymentRejected($args['response'] ?? 500);
}

function wp_verify_nonce(string $nonce, string $action): bool
{
    return hash_equals($action, $nonce);
}

function sanitize_email(string $email): string { return $email; }
function is_email(string $email): bool { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
function wp_strip_all_tags(string $text): string { return strip_tags($text); }
function linka_nko_campaign_can_receive(object $row): bool { return $row->state === 'active'; }

function linka_nko_campaign_schema_ready(): bool
{
    return true;
}

function linka_nko_campaign_get(int $id, bool $lock = false): ?object
{
    global $wpdb;
    $wpdb->locks[] = $lock ? 'campaign' : 'hint';
    return clone $wpdb->campaign;
}

function linka_nko_campaign_refresh_locked(int $id): bool
{
    global $wpdb;
    $wpdb->net = $wpdb->payment->campaign_test === 0 && $wpdb->payment->campaign_income_kopeks !== null
        ? max(0, $wpdb->payment->campaign_income_kopeks - $wpdb->payment->campaign_refunded_kopeks) : 0;
    if ($wpdb->fail_refresh) {
        throw new RuntimeException('Synthetic refresh failure');
    }
    return !$wpdb->false_refresh;
}

final class CampaignPaymentsWpdb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 42;
    public object $payment;
    public object $campaign;
    public array $outbox = [];
    public array $locks = [];
    public array $queries = [];
    public int $net = 0;
    public bool $fail_update = false;
    public bool $fail_commit = false;
    public bool $fail_outbox = false;
    public bool $fail_refresh = false;
    public bool $fail_read = false;
    public bool $false_refresh = false;
    public bool $empty = false;
    private array $args = [];
    private array $snapshot = [];

    public function __construct()
    {
        $this->payment = (object) [
            'id' => 42, 'subscription_id' => 0, 'yookassa_payment_id' => '',
            'campaign_id' => 7, 'campaign_version' => 3, 'campaign_goal_kopeks' => 100000,
            'campaign_income_kopeks' => null, 'campaign_refunded_kopeks' => 0, 'campaign_test' => null,
            'amount_value' => '1200.00', 'frequency' => 'one_time', 'status' => 'pending',
            'created_at' => '2026-12-03 00:00:00', 'updated_at' => '2026-12-03 00:00:00',
            'paid_at' => null, 'thank_you_email_sent_at' => '2026-12-03 00:00:00',
            'anonymized_at' => null,
        ];
        $this->campaign = (object) ['campaign_id' => 7, 'state' => 'closed', 'version' => 4];
    }

    public function prepare(string $sql, ...$args): string
    {
        $this->args = $args;
        return $sql;
    }

    public function get_results(string $sql): array
    {
        if (str_starts_with($sql, 'SELECT *')) {
            if ($this->fail_read) {
                $this->last_error = 'Synthetic query error';
                return [];
            }
            if ($this->empty || !empty($this->payment->anonymized_at)
                || (str_contains($sql, 'campaign_test = 0') && (string) $this->payment->campaign_test === '1')
                || (str_contains($sql, "yookassa_payment_id <> ''") && (string) $this->payment->yookassa_payment_id === '')
                || (str_contains($sql, 'AND id > %d') && (int) $this->payment->id <= (int) ($this->args[0] ?? 0))) {
                return [];
            }
            return [clone $this->payment];
        }
        if (str_starts_with($sql, 'SHOW INDEX')) {
            return array_map(static fn ($name) => (object) ['Column_name' => $name], ['campaign_id', 'campaign_reconciled_at', 'id']);
        }
        return array_map(static fn ($name) => (object) [
            'Field' => $name,
            'Type' => $name === 'campaign_test' ? 'tinyint(1)' : ($name === 'campaign_reconciled_at' ? 'datetime' : 'bigint(20) unsigned'),
            'Null' => $name === 'campaign_refunded_kopeks' ? 'NO' : 'YES',
            'Default' => $name === 'campaign_refunded_kopeks' ? '0' : null,
        ], ['campaign_id', 'campaign_version', 'campaign_goal_kopeks', 'campaign_income_kopeks',
            'campaign_refunded_kopeks', 'campaign_test', 'campaign_reconciled_at']);
    }

    public function get_row(string $sql): ?object
    {
        if (str_starts_with($sql, 'SHOW TABLE STATUS')) {
            return (object) ['Engine' => 'InnoDB'];
        }
        if (str_contains($sql, 'FOR UPDATE')) {
            $this->locks[] = 'payment';
        }
        if (str_contains($sql, 'WHERE id = %d') && (int) ($this->args[0] ?? 0) !== (int) $this->payment->id) {
            return null;
        }
        return clone $this->payment;
    }

    public function get_var(string $sql)
    {
        if (str_starts_with($sql, 'SELECT 1 FROM wp_linka_donation_payments')) {
            return !$this->empty && empty($this->payment->anonymized_at) && (string) $this->payment->yookassa_payment_id === ''
                && (string) $this->payment->campaign_test !== '1'
                && in_array($this->payment->status, ['pending', 'waiting_for_capture', 'succeeded'], true) ? '1' : null;
        }
        $key = $this->args[0] ?? '';
        return isset($this->outbox[$key]) ? $key : null;
    }

    public function insert(string $table, array $data)
    {
        if (str_ends_with($table, 'donation_payments')) {
            $this->payment = (object) (['id' => 42] + $data);
            return 1;
        }
        if ($this->fail_outbox || isset($this->outbox[$data['event_key']])) {
            return false;
        }
        $this->locks[] = 'outbox';
        $this->outbox[$data['event_key']] = $data;
        return 1;
    }

    public function update(string $table, array $data, array $where)
    {
        if ($this->fail_update) {
            return false;
        }
        foreach ($data as $key => $value) {
            $this->payment->$key = $value;
        }
        return 1;
    }

    public function query(string $sql)
    {
        $this->queries[] = $sql;
        if (str_contains($sql, "cancellation_reason = 'provider_rejected'")) {
            if ($this->fail_update) {
                return false;
            }
            if ((int) $this->payment->id === (int) ($this->args[1] ?? 0)
                && (int) $this->payment->campaign_id === (int) ($this->args[2] ?? 0)
                && in_array($this->payment->status, ['pending', 'waiting_for_capture'], true)
                && (string) $this->payment->yookassa_payment_id === ''
                && (int) $this->payment->subscription_id === 0 && empty($this->payment->anonymized_at)) {
                $this->payment->status = 'failed';
                $this->payment->cancellation_reason = 'provider_rejected';
                return 1;
            }
            return 0;
        }
        if (str_starts_with($sql, "UPDATE wp_linka_donation_payments SET status = 'failed'")) {
            donations_security_assert(!str_contains($sql, 'campaign_id'), 'General failure handler depends on optional campaign schema');
            if (in_array($this->payment->status, ['pending', 'waiting_for_capture'], true)) {
                $this->payment->status = 'failed';
                return 1;
            }
            return 0;
        }
        if ($sql === 'START TRANSACTION') {
            $this->snapshot = [clone $this->payment, $this->outbox, $this->net];
        }
        if ($sql === 'COMMIT' && $this->fail_commit) {
            return false;
        }
        if ($sql === 'ROLLBACK') {
            [$this->payment, $this->outbox, $this->net] = $this->snapshot;
        }
        return 1;
    }
}

putenv('YOOKASSA_SHOP_ID=synthetic-shop');
putenv('YOOKASSA_SECRET_KEY=synthetic-test-secret');
putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED=1');
putenv('LINKA_CAMPAIGNS_OFFER_VERSION');
$verified = [
    'id' => 'verified-provider-42', 'status' => 'succeeded', 'paid' => true, 'test' => false,
    'recipient' => ['account_id' => 'synthetic-shop'],
    'metadata' => ['purpose' => 'statutory_voluntary_donation',
         'local_payment_id' => '42', 'campaign_id' => '7', 'campaign_version' => '3', 'site' => home_url('/')],
    'amount' => ['value' => '1200.00', 'currency' => 'RUB'],
    'income_amount' => ['value' => '1160.50', 'currency' => 'RUB'],
    'refunded_amount' => ['value' => '10.25', 'currency' => 'RUB'],
];

foreach (['100.00' => 10000, '0.01' => 1, '300000.00' => 30000000] as $input => $expected) {
    donations_security_assert(linka_nko_campaign_money($input) === $expected, 'Integer kopek parser lost precision');
}
foreach (['1e3', '100', '100.0', '01.00', '-1.00', 'NaN', '1.000', '99999999999.00', 100.0, null, []] as $input) {
    donations_security_assert(linka_nko_campaign_money($input) === null, 'Malformed provider money accepted');
}

$explicit_rejection = ['type' => 'error', 'code' => 'invalid_request', 'id' => 'provider-error-request-id'];
foreach ([400, 401, 403, 404, 422] as $status) {
    donations_security_assert(linka_nko_campaign_definitive_rejection($status, $explicit_rejection), 'Explicit provider rejection was treated as ambiguous');
}
foreach ([200, 408, 409, 429, 500, 503] as $status) {
    donations_security_assert(!linka_nko_campaign_definitive_rejection($status, $explicit_rejection), 'Ambiguous provider response was treated as definitive rejection');
}
foreach ([null, [], ['code' => 'invalid_request'], $explicit_rejection + ['object' => $verified], $explicit_rejection + ['status' => 'pending']] as $body) {
    donations_security_assert(!linka_nko_campaign_definitive_rejection(400, $body), 'Unconfirmed rejection or payment object was treated as definitive rejection');
}
foreach (['pending', 'succeeded', 'bound_id', 'subscription', 'anonymous'] as $case) {
    $wpdb = new CampaignPaymentsWpdb();
    if ($case === 'succeeded') {
        $wpdb->payment->status = 'succeeded';
    } elseif ($case === 'bound_id') {
        $wpdb->payment->yookassa_payment_id = $verified['id'];
    } elseif ($case === 'subscription') {
        $wpdb->payment->subscription_id = 123;
    } elseif ($case === 'anonymous') {
        $wpdb->payment->anonymized_at = '2026-12-03 01:00:00';
    }
    $before = clone $wpdb->payment;
    donations_security_assert(linka_nko_campaign_mark_rejected(42, 7), 'Conditional target rejection failed');
    donations_security_assert($case === 'pending' ? $wpdb->payment->status === 'failed' : $wpdb->payment == $before, 'Target rejection overwrote success, provider binding or protected row');
    donations_security_assert(count(array_filter($wpdb->queries, static fn ($sql) => str_contains($sql, 'UPDATE wp_linka_donation_subscriptions'))) === 0, 'Target rejection mutated a subscription');
}
foreach (['fail_update', 'fail_commit'] as $fault) {
    $wpdb = new CampaignPaymentsWpdb();
    $wpdb->$fault = true;
    donations_security_assert(!linka_nko_campaign_mark_rejected(42, 7) && $wpdb->payment->status === 'pending', 'Rejection persistence failure returned false OK or leaked effects');
}

$wpdb = new CampaignPaymentsWpdb();
donations_security_assert(!linka_nko_campaign_payments_enabled(), 'Target payments enabled without approved offer version');
putenv('LINKA_CAMPAIGNS_OFFER_VERSION=synthetic-approved-1');
donations_security_assert(linka_nko_campaign_payments_enabled(), 'Approved offer version did not enable target payments');
$old_nonce = linka_nko_campaign_nonce_action(7, 3);
putenv('LINKA_CAMPAIGNS_OFFER_VERSION=synthetic-approved-2');
donations_security_assert($old_nonce !== linka_nko_campaign_nonce_action(7, 3), 'Offer version is not nonce-bound');
donations_security_assert(linka_nko_campaign_nonce_action(7, 3) !== linka_nko_campaign_nonce_action(7, 4), 'Campaign version is not nonce-bound');
putenv('LINKA_CAMPAIGNS_OFFER_VERSION=synthetic-approved-1');
$wpdb = new CampaignPaymentsWpdb();
donations_security_assert(linka_nko_insert_payment(1200, 'Synthetic donor', 'donor@example.test', 'one_time', null, '', [
    'campaign_id' => 7, 'campaign_version' => 3, 'campaign_goal_kopeks' => 100000,
    'offer_version' => linka_nko_campaign_offer_version(),
]) === 42 && $wpdb->payment->offer_version === 'synthetic-approved-1', 'Target payment did not persist effective legal offer version');
$wpdb = new CampaignPaymentsWpdb();
donations_security_assert(linka_nko_insert_payment(1200, 'Synthetic donor', 'donor@example.test', 'one_time', null) === 42
    && $wpdb->payment->offer_version === LINKA_NKO_DONATION_OFFER_VERSION, 'General donation legal version changed');

$_POST = [
    'action' => 'linka_nko_create_campaign_donation', 'campaign_id' => '7', 'campaign_version' => '3',
    'campaign_offer_version' => 'synthetic-approved-1', 'donation_frequency' => 'one_time',
    'linka_nko_donation_nonce' => linka_nko_campaign_nonce_action(7, 3),
    'donation_amount' => '1000', 'donor_name' => 'Synthetic donor', 'donor_email' => 'donor@example.test',
    'offer_accepted' => '1', 'personal_data_consent' => '1',
];
foreach (['stale_campaign', 'closed', 'monthly', 'stale_offer', 'disabled'] as $case) {
    $wpdb = new CampaignPaymentsWpdb();
    $saved_post = $_POST;
    if ($case === 'stale_campaign') {
        $wpdb->campaign->state = 'active';
    } elseif ($case === 'monthly') {
        $_POST['donation_frequency'] = 'monthly';
    } elseif ($case === 'stale_offer') {
        $_POST['campaign_offer_version'] = 'older-offer';
    } elseif ($case === 'disabled') {
        putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED=0');
    }
    try {
        linka_nko_create_donation();
        donations_security_assert(false, 'Invalid target request was accepted');
    } catch (CampaignPaymentRejected $error) {
        donations_security_assert(in_array($error->status, [409, 503], true) && $wpdb->outbox === [], 'Rejected campaign request created side effects');
    }
    $_POST = $saved_post;
    putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED=1');
}
$_POST = [];
$wpdb = new CampaignPaymentsWpdb();
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($verified, 42), 'Verified payment rejected');
donations_security_assert($wpdb->net === 115025 && $wpdb->campaign->state === 'closed', 'Net incorrect or closed campaign reopened');
donations_security_assert($wpdb->locks === ['campaign', 'payment', 'outbox'], 'Lock order changed');
linka_nko_mark_payment_failed(42, 'late_request_error');
donations_security_assert($wpdb->payment->status === 'succeeded', 'Late local failure overwrote verified success');
$wpdb->payment->updated_at = '2026-01-01 00:00:00';
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($verified, 42) && count($wpdb->outbox) === 1, 'Duplicate callback duplicated terminal event');
donations_security_assert($wpdb->payment->updated_at === '2026-01-01 00:00:00', 'Repeated financial check refreshed business updated_at');
$older = $verified;
$older['refunded_amount']['value'] = '0.00';
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($older, 42) && $wpdb->payment->campaign_refunded_kopeks === 1025, 'Refund regressed');
$older['status'] = 'pending';
unset($older['income_amount']);
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($older, 42) && $wpdb->payment->status === 'succeeded', 'Late pending overwrote success');
$fully_refunded = $verified;
$fully_refunded['refunded_amount']['value'] = '1200.00';
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($fully_refunded, 42) && $wpdb->net === 0, 'Net became negative');

foreach (['fail_update', 'fail_commit', 'fail_outbox', 'fail_refresh', 'false_refresh'] as $fault) {
    $wpdb = new CampaignPaymentsWpdb();
    $wpdb->$fault = true;
    donations_security_assert(!linka_nko_sync_verified_payment_from_yookassa($verified, 42), $fault . ' returned false OK');
    donations_security_assert($wpdb->payment->status === 'pending' && $wpdb->outbox === [] && $wpdb->net === 0, $fault . ' leaked partial effects');
    $wpdb->$fault = false;
    donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($verified, 42) && count($wpdb->outbox) === 1, $fault . ' retry failed');
}

foreach ([
    ['amount', 'value', '1200.01'], ['amount', 'currency', 'USD'],
    ['metadata', 'campaign_id', '8'], ['metadata', 'campaign_version', '4'],
    ['metadata', 'local_payment_id', '43'], ['metadata', 'purpose', 'other'],
    ['metadata', 'site', 'https://another-site.test/'],
    ['recipient', 'account_id', 'another-shop'], ['income_amount', 'value', '1200.01'],
] as [$section, $key, $value]) {
    $wpdb = new CampaignPaymentsWpdb();
    $bad = $verified;
    $bad[$section][$key] = $value;
    donations_security_assert(!linka_nko_sync_verified_payment_from_yookassa($bad, 42), "Unbound {$section}.{$key} accepted");
}
$wpdb = new CampaignPaymentsWpdb();
$wpdb->payment->yookassa_payment_id = 'different-provider-id';
donations_security_assert(!linka_nko_sync_verified_payment_from_yookassa($verified, 42), 'Different bound provider ID accepted');
$wpdb = new CampaignPaymentsWpdb();
$missing_income = $verified;
unset($missing_income['income_amount']);
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($missing_income, 42) && $wpdb->payment->campaign_income_kopeks === null && $wpdb->net === 0, 'Missing income incorrectly counted');
$wpdb = new CampaignPaymentsWpdb();
$test_payment = $verified;
$test_payment['test'] = true;
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($test_payment, 42) && $wpdb->net === 0, 'Test payment counted');
donations_security_assert(!linka_nko_sync_verified_payment_from_yookassa($verified, 42), 'Test flag changed after binding');
$wpdb = new CampaignPaymentsWpdb();
$hint_before_retention = clone $wpdb->payment;
$wpdb->payment->anonymized_at = '2026-12-03 01:00:00';
$wpdb->payment->thank_you_email_sent_at = null;
$anonymized = clone $wpdb->payment;
donations_security_assert(linka_nko_campaign_sync_payment($verified, $hint_before_retention)
    && $wpdb->payment == $anonymized && $wpdb->outbox === [], 'Lock-time anonymization was rehydrated or emailed');
donations_security_assert(linka_nko_sync_verified_payment_from_yookassa($verified, 42)
    && $wpdb->payment == $anonymized, 'Webhook rehydrated anonymized provider ID');
$payload = linka_nko_campaign_payment_payload([
    'description' => 'Voluntary statutory donation',
    'metadata' => ['purpose' => 'statutory_voluntary_donation', 'local_payment_id' => '42'],
    'receipt' => ['customer' => ['full_name' => 'Private donor'], 'items' => [['description' => 'Private beneficiary']]],
], 7, 3);
donations_security_assert($payload['receipt']['customer']['full_name'] === 'Private donor'
    && $payload['receipt']['items'][0]['description'] === 'Добровольное пожертвование на уставную деятельность', 'Configured receipt removed or beneficiary leaked in receipt text');
donations_security_assert($payload['description'] === 'Добровольное пожертвование на целевой сбор АНО Линка № 7', 'Target description lost anonymous campaign number');
donations_security_assert(array_keys($payload['metadata']) === ['purpose', 'local_payment_id', 'campaign_id', 'campaign_version', 'site'], 'Target metadata contains fields beyond anonymous binding identifiers');
$without_receipt = linka_nko_campaign_payment_payload(['metadata' => ['local_payment_id' => '42']], 7, 3);
donations_security_assert(!isset($without_receipt['receipt']), 'Receipt enabled when not configured');

// Refund notifications must fetch both the refund and latest payment, not trust callback amounts.
$wpdb = new CampaignPaymentsWpdb();
$base = 'https://api.yookassa.ru/v3/';
$GLOBALS['campaign_test_responses'] = [
    $base . 'refunds/verified-refund-1' => ['status' => 200, 'body' => [
        'id' => 'verified-refund-1', 'status' => 'succeeded', 'payment_id' => $verified['id'],
        'amount' => ['value' => '10.25', 'currency' => 'RUB'],
    ]],
    $base . 'payments/' . $verified['id'] => ['status' => 200, 'body' => $verified],
];
donations_security_assert(linka_nko_campaign_refund_webhook('verified-refund-1') && $wpdb->net === 115025, 'Verified refund did not reconcile payment');
$GLOBALS['campaign_test_responses'][$base . 'refunds/verified-refund-1']['body']['id'] = 'another-refund';
donations_security_assert(!linka_nko_campaign_refund_webhook('verified-refund-1'), 'Mismatched refund ID accepted');

// Lost initial response: list lookup binds the existing local pending row without POST.
$wpdb = new CampaignPaymentsWpdb();
$GLOBALS['campaign_test_options'] = [];
$GLOBALS['campaign_test_requests'] = [];
$GLOBALS['campaign_test_responses'] = [
    $base . 'payments?limit=100' => ['status' => 200, 'body' => ['items' => [$verified], 'next_cursor' => 'next-page']],
    $base . 'payments/' . $verified['id'] => ['status' => 200, 'body' => $verified],
];
donations_security_assert(!is_wp_error(linka_nko_campaign_reconcile()) && $wpdb->payment->yookassa_payment_id === $verified['id'], 'Metadata list lookup did not recover missing provider ID');
donations_security_assert($GLOBALS['campaign_test_options']['linka_nko_campaign_recovery_cursor'] === 'next-page', 'Recovery page did not rotate');
donations_security_assert($GLOBALS['campaign_test_options']['linka_nko_campaign_payment_cursor'] === 42, 'Local cursor was not persisted to the last visited row');
$wpdb->payment->yookassa_payment_id = '';
$GLOBALS['campaign_test_responses'][$base . 'payments?limit=100&cursor=next-page'] = ['status' => 200, 'body' => ['items' => []]];
$GLOBALS['campaign_test_responses'][$base . 'payments/' . $verified['id']] = ['status' => 200, 'body' => $verified];
donations_security_assert(!is_wp_error(linka_nko_campaign_reconcile()) && $GLOBALS['campaign_test_options']['linka_nko_campaign_recovery_cursor'] === '', 'Recovery cursor did not wrap');
$wpdb = new CampaignPaymentsWpdb();
$wpdb->fail_read = true;
donations_security_assert(is_wp_error(linka_nko_campaign_reconcile()), 'Reconciler DB query failure returned false OK');

// Empty deployment, resolved rows and retained anonymous rows never trigger list scans.
foreach (['empty', 'anonymous', 'resolved', 'test', 'failed', 'canceled'] as $case) {
    $wpdb = new CampaignPaymentsWpdb();
    $GLOBALS['campaign_test_requests'] = [];
    if ($case === 'empty') {
        $wpdb->empty = true;
    } elseif ($case === 'anonymous') {
        $wpdb->payment->anonymized_at = '2026-12-03 01:00:00';
    } elseif ($case === 'test') {
        $wpdb->payment->campaign_test = 1;
        $wpdb->payment->yookassa_payment_id = $verified['id'];
    } elseif (in_array($case, ['failed', 'canceled'], true)) {
        $wpdb->payment->status = $case;
    } else {
        $wpdb->payment->yookassa_payment_id = $verified['id'];
    }
    donations_security_assert(!is_wp_error(linka_nko_campaign_reconcile()), 'Read-only reconciliation failed');
    donations_security_assert(count(array_filter($GLOBALS['campaign_test_requests'], static fn ($url) => str_contains($url, 'payments?'))) === 0, 'Reconciler listed provider payments without unresolved local rows');
    donations_security_assert($case === 'resolved' || $GLOBALS['campaign_test_requests'] === [], 'Empty/anonymous/test row caused unnecessary provider reads');
}
$wpdb = new CampaignPaymentsWpdb();
$hint_before_rejection = clone $wpdb->payment;
$wpdb->payment->status = 'failed';
donations_security_assert(linka_nko_campaign_sync_payment($verified, $hint_before_rejection, true)
    && $wpdb->payment->status === 'failed' && $wpdb->payment->yookassa_payment_id === '', 'Lock-time rejection was recovered from a stale list hint');

$wpdb = new CampaignPaymentsWpdb();
$GLOBALS['campaign_test_options'] = [];
$GLOBALS['campaign_test_requests'] = [];
$foreign = $verified;
$foreign['metadata']['site'] = 'https://another-site.test/';
$historical = $verified;
$historical['metadata']['local_payment_id'] = '43';
$invalid_match = $verified;
$invalid_match['metadata']['campaign_version'] = '99';
$GLOBALS['campaign_test_responses'] = [
    $base . 'payments?limit=100' => ['status' => 200, 'body' => [
        'items' => [$foreign, $historical, $test_payment, $invalid_match], 'next_cursor' => 'fair-next',
    ]],
    $base . 'payments?limit=100&cursor=fair-next' => ['status' => 200, 'body' => ['items' => [$verified]]],
    $base . 'payments/' . $verified['id'] => ['status' => 200, 'body' => $verified],
];
donations_security_assert(is_wp_error(linka_nko_campaign_reconcile())
    && $GLOBALS['campaign_test_options']['linka_nko_campaign_recovery_cursor'] === 'fair-next'
    && $wpdb->payment->yookassa_payment_id === '', 'Failed recovery starved later pages or replayed foreign/test/historical payment');
donations_security_assert(!is_wp_error(linka_nko_campaign_reconcile())
    && $wpdb->payment->yookassa_payment_id === $verified['id'] && count($wpdb->outbox) === 1, 'Later recovery page was not fairly processed');

// Expired budget neither makes network calls nor skips unvisited local rows.
$wpdb = new CampaignPaymentsWpdb();
$wpdb->payment->yookassa_payment_id = $verified['id'];
$GLOBALS['campaign_test_options']['linka_nko_campaign_payment_cursor'] = 17;
$GLOBALS['campaign_test_requests'] = [];
donations_security_assert(is_wp_error(linka_nko_campaign_reconcile(hrtime(true) - 1))
    && $GLOBALS['campaign_test_requests'] === []
    && $GLOBALS['campaign_test_options']['linka_nko_campaign_payment_cursor'] === 17, 'Expired budget made a request or skipped rows');
donations_security_assert(linka_nko_campaign_api_get('payments/' . $verified['id'], hrtime(true) - 1) === null
    && $GLOBALS['campaign_test_requests'] === [], 'Expired network deadline was ignored');
linka_nko_campaign_api_get('payments/' . $verified['id'], hrtime(true) + 1500000000);
donations_security_assert(end($GLOBALS['campaign_test_timeouts']) === 1, 'Provider timeout exceeds remaining wall-clock budget');

// The campaign endpoint must not drain the global outbox (our fake cannot service its queue query).
$wpdb = new CampaignPaymentsWpdb();
$wpdb->empty = true;
$_GET['scope'] = 'campaigns';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/' . LINKA_NKO_DONATION_SYNC_INTERNAL_PATH;
try {
    linka_nko_run_internal_donation_sync_path();
    donations_security_assert(false, 'Campaign endpoint did not return JSON');
} catch (InternalAuthJsonResponse $response) {
    donations_security_assert($response->status === 200 && $response->payload['fundraising_outbox'] === [], 'Campaign endpoint drained the global outbox');
}
unset($_GET['scope'], $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
putenv('YOOKASSA_SHOP_ID');
putenv('YOOKASSA_SECRET_KEY');
putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED');
putenv('LINKA_CAMPAIGNS_OFFER_VERSION');
fwrite(STDOUT, "Campaign payment tests passed\n");
