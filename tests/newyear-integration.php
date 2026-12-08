<?php
if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci'
    || getenv('WORDPRESS_DB_USER') !== 'campaign_test'
    || !in_array(getenv('WORDPRESS_DB_HOST'), ['127.0.0.1:33306', '127.0.0.1:3306'], true)) {
    throw new RuntimeException('An isolated campaign test database is required.');
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
$_SERVER['HTTP_HOST'] = 'campaigns.test';
require '/var/www/html/wp-load.php';
add_filter('pre_wp_mail', '__return_true');
function ny_check(bool $result, string $reason): void {
    if (!$result) { throw new RuntimeException($reason); }
}
ny_check(linka_newyear_install(), 'Additive schema installation failed.');
ny_check(linka_newyear_install(), 'Installation must be idempotent.');
$wpdb->query('START TRANSACTION');
$subscription = linka_nko_insert_subscription(1000, 'Synthetic', 'newyear@example.test');
$first = linka_nko_insert_payment(1000, 'Synthetic', 'newyear@example.test', 'monthly', $subscription);
ny_check($first !== null && linka_newyear_attribute($first, $subscription, ['newyear_source' => '1', 'utm_source' => 'ci']), 'Initial payment must save its attribution.');
$wpdb->query('COMMIT');
update_option('linka_newyear_settings', ['seasonal' => false], false);
$next = linka_nko_insert_payment(1000, 'Synthetic', 'newyear@example.test', 'monthly', $subscription);
ny_check(linka_newyear_attribution($next)->source === 'newyear-2026', 'Later recurring charge must retain original source.');
$new = linka_nko_insert_payment(1000, 'Synthetic', 'newyear@example.test', 'one_time', null);
ny_check(linka_newyear_attribute($new, null, ['newyear_source' => '1']), 'Evergreen insert failed.');
ny_check(linka_newyear_attribution($new)->source === 'evergreen', 'New payment must use new season.');
$old = linka_nko_insert_payment(1000, 'Synthetic', 'legacy@example.test', 'one_time', null);
ny_check(linka_newyear_attribution($old) === null, 'Existing general payment must remain untagged.');
$html = linka_newyear_html();
ny_check(!str_contains($html, 'donation-total'), 'Unverified total must be absent.');
ny_check(!str_contains($html, '838'), 'Unconfirmed third statistic must be absent.');
$form = linka_nko_render_donation_fields(null, true);
ny_check(str_contains($form, 'value="2000"') && str_contains($form, 'name="newyear_source"'), 'Newyear preset or source missing.');
ny_check(str_contains($form, 'name="personal_data_consent"') && str_contains($form, 'name="offer_accepted"'), 'Separate legal consents lost.');
ny_check(!str_contains($form, 'name="campaign_id"'), 'General donation incorrectly became targeted.');
$rolled = null;
$wpdb->query('START TRANSACTION');
$rolled = linka_nko_insert_payment(1000, 'Synthetic', 'rollback@example.test', 'one_time', null);
ny_check(linka_newyear_attribute($rolled, null, ['newyear_source' => '1']), 'Transactional insert failed.');
$wpdb->query('ROLLBACK');
ny_check(linka_newyear_attribution($rolled) === null, 'Attribution survived rolled-back payment.');
foreach ([99, 300001] as $amount) {
    ny_check(linka_nko_get_donation_amount(['donation_amount' => 'custom', 'custom_amount' => (string) $amount]) === null, 'Out-of-range amount accepted.');
}
foreach ([100, 2000, 300000] as $amount) {
    ny_check(linka_nko_get_donation_amount(['donation_amount' => 'custom', 'custom_amount' => (string) $amount]) === $amount, 'Valid amount rejected.');
}
update_option('linka_newyear_settings', ['seasonal' => true, 'total' => '320000', 'goal' => '1500000', 'total_date' => '2026-12-08'], false);
$html = linka_newyear_html();
ny_check(str_contains($html, 'aria-valuenow="21"') && str_contains($html, '320 000') && str_contains($html, '1 500 000'), 'Confirmed goal and net total must render as 21 percent.');
update_option('linka_newyear_settings', ['seasonal' => true, 'total' => '320000', 'goal' => '', 'total_date' => '2026-12-08'], false);
$html = linka_newyear_html();
ny_check(!str_contains($html, 'role="progressbar"') && str_contains($html, '320 000'), 'Removing the goal must retain a verified total without a progress bar.');
update_option('linka_newyear_settings', ['seasonal' => false, 'total' => '320000', 'goal' => '1500000', 'total_date' => '2026-12-08'], false);
$html = linka_newyear_html();
ny_check(!str_contains($html, 'role="progressbar"') && str_contains($html, 'Новогодняя кампания: поступило на'), 'Evergreen mode must keep the historical total separate.');
update_option('linka_newyear_settings', ['seasonal' => true], false);
$_SERVER['REQUEST_METHOD'] = 'GET';
wp_set_current_user(get_user_by('login', 'campaign_admin')->ID);
require_once ABSPATH . 'wp-admin/includes/template.php';
ob_start();
linka_newyear_admin();
$admin = ob_get_clean();
ny_check($wpdb->last_error === '' && str_contains($admin, 'newyear-2026') && str_contains($admin, 'evergreen'), 'Admin accounting must show historical and current sources.');
ny_check(str_contains($admin, '>сказать</textarea>') && str_contains($admin, '>что</textarea>'), 'Every word of the heading must be editable, including short text nodes.');
update_option('linka_newyear_settings', ['seasonal' => true, 'copy' => [
    hash('sha256', 'Поэтому сейчас нам очень нужна ваша поддержка!') => 'Тест <script>alert(1)</script>',
]], false);
$html = linka_newyear_html();
ny_check(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>alert(1)</script>'), 'Edited copy must remain text, not executable markup.');
update_option('linka_newyear_settings', ['seasonal' => true], false);
$document = new DOMDocument();
@$document->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$nodes = (new DOMXPath($document))->query('//em[text()="желания"]');
ny_check($nodes->length === 2, 'The fixture must cover equal words in two headings.');
$key = linka_newyear_copy_key($nodes->item(0)->firstChild);
update_option('linka_newyear_settings', ['seasonal' => true, 'copy' => [$key => 'пожелания']], false);
$html = linka_newyear_html();
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
$xpath = new DOMXPath($document);
ny_check($xpath->query('//em[text()="пожелания"]')->length === 1 && $xpath->query('//em[text()="желания"]')->length === 1, 'Editing one heading must not change another heading with equal words.');
update_option('linka_newyear_settings', ['seasonal' => true], false);
echo "Newyear WordPress integration checks passed\n";
