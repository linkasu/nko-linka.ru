<?php
/** Standalone read-only admin regression checks; no WordPress or payment API. */
define('ABSPATH', __DIR__ . '/');
function add_action(...$args): void {}
function add_shortcode(...$args): void {}
function wp_timezone(): DateTimeZone { return new DateTimeZone($GLOBALS['test_timezone'] ?? 'Europe/Berlin'); }
function get_option($key) { return $GLOBALS['schema_version'] ?? LINKA_NKO_DONATION_SCHEMA_VERSION; }
function wp_unslash($value) { return $value; }
function current_user_can($cap): bool { return $GLOBALS['allowed'] ?? true; }
function wp_die(...$args): void { throw new RuntimeException('forbidden', 403); }
function esc_html($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value): string { return esc_html($value); }
function esc_url($value): string { return esc_attr($value); }
function wp_json_encode($value, $flags = 0): string { return json_encode($value, $flags | JSON_THROW_ON_ERROR); }
function admin_url($path): string { return '/wp-admin/' . $path; }
function plugins_url($path, $file): string { return '/wp-content/mu-plugins/' . $path; }
function wp_enqueue_style(...$args): void { $GLOBALS['assets'][] = $args; }
function wp_enqueue_script(...$args): void { $GLOBALS['assets'][] = $args; }
function wp_nonce_field(...$args): void {}
function wp_date($format, $timestamp): string { return date($format, $timestamp); }
function add_query_arg($args, $url): string { return $url . '?' . http_build_query($args); }

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function invalid(array $input): void
{
    try {
        linka_nko_donations_admin_filters($input, new DateTimeImmutable('2026-03-29 12:00:00', wp_timezone()));
    } catch (InvalidArgumentException $error) {
        return;
    }
    throw new RuntimeException('Accepted invalid filter: ' . json_encode($input));
}

require __DIR__ . '/../wp-content/mu-plugins/linka-nko-donations.php';
require_once __DIR__ . '/../wp-content/mu-plugins/linka-nko-donations-admin.php';
$now = new DateTimeImmutable('2026-03-29 12:00:00', wp_timezone());
$filters = linka_nko_donations_admin_filters([], $now);
check($filters['start'] === '2026-02-28' && $filters['end'] === '2026-03-29' && count($filters['days']) === 30, 'Default includes today');
foreach ([7, 30, 90] as $days) {
    check(count(linka_nko_donations_admin_filters(['dn_period' => (string) $days], $now)['days']) === $days, 'Preset length');
}
foreach (['dn_email', 'dn_status', 'dn_period', 'dn_start', 'dn_end', 'dn_page', 'dn_campaign'] as $key) {
    invalid([$key => ['bad']]);
    invalid([$key => null]);
}
foreach ([
    ['dn_status' => 'refunded'], ['dn_period' => '0'], ['dn_email' => str_repeat('x', 191)],
    ['dn_page' => '0'], ['dn_page' => '-1'], ['dn_page' => '1.1'], ['dn_page' => '999999999999999'],
    ['dn_period' => 'custom', 'dn_start' => '2026-02-30', 'dn_end' => '2026-03-01'],
    ['dn_period' => 'custom', 'dn_start' => "2026-03-01\0", 'dn_end' => '2026-03-01'],
    ['dn_period' => 'custom', 'dn_start' => '2026-03-30', 'dn_end' => '2026-03-29'],
    ['dn_period' => 'custom', 'dn_start' => '2025-01-01', 'dn_end' => '2026-01-02'],
] as $input) { invalid($input); }
foreach (['2026-03-29' => 23, '2026-10-25' => 25] as $date => $hours) {
    $day = linka_nko_donations_admin_filters(['dn_period' => 'custom', 'dn_start' => $date, 'dn_end' => $date], $now);
    check(strtotime($day['until'] . ' UTC') - strtotime($day['since'] . ' UTC') === $hours * 3600, 'DST calendar boundary');
}
$GLOBALS['test_timezone'] = 'America/Havana';
$midnight = linka_nko_donations_admin_filters(['dn_period' => 'custom', 'dn_start' => '2026-03-08', 'dn_end' => '2026-03-09'], $now);
check($midnight['days']['2026-03-08'] === ['2026-03-08 05:00:00', '2026-03-09 04:00:00'], 'Skipped midnight has a 23-hour day');
check($midnight['days']['2026-03-09'] === ['2026-03-09 04:00:00', '2026-03-10 04:00:00'], 'Midnight DST does not shift subsequent day');
invalid(['dn_period' => 'custom', 'dn_start' => '2026-03-08', 'dn_end' => '2027-03-09']);
unset($GLOBALS['test_timezone']);
$leap = linka_nko_donations_admin_filters(['dn_period' => 'custom', 'dn_start' => '2024-01-01', 'dn_end' => '2024-12-31'], $now);
check(count($leap['days']) === 366, '366-day inclusive bound');
check(linka_nko_donations_admin_money(30030) === '300,30', 'Exact total format');
check(linka_nko_donations_admin_money(PHP_INT_MAX) === '92 233 720 368 547 758,07', 'Formatting never converts large integer to float');
check(linka_nko_donations_admin_money(linka_nko_donations_admin_average(30030, 2)) === '150,15', 'Exact average');
check(linka_nko_donations_admin_average(1, 2) === 1 && linka_nko_donations_admin_average(0, 0) === 0, 'Average final rounding and empty');

class DonationsAdminDb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public array $queries = [];
    public array $args = [];
    public bool $fail = false;
    public string $fail_kind = '';
    public array $rows = [];
    public function esc_like($value): string { return addcslashes($value, '_%\\'); }
    public function prepare($sql, ...$args): string
    {
        $this->args[] = $args;
        return preg_replace_callback('/%[sd]/', function ($match) use (&$args) {
            $value = array_shift($args);
            return $match[0] === '%d' ? (string) (int) $value : "'" . str_replace("'", "''", (string) $value) . "'";
        }, $sql);
    }
    public function get_var($sql)
    {
        $this->queries[] = $sql;
        $this->last_error = $this->fail_kind === 'count' ? 'synthetic private database error' : '';
        return $this->last_error ? null : '26';
    }
    public function get_results($sql)
    {
        $this->queries[] = $sql;
        $this->last_error = $this->fail || ($this->fail_kind === 'aggregate' && str_contains($sql, 'GROUP BY'))
            ? 'synthetic private database error' : '';
        if ($this->last_error) { return null; }
        if (str_contains($sql, 'linka_donation_subscriptions') || str_contains($sql, 'linka_donation_retention_runs')) { return []; }
        if (str_contains($sql, 'GROUP BY')) {
            if (preg_match("/status = '(failed|canceled|pending|waiting_for_capture)'/", $sql)) { return []; }
            preg_match_all("/THEN '([0-9]{4}-[0-9]{2}-[0-9]{2})'/", $sql, $dates);
            $day = end($dates[1]);
            return [
                (object) ['day' => $day, 'frequency' => 'one_time', 'kopeks' => '10010', 'payments' => '1'],
                (object) ['day' => $day, 'frequency' => 'monthly', 'kopeks' => '20020', 'payments' => '1'],
            ];
        }
        return $this->rows;
    }
}
$wpdb = new DonationsAdminDb();
$campaign_filters = linka_nko_donations_admin_filters(['dn_campaign' => '42'], $now);
linka_nko_donations_admin_data($campaign_filters);
foreach ($wpdb->queries as $query) {
    check(str_contains($query, 'campaign_id = 42'), 'Campaign filter applies to every analytics query');
}
invalid(['dn_campaign' => '0']);
$GLOBALS['schema_version'] = 'old';
$wpdb->queries = [];
linka_nko_donations_admin_data($filters);
check(!str_contains($wpdb->queries[1], 'campaign_id'), 'General admin analytics works during additive migration');
unset($GLOBALS['schema_version']);
$wpdb->queries = [];
$data = linka_nko_donations_admin_data($filters);
check($data['total'] === 30030 && $data['count'] === 2 && $data['average'] === 15015, 'Exact aggregate kopeks');
check(count($data['daily']) === 30 && $data['daily']['2026-02-28'] === 0, 'Zero-filled days');
check($data['pages'] === 2 && $data['page'] === 1, '26 records paginate');
check(count($wpdb->queries) === 3, 'Bounded query count');
check(str_contains($wpdb->queries[0], "COALESCE(paid_at, created_at)") && str_contains($wpdb->queries[0], "ELSE created_at"), 'Effective date by status');
check(str_contains($wpdb->queries[1], 'LIMIT 25 OFFSET 0'), '25-row page');
check(!str_contains($wpdb->queries[2], 'donor_name') && !str_contains($wpdb->queries[2], 'donor_email') && str_contains($wpdb->queries[2], 'GROUP BY'), 'Server-side aggregate only');
foreach (['failed', 'canceled', 'pending', 'waiting_for_capture'] as $status) {
    $filtered = linka_nko_donations_admin_filters(['dn_status' => $status], $now);
    check(linka_nko_donations_admin_data($filtered)['total'] === 0, 'Non-success stats zero');
}
$wild = linka_nko_donations_admin_filters(['dn_email' => "a_%\\'@test", 'dn_page' => '99'], $now);
$data = linka_nko_donations_admin_data($wild);
check($data['page'] === 2, 'Clamp page to last');
check(in_array("%a\\_\\%\\\\'@test%", $wpdb->args[count($wpdb->args) - 3], true), 'Literal partial email escapes wildcard and binds value');
foreach (['count', 'aggregate', 'table'] as $failure) {
    $wpdb->fail_kind = $failure;
    $wpdb->fail = $failure === 'table';
    try { linka_nko_donations_admin_data($filters); throw new LogicException('Query error hidden'); }
    catch (RuntimeException $error) { check(!str_contains($error->getMessage(), 'private'), 'No DB error detail exposed'); }
}
$wpdb->fail = false;
$wpdb->fail_kind = '';
$wpdb->rows = [(object) [
    'id' => 1, 'effective_at' => '2026-03-29 00:00:00', 'amount_value' => '100.10', 'frequency' => 'one_time',
    'status' => 'succeeded', 'donor_name' => '<script>x</script>', 'donor_email' => '"><svg onload=x>',
    'donation_message' => '<img src=x onerror=x>', 'yookassa_payment_id' => '<b>id</b>', 'thank_you_email_sent_at' => null,
    'anonymized_at' => null,
], (object) [
    'id' => 2, 'effective_at' => '2026-03-29 00:00:00', 'amount_value' => '200.20', 'frequency' => 'monthly',
    'status' => 'succeeded', 'donor_name' => 'must not appear', 'donor_email' => 'secret@example.test',
    'donation_message' => 'private message', 'yookassa_payment_id' => 'private-id', 'thank_you_email_sent_at' => null,
    'anonymized_at' => '2026-03-29 01:00:00',
]];
if (in_array('--preview', $argv ?? [], true) || ($_GET['preview'] ?? '') === '1') {
    // Synthetic preview only; no WordPress bootstrap, credentials, HTTP, or payment API.
    $_GET = ['dn_period' => 'custom', 'dn_start' => '2026-02-28', 'dn_end' => '2026-03-29'];
    $wpdb->rows[0]->donor_name = 'Дарья';
    $wpdb->rows[0]->donor_email = 'daria@example.test';
    $wpdb->rows[0]->donation_message = 'Спасибо за вашу работу!';
    $wpdb->rows[0]->yookassa_payment_id = 'synthetic-payment-1';
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Линка — синтетический предпросмотр</title>';
    echo '<style>body{margin:0;padding:28px;background:#f0f0f1;font:14px/1.5 system-ui,sans-serif;color:#25332f}h1{font-size:28px}h2{font-size:21px}a{color:#34685b}.wrap{margin:auto}.button{display:inline-block;padding:0 12px;border:1px solid #839b92;border-radius:4px;background:white;color:#34685b;text-decoration:none;font:inherit;cursor:pointer}.button-primary{color:white}input,select{padding:5px 9px;border:1px solid #82928c;border-radius:4px;background:white;color:#25332f;font:inherit}table{border-collapse:collapse;width:100%;background:white;border:1px solid #dce4e0}td,th{text-align:left;padding:10px}.striped tbody tr:nth-child(odd){background:#f5f8f6}th{font-weight:600}.widefat th{border-bottom:1px solid #dce4e0}.screen-reader-text{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}.notice{padding:8px 16px;background:white;border-left:4px solid #b32d2e}@media(max-width:650px){body{padding:12px}}</style>';
    echo '<link rel="stylesheet" href="/wp-content/mu-plugins/linka-nko-donations-admin/admin.css"><body><p>Синтетические данные · не production</p>';
    linka_nko_render_donations_admin_page();
    echo '<script src="/wp-content/mu-plugins/linka-nko-donations-admin/chart.umd.min.js"></script><script src="/wp-content/mu-plugins/linka-nko-donations-admin/admin.js"></script></body></html>';
    exit;
}
ob_start();
linka_nko_donations_admin_analytics($filters);
$html = ob_get_clean();
check(!str_contains($html, '<script>x') && !str_contains($html, '<img src=x'), 'Escape XSS');
check(!str_contains($html, 'secret@example.test') && !str_contains($html, 'private message') && str_contains($html, 'обезличено'), 'Anonymized records stay anonymous');
preg_match('/<script type="application\/json"[^>]*>(.*?)<\/script>/s', $html, $json);
check(isset($json[1]) && !str_contains($json[1], 'donor') && !str_contains($json[1], '@'), 'Chart JSON has no PI');
check(str_contains($html, '100,10') && str_contains($html, '150,15'), 'Admin keeps kopeks');
check(str_contains($html, 'linka-admin-payments-table') && str_contains($html, 'data-status="succeeded"'), 'Payment table and status styling hooks');
$wpdb->rows[0]->status = 'waiting_for_capture';
ob_start();
linka_nko_donations_admin_analytics($filters);
$waiting_html = ob_get_clean();
check(str_contains($waiting_html, 'Ожидает подтверждения') && str_contains($waiting_html, 'data-status="waiting_for_capture"'), 'Capture status is localized and styled');
$wpdb->rows[0]->status = 'succeeded';
$_GET = [];
ob_start();
linka_nko_render_donations_admin_page();
$full_html = ob_get_clean();
check(str_contains($full_html, 'Ежемесячные пожертвования') && str_contains($full_html, 'Хранение и обезличивание')
    && str_contains($full_html, 'linka_nko_retention_dry_run') && str_contains($full_html, 'Источник')
    && str_contains($full_html, 'consent_evidence'), 'Full subscription and retention UI preserved');
$GLOBALS['allowed'] = false;
$before = count($wpdb->queries);
try { linka_nko_render_donations_admin_page(); throw new LogicException('Access allowed'); }
catch (RuntimeException $error) { check($error->getCode() === 403, 'Admin access denied'); }
check(count($wpdb->queries) === $before, 'Denied before queries');
$GLOBALS['assets'] = [];
linka_nko_donations_admin_assets('toplevel_page_linka-nko-donations');
check($GLOBALS['assets'] === [], 'No assets without capability');
$GLOBALS['allowed'] = true;
linka_nko_donations_admin_assets('dashboard');
check($GLOBALS['assets'] === [], 'No assets on other hooks');
linka_nko_donations_admin_assets('toplevel_page_linka-nko-donations');
check(count($GLOBALS['assets']) === 3, 'Only page-specific local assets');
$wpdb->fail = true;
ob_start();
linka_nko_donations_admin_analytics($filters);
$html = ob_get_clean();
check(str_contains($html, 'notice-error') && !str_contains($html, 'private database') && !str_contains($html, 'application/json'), 'UI query error, not misleading zero charts');
// Execute the generated SQL too when the local PHP has SQLite; CI stubs above need only core PHP.
if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $wpdb = new class extends DonationsAdminDb {
        public PDO $db;
        public function __construct()
        {
            $this->db = new PDO('sqlite::memory:');
            $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->db->exec("CREATE TABLE wp_linka_donation_payments (
                id INTEGER PRIMARY KEY, amount_value DECIMAL(12,2), status TEXT, frequency TEXT,
                created_at TEXT, paid_at TEXT, donor_name TEXT DEFAULT '', donor_email TEXT DEFAULT '',
                donation_message TEXT, yookassa_payment_id TEXT, thank_you_email_sent_at TEXT, anonymized_at TEXT,
                campaign_id INTEGER, campaign_income_kopeks INTEGER, campaign_refunded_kopeks INTEGER, campaign_test INTEGER)");
        }
        public function get_var($sql) { return $this->db->query($sql)->fetchColumn(); }
        public function get_results($sql) { return $this->db->query($sql)->fetchAll(PDO::FETCH_OBJ); }
    };
    $insert = $wpdb->db->prepare('INSERT INTO wp_linka_donation_payments (amount_value,status,frequency,created_at,paid_at,donor_email) VALUES (?,?,?,?,?,?)');
    foreach ([
        ['100.10', 'succeeded', 'one_time', '2026-01-01 10:00:00', '2026-03-28 23:00:00', 'literal_%@test'],
        ['200.20', 'succeeded', 'monthly', '2026-03-29 21:59:59', null, 'literal_%@test'],
        ['900.00', 'succeeded', 'one_time', '2026-03-29 22:00:00', null, 'other@test'],
        ['900.00', 'succeeded', 'one_time', '2026-03-28 22:59:59', null, 'other@test'],
        ['500.00', 'failed', 'one_time', '2026-03-29 10:00:00', '2026-01-01 00:00:00', 'literal_%@test'],
    ] as $row) { $insert->execute($row); }
    $one_day = ['dn_period' => 'custom', 'dn_start' => '2026-03-29', 'dn_end' => '2026-03-29'];
    $data = linka_nko_donations_admin_data(linka_nko_donations_admin_filters($one_day, $now));
    check($data['total'] === 30030 && $data['count'] === 2 && $data['records'] === 3, 'SQL: inclusive start, exclusive end, paid fallback, non-success created date');
    check($data['daily'] === ['2026-03-29' => 30030] && $data['frequencies'] === ['one_time' => 10010, 'monthly' => 20020], 'SQL: daily and frequency totals agree');
    $data = linka_nko_donations_admin_data(linka_nko_donations_admin_filters($one_day + ['dn_status' => 'failed'], $now));
    check($data['total'] === 0 && $data['records'] === 1, 'SQL: failure filter returns no successful aggregate');
    $wpdb->db->exec('UPDATE wp_linka_donation_payments SET campaign_id=42 WHERE id=1');
    $data = linka_nko_donations_admin_data(linka_nko_donations_admin_filters($one_day + ['dn_campaign' => '42'], $now));
    check($data['total'] === 10010 && $data['records'] === 1 && count($data['payments']) === 1, 'SQL: campaign filter isolates the chosen fund');
}
echo "donations-admin: ok\n";
