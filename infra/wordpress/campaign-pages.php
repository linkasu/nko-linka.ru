<?php
/** CLI only; run from outside the document root after checking the release files. */
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
    exit(2);
}
define('DISABLE_WP_CRON', true);
require '/var/www/html/wp-load.php';

$apply = $argv[1] === '--apply';
$donate = get_page_by_path('donate');
$listing = get_page_by_path('fundraising');
$active = '[linka_campaigns scope="active"]';
$form = '[linka_donation_form]';
if (!$donate || $donate->post_status !== 'publish' || substr_count($donate->post_content, $form) !== 1) {
    throw new RuntimeException('Unexpected donation page; content was not replaced.');
}
if ($listing && ($listing->post_status !== 'publish' || !has_shortcode($listing->post_content, 'linka_campaigns'))) {
    throw new RuntimeException('The fundraising URL already has different content.');
}
if (!$apply) {
    echo "Page plan: ", $listing ? 'keep' : 'create', " /fundraising/, ",
        str_contains($donate->post_content, $active) ? 'keep' : 'insert', " active list on /donate/; ensure primary menu link.\n";
    return;
}
if (!post_type_exists('linka_campaign') || !shortcode_exists('linka_campaigns') || !linka_nko_campaign_schema_ready()) {
    throw new RuntimeException('Campaign plugin and schema must be ready before publishing pages.');
}
if (!$listing) {
    $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'fundraising',
        'post_title' => 'Целевые сборы', 'post_content' =>
            "<p>Здесь опубликованы открытые и завершённые сборы АНО «Линка».</p>\n\n" .
            "<p>Счётчики показывают чистые поступления после комиссий и возвратов.</p>\n\n" .
            "[linka_campaigns]\n\n<p><a href=\"/donate/\">Другие способы поддержать АНО «Линка»</a></p>"], true);
    if (is_wp_error($id) || !$id || get_post_field('post_name', $id) !== 'fundraising') {
        throw new RuntimeException('Could not create fundraising page at expected URL.');
    }
    $listing = get_post($id);
}
if (!str_contains($donate->post_content, $active)) {
    // Keep live copy and block markup intact; add the listing as a separate shortcode block.
    $prefix = "<!-- wp:shortcode -->\n$active\n<!-- /wp:shortcode -->\n\n" .
        "<!-- wp:paragraph -->\n<p><a href=\"/fundraising/\">Все сборы и архив</a></p>\n<!-- /wp:paragraph -->\n\n";
    $result = wp_update_post(wp_slash(['ID' => $donate->ID, 'post_content' => $prefix . $donate->post_content]), true);
    if (is_wp_error($result) || !$result) {
        throw new RuntimeException('Could not update donation page.');
    }
}
$menu = get_nav_menu_locations()['primary'] ?? 0;
if ($menu) {
    $exists = false;
    foreach (wp_get_nav_menu_items($menu) ?: [] as $item) {
        if (untrailingslashit($item->url) === untrailingslashit(get_permalink($listing))) {
            $exists = true;
            break;
        }
    }
    if (!$exists) {
        $id = wp_update_nav_menu_item($menu, 0, ['menu-item-object-id' => $listing->ID, 'menu-item-object' => 'page',
            'menu-item-type' => 'post_type', 'menu-item-status' => 'publish']);
        if (is_wp_error($id) || !$id) {
            throw new RuntimeException('Could not add fundraising menu item.');
        }
    }
}
flush_rewrite_rules(false);
echo "Campaign pages and menu ready.\n";
