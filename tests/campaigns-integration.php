<?php
/** Integration fixture for an isolated CI WordPress installation, never a production bootstrap. */
if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci' ||
    getenv('WORDPRESS_DB_USER') !== 'campaign_test' ||
    !in_array(getenv('WORDPRESS_DB_HOST'), ['127.0.0.1:33306', '127.0.0.1:3306'], true)) {
    throw new RuntimeException('An isolated campaign test database is required.');
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
$_SERVER['HTTP_HOST'] = 'campaigns.test';
$mode = $argv[1] ?? '';

if ($mode === 'install') {
    define('WP_INSTALLING', true);
    define('WPMU_PLUGIN_DIR', '/unused-in-campaign-installer');
    require '/var/www/html/wp-load.php';
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    add_filter('pre_wp_mail', '__return_true');
    if (!is_blog_installed()) {
        wp_install('Campaigns CI', 'campaign_admin', 'admin@example.test', false);
    }
    return;
}
if ($mode === '') {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' install', $code);
    if ($code !== 0) {
        throw new RuntimeException('WordPress installation failed.');
    }
}
require '/var/www/html/wp-load.php';
add_filter('pre_wp_mail', '__return_true');
add_filter('wp_die_handler', static fn() => static function ($message): void {
    throw new RuntimeException('Unexpected WordPress termination: ' . wp_strip_all_tags((string) $message));
});

function campaign_check(bool $result, string $reason): void
{
    if (!$result) {
        throw new RuntimeException($reason);
    }
}

$store = $wpdb->prefix . 'linka_campaigns';
$payments = linka_nko_donation_tables()['payments'];
if ($mode === 'worker') {
    $id = (int) $argv[2];
    $wpdb->query('START TRANSACTION');
    echo "ready\n";
    flush();
    $row = linka_nko_campaign_get($id, true);
    campaign_check($row !== null, 'Worker must find and lock the campaign.');
    campaign_check(linka_nko_campaign_refresh_locked($id), 'Concurrent refresh failed.');
    $wpdb->query('COMMIT');
    echo "committed\n";
    return;
}
campaign_check(linka_nko_campaign_schema_ready(), 'Campaign schema unavailable.');
campaign_check(shortcode_exists('linka_campaigns') && post_type_exists('linka_campaign'), 'Campaign bootstrap failed.');
campaign_check(!linka_nko_campaign_payments_enabled(), 'Clean install must not enable campaign donations.');
campaign_check(str_contains(do_shortcode('[linka_campaigns]'), 'Открытые сборы'), 'Listing shortcode not rendered.');
campaign_check(str_contains(do_shortcode('[linka_donation_form]'), 'linka_nko_create_donation'), 'General donation entry lost.');
wp_set_current_user(get_user_by('login', 'campaign_admin')->ID);
$id = wp_insert_post(['post_type' => 'linka_campaign', 'post_status' => 'auto-draft', 'post_title' => 'CI project']);
campaign_check(is_int($id) && $id > 0, 'Draft creation failed.');
$picture = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => 'CI picture'], 'ci-picture.png', $id);
wp_update_attachment_metadata($picture, ['width' => 100, 'height' => 100, 'file' => 'ci-picture.png', 'sizes' => []]);
$fields = ['linka_campaign_nonce' => wp_create_nonce('linka_campaign_save_' . $id),
    'linka_campaign_version' => '0', 'linka_campaign_goal' => '950', 'linka_campaign_kind' => 'project',
    'linka_campaign_purpose' => 'CI purpose', 'linka_campaign_beneficiary' => 'CI project',
    'linka_campaign_thumbnail' => (string) $picture, 'linka_campaign_legal_checked' => '1'];
$_POST = $fields;
$updated = wp_update_post(['ID' => $id, 'post_status' => 'publish', 'post_title' => 'CI project',
    'post_content' => 'Synthetic integration fixture.'], true);
campaign_check($updated === $id && get_post_status($id) === 'publish' && linka_nko_campaign_get($id)->state === 'active',
    'Admin publish must commit both the post and the campaign.');
campaign_check(get_post_thumbnail_id($id) === $picture, 'Main picture was not saved.');
$_POST = [];
campaign_check(str_contains(do_shortcode('[linka_campaigns scope="active"]'), 'CI project'), 'Published campaign missing from active list.');
$version = (int) linka_nko_campaign_get($id)->version;
$wpdb->query('START TRANSACTION');
linka_nko_campaign_get($id, true);
$late = linka_nko_insert_payment(1000, 'CI', 'late@example.test', 'one_time', null, '',
    ['campaign_id' => $id, 'campaign_version' => $version, 'campaign_goal_kopeks' => 95000]);
campaign_check(is_int($late), 'Failed to reserve second payment before closure.');
$wpdb->query('COMMIT');
$payment_id = linka_nko_insert_payment(1000, 'CI', 'ci@example.test', 'one_time', null);
campaign_check(is_int($payment_id), 'Legacy insert failed after migration.');
campaign_check($wpdb->get_var($wpdb->prepare("SELECT campaign_id FROM $payments WHERE id=%d", $payment_id)) === null, 'Legacy payment was attributed.');
$wpdb->query('START TRANSACTION');
linka_nko_campaign_get($id, true);
$worker = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $id], [1 => ['pipe', 'w']], $pipes);
campaign_check(is_resource($worker) && trim((string) fgets($pipes[1])) === 'ready', 'Second database session failed to start.');
campaign_check($wpdb->update($payments, ['campaign_id' => $id, 'status' => 'succeeded',
    'campaign_test' => 0, 'campaign_income_kopeks' => 96000], ['id' => $payment_id]) === 1, 'Fixture payment update failed.');
$wpdb->query('COMMIT');
campaign_check(trim((string) fgets($pipes[1])) === 'committed', 'Concurrent refresh failed to finish.');
fclose($pipes[1]);
campaign_check(proc_close($worker) === 0, 'Worker failed.');
campaign_check(linka_nko_campaign_get($id)->state === 'closed', 'Concurrent refresh did not observe committed net amount.');
campaign_check(linka_nko_campaign_totals([$id])[$id]['collected_kopeks'] === 96000, 'Incorrect confirmed income.');
$wpdb->query('START TRANSACTION');
linka_nko_campaign_get($id, true);
$wpdb->update($payments, ['campaign_refunded_kopeks' => 100000], ['id' => $payment_id]);
campaign_check(linka_nko_campaign_refresh_locked($id), 'Refund refresh failed.');
$wpdb->query('COMMIT');
campaign_check(linka_nko_campaign_get($id)->state === 'closed', 'Refund reopened campaign.');
campaign_check(linka_nko_campaign_totals([$id])[$id]['collected_kopeks'] === 0, 'Negative contribution after refund.');
putenv('YOOKASSA_SHOP_ID=campaign_ci_only');
$verified = ['id' => "ci-$late", 'recipient' => ['account_id' => 'campaign_ci_only'],
    'amount' => ['currency' => 'RUB', 'value' => '1000.00'], 'test' => false, 'paid' => true, 'status' => 'succeeded',
    'metadata' => ['campaign_id' => (string) $id, 'campaign_version' => (string) $version, 'local_payment_id' => (string) $late,
        'purpose' => 'statutory_voluntary_donation', 'site' => home_url('/')]];
campaign_check(linka_nko_sync_verified_payment_from_yookassa($verified, $late), 'Late verified payment failed.');
campaign_check(linka_nko_campaign_totals([$id])[$id] === ['collected_kopeks' => 0, 'pending_income' => true], 'Unknown income must be visible but uncounted.');
$verified['income_amount'] = ['currency' => 'RUB', 'value' => '963.40'];
$verified['refunded_amount'] = ['currency' => 'RUB', 'value' => '500.00'];
campaign_check(linka_nko_sync_verified_payment_from_yookassa($verified, null), 'Partial refund sync failed.');
unset($verified['refunded_amount']);
campaign_check(linka_nko_sync_verified_payment_from_yookassa($verified, null), 'Replay failed.');
campaign_check(linka_nko_campaign_totals([$id])[$id] === ['collected_kopeks' => 46340, 'pending_income' => false], 'Replay regressed partial refund or counted twice.');
$_POST = $fields;
$_POST['linka_campaign_version'] = (string) linka_nko_campaign_get($id)->version;
$_POST['linka_campaign_goal'] = '2000';
wp_update_post(['ID' => $id, 'post_status' => 'private'], true);
$_POST = [];
campaign_check(linka_nko_campaign_get($id)->state === 'closed', 'Changing the goal reopened a closed campaign.');
campaign_check(linka_nko_campaign_public_record($id) === null, 'Private campaign visible after withdrawal.');
campaign_check(wp_delete_post($id, true) === false, 'Published payment history can be deleted.');
if (!get_page_by_path('donate')) {
    wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Donate',
        'post_name' => 'donate', 'post_content' => 'Keep original content. [linka_donation_form]']);
}
$installer = '/usr/local/share/linka-campaigns/campaign-pages.php';
foreach (['--check', '--apply', '--apply'] as $phase) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($installer) . ' ' . $phase, $code);
    campaign_check($code === 0, 'Page release failed at ' . $phase);
}
clean_post_cache(get_page_by_path('donate')->ID);
$donate = get_page_by_path('donate')->post_content;
campaign_check(substr_count($donate, '[linka_donation_form]') === 1 && substr_count($donate, '[linka_campaigns scope="active"]') === 1
    && str_contains($donate, 'Keep original content.'), 'Content release must be idempotent and preserve the original form.');
echo "Campaigns: real WordPress, ledger, concurrent closure and refund passed.\n";
