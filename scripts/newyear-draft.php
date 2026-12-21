<?php
/** Explicit, guarded publication of the approved December 21 content and media. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

function linka_newyear_draft_sources(): array
{
    $base = ABSPATH . 'wp-content/mu-plugins/linka-newyear/';
    $draft = json_decode(file_get_contents($base . 'draft-20261221.json'), true, 32, JSON_THROW_ON_ERROR);
    $files = ['video' => ['hero-demo.mp4', 'video/mp4'], 'hero' => ['hero-poster.jpg', 'image/jpeg'],
        'people' => ['eye-drawing-church.jpg', 'image/jpeg'], 'screen' => ['eye-drawing-tree.jpg', 'image/jpeg'],
        'captions' => ['hero-demo.ru.vtt', 'text/vtt']];
    if (($draft['version'] ?? null) !== 1 || !is_array($draft['assets'] ?? null) || count($draft['assets']) !== count($files)
        || !is_array($draft['copy'] ?? null) || !is_array($draft['founder_paragraphs'] ?? null)
        || count($draft['founder_paragraphs']) !== 3 || !is_string($draft['hero_video_transcript'] ?? null)
        || trim($draft['hero_video_transcript']) === '' || mb_strlen($draft['hero_video_transcript']) > 4000
        || !is_numeric($draft['duration'] ?? null) || $draft['duration'] <= 0) {
        throw new RuntimeException('Invalid approved content manifest.');
    }
    $seen = [];
    foreach ($draft['assets'] as $asset) {
        $key = $asset['key'] ?? '';
        if (!isset($files[$key]) || isset($seen[$key])
            || ($asset['path'] ?? '') !== 'assets/' . $files[$key][0] || ($asset['mime'] ?? '') !== $files[$key][1]) {
            throw new RuntimeException('Unexpected or duplicate media source.');
        }
        $seen[$key] = true;
        $path = $base . $asset['path'];
        if (!is_file($path) || !is_string($asset['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $asset['sha256'])
            || hash_file('sha256', $path) !== $asset['sha256'] || filesize($path) !== ($asset['bytes'] ?? null)) {
            throw new RuntimeException('Approved source bytes do not match.');
        }
        if ($asset['mime'] === 'image/jpeg') {
            $size = getimagesize($path);
            if (!$size || $size[0] !== ($asset['width'] ?? null) || $size[1] !== ($asset['height'] ?? null)
                || $size['mime'] !== 'image/jpeg') {
                throw new RuntimeException('Image dimensions or MIME do not match.');
            }
        } elseif ($key === 'video') {
            $meta = wp_read_video_metadata($path);
            if (!$meta || ($meta['width'] ?? null) !== $asset['width'] || ($meta['height'] ?? null) !== $asset['height']) {
                throw new RuntimeException('Video dimensions do not match.');
            }
        }
    }
    foreach ($draft['copy'] as $id => $text) {
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9.-]{0,79}$/D', $id)
            || !is_string($text) || trim($text) === '' || strlen($text) > 12000 || strip_tags($text) !== $text) {
            throw new RuntimeException('Invalid approved text.');
        }
    }
    foreach ($draft['founder_paragraphs'] as $text) {
        if (!is_string($text) || trim($text) === '' || mb_strlen($text) > 2000 || strip_tags($text) !== $text) {
            throw new RuntimeException('Invalid founder paragraph.');
        }
    }
    $vtt = file_get_contents($base . 'assets/hero-demo.ru.vtt');
    preg_match_all('/^(\d{2}:\d{2}:\d{2}\.\d{3}) --> (\d{2}:\d{2}:\d{2}\.\d{3})$/m', $vtt, $cues, PREG_SET_ORDER);
    if (!str_starts_with($vtt, "WEBVTT\n") || !$cues) {
        throw new RuntimeException('Captions are missing.');
    }
    $seconds = static function (string $stamp): float {
        [$hour, $minute, $second] = explode(':', $stamp);
        return (int) $hour * 3600 + (int) $minute * 60 + (float) $second;
    };
    $previous = 0;
    foreach ($cues as $cue) {
        $start = $seconds($cue[1]);
        $end = $seconds($cue[2]);
        if ($start < $previous || $end <= $start || $end > $draft['duration']) {
            throw new RuntimeException('Captions fall outside the recording.');
        }
        $previous = $end;
    }
    $spoken = preg_replace('/^WEBVTT$|^\d{2}:\d{2}:\d{2}\.\d{3} --> .*$/m', '', $vtt);
    if (trim(preg_replace('/\s+/u', ' ', $spoken)) !== $draft['hero_video_transcript']) {
        throw new RuntimeException('Transcript and captions do not match.');
    }
    return $draft;
}

function linka_newyear_draft_target(array $raw, array $draft, array $ids): array
{
    $next = $raw;
    $next['hero_video_id'] = (int) $ids['video'];
    foreach (['hero', 'people', 'screen'] as $key) {
        $next[$key] = wp_get_attachment_url($ids[$key]);
        if (!is_string($next[$key]) || !in_array(parse_url($next[$key], PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new RuntimeException('Cannot resolve imported media URL.');
        }
        $next[$key . '_id'] = $next[$key . '_original_id'] = (int) $ids[$key];
        $next[$key . '_scale'] = 1;
        $next[$key . '_x'] = $next[$key . '_y'] = 50;
    }
    $next['founder_visible'] = true;
    $next['founder_paragraphs'] = $draft['founder_paragraphs'];
    $next['copy'] = (array) ($raw['copy'] ?? []);
    foreach ($draft['copy'] as $id => $text) {
        $next['copy'][hash('sha256', 'v2|' . $id)] = $text;
    }
    return $next;
}

function linka_newyear_apply_draft(string $mode, string $expected): array
{
    global $wpdb;
    if ($mode === '--check') {
        return linka_newyear_publish_draft($mode, $expected);
    }
    if ($mode !== '--apply' || !preg_match('/^[a-f0-9]{64}$/D', $expected)) {
        throw new RuntimeException('Mode and expected settings SHA-256 are required.');
    }
    $lock = 'linka_newyear_draft_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 32);
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock)) !== '1') {
        throw new RuntimeException('Another content import is running; nothing changed.');
    }
    try {
        return linka_newyear_publish_draft($mode, $expected);
    } finally {
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)) !== '1') {
            throw new RuntimeException('Content import lock release failed; inspect before retry.');
        }
    }
}

function linka_newyear_publish_draft(string $mode, string $expected): array
{
    global $wpdb;
    if (!in_array($mode, ['--check', '--apply'], true) || !preg_match('/^[a-f0-9]{64}$/D', $expected)) {
        throw new RuntimeException('Mode and expected settings SHA-256 are required.');
    }
    $draft = linka_newyear_draft_sources();
    $row = $wpdb->get_row($wpdb->prepare("SELECT option_id,option_value FROM {$wpdb->options} WHERE option_name=%s", 'linka_newyear_settings'));
    if (!$row || $wpdb->last_error !== '' || !is_array($raw = maybe_unserialize($row->option_value))) {
        throw new RuntimeException('Cannot read campaign settings.');
    }
    $ids = [];
    $tags_ready = true;
    foreach ($draft['assets'] as $asset) {
        if ($asset['key'] === 'captions') {
            continue;
        }
        $found = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 2,
            'fields' => 'ids', 'meta_key' => '_linka_newyear_draft_sha256', 'meta_value' => $asset['sha256']]);
        if (!$found) {
            // Recover an attachment whose original insert succeeded but meta writing failed.
            $found = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 2,
                'fields' => 'ids', 'name' => 'linka-newyear-draft-' . substr($asset['sha256'], 0, 40)]);
        }
        if (count($found) > 1) {
            throw new RuntimeException('Ambiguous imported source; inspect attachments.');
        }
        if ($found) {
            $id = (int) $found[0];
            $file = get_attached_file($id);
            if (!is_file($file) || hash_file('sha256', $file) !== $asset['sha256']
                || get_post_mime_type($id) !== $asset['mime']) {
                throw new RuntimeException('Previously imported media changed.');
            }
            $ids[$asset['key']] = $id;
            $tags_ready = $tags_ready && get_post_meta($id, '_linka_newyear_draft_sha256', true) === $asset['sha256'];
        }
    }
    if ($tags_ready && count($ids) === 4 && serialize(linka_newyear_draft_target($raw, $draft, $ids)) === serialize($raw)) {
        return ['ready' => true, 'changed' => false];
    }
    $before = hash('sha256', serialize($raw));
    if (!hash_equals($expected, $before)) {
        throw new RuntimeException('Settings changed since review; nothing overwritten.');
    }
    if ($mode === '--check') {
        return ['ready' => true, 'changed' => true, 'settings_before_sha256' => $before,
            'fields' => ['hero_video_id', 'hero/people/screen media and framing', 'founder_visible/paragraphs', 'semantic copy entries']];
    }
    foreach ($draft['assets'] as $asset) {
        $key = $asset['key'];
        if ($key === 'captions') {
            continue;
        }
        if (isset($ids[$key])) {
            update_post_meta($ids[$key], '_linka_newyear_draft_sha256', $asset['sha256']);
            if (get_post_meta($ids[$key], '_linka_newyear_draft_sha256', true) !== $asset['sha256']) {
                throw new RuntimeException('Cannot repair metadata for retained attachment ' . $ids[$key]);
            }
            continue;
        }
        $source = ABSPATH . 'wp-content/mu-plugins/linka-newyear/' . $asset['path'];
        $temp = wp_tempnam(basename($source));
        if (!$temp || !copy($source, $temp)) {
            throw new RuntimeException('Cannot stage media; settings are unchanged.');
        }
        $id = media_handle_sideload(['name' => 'linka-draft-' . basename($source), 'tmp_name' => $temp],
            0, 'Линка — согласованные материалы 21.12.2026', [
                'post_name' => 'linka-newyear-draft-' . substr($asset['sha256'], 0, 40),
                'meta_input' => ['_linka_newyear_draft_sha256' => $asset['sha256']],
            ]);
        if (is_wp_error($id)) {
            if (is_file($temp)) {
                wp_delete_file($temp);
            }
            throw new RuntimeException('Media import failed; retain completed imports for retry.');
        }
        update_post_meta($id, '_linka_newyear_draft_sha256', $asset['sha256']);
        if (get_post_meta($id, '_linka_newyear_draft_sha256', true) !== $asset['sha256']
            || hash_file('sha256', get_attached_file($id)) !== $asset['sha256']) {
            throw new RuntimeException('Verification failed for retained attachment ' . (int) $id . '; settings are unchanged.');
        }
        $ids[$key] = (int) $id;
    }
    $next = linka_newyear_draft_target($raw, $draft, $ids);
    $changed = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value=%s WHERE option_id=%d AND BINARY option_value=BINARY %s",
        maybe_serialize($next), (int) $row->option_id, $row->option_value
    ));
    if ($changed !== 1) {
        throw new RuntimeException('Concurrent settings change; imported files retained, no settings overwritten.');
    }
    wp_cache_delete('linka_newyear_settings', 'options');
    wp_cache_delete('alloptions', 'options');
    if (serialize(get_option('linka_newyear_settings')) !== serialize($next)) {
        throw new RuntimeException('Settings read-back failed; inspect before retry.');
    }
    return ['ready' => true, 'changed' => true, 'settings_before_sha256' => $before,
        'settings_after_sha256' => hash('sha256', serialize($next)), 'attachments' => $ids];
}

if (defined('LINKA_NEWYEAR_DRAFT_TEST')) {
    return;
}
if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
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
    if (str_starts_with($arg, '--expected-settings-sha256=')) {
        $expected = substr($arg, strlen('--expected-settings-sha256='));
    }
}
echo wp_json_encode(linka_newyear_apply_draft($argv[1] ?? '', $expected)), "\n";
