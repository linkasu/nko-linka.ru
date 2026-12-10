<?php
define('ABSPATH', __DIR__ . '/');
function get_option($key, $default = false) { return $default; }
function current_user_can($cap, $id) { return $id !== 99; }
function get_post_type($id) { return $id === 8 ? 'post' : 'attachment'; }
function get_post_mime_type($id) { return $id === 7 ? 'text/html' : 'image/jpeg'; }
function wp_get_attachment_url($id) { return 'https://example.test/' . $id . '.jpg'; }
function esc_url_raw($url) { return $url; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
require __DIR__ . '/../wp-content/mu-plugins/linka-newyear/core.php';
function photo_check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$current = linka_newyear_settings();
$input = ['hero_id' => '12', 'hero_original_id' => '11', 'hero_scale' => '1.5', 'hero_x' => '25', 'hero_y' => '75'];
$valid = linka_newyear_photo_input($input, $current);
photo_check($valid !== null && $valid['hero'] === 'https://example.test/12.jpg'
    && $valid['hero_original_id'] === 11 && $valid['hero_scale'] === 1.5, 'Native attachment selection or crop ancestry lost.');
photo_check(linka_newyear_photo_input([], $current)['hero_y'] === 0, 'Existing framing must survive missing optional fields.');
foreach ([
    ['hero_id' => '99'], ['hero_original_id' => '99'], ['hero_id' => '7'], ['hero_original_id' => '8'],
    ['hero_id' => ['bad']], ['hero_id' => '-1'], ['hero' => 'https://unselected.test/image.jpg'],
    ['hero_scale' => 'NaN'], ['hero_scale' => '2.1'], ['hero_x' => '-1'], ['hero_y' => '101'], ['hero_x' => '1.5'],
    ['founder_alt' => ['bad']], ['founder_id' => '7'], ['founder' => 'https://unselected.test/founder.jpg'],
] as $bad) {
    photo_check(linka_newyear_photo_input($bad, $current) === null, 'Untrusted image/framing accepted: ' . json_encode($bad));
}
photo_check(linka_newyear_photo_input(['founder' => '', 'founder_id' => '0'], array_replace($current, ['founder' => 'https://example.test/12.jpg']))['founder'] === '', 'Removing the optional portrait must return to text-only layout.');
echo "Newyear photo input checks passed\n";
