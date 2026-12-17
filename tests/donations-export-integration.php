<?php
/** Real WordPress menu lifecycle regression; only the isolated CI database is allowed. */
if (getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci') {
    fwrite(STDERR, "Run only against the isolated campaigns_ci database.\n");
    exit(1);
}
define('WP_ADMIN', true);
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$id = wp_insert_user([
    'user_login' => 'export_menu_regression',
    'user_email' => 'export-menu@example.test',
    'user_pass' => wp_generate_password(40),
    'role' => 'linka_accountant',
]);
if (is_wp_error($id)) {
    throw new RuntimeException('Cannot create isolated export test user.');
}
$user = get_userdata($id);
$user->add_cap('export_linka_donations');
wp_set_current_user($id);

$menu = [];
$submenu = [];
$admin_page_hooks = [];
$_registered_pages = [];
$_wp_real_parent_file = [];
$_wp_submenu_nopriv = [];
$_wp_menu_nopriv = [];
do_action('admin_menu', '');

$hook = get_plugin_page_hookname('linka-nko-donations-export', 'linka-nko-registries');
if (!isset($_registered_pages[$hook]) || has_action($hook, 'linka_nko_donations_export_page') === false) {
    throw new RuntimeException('Export callback must use the final parent menu hook, not admin_page.');
}
echo "donations-export-integration: menu lifecycle ok\n";
