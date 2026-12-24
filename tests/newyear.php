<?php
define('ABSPATH', __DIR__ . '/');
$options = ['linka_newyear_installed' => '1'];
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function wp_json_encode($value) { return json_encode($value); }
function wp_salt($scheme) { return 'only-a-test-salt'; }
function home_url($path) { return 'https://nkolinka.ru' . $path; }
require __DIR__ . '/../wp-content/mu-plugins/linka-newyear/core.php';
function ny_check(bool $result, string $reason): void {
    if (!$result) { throw new RuntimeException($reason); }
}
$valid = ['utm_source' => 'partner-1', 'utm_medium' => 'qr', 'utm_campaign' => 'newyear-2026'];
ny_check(linka_newyear_utm($valid + ['donor_email' => 'private@example.test']) === $valid, 'Unexpected attribution fields.');
foreach (['email@example.test', 'https://example.test', '<script>', 'arbitrary text', ['bad'], str_repeat('x', 65)] as $bad) {
    ny_check(linka_newyear_utm(['utm_source' => $bad]) === [], 'Rejected free-text or array UTM.');
}
ny_check(linka_newyear_settings()['total'] === '', 'An unverified zero must not be published.');
$net = ['collected_kopeks' => '32000000', 'pending_income' => false, 'checked_at' => '2026-12-11 00:00:00'];
ny_check(linka_newyear_public_progress() === null, 'Rolling old root must fail closed without the totals helper.');
ny_check(linka_newyear_progress(['total' => '999999', 'goal' => '1500000'], $net) === [
    'collected_kopeks' => '32000000', 'goal_kopeks' => '150000000', 'percent' => 21,
    'pending_income' => false, 'checked_at' => '2026-12-11 00:00:00',
], 'Explicit NET must ignore historical manual total.');
ny_check(linka_newyear_progress(['goal' => '1500000'], array_replace($net, ['collected_kopeks' => (string) PHP_INT_MAX]))['percent'] === 100, 'Progress must clamp without integer overflow.');
ny_check(linka_newyear_money((string) PHP_INT_MAX) === '92 233 720 368 547 758,07 ₽', 'Money must retain exact large kopeks without floats.');
ny_check(linka_newyear_progress(['goal' => '1500000'], array_replace($net, ['collected_kopeks' => '0']))['percent'] === 0, 'A verified zero is valid.');
ny_check(linka_newyear_progress(['goal' => ''], $net)['goal_kopeks'] === null
    && linka_newyear_progress(['goal' => ''], $net)['percent'] === null, 'NET without optional goal must remain available.');
ny_check(linka_newyear_progress(['total' => '320000', 'goal' => '1500000']) === null, 'Manual total is not an automatic NET fallback.');
foreach (['-1', '1.50', '01', '', [], '9223372036854775808'] as $invalid) {
    ny_check(linka_newyear_progress(['goal' => '100'], array_replace($net, ['collected_kopeks' => $invalid])) === null, 'Invalid NET must remain unavailable.');
}
ny_check(linka_newyear_progress(['goal' => '0'], $net) === null, 'Invalid goal must not become a valid progress response.');
ny_check(linka_newyear_progress([], array_replace($net, ['pending_income' => 'true'])) === null, 'Pending must be strictly boolean.');
ny_check(linka_newyear_amounts('500, 1000, 2000, 3000, 5000') === [500, 1000, 2000, 3000, 5000], 'Approved presets must be editable.');
ny_check(linka_newyear_amounts('500,2000') === [500,2000], 'The new 2000 default must not require a separate 1000 preset.');
foreach (['99,2000', '2000,300001', '2000,2000', '500,1000', '2000,2e3'] as $bad) {
    ny_check(linka_newyear_amounts($bad) === null, 'Invalid or ambiguous presets accepted.');
}
ny_check(linka_newyear_photo_style(['hero_x' => 0, 'hero_y' => 100, 'hero_scale' => 2], 'hero') === 'object-position:0% 100%;transform:scale(2);transform-origin:0% 100%', 'Zoom must preserve the chosen focal point.');
ny_check(linka_newyear_photo_style(['hero_x' => -50, 'hero_y' => 999, 'hero_scale' => 90], 'hero') === 'object-position:0% 100%;transform:scale(2);transform-origin:0% 100%', 'Photo controls must stay within safe bounds.');
ny_check(linka_newyear_result_key(1) !== linka_newyear_result_key(2), 'Result keys must bind one payment.');
$payload = ['confirmation' => ['return_url' => 'existing'], 'metadata' => ['purpose' => 'statutory_voluntary_donation']];
ny_check(linka_newyear_payment_payload($payload, 42, []) === $payload, 'Existing payment flow changed.');
$new = linka_newyear_payment_payload($payload, 42, ['newyear_source' => '1']);
ny_check($new['metadata']['fundraising_source'] === 'newyear-2026', 'Wrong seasonal source.');
ny_check(str_contains($new['confirmation']['return_url'], linka_newyear_result_key(42)), 'Missing proof in return URL.');
ny_check($new['metadata']['purpose'] === 'statutory_voluntary_donation', 'Legal purpose changed.');
final class NewyearTestDb {
    public string $prefix = 'wp_';
    public array $rows = [];
    public array $queries = [];
    public bool $fail = false;
    public function prepare($sql, ...$args) { return $sql; }
    public function query($sql) { $this->queries[] = $sql; return 1; }
    public function insert($table, $row) {
        if ($this->fail) { return false; }
        $this->rows[] = $row;
        return 1;
    }
}
$wpdb = new NewyearTestDb();
ny_check(linka_newyear_attribute(42, null, []) && $wpdb->rows === [], 'Legacy payment must remain untagged.');
ny_check(linka_newyear_attribute(42, 17, ['newyear_source' => '1'] + $valid), 'Attribution insert failed.');
ny_check($wpdb->rows[0]['source'] === 'newyear-2026' && $wpdb->rows[0]['subscription_id'] === 17, 'Subscription source not retained.');
$options['linka_newyear_settings'] = ['seasonal' => false];
ny_check(linka_newyear_attribute(43, null, ['newyear_source' => '1']), 'Evergreen attribution failed.');
ny_check($wpdb->rows[1]['source'] === 'evergreen' && $wpdb->rows[0]['source'] === 'newyear-2026', 'Season switch changed historical source.');
$wpdb->fail = true;
ny_check(!linka_newyear_attribute(44, null, ['newyear_source' => '1']), 'Write failure must abort payment transaction.');
$options['linka_newyear_installed'] = '';
ny_check(!linka_newyear_attribute(45, null, ['newyear_source' => '1']), 'Uninstalled storage must fail closed.');
// A throwing send_json stub exercises the terminal public route without exiting.
final class NewyearJson extends RuntimeException {
    public function __construct(public array $body, public int $status) { parent::__construct('json'); }
}
function status_header($status) {}
function nocache_headers() {}
function wp_send_json($body, $status) { throw new NewyearJson($body, $status); }
function ny_response(string $method): NewyearJson {
    $_SERVER['REQUEST_URI'] = '/newyear-progress/';
    $_SERVER['REQUEST_METHOD'] = $method;
    try { linka_newyear_route(); } catch (NewyearJson $response) { return $response; }
    throw new RuntimeException('Progress route did not terminate.');
}
ny_check(ny_response('GET')->status === 503 && ny_response('GET')->body === ['error' => 'progress_unavailable'], 'Missing rolling helper must return 503 without fake money.');
foreach (['POST', 'HEAD', 'DELETE'] as $method) {
    ny_check(ny_response($method)->status === 405, 'Public progress is strictly GET-only.');
}
if (!function_exists('linka_newyear_totals')) {
    function linka_newyear_totals() { return $GLOBALS['ny_totals']; }
}
$options['linka_newyear_settings'] = ['total' => '999999', 'goal' => '1500000'];
$options['linka_newyear_installed'] = '1';
$ny_totals = $net;
$queries_before_progress = $wpdb->queries;
$rows_before_progress = $wpdb->rows;
$_GET = ['event' => 'visit', 'utm_source' => 'polling'];
$response = ny_response('GET');
ny_check($response->status === 200 && $response->body === linka_newyear_progress($options['linka_newyear_settings'], $net), 'Public JSON must be exactly the NET contract.');
ny_check($wpdb->queries === $queries_before_progress && $wpdb->rows === $rows_before_progress, 'Polling GET must terminate before analytics and never write visit/share/payment counters, even with event parameters.');
$_GET = [];
$ny_totals = new stdClass();
ny_check(ny_response('GET')->status === 503 && !isset(ny_response('GET')->body['collected_kopeks']), 'Read error must not publish zero.');
ny_check(function_exists('linka_newyear_copy_id'), 'Semantic copy identity is required before rearranging sections.');
$copy_doc = new DOMDocument();
$copy_doc->loadHTML('<div><p data-copy-id="hero.intro.1">Original</p><p>Original</p><p>Original</p></div>');
$copy_nodes = (new DOMXPath($copy_doc))->query('//p/text()');
ny_check(linka_newyear_copy_key($copy_nodes->item(0)) === hash('sha256', 'v2|hero.intro.1'), 'A semantic copy key must not depend on path or wording.');
ny_check(linka_newyear_copy_id($copy_nodes->item(1)) === null, 'Unmarked legacy text must retain its old identity.');
ny_check(linka_newyear_copy_key($copy_nodes->item(1)) !== linka_newyear_copy_key($copy_nodes->item(2)), 'Equal unmarked leaves in distinct locations must retain independent keys.');
$copy_nodes->item(0)->nodeValue = 'Edited';
ny_check(linka_newyear_copy_key($copy_nodes->item(0)) === hash('sha256', 'v2|hero.intro.1'), 'Editing a marked leaf must retain its key.');
echo "Newyear attribution and semantic copy checks passed\n";
