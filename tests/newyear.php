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
ny_check(linka_newyear_progress(['total' => '320000', 'goal' => '1500000']) === ['collected' => '320 000', 'goal' => '1 500 000', 'percent' => 21], 'Confirmed campaign progress must match the reference.');
ny_check(linka_newyear_progress(['total' => '1600000', 'goal' => '1500000'])['percent'] === 100, 'Progress must not overflow its track.');
ny_check(linka_newyear_progress(['total' => '0', 'goal' => '1500000'])['percent'] === 0, 'An explicitly verified zero is valid.');
foreach ([['total' => '', 'goal' => '1500000'], ['total' => '320000', 'goal' => '0'], ['total' => '320000', 'goal' => ''], ['total' => '-1', 'goal' => '100'], ['total' => [], 'goal' => '100']] as $invalid) {
    ny_check(linka_newyear_progress($invalid) === null, 'Unverified or invalid progress must remain hidden.');
}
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
    public bool $fail = false;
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
echo "Newyear attribution checks passed\n";
