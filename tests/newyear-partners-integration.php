<?php
if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci'
    || getenv('WORDPRESS_DB_USER') !== 'campaign_test' || getenv('WORDPRESS_DB_HOST') !== '127.0.0.1:33306') {
    throw new RuntimeException('An isolated partners CI database is required.');
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
define('LINKA_NEWYEAR_PARTNERS_TEST', true);
require '/usr/local/share/linka-newyear/partners.php';
function partner_check(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function partner_reject(callable $run): void {
    try { $run(); } catch (RuntimeException $error) { return; }
    throw new RuntimeException('Invalid partner publication accepted.');
}
$raw = get_option('linka_newyear_settings');
$sources = linka_newyear_partner_sources();
$slugs = array_map(static fn(array $s): string => 'linka-partner-' . substr($s['sha256'], 0, 40), $sources);
$find = static fn(): array => get_posts(['post_type' => 'attachment', 'posts_per_page' => -1, 'fields' => 'ids', 'post_name__in' => $slugs]);
$existing = $find();
$tables = linka_nko_donation_tables();
$ledger = static function () use ($wpdb, $tables): string {
    $snapshot = [];
    foreach (['payments', 'subscriptions', 'fundraising_outbox'] as $name) {
        $snapshot[$name] = $wpdb->get_results("SELECT * FROM {$tables[$name]} ORDER BY id", ARRAY_A);
        partner_check($wpdb->last_error === '', 'Cannot snapshot financial fixture.');
    }
    return hash('sha256', serialize($snapshot));
};
$financial = $ledger();
$external = $mail = 0;
$http_filter = static function () use (&$external) { $external++; return new WP_Error('ci_network_blocked', 'No external requests.'); };
$mail_filter = static function () use (&$mail) { $mail++; return true; };
add_filter('pre_http_request', $http_filter);
add_filter('pre_wp_mail', $mail_filter);
$media_filter = $meta_filter = $query_filter = null;
$file = ABSPATH . 'wp-content/mu-plugins/linka-newyear/assets/partners/fastprint.png';
$original = file_get_contents($file);
try {
    $start = array_replace($raw, ['unknown_partner_fixture' => [17], 'supporters' => '',
        'partners' => [['name' => 'Existing CI partner', 'url' => '', 'visible' => false, 'logo_id' => 0, 'alt' => 'Keep this']]]);
    update_option('linka_newyear_settings', $start, false);
    $expected = hash('sha256', serialize($start));
    partner_reject(static fn() => linka_newyear_partner_target(['partners' => [], 'supporters' => '<p>Legacy partner</p>'], $sources, [0, 0]));
    partner_reject(static fn() => linka_newyear_partner_target(['partners' => [['name' => 'Draft', 'visible' => false]], 'supporters' => '<p>Legacy partner</p>'], $sources, [0, 0]));
    partner_check(linka_newyear_apply_partners('--check', $expected)['changed']
        && get_option('linka_newyear_settings') === $start && $find() === $existing, 'Dry-run wrote settings or media.');
    partner_reject(static fn() => linka_newyear_apply_partners('--apply', str_repeat('0', 64)));
    file_put_contents($file, $original . 'corrupt');
    partner_reject(static fn() => linka_newyear_apply_partners('--check', $expected));
    file_put_contents($file, $original);
    $media_filter = static function (array $file): array {
        if (str_contains($file['name'], 'fastprint')) $file['error'] = 'Synthetic media refusal.';
        return $file;
    };
    add_filter('wp_handle_sideload_prefilter', $media_filter);
    partner_reject(static fn() => linka_newyear_apply_partners('--apply', $expected));
    remove_filter('wp_handle_sideload_prefilter', $media_filter);
    $media_filter = null;
    partner_check(get_option('linka_newyear_settings') === $start, 'Partial import changed settings.');
    $meta_filter = static fn($check, $id, $key) => $key === '_linka_newyear_partner_sha256' ? false : $check;
    add_filter('add_post_metadata', $meta_filter, 10, 3);
    add_filter('update_post_metadata', $meta_filter, 10, 3);
    partner_reject(static fn() => linka_newyear_apply_partners('--apply', $expected));
    remove_filter('add_post_metadata', $meta_filter);
    remove_filter('update_post_metadata', $meta_filter);
    $meta_filter = null;
    partner_check(get_option('linka_newyear_settings') === $start, 'Metadata failure changed settings.');
    $result = linka_newyear_apply_partners('--apply', $expected);
    $after = get_option('linka_newyear_settings');
    partner_check($result['changed'] && count($find()) - count($existing) === 3, 'Import retry duplicated media.');
    partner_check(array_diff_key($after, ['partners' => true]) === array_diff_key($start, ['partners' => true])
        && $after['partners'][0] === $start['partners'][0] && count($after['partners']) === 4, 'Unrelated settings or partners were changed.');
    partner_check(linka_newyear_apply_partners('--apply', $expected) === ['ready' => true, 'changed' => false], 'Replay must be a no-op.');
    $imported = $find();
    delete_post_meta($result['attachments'][0], '_linka_newyear_partner_sha256');
    partner_check(!linka_newyear_apply_partners('--apply', hash('sha256', serialize($after)))['changed']
        && $find() === $imported, 'Retained media metadata must be repairable without changing content.');
    $upgrade = $after;
    $third = array_pop($upgrade['partners']);
    partner_check($third['name'] === 'Мой повар' && wp_delete_attachment($third['logo_id'], true) !== false, 'Cannot stage the two-partner upgrade fixture.');
    update_option('linka_newyear_settings', $upgrade, false);
    $retained = $find();
    $upgrade_hash = hash('sha256', serialize($upgrade));
    partner_check(linka_newyear_apply_partners('--check', $upgrade_hash)['changed']
        && $find() === $retained && get_option('linka_newyear_settings') === $upgrade, 'Upgrade dry-run wrote media or settings.');
    linka_newyear_apply_partners('--apply', $upgrade_hash);
    $after = get_option('linka_newyear_settings');
    partner_check(array_slice($after['partners'], 0, 3) === $upgrade['partners']
        && array_diff_key($after, ['partners' => true]) === array_diff_key($upgrade, ['partners' => true])
        && count($after['partners']) === 4 && count($find()) === count($retained) + 1,
        'Adding a third partner must preserve both published partners and import only one attachment.');
    partner_check(linka_newyear_apply_partners('--apply', $upgrade_hash) === ['ready' => true, 'changed' => false], 'Upgrade replay must be a no-op.');
    wp_set_current_user(get_user_by('login', 'campaign_admin')->ID);
    partner_check(linka_newyear_links_input($after['partners'], 'partners') === $after['partners'], 'Published partners must remain editable in the existing CMS.');
    $manual = $after;
    $manual['partners'][1]['alt'] = 'Manual edit';
    update_option('linka_newyear_settings', $manual, false);
    partner_reject(static fn() => linka_newyear_apply_partners('--apply', hash('sha256', serialize($manual))));
    partner_check(get_option('linka_newyear_settings') === $manual, 'A manual partner edit was overwritten.');
    $edited = $after;
    array_pop($edited['partners']);
    update_option('linka_newyear_settings', $edited, false);
    partner_reject(static fn() => linka_newyear_apply_partners('--apply', $expected));
    $query_filter = static fn(string $sql): string => str_contains($sql, 'AND BINARY option_value=BINARY') ? 'INVALID CI SQL' : $sql;
    add_filter('query', $query_filter);
    $suppressed = $wpdb->suppress_errors(true);
    partner_reject(static fn() => linka_newyear_apply_partners('--apply', hash('sha256', serialize($edited))));
    $wpdb->suppress_errors($suppressed);
    remove_filter('query', $query_filter);
    $query_filter = null;
    partner_check(get_option('linka_newyear_settings') === $edited, 'Failed CAS lost a concurrent edit.');
    partner_check($ledger() === $financial && $external === 0 && $mail === 0, 'Partner publication touched financial tables, email or external services.');
    echo "Partner publication, replay, failure recovery and preservation checks passed.\n";
} finally {
    if ($media_filter) remove_filter('wp_handle_sideload_prefilter', $media_filter);
    if ($meta_filter) {
        remove_filter('add_post_metadata', $meta_filter);
        remove_filter('update_post_metadata', $meta_filter);
    }
    if ($query_filter) remove_filter('query', $query_filter);
    file_put_contents($file, $original);
    update_option('linka_newyear_settings', $raw, false);
    foreach (array_diff($find(), $existing) as $id) wp_delete_attachment($id, true);
    remove_filter('pre_http_request', $http_filter);
    remove_filter('pre_wp_mail', $mail_filter);
}
