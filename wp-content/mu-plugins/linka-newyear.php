<?php
/**
 * Plugin Name: LINKa — новогодняя кампания
 * Description: Редактируемый лендинг и атрибуция пожертвований на уставную деятельность.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/linka-newyear/core.php';
require_once __DIR__ . '/linka-newyear/admin.php';

add_action('template_redirect', 'linka_newyear_route', 0);
add_action('admin_menu', 'linka_newyear_admin_menu');
add_action('admin_enqueue_scripts', static function ($hook): void {
    if ($hook === 'settings_page_linka-newyear') {
        wp_enqueue_media();
    }
});
add_filter('wp_die_handler', static function ($handler) {
    return isset($_POST['newyear_source']) && $_POST['newyear_source'] === '1' ? 'linka_newyear_error' : $handler;
});
