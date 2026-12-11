<?php
/**
 * Plugin Name: LINKa — новогодняя кампания
 * Description: Редактируемый лендинг и атрибуция пожертвований на уставную деятельность.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/linka-newyear/core.php';
require_once __DIR__ . '/linka-newyear/totals.php';
require_once __DIR__ . '/linka-newyear/admin.php';

add_action('template_redirect', 'linka_newyear_route', 0);
add_action('admin_menu', 'linka_newyear_admin_menu');
add_action('admin_enqueue_scripts', static function ($hook): void {
    if ($hook === 'settings_page_linka-newyear') {
        wp_enqueue_media();
        wp_enqueue_script('imgareaselect');
        wp_enqueue_style('imgareaselect');
        wp_enqueue_script('linka-newyear-editor', linka_newyear_assets() . '/editor.js', ['media-views', 'imgareaselect'], '20261210-founder-footer', true);
        wp_enqueue_style('linka-newyear-editor', linka_newyear_assets() . '/editor.css', [], '20261210-founder');
        wp_enqueue_script('linka-newyear-links', linka_newyear_assets() . '/links.js', ['media-views'], '20261210', true);
    }
});
add_filter('wp_die_handler', static function ($handler) {
    return isset($_POST['newyear_source']) && $_POST['newyear_source'] === '1' ? 'linka_newyear_error' : $handler;
});
