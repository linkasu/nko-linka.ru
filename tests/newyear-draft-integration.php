<?php
if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci'
    || getenv('WORDPRESS_DB_USER') !== 'campaign_test' || getenv('WORDPRESS_DB_HOST') !== '127.0.0.1:33306') {
    throw new RuntimeException('An isolated draft CI database is required.');
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
define('LINKA_NEWYEAR_DRAFT_TEST', true);
require '/usr/local/share/linka-newyear/draft.php';
function draft_check(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function draft_reject(callable $run): void {
    try { $run(); } catch (RuntimeException $error) { return; }
    throw new RuntimeException('An invalid draft operation was accepted.');
}
$raw = get_option('linka_newyear_settings');
$admin = get_user_by('login', 'campaign_admin');
wp_set_current_user($admin->ID);
$existing = get_posts(['post_type' => 'attachment', 'posts_per_page' => -1, 'fields' => 'ids',
    'meta_key' => '_linka_newyear_draft_sha256']);
$manifest_file = ABSPATH . 'wp-content/mu-plugins/linka-newyear/draft-20261221.json';
$original_manifest = file_get_contents($manifest_file);
$captions_file = ABSPATH . 'wp-content/mu-plugins/linka-newyear/assets/hero-demo.ru.vtt';
$original_captions = file_get_contents($captions_file);
$runtime_video = static function (): bool {
    $code = 'define("ABSPATH","/unused/"); require ' . var_export(ABSPATH . 'wp-content/mu-plugins/linka-newyear/core.php', true)
        . '; echo json_encode(linka_newyear_video_manifest() !== null);';
    return shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)) === 'true';
};
$managed_slugs = array_map(static fn(array $a): string => 'linka-newyear-draft-' . substr($a['sha256'], 0, 40),
    array_filter(json_decode($original_manifest, true)['assets'], static fn(array $a): bool => $a['key'] !== 'captions'));
$tables = linka_nko_donation_tables();
$ledger = static function () use ($wpdb, $tables): string {
    $snapshot = [];
    foreach (['payments', 'subscriptions', 'fundraising_outbox'] as $name) {
        $snapshot[$name] = $wpdb->get_results("SELECT * FROM {$tables[$name]} ORDER BY id", ARRAY_A);
        draft_check($wpdb->last_error === '', 'Cannot snapshot financial fixture.');
    }
    return hash('sha256', serialize($snapshot));
};
$financial_before = $ledger();
$http_count = 0;
$mail_count = 0;
$http = static function () use (&$http_count) { $http_count++; return new WP_Error('ci_network_blocked', 'No external requests in fixture.'); };
$mail = static function () use (&$mail_count) { $mail_count++; return true; };
add_filter('pre_http_request', $http);
add_filter('pre_wp_mail', $mail);
$query_fault = null;
$import_fault = null;
$meta_fault = null;
try {
    $start = array_replace($raw, ['seasonal' => true, 'unknown_preserved' => ['a' => 17]]);
    $start['copy'][hash('sha256', 'Old legacy text')] = 'Keep this old edit';
    update_option('linka_newyear_settings', $start, false);
    $expected = hash('sha256', serialize($start));
    draft_check($runtime_video(), 'Approved captions must enable the video manifest.');
    file_put_contents($captions_file, $original_captions . 'Corrupted captions');
    draft_check(!$runtime_video(), 'Corrupted captions must disable video without breaking the page.');
    draft_reject(static fn() => linka_newyear_apply_draft('--check', $expected));
    file_put_contents($captions_file, $original_captions);
    draft_check(linka_newyear_apply_draft('--check', $expected)['changed']
        && get_option('linka_newyear_settings') === $start, 'Dry-run mutated settings.');
    draft_reject(static fn() => linka_newyear_apply_draft('--apply', str_repeat('0', 64)));
    $bad = json_decode($original_manifest, true);
    $bad['assets'][1]['width']++;
    file_put_contents($manifest_file, json_encode($bad));
    draft_reject(static fn() => linka_newyear_apply_draft('--check', $expected));
    file_put_contents($manifest_file, $original_manifest);
    $meta_fault = static function ($check, $id, $key) {
        return $key === '_linka_newyear_draft_sha256' ? false : $check;
    };
    add_filter('add_post_metadata', $meta_fault, 10, 3);
    add_filter('update_post_metadata', $meta_fault, 10, 3);
    draft_reject(static fn() => linka_newyear_apply_draft('--apply', $expected));
    remove_filter('add_post_metadata', $meta_fault);
    remove_filter('update_post_metadata', $meta_fault);
    $meta_fault = null;
    draft_check(get_option('linka_newyear_settings') === $start, 'Metadata failure changed content.');
    $import_fault = static function (array $file): array {
        if (str_contains($file['name'], 'hero-poster')) $file['error'] = 'Synthetic media refusal.';
        return $file;
    };
    add_filter('wp_handle_sideload_prefilter', $import_fault);
    draft_reject(static fn() => linka_newyear_apply_draft('--apply', $expected));
    remove_filter('wp_handle_sideload_prefilter', $import_fault);
    $import_fault = null;
    draft_check(get_option('linka_newyear_settings') === $start, 'Partial media failure changed content.');
    $result = linka_newyear_apply_draft('--apply', $expected);
    $after = get_option('linka_newyear_settings');
    draft_check($result['changed'] && $after['unknown_preserved'] === ['a' => 17], 'Expected publication or unknown fields were lost.');
    $imported = get_posts(['post_type' => 'attachment', 'posts_per_page' => -1, 'fields' => 'ids', 'post_name__in' => $managed_slugs]);
    draft_check(count($imported) === 4, 'Retry after metadata/media failure must reuse the four original attachments.');
    draft_check(linka_newyear_apply_draft('--apply', $expected) === ['ready' => true, 'changed' => false],
        'Replay must be a no-op, even with its original expected hash.');
    $allowed = ['hero_video_id', 'founder_visible', 'founder_paragraphs', 'copy'];
    foreach (['hero', 'people', 'screen'] as $key) {
        foreach (['', '_id', '_original_id', '_scale', '_x', '_y'] as $suffix) $allowed[] = $key . $suffix;
    }
    draft_check(array_diff_key($after, array_flip($allowed)) === array_diff_key($start, array_flip($allowed)),
        'Publication changed a protected setting.');
    foreach ($start['copy'] as $key => $value) draft_check($after['copy'][$key] === $value, 'Old copy entries were removed.');
    $draft = linka_newyear_draft_sources();
    draft_check($after['founder_paragraphs'] === $draft['founder_paragraphs'], 'New founder text was changed.');
    draft_check(linka_newyear_media_input(['hero_video_present' => 1, 'hero_video_id' => $after['hero_video_id']], $after)
        === ['hero_video_id' => $after['hero_video_id']], 'Approved MP4 was rejected.');
    draft_check(linka_newyear_media_input(['hero_video_present' => 1, 'hero_video_id' => $after['hero_id']], $after) === null,
        'An image was accepted as video.');
    draft_check(linka_newyear_media_input([], $after) === ['hero_video_id' => $after['hero_video_id']],
        'A legacy form cleared new media.');
    wp_set_current_user(0);
    draft_check(linka_newyear_media_input(['hero_video_present' => 1, 'hero_video_id' => $after['hero_video_id']], $after) === null,
        'An unauthorized user selected private media.');
    wp_set_current_user($admin->ID);
    foreach ([3, 4] as $count) {
        $input = ['founder_present' => 1, 'founder_visible' => '1', 'founder_name' => 'Имя', 'founder_role' => 'Подпись',
            'founder_paragraphs' => array_fill(0, $count, 'Текст')];
        draft_check(count(linka_newyear_founder_input($input, $after)['founder_paragraphs']) === $count,
            'Three or four paragraphs must remain compatible.');
    }
    $html = linka_newyear_html();
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($doc);
    foreach ($draft['copy'] as $id => $text) {
        $nodes = $xpath->query('//*[@data-copy-id="' . $id . '"]');
        draft_check($nodes->length === 1 && trim($nodes->item(0)->textContent) === $text, 'Approved semantic copy did not render: ' . $id);
    }
    draft_check($xpath->query('//*[@data-founder-slot]//*[@id="founder-appeal"]')->length === 1
        && $xpath->query('//*[@id="founder-appeal"]//*[@class="founder-paragraphs"]/p')->length === 3,
        'Founder slot must contain one three-paragraph appeal.');
    draft_check($xpath->query('//video[@controls and @muted and @playsinline and not(@autoplay)]/track[@kind="captions"]')->length === 1,
        'The player must have accessible controls/captions without unconditional autoplay.');
    draft_check(!str_contains($html, '3 903') && !str_contains($html, 'прямо сейчас') && !str_contains($html, 'form-stub')
        && str_contains($html, '2 405') && str_contains($html, '1 498'), 'Draft placeholders leaked into the public page.');
    $preview = linka_newyear_html(true);
    draft_check(!str_contains($preview, '<video') && !str_contains($preview, '<source')
        && !str_contains($preview, 'src="' . linka_newyear_assets() . '/media.js')
        && !str_contains($preview, '<iframe'), 'Preview must not play media or load payment frames.');
    $edited = $after;
    $edited['founder_visible'] = false;
    update_option('linka_newyear_settings', $edited, false);
    draft_reject(static fn() => linka_newyear_apply_draft('--apply', $expected));
    $query_fault = static fn(string $sql): string => str_contains($sql, 'AND BINARY option_value=BINARY') ? 'INVALID CI SQL' : $sql;
    add_filter('query', $query_fault);
    $suppressed = $wpdb->suppress_errors(true);
    draft_reject(static fn() => linka_newyear_apply_draft('--apply', hash('sha256', serialize($edited))));
    $wpdb->suppress_errors($suppressed);
    remove_filter('query', $query_fault);
    $query_fault = null;
    draft_check(get_option('linka_newyear_settings') === $edited, 'Failed CAS lost a concurrent edit.');
    draft_check($ledger() === $financial_before && $http_count === 0 && $mail_count === 0,
        'Publication touched financial tables, external services or email.');
    echo "New Year draft publication and safe media fixtures passed.\n";
} finally {
    if ($query_fault) remove_filter('query', $query_fault);
    if ($import_fault) remove_filter('wp_handle_sideload_prefilter', $import_fault);
    if ($meta_fault) {
        remove_filter('add_post_metadata', $meta_fault);
        remove_filter('update_post_metadata', $meta_fault);
    }
    file_put_contents($manifest_file, $original_manifest);
    file_put_contents($captions_file, $original_captions);
    update_option('linka_newyear_settings', $raw, false);
    $fresh = get_posts(['post_type' => 'attachment', 'posts_per_page' => -1, 'fields' => 'ids',
        'post_name__in' => $managed_slugs]);
    foreach (array_diff($fresh, $existing) as $id) wp_delete_attachment($id, true);
    remove_filter('pre_http_request', $http);
    remove_filter('pre_wp_mail', $mail);
}
