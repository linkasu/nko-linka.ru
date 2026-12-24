<?php
if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci'
    || getenv('WORDPRESS_DB_USER') !== 'campaign_test' || getenv('WORDPRESS_DB_HOST') !== '127.0.0.1:33306') {
    throw new RuntimeException('An isolated photo editor CI database is required.');
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('DOING_AJAX', true);
$_SERVER['HTTP_HOST'] = '127.0.0.1:8080';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
add_filter('pre_wp_mail', '__return_true');
function photo_check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$admin = get_user_by('login', 'campaign_admin');
wp_set_current_user($admin->ID);
wp_set_password('newyear-editor-ci-only-password', $admin->ID);
update_option('show_avatars', 0);
$settings = linka_newyear_settings();
photo_check(count(get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => -1,
    'fields' => 'ids', 'meta_key' => '_linka_newyear_original_sha256'])) === 3, 'Importing the approved originals twice must not create duplicates.');
photo_check(count(get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => -1,
    'fields' => 'ids', 'meta_key' => '_linka_newyear_founder_original_sha256'])) === 1, 'Founder installation must import exactly one original.');
photo_check($settings['founder_visible'] && hash_file('sha256', get_attached_file($settings['founder_original_id'])) === '74eaad72461c4acd1189c75b65b70925ee20edb6abaaad1425f178a017b786f5', 'Approved founder original or visibility not initialized.');
$credit_doc = new DOMDocument();
@$credit_doc->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$credit_x = new DOMXPath($credit_doc);
photo_check($credit_x->query('//*[@id="founder-appeal"]//figcaption')->length === 0, 'The portrait must not have an under-photo credit.');
$footer_credit = $credit_x->query('//footer/*[@id="founder-photo-credit" and @class="wrap founder-credit" and not(@hidden)]')->item(0);
photo_check($footer_credit && str_contains($footer_credit->textContent, 'Алексей Костромин')
    && str_contains($footer_credit->textContent, 'CC BY-SA 4.0')
    && str_contains($footer_credit->textContent, 'кадрирование и масштабирование'), 'Visible footer credit must preserve the photographer, license and change indication.');
photo_check($credit_x->query('//*[@id="founder-photo-credit"]//a[@href="https://commons.wikimedia.org/wiki/File:Ivan_Bakaidov.jpg"]')->length === 1
    && $credit_x->query('//*[@id="founder-photo-credit"]//a[@href="https://creativecommons.org/licenses/by-sa/4.0/"]')->length === 1, 'Footer credit must preserve source and license links.');
photo_check(linka_newyear_copy_key($credit_x->query('//footer//a[@class="wordmark"]/small/text()')->item(0))
    === hash('sha256', '/html/body/footer/div/div[1]/a[1]/small/text()|технологии общения'), 'The retained footer tagline must keep its legacy copy identity.');
$before_credit = get_option('linka_newyear_settings');
$credit_copy = $before_credit;
$credit_copy['copy'][linka_newyear_copy_key($credit_x->query('//*[@id="founder-photo-credit"]/a[1]/text()')->item(0))] = 'CI must not overwrite attribution';
update_option('linka_newyear_settings', $credit_copy, false);
photo_check(!str_contains(linka_newyear_html(), 'CI must not overwrite attribution'), 'Attribution must be excluded from page copy replacement.');
foreach ([
    ['founder_visible' => false],
    ['founder' => ''],
    ['founder_original_id' => 0, 'founder_id' => 0],
] as $without_credit) {
    update_option('linka_newyear_settings', array_replace($before_credit, $without_credit), false);
    $hidden_credit_doc = new DOMDocument();
    @$hidden_credit_doc->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
    $hidden_credit_x = new DOMXPath($hidden_credit_doc);
    photo_check($hidden_credit_x->query('//footer/*[@id="founder-photo-credit" and @hidden]')->length === 1
        && $hidden_credit_x->evaluate('normalize-space(//*[@id="founder-photo-credit"])') === '', 'Hidden appeal, missing portrait or missing caption must clear and hide the footer credit.');
}
update_option('linka_newyear_settings', $before_credit, false);
$original = $settings['hero_original_id'];
$partner_input = [
    8 => ['name' => 'Партнёр Б', 'url' => '', 'logo_id' => $original, 'alt' => 'Логотип Б', 'visible' => '1'],
    3 => ['name' => 'Партнёр А', 'url' => 'https://example.test/partner', 'visible' => '1'],
    9 => ['name' => 'Черновик', 'visible' => '0'],
];
$partners = linka_newyear_links_input($partner_input, 'partners');
photo_check($partners !== null && array_column($partners, 'name') === ['Партнёр Б', 'Партнёр А', 'Черновик'], 'Record order or hidden drafts were lost.');
photo_check(linka_newyear_links_input([['visible' => '0']], 'socials') === [], 'Empty hidden drafts must not publish placeholders.');
foreach ([
    [['name' => ['bad']]], [['name' => 'Без ссылки', 'visible' => '1']],
    [['name' => 'X', 'url' => 'javascript:alert(1)']], [['name' => 'X', 'url' => 'https://u:password@example.test']],
    [['name' => 'X', 'icon' => 'unsupported']], [['name' => 'X', 'visible' => 'maybe']],
    array_fill(0, 21, ['name' => 'X']),
] as $bad) {
    photo_check(linka_newyear_links_input($bad, 'socials') === null, 'Invalid social record accepted.');
}
photo_check(linka_newyear_links_input([['name' => 'X', 'logo_id' => '999999']], 'partners') === null, 'Missing logo accepted.');
$text_attachment = wp_insert_attachment(['post_title' => 'CI non-image', 'post_mime_type' => 'text/plain', 'post_status' => 'inherit']);
photo_check(linka_newyear_links_input([['name' => 'X', 'logo_id' => $text_attachment]], 'partners') === null, 'Non-image logo accepted.');
$rendered = linka_newyear_links_html($partners, 'partners');
photo_check(str_contains($rendered, 'alt="Логотип Б"') && str_contains($rendered, 'rel="noopener noreferrer"') && !str_contains($rendered, 'Черновик'), 'Logo alt, safe links or visibility regressed.');
wp_set_current_user(0);
photo_check(linka_newyear_links_input([['name' => 'X', 'logo_id' => $original]], 'partners') === null, 'Anonymous logo selection must fail.');
wp_set_current_user($admin->ID);
$original_file = get_attached_file($original);
$hash = hash_file('sha256', $original_file);
$metadata = wp_get_attachment_metadata($original);
add_filter('wp_die_ajax_handler', static fn() => static function (): void {
    throw new RuntimeException('photo-ajax-complete');
}, PHP_INT_MAX);
$_POST = ['id' => $original, 'nonce' => wp_create_nonce('image_editor-' . $original), 'context' => 'linka-newyear',
    'cropDetails' => ['x1' => 100, 'y1' => 480, 'width' => 860, 'height' => 720, 'dst_width' => 860, 'dst_height' => 720]];
$_REQUEST = $_POST;
ob_start();
try {
    wp_ajax_crop_image();
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'photo-ajax-complete') throw $error;
}
$result = json_decode(ob_get_clean(), true);
photo_check(($result['success'] ?? false) === true, 'Native cropping failed: ' . wp_json_encode($result));
$cropped = $result['data'];
photo_check($cropped['id'] !== $original && $cropped['width'] === 860 && $cropped['height'] === 720, 'Cropping must create a correctly sized new attachment.');
photo_check(hash_file('sha256', $original_file) === $hash && wp_get_attachment_metadata($original) === $metadata, 'Native crop must not alter the original file or attachment metadata.');

$with_supporters = get_option('linka_newyear_settings');
$with_supporters['supporters'] = '<p>CI: supporters survive photo-only saving</p>';
$with_supporters['partners'] = $partners;
$with_supporters['socials'] = [['name' => 'CI social', 'url' => 'https://example.test/social', 'visible' => true, 'icon' => 'telegram']];
update_option('linka_newyear_settings', $with_supporters, false);
$before = get_option('linka_newyear_settings');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_wpnonce' => wp_create_nonce('linka_newyear_settings'), 'save_photos' => '1',
    'hero_id' => (string) $cropped['id'], 'hero_original_id' => (string) $original, 'hero_scale' => '1.25',
    'hero_x' => '25', 'hero_y' => '75', 'total' => '1', 'goal' => '2', 'copy' => ['ignored' => 'Do not write']];
$_REQUEST = $_POST;
ob_start();
linka_newyear_admin();
ob_end_clean();
$after = get_option('linka_newyear_settings');
$photo_keys = [];
foreach (['hero','people','screen','founder'] as $name) {
    foreach (['','_id','_original_id','_scale','_x','_y'] as $suffix) $photo_keys[$name . $suffix] = true;
}
$photo_keys['founder_alt'] = true;
$photo_keys['hero_video_id'] = true;
photo_check(($after['hero_video_id'] ?? 0) === ($before['hero_video_id'] ?? 0), 'Legacy photo-only saving must preserve the selected video.');
photo_check(array_diff_key($before, $photo_keys) === array_diff_key($after, $photo_keys), 'Photo-only saving must not rewrite financial, seasonal or copy settings.');
photo_check($after['hero_id'] === $cropped['id'] && $after['hero_original_id'] === $original
    && $after['hero_scale'] === 1.25 && $after['hero_x'] === 25 && $after['hero_y'] === 75, 'Photo settings were not persisted.');
$_POST['hero_id'] = '-1';
$_REQUEST = $_POST;
ob_start();
linka_newyear_admin();
ob_end_clean();
photo_check(get_option('linka_newyear_settings') === $after, 'An invalid attachment must leave the published settings untouched.');
$assert_denied = static function (): void {
    $before = get_option('linka_newyear_settings');
    $denied = false;
    ob_start();
    try {
        linka_newyear_admin();
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'photo-ajax-complete') throw $error;
        $denied = true;
    } finally {
        ob_end_clean();
    }
photo_check($denied && get_option('linka_newyear_settings') === $before, 'Invalid nonce or insufficient capability must deny saving without changing settings.');
};
$_POST['_wpnonce'] = 'invalid';
$_REQUEST = $_POST;
$assert_denied();
wp_set_current_user(0);
$assert_denied();
wp_set_current_user($admin->ID);
$clean = get_option('linka_newyear_settings');
$clean['supporters'] = '<p>CI legacy partner</p>';
$clean['partners'] = [];
$clean['socials'] = [];
update_option('linka_newyear_settings', $clean, false);
$preview = linka_newyear_html(true);
photo_check(!str_contains($preview, '<script') && !str_contains($preview, '<iframe') && str_contains($preview, 'photo-preview-placeholder'), 'Preview must not load payment frames or analytics scripts.');
photo_check(substr_count($preview, 'data-photo=') === 4 && str_contains(linka_newyear_html(), 'id="donation-form"'), 'Preview must reuse all photo slots without disabling the real form.');
echo "Newyear native cropping and photo save checks passed\n";
