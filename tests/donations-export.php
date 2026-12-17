<?php
/** Synthetic checks; never connects to WordPress, production, or payment APIs. */
define('ABSPATH', __DIR__ . '/');
function add_action(...$args): void { $GLOBALS['hooks'][$args[0]] = $args[1]; }
function add_shortcode(...$args): void {}
function current_user_can($cap): bool { return in_array($cap, $GLOBALS['caps'] ?? [], true); }
function wp_timezone(): DateTimeZone { return new DateTimeZone($GLOBALS['timezone'] ?? 'Europe/Berlin'); }
function wp_unslash($value) { return $value; }
function wp_die($message, $title = '', $args = []): void { throw new RuntimeException($message, $args['response'] ?? 500); }
function check_admin_referer(...$args): void
{
    $GLOBALS['nonce_checked'] = true;
    check(($args[0] ?? '') === 'linka_nko_download_donations_export', 'Nonce action matches form');
    if (!($GLOBALS['valid_nonce'] ?? false)) { wp_die('nonce', '', ['response' => 403]); }
}
function admin_url($path): string { return '/wp-admin/' . $path; }
function esc_html($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value): string { return esc_html($value); }
function esc_url($value): string { return esc_attr($value); }
function wp_nonce_field(...$args): void {}
function submit_button($label, ...$args): void { echo '<button>' . esc_html($label) . '</button>'; }
function add_submenu_page(...$args): void { $GLOBALS['menus'][] = $args; }
function wp_date($format, $timestamp): string
{
    return (new DateTimeImmutable('@' . $timestamp))->setTimezone(wp_timezone())->format($format);
}
function check(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
function rejected(callable $call, int $code): void
{
    try { $call(); } catch (RuntimeException $error) {
        check($error->getCode() === $code, 'Unexpected error: ' . $error->getMessage());
        return;
    }
    throw new LogicException('Expected rejection');
}
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-donations.php';
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-registries.php';
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-donations-export.php';

class DonationExportDb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public array $queries = [];
    public array $rows = [];
    public bool $fail = false;
    public function prepare($sql, ...$args): string
    {
        return preg_replace_callback('/%[sd]/', function ($match) use (&$args) {
            $value = array_shift($args);
            return $match[0] === '%d' ? (string) (int) $value : "'" . str_replace("'", "''", (string) $value) . "'";
        }, $sql);
    }
    public function get_results($sql)
    {
        $this->queries[] = $sql;
        $this->last_error = $this->fail ? 'private database diagnostic' : '';
        return $this->fail ? null : $this->rows;
    }
}
$wpdb = new DonationExportDb();
foreach ([[], ['read', 'view_linka_registries'], ['edit_posts']] as $caps) {
    $GLOBALS['caps'] = $caps;
    check(!linka_nko_donations_export_allowed(), 'No implicit accountant/editor access');
    rejected('linka_nko_donations_export_page', 403);
    rejected('linka_nko_download_donations_export', 403);
}
check($wpdb->queries === [], 'Access denied before donor query');
foreach ([['manage_options'], ['read', 'view_linka_registries', 'export_linka_donations']] as $caps) {
    $GLOBALS['caps'] = $caps;
    check(linka_nko_donations_export_allowed(), 'Admin or personal capability allows export');
}
check(($GLOBALS['hooks']['admin_post_linka_nko_download_donations_export'] ?? '') === 'linka_nko_download_donations_export', 'Authenticated POST handler registered');
check(!isset($GLOBALS['hooks']['admin_post_nopriv_linka_nko_download_donations_export']), 'No anonymous export handler');
$_SERVER['REQUEST_METHOD'] = 'GET';
rejected('linka_nko_download_donations_export', 405);
$_SERVER['REQUEST_METHOD'] = 'POST';
rejected('linka_nko_download_donations_export', 403);
check($GLOBALS['nonce_checked'] && $wpdb->queries === [], 'Nonce checked before donor query');
$GLOBALS['valid_nonce'] = true;
foreach ([
    ['dn_start' => ['bad'], 'dn_end' => '2026-03-29'],
    ['dn_start' => '2026-02-30', 'dn_end' => '2026-03-29'],
    ['dn_start' => '2026-03-30', 'dn_end' => '2026-03-29'],
    ['dn_start' => '2025-01-01', 'dn_end' => '2026-03-29'],
] as $_POST) {
    rejected('linka_nko_download_donations_export', 400);
}
check($wpdb->queries === [], 'Invalid dates rejected before donor query');
require_once __DIR__ . '/../wp-content/mu-plugins/linka-nko-donations-admin.php';
$filters = linka_nko_donations_admin_filters(['dn_period' => 'custom', 'dn_start' => '2026-03-29', 'dn_end' => '2026-03-29']);
$row = (object) [
    'id' => 1, 'effective_at' => '2026-03-29 10:00:00', 'amount_value' => '100.10',
    'status' => 'succeeded', 'donor_name' => " \t=HYPERLINK(\"x\");\nПривет",
    'donor_email' => 'donor@example.test', 'anonymized_at' => null,
];
$wpdb->rows = [];
$stream = linka_nko_donations_export_csv($filters);
$empty = stream_get_contents($stream);
fclose($stream);
check(str_starts_with($empty, "\xEF\xBB\xBF"), 'Excel UTF-8 BOM');
check(count(explode("\n", trim($empty))) === 1, 'Empty CSV contains headers only');
$wpdb->rows = [];
foreach (['succeeded', 'pending', 'waiting_for_capture', 'failed', 'canceled'] as $status) {
    $copy = clone $row;
    $copy->status = $status;
    $wpdb->rows[] = $copy;
}
$anonymous = clone $row;
$anonymous->anonymized_at = '2026-03-30 00:00:00';
$anonymous->donor_email = 'must-not-appear@example.test';
$wpdb->rows[] = $anonymous;
for ($i = 0; $i < 25; $i++) { $wpdb->rows[] = clone $row; }
$stream = linka_nko_donations_export_csv($filters);
$csv = stream_get_contents($stream);
rewind($stream);
$headers = fgetcsv($stream, 0, ';', '"', '');
$parsed = [];
while (($line = fgetcsv($stream, 0, ';', '"', '')) !== false) { $parsed[] = $line; }
fclose($stream);
check(count($headers) === 5 && count($parsed) === 31, 'All rows exported, not one admin page');
check($parsed[0] === ['29.03.2026 12:00', '100,10', 'succeeded', "'" . $row->donor_name, 'donor@example.test'], 'Localized time, exact kopeks, safe CSV round-trip');
check(array_column(array_slice($parsed, 0, 5), 2) === ['succeeded', 'pending', 'waiting_for_capture', 'failed', 'canceled'], 'Every payment status preserved');
check($parsed[5][3] === '' && $parsed[5][4] === '' && !str_contains($csv, 'must-not-appear'), 'Anonymized PI suppressed');
$sql = end($wpdb->queries);
check(str_contains($sql, "COALESCE(paid_at, created_at)") && str_contains($sql, 'ELSE created_at'), 'Same date semantics as analytics');
check(str_contains($sql, 'LIMIT 10001') && str_contains($sql, 'ORDER BY effective_at DESC, id DESC'), 'Bounded single-query snapshot');
$wpdb->rows = array_fill(0, 10000, $row);
$stream = linka_nko_donations_export_csv($filters);
$count = 0;
while (fgetcsv($stream, 0, ';', '"', '') !== false) { $count++; }
fclose($stream);
check($count === 10001, 'Exactly 10000 payments plus header are accepted');
$wpdb->rows = array_fill(0, 10001, $row);
rejected(fn() => linka_nko_donations_export_csv($filters), 400);
$wpdb->rows = [];
$wpdb->fail = true;
try { linka_nko_donations_export_csv($filters); throw new LogicException('SQL error hidden'); }
catch (RuntimeException $error) { check(!str_contains($error->getMessage(), 'private'), 'No SQL diagnostic leak'); }
$wpdb->fail = false;
ob_start();
linka_nko_donations_export_page();
$html = ob_get_clean();
check(str_contains($html, 'linka_nko_download_donations_export') && str_contains($html, 'name="dn_start"') && str_contains($html, 'name="dn_end"'), 'POST date form is available');

// Execute the SQL against synthetic data too when SQLite is available.
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $wpdb = new class extends DonationExportDb {
        public PDO $db;
        public function __construct()
        {
            $this->db = new PDO('sqlite::memory:');
            $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->db->exec('CREATE TABLE wp_linka_donation_payments (id INTEGER PRIMARY KEY,
                created_at TEXT, paid_at TEXT, amount_value TEXT, status TEXT, donor_name TEXT,
                donor_email TEXT, anonymized_at TEXT)');
        }
        public function get_results($sql) { return $this->db->query($sql)->fetchAll(PDO::FETCH_OBJ); }
    };
    $insert = $wpdb->db->prepare('INSERT INTO wp_linka_donation_payments (created_at,paid_at,amount_value,status,donor_email) VALUES (?,?,?,?,?)');
    foreach ([
        ['2026-01-01 10:00:00', '2026-03-28 23:00:00', '100.10', 'succeeded', 'start@test'],
        ['2026-03-29 21:59:59', null, '200.20', 'succeeded', 'fallback@test'],
        ['2026-03-29 22:00:00', null, '900.00', 'pending', 'outside@test'],
        ['2026-03-28 22:59:59', null, '900.00', 'failed', 'before@test'],
        ['2026-03-29 10:00:00', '2026-01-01 00:00:00', '500.00', 'canceled', 'created@test'],
    ] as $values) { $insert->execute($values); }
    $stream = linka_nko_donations_export_csv($filters);
    $csv = stream_get_contents($stream);
    fclose($stream);
    check(str_contains($csv, 'start@test') && str_contains($csv, 'fallback@test') && str_contains($csv, 'created@test'), 'SQL inclusive DST start, fallback and non-success creation date');
    check(!str_contains($csv, 'outside@test') && !str_contains($csv, 'before@test'), 'SQL excludes both outside boundaries');
}
echo "donations-export: ok\n";
