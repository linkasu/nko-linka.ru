<?php
/** Explicit, idempotent import of the approved originals; never rewrites a public crop. */
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
    exit("Usage: php newyear-originals.php --check|--apply\n");
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
$_SERVER['HTTP_HOST'] = 'nkolinka.ru';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
$settings = linka_newyear_settings();
$updates = [];
foreach (['hero' => 'Главное фото', 'people' => 'Занятие', 'screen' => 'Экран программы'] as $name => $title) {
    if (!empty($settings[$name]) || !empty($settings[$name . '_original_id'])) {
        continue;
    }
    $file = ABSPATH . 'wp-content/mu-plugins/linka-newyear/assets/original-' . $name . '.jpg';
    if (!is_file($file) || wp_get_image_mime($file) !== 'image/jpeg') {
        throw new RuntimeException('Approved JPEG original is missing: ' . $name);
    }
    $hash = hash_file('sha256', $file);
    if ($argv[1] === '--check') {
        $updates[$name] = 'ready';
        continue;
    }
    $ids = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1,
        'fields' => 'ids', 'meta_key' => '_linka_newyear_original_sha256', 'meta_value' => $hash]);
    $id = $ids[0] ?? 0;
    if (!$id) {
        $temp = wp_tempnam('newyear-original-' . $name . '.jpg');
        if (!$temp || !copy($file, $temp)) {
            throw new RuntimeException('Cannot stage original: ' . $name);
        }
        $id = media_handle_sideload(['name' => 'linka-newyear-original-' . $name . '.jpg', 'tmp_name' => $temp],
            0, 'Линка — оригинал: ' . $title);
        if (is_wp_error($id)) {
            if (is_file($temp)) {
                wp_delete_file($temp);
            }
            throw new RuntimeException('Cannot import original: ' . $name . ': ' . $id->get_error_message());
        }
        update_post_meta($id, '_linka_newyear_original_sha256', $hash);
    }
    $stored = get_attached_file($id);
    if (!$stored || !is_file($stored) || hash_file('sha256', $stored) !== $hash) {
        throw new RuntimeException('Original bytes changed during import: ' . $name);
    }
    $updates[$name] = (int) $id;
}
if ($argv[1] === '--apply') {
    $current = (array) get_option('linka_newyear_settings', []);
    foreach ($updates as $name => $id) {
        if (empty($current[$name]) && empty($current[$name . '_original_id'])) {
            $current[$name . '_original_id'] = $id;
        }
    }
    if ($updates && !update_option('linka_newyear_settings', $current, false)
        && get_option('linka_newyear_settings') !== $current) {
        throw new RuntimeException('Cannot save original attachment references.');
    }
}
echo wp_json_encode(['mode' => $argv[1], 'originals' => $updates, 'public_crops_unchanged' => true]), "\n";
