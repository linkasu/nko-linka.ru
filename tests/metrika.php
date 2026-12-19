<?php
// Render the final standalone document, including the editable-copy DOM pass, without WordPress/DB.
define('ABSPATH', __DIR__ . '/');
$hooks = [];
$flags = [];
$settings = [];
function add_action($name, $callback, ...$args) { $GLOBALS['hooks'][$name] = $callback; }
function add_filter($name, $callback, ...$args) { $GLOBALS['hooks'][$name] = $callback; }
function is_admin() { return !empty($GLOBALS['flags']['admin']); }
function is_user_logged_in() { return !empty($GLOBALS['flags']['login']); }
function is_404() { return !empty($GLOBALS['flags']['404']); }
function is_search() { return !empty($GLOBALS['flags']['search']); }
function is_preview() { return !empty($GLOBALS['flags']['preview']); }
function is_page($slug) { return !empty($GLOBALS['flags'][$slug]); }
function is_main_query() { return true; }
function in_the_loop() { return true; }
function get_option($name, $default = false) { return $name === 'linka_newyear_settings' ? $GLOBALS['settings'] : $default; }
function home_url($path) { return 'https://nkolinka.ru' . $path; }
function content_url($path) { return home_url('/wp-content' . $path); }
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_url($value) { return esc_attr($value); }
function esc_html($value) { return esc_attr($value); }
function check_metrika(bool $ok, string $reason): void {
    if (!$ok) { throw new RuntimeException($reason); }
}
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-cookie-notice.php';
require __DIR__ . '/../wp-content/mu-plugins/linka-newyear/core.php';
function notice_html(): string {
    ob_start();
    linka_nko_render_cookie_notice();
    return (string) ob_get_clean();
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/about/';
$_COOKIE['linka_technical_cookies_notice'] = '1';
check_metrika(str_contains(notice_html(), 'data-consent="allow"'), 'Legacy dismissal must not hide consent.');
check_metrika($hooks['wp_footer'] === 'linka_nko_render_cookie_notice', 'Main site footer is not wired.');
foreach (['/wp-admin/', '/wp-login.php', '/internal/run-recurring-donations', '/donate/', '/donation-subscription/', '/donation-thanks/', '/newyear-form/', '/newyear-result/', '/newyear-event/', '/newyear-progress/'] as $path) {
    $_SERVER['REQUEST_URI'] = $path . '?token=private';
    check_metrika(notice_html() === '', 'Notice leaked to sensitive route ' . $path);
}
$_SERVER['REQUEST_URI'] = '/about/';
foreach (['admin', 'login', '404', 'search', 'preview'] as $flag) {
    $flags = [$flag => true];
    check_metrika(notice_html() === '', 'Notice leaked to ' . $flag);
}
$flags = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
check_metrika(notice_html() === '', 'POST must not render analytics.');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/newyear/';
// The standalone template_redirect renderer can run while WP still considers the route a 404.
$flags = ['404' => true];
foreach ([[], ['copy' => [hash('sha256', 'Разрешить аналитику') => 'CORRUPTED']]] as $settings) {
    $html = linka_newyear_html();
    check_metrika(substr_count($html, 'id="linka-cookie-notice"') === 1, 'Final landing must contain one consent notice.');
    check_metrika(str_contains($html, "script.src = 'https://mc.yandex.ru/metrika/tag.js';"), 'Final HTML damaged the deferred loader.');
    check_metrika(!str_contains($html, 'CORRUPTED'), 'Editable copy must not overwrite consent.');
    check_metrika(strpos($html, 'id="linka-cookie-notice"') < strrpos($html, '</body>'), 'Notice must be inside final body.');
    check_metrika(!str_contains(linka_newyear_html(true), 'linka-cookie-notice'), 'Admin preview must not contain analytics.');
}
$flags = ['privacy-policy' => true];
$policy = linka_nko_analytics_privacy_notice('<p>Published PDF stays unchanged.</p>');
check_metrika(str_contains($policy, '115214375') && str_starts_with($policy, '<p>Published PDF stays unchanged.</p>'), 'Privacy HTML supplement missing.');
$flags = [];
check_metrika(linka_nko_analytics_privacy_notice('other') === 'other', 'Privacy filter changed another page.');
echo "Metrika rendering tests passed\n";
