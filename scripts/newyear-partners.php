<?php
/** Explicit publication of the approved partner logos. */
if (PHP_SAPI !== 'cli') exit(1);

function linka_newyear_partner_sources(): array
{
    $sources = [
        ['name' => 'Совкомбанк', 'file' => 'sovcombank.png', 'width' => 553, 'height' => 84,
            'sha256' => '9e0f6db0bbfaea09c02fbb8b2a84e50b4e19cad01bd63a9bef610e7d9fc95e7d'],
        ['name' => 'Типография «Фастпринт»', 'file' => 'fastprint.png', 'width' => 1268, 'height' => 1241,
            'sha256' => 'f1311d3bcc4da595bf322aba73f28f9240f8577049d61055777d5acd80739c03'],
        ['name' => 'Мой повар', 'file' => 'my-cook.png', 'width' => 1492, 'height' => 518,
            'sha256' => 'dc484d67d879e35a5159d6fe2d29127018fe04d4a300afcebab194812855f57f'],
    ];
    foreach ($sources as $source) {
        $file = ABSPATH . 'wp-content/mu-plugins/linka-newyear/assets/partners/' . $source['file'];
        $size = is_file($file) ? getimagesize($file) : false;
        if (!$size || $size['mime'] !== 'image/png' || $size[0] !== $source['width'] || $size[1] !== $source['height']
            || hash_file('sha256', $file) !== $source['sha256']) {
            throw new RuntimeException('Approved partner source does not match.');
        }
    }
    return $sources;
}

function linka_newyear_partner_target(array $raw, array $sources, array $ids): array
{
    $next = $raw;
    $next['partners'] = $raw['partners'] ?? [];
    if (!is_array($next['partners']) || !array_is_list($next['partners'])) {
        throw new RuntimeException('Inspect the existing partner list before publication.');
    }
    foreach ($next['partners'] as $entry) {
        if (!is_array($entry) || !is_string($entry['name'] ?? null)) throw new RuntimeException('Invalid existing partner record.');
    }
    if (!empty($raw['supporters']) && !array_filter($next['partners'], static fn(array $entry): bool => !empty($entry['visible']) && $entry['name'] !== '')) {
        throw new RuntimeException('Legacy partner content would be hidden; merge it manually first.');
    }
    foreach ($sources as $index => $source) {
        $entry = ['name' => $source['name'], 'url' => '', 'visible' => true, 'logo_id' => $ids[$index], 'alt' => $source['name']];
        $matches = array_filter($next['partners'], static fn($row): bool => is_array($row) && ($row['name'] ?? '') === $source['name']);
        if ($matches) {
            if (count($matches) !== 1 || reset($matches) !== $entry) {
                throw new RuntimeException('A partner was edited; merge manually instead of overwriting it.');
            }
        } else {
            $next['partners'][] = $entry;
        }
    }
    if (count($next['partners']) > 20) throw new RuntimeException('The editor supports at most 20 partners.');
    return $next;
}

function linka_newyear_publish_partners(string $mode, string $expected): array
{
    global $wpdb;
    if (!in_array($mode, ['--check', '--apply'], true) || !preg_match('/^[a-f0-9]{64}$/D', $expected)) {
        throw new RuntimeException('Mode and expected settings SHA-256 are required.');
    }
    $sources = linka_newyear_partner_sources();
    $row = $wpdb->get_row($wpdb->prepare("SELECT option_id,option_value FROM {$wpdb->options} WHERE option_name=%s", 'linka_newyear_settings'));
    if (!$row || $wpdb->last_error !== '' || !is_array($raw = maybe_unserialize($row->option_value))) {
        throw new RuntimeException('Cannot read newyear settings.');
    }
    $ids = [];
    $tagged = true;
    foreach ($sources as $index => $source) {
        $found = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 2, 'fields' => 'ids',
            'meta_key' => '_linka_newyear_partner_sha256', 'meta_value' => $source['sha256']]);
        if (!$found) {
            $found = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 2, 'fields' => 'ids',
                'name' => 'linka-partner-' . substr($source['sha256'], 0, 40)]);
        }
        if (count($found) > 1) throw new RuntimeException('Ambiguous previously imported logo.');
        if ($found) {
            $id = (int) $found[0];
            $file = get_attached_file($id);
            if (!is_file($file) || get_post_mime_type($id) !== 'image/png' || hash_file('sha256', $file) !== $source['sha256']) {
                throw new RuntimeException('Previously imported partner image changed.');
            }
            $ids[$index] = $id;
            $tagged = $tagged && get_post_meta($id, '_linka_newyear_partner_sha256', true) === $source['sha256'];
        }
    }
    // Validate the list before importing anything; existing records are never replaced.
    $proposed = linka_newyear_partner_target($raw, $sources, $ids + array_fill(0, count($sources), 0));
    if (count($ids) === count($sources) && $tagged && $proposed === $raw) return ['ready' => true, 'changed' => false];
    $before = hash('sha256', serialize($raw));
    if (!hash_equals($expected, $before)) throw new RuntimeException('Settings changed since review; nothing overwritten.');
    if ($mode === '--check') return ['ready' => true, 'changed' => true, 'fields' => ['partners'], 'settings_before_sha256' => $before];
    foreach ($sources as $index => $source) {
        if (!isset($ids[$index])) {
            $file = ABSPATH . 'wp-content/mu-plugins/linka-newyear/assets/partners/' . $source['file'];
            $temp = wp_tempnam($source['file']);
            if (!$temp || !copy($file, $temp)) throw new RuntimeException('Cannot stage logo; settings unchanged.');
            $id = media_handle_sideload(['name' => 'linka-partner-' . $source['file'], 'tmp_name' => $temp], 0, $source['name'], [
                'post_name' => 'linka-partner-' . substr($source['sha256'], 0, 40),
                'meta_input' => ['_linka_newyear_partner_sha256' => $source['sha256']],
            ]);
            if (is_wp_error($id)) {
                if (is_file($temp)) wp_delete_file($temp);
                throw new RuntimeException('Media import failed; retain completed imports for retry.');
            }
            $ids[$index] = (int) $id;
        }
        $id = $ids[$index];
        update_post_meta($id, '_linka_newyear_partner_sha256', $source['sha256']);
        if (get_post_meta($id, '_linka_newyear_partner_sha256', true) !== $source['sha256']
            || hash_file('sha256', get_attached_file($id)) !== $source['sha256']) {
            throw new RuntimeException('Verification failed for retained attachment ' . $id . '; settings unchanged.');
        }
    }
    $next = linka_newyear_partner_target($raw, $sources, $ids);
    if ($next === $raw) return ['ready' => true, 'changed' => false];
    if ($wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value=%s WHERE option_id=%d AND BINARY option_value=BINARY %s",
        maybe_serialize($next), (int) $row->option_id, $row->option_value
    )) !== 1) throw new RuntimeException('Concurrent settings change; attachments retained, settings not overwritten.');
    wp_cache_delete('linka_newyear_settings', 'options');
    wp_cache_delete('alloptions', 'options');
    if (get_option('linka_newyear_settings') !== $next) throw new RuntimeException('Read-back failed; inspect before retry.');
    return ['ready' => true, 'changed' => true, 'attachments' => $ids,
        'settings_before_sha256' => $before, 'settings_after_sha256' => hash('sha256', serialize($next))];
}

function linka_newyear_apply_partners(string $mode, string $expected): array
{
    global $wpdb;
    if ($mode === '--check') return linka_newyear_publish_partners($mode, $expected);
    if ($mode !== '--apply' || !preg_match('/^[a-f0-9]{64}$/D', $expected)) throw new RuntimeException('Invalid publication arguments.');
    $lock = 'linka_partners_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 32);
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock)) !== '1') throw new RuntimeException('Another partner import is running.');
    try {
        return linka_newyear_publish_partners($mode, $expected);
    } finally {
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)) !== '1') throw new RuntimeException('Partner lock release failed.');
    }
}

if (defined('LINKA_NEWYEAR_PARTNERS_TEST')) return;
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'nkolinka.ru';
require '/var/www/html/wp-load.php';
$_SERVER['HTTPS'] = wp_parse_url(get_option('home'), PHP_URL_SCHEME) === 'https' ? 'on' : '';
wp_upload_dir(null, false, true);
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
$expected = '';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--expected-settings-sha256=')) $expected = substr($arg, strlen('--expected-settings-sha256='));
}
echo wp_json_encode(linka_newyear_apply_partners($argv[1] ?? '', $expected)), "\n";
