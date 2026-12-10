<?php
/** Explicit installation of the owner-approved founder appeal and licensed original. */
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
    exit("Usage: php newyear-founder.php --check|--apply\n");
}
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
$file = ABSPATH . 'wp-content/mu-plugins/linka-newyear/assets/original-founder.jpg';
$hash = '74eaad72461c4acd1189c75b65b70925ee20edb6abaaad1425f178a017b786f5';
if (!is_file($file) || hash_file('sha256', $file) !== $hash || wp_get_image_mime($file) !== 'image/jpeg') {
    throw new RuntimeException('Approved Wikimedia original does not match.');
}
$raw = (array) get_option('linka_newyear_settings', []);
if (array_key_exists('founder_visible', $raw)) {
    echo "{\"configured\":true,\"changed\":false}\n";
    exit;
}
if ($argv[1] === '--check') {
    echo "{\"ready\":true,\"changes\":\"founder settings and one licensed original only\"}\n";
    exit;
}
$ids = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1,
    'fields' => 'ids', 'meta_key' => '_linka_newyear_founder_original_sha256', 'meta_value' => $hash]);
$id = $ids[0] ?? 0;
if (!$id) {
    $temp = wp_tempnam('ivan-bakaidov-original.jpg');
    if (!$temp || !copy($file, $temp)) {
        throw new RuntimeException('Cannot stage founder original.');
    }
    $credit = 'Фото: <a href="https://commons.wikimedia.org/wiki/File:Ivan_Bakaidov.jpg">Алексей Костромин / Wikimedia Commons</a> · <a href="https://creativecommons.org/licenses/by-sa/4.0/">CC BY-SA 4.0</a>. Показ в рамке; кадрирование и масштабирование.';
    $id = media_handle_sideload(['name' => 'linka-ivan-bakaidov-original.jpg', 'tmp_name' => $temp],
        0, 'Иван Бакаидов — оригинал Wikimedia Commons', ['post_excerpt' => $credit]);
    if (is_wp_error($id)) {
        if (is_file($temp)) wp_delete_file($temp);
        throw new RuntimeException('Cannot import founder original: ' . $id->get_error_message());
    }
    update_post_meta($id, '_linka_newyear_founder_original_sha256', $hash);
    update_post_meta($id, '_wp_attachment_image_alt', 'Портрет Ивана Бакаидова');
}
if (hash_file('sha256', get_attached_file($id)) !== $hash
    || !str_contains(wp_get_attachment_caption($id), 'CC BY-SA 4.0')) {
    throw new RuntimeException('Original bytes or license credit do not match.');
}
wp_cache_delete('linka_newyear_settings', 'options');
$current = (array) get_option('linka_newyear_settings', []);
if (array_key_exists('founder_visible', $current)) {
    throw new RuntimeException('Founder settings were edited during import; leaving them untouched.');
}
$settings = array_replace($current, linka_newyear_founder_defaults(), [
    'founder_visible' => true, 'founder' => wp_get_attachment_url($id),
    'founder_id' => (int) $id, 'founder_original_id' => (int) $id,
]);
update_option('linka_newyear_settings', $settings, false);
if (get_option('linka_newyear_settings') !== $settings) {
    throw new RuntimeException('Cannot publish the approved founder settings.');
}
echo wp_json_encode(['configured' => true, 'original_id' => $id, 'original_unchanged' => true]), "\n";
