<?php
/** Local, read-only visual preview. No WordPress DB, provider calls, or POST handling. */
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = dirname(__DIR__);
$base = 'http://127.0.0.1:8088';
if ($path === '/tests/newyear-form.browser.js') {
    header('Content-Type: text/javascript');
    echo file_get_contents($root . '/tests/newyear-form.browser.js');
    return;
}
if ((str_starts_with($path, '/wp-content/mu-plugins/linka-newyear/') || $path === '/wp-content/themes/linka-nko/assets/linka-logo.svg') && is_file($root . $path)) {
    if (str_ends_with($path, '.js')) {
        header('Content-Type: text/javascript');
        echo str_replace('https://nkolinka.ru', $base, str_replace('https://newyear.nkolinka.ru', $base, file_get_contents($root . $path)));
        return;
    }
    return false;
}
define('ABSPATH', $root . '/');
function add_action(...$args) {}
function add_shortcode(...$args) {}
function content_url($path) { return 'http://127.0.0.1:8088/wp-content' . $path; }
function home_url($path) { return 'http://127.0.0.1:8088' . $path; }
function admin_url($path) { return home_url('/' . $path); }
function get_option($key, $default = false) {
    if ($key !== 'linka_newyear_settings') {
        return $default;
    }
    $settings = ['seasonal' => ($_GET['seasonal'] ?? '1') !== '0', 'total' => '0', 'goal' => '1500000', 'total_date' => '2026-12-09'];
    foreach (['hero' => 'hero-poster.jpg', 'people' => 'eye-drawing-church.jpg', 'screen' => 'eye-drawing-tree.jpg', 'founder' => 'original-founder.jpg'] as $name => $file) {
        $settings[$name] = content_url('/mu-plugins/linka-newyear/assets/' . $file);
    }
    $draft = json_decode(file_get_contents(dirname(__DIR__) . '/wp-content/mu-plugins/linka-newyear/draft-20261221.json'), true);
    $settings['founder_visible'] = true;
    $settings['founder_paragraphs'] = $draft['founder_paragraphs'];
    if (($_GET['photos'] ?? '') === '1') {
        foreach (['hero', 'people', 'screen'] as $name) {
            $settings[$name] = content_url('/mu-plugins/linka-newyear/assets/tech-screen.webp');
            $settings[$name . '_scale'] = 1.25;
            $settings[$name . '_x'] = 25;
            $settings[$name . '_y'] = 75;
        }
    }
    return $settings;
}
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_html($value) { return esc_attr($value); }
function esc_url($value) { return esc_attr($value); }
function checked($a, $b, $echo = true) { $s = $a == $b ? ' checked' : ''; if ($echo) { echo $s; } return $s; }
function disabled($a) { if ($a) { echo ' disabled'; } }
function wp_nonce_field(...$args) { echo '<input type="hidden" name="preview" value="read-only">'; }
function wp_unslash($value) { return $value; }
function sanitize_key($value) { return (string) $value; }
function linka_newyear_totals(): array {
    return ['collected_kopeks' => '96500', 'pending_income' => true, 'checked_at' => '2026-12-11 00:00:00'];
}
require $root . '/wp-content/mu-plugins/linka-newyear/core.php';
require $root . '/wp-content/mu-plugins/linka-nko-donations.php';
// Synthetic render-only values. The preview rejects every POST before loading this code.
putenv('YOOKASSA_SHOP_ID=preview');
putenv('YOOKASSA_SECRET_KEY=not-a-real-key');
putenv('YOOKASSA_RECURRING_ENABLED=true');
if ($path === '/newyear-progress/') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(linka_newyear_public_progress());
} elseif ($path === '/newyear-event/') {
    http_response_code(204);
} elseif ($path === '/newyear-form/') {
    linka_newyear_document_start('Предпросмотр формы LINKa');
    echo linka_nko_render_donation_fields(null, true);
    echo '<script src="' . content_url('/mu-plugins/linka-newyear/form.js') . '" defer></script></body></html>';
} else {
    echo str_replace('https://newyear.nkolinka.ru', $base, linka_newyear_html($path === '/photo-preview/'));
}
