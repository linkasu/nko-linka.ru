<?php
if (!defined('ABSPATH')) {
    exit;
}

function linka_newyear_settings(): array
{
    return array_replace([
        'seasonal' => true, 'total' => '', 'total_date' => '', 'goal' => '',
        'hero' => '', 'people' => '', 'screen' => '', 'hero_video_id' => 0,
        'hero_scale' => 1, 'hero_x' => 50, 'hero_y' => 0,
        'copy' => [], 'supporters' => '', 'partners' => [], 'socials' => [], 'amounts' => [500, 1000, 2000, 3000, 5000],
    ], linka_newyear_founder_defaults(), (array) get_option('linka_newyear_settings', []));
}

function linka_newyear_founder_defaults(): array
{
    return [
        'founder_visible' => false, 'founder_name' => 'Иван Бакаидов',
        'founder_role' => 'Основатель АНО «Линка», программист с ДЦП',
        'founder_paragraphs' => [
            'Когда я начинал разрабатывать программы, мне хотелось решить проблему, с которой я сам сталкиваюсь каждый день. Сегодня этими программами пользуются тысячи людей, и для меня это огромная радость.',
            'Мне очень хочется, чтобы технологии оставались доступными для всех, кто в них нуждается, независимо от жизненных обстоятельств и финансовых возможностей.',
            'В преддверии Нового года хочу поблагодарить каждого, кто верит в наше дело и помогает нам двигаться вперёд.',
            'Пусть наступающий год принесёт вам много хорошего!',
        ],
        'founder' => '', 'founder_id' => 0, 'founder_original_id' => 0,
        'founder_alt' => 'Портрет Ивана Бакаидова', 'founder_scale' => 1, 'founder_x' => 50, 'founder_y' => 50,
    ];
}

function linka_newyear_founder_input(array $input, array $current): ?array
{
    $keys = array_flip(['founder_visible', 'founder_name', 'founder_role', 'founder_paragraphs']);
    if (!isset($input['founder_present'])) {
        return array_intersect_key($current, $keys);
    }
    $visible = $input['founder_visible'] ?? '0';
    if (!in_array($visible, ['0', '1', 0, 1, false, true], true)) {
        return null;
    }
    $result = ['founder_visible' => (bool) $visible];
    foreach (['founder_name' => 160, 'founder_role' => 240] as $key => $limit) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || mb_strlen($value) > $limit) {
            return null;
        }
        $result[$key] = sanitize_text_field($value);
        if ($result['founder_visible'] && $result[$key] === '') {
            return null;
        }
    }
    $paragraphs = $input['founder_paragraphs'] ?? [];
    if (!is_array($paragraphs) || !in_array(count($paragraphs), [3, 4], true)) {
        return null;
    }
    $result['founder_paragraphs'] = [];
    foreach ($paragraphs as $value) {
        if (!is_string($value) || mb_strlen($value) > 2000) {
            return null;
        }
        $text = sanitize_textarea_field($value);
        if ($result['founder_visible'] && $text === '') {
            return null;
        }
        $result['founder_paragraphs'][] = $text;
    }
    return $result;
}

function linka_newyear_founder_credit(array $settings): string
{
    $id = (int) (($settings['founder_original_id'] ?? 0) ?: ($settings['founder_id'] ?? 0));
    return $id ? wp_kses_post(wp_get_attachment_caption($id) ?: '') : '';
}

function linka_newyear_founder_html(array $settings): string
{
    if (empty($settings['founder_visible'])) {
        return '';
    }
    $photo = linka_newyear_photo_url($settings, 'founder');
    $html = '<aside id="founder-appeal" class="founder-appeal' . ($photo ? ' has-photo' : '') . '" aria-label="Обращение основателя">';
    if ($photo) {
        $html .= '<figure><div class="founder-portrait"><img data-photo="founder" src="' . esc_url($photo) . '" alt="' . esc_attr($settings['founder_alt'] ?: $settings['founder_name']) . '" width="1000" height="1500" loading="lazy" style="' . esc_attr(linka_newyear_photo_style($settings, 'founder')) . '"></div>';
        $html .= '</figure>';
    }
    $html .= '<div class="founder-copy"><div class="founder-paragraphs">';
    foreach ($settings['founder_paragraphs'] as $paragraph) {
        $html .= '<p>' . esc_html($paragraph) . '</p>';
    }
    return $html . '</div><p class="founder-signature"><strong>' . esc_html($settings['founder_name'])
        . '</strong><span>' . esc_html($settings['founder_role']) . '</span></p></div></aside>';
}

function linka_newyear_progress(array $settings, ?array $totals = null): ?array
{
    $collected = $totals['collected_kopeks'] ?? null;
    $goal = ($settings['seasonal'] ?? true) ? ($settings['goal'] ?? '') : '';
    $checked = $totals['checked_at'] ?? null;
    if (!is_string($collected) || !preg_match('/^(0|[1-9][0-9]*)$/D', $collected)
        || strlen($collected) > strlen((string) PHP_INT_MAX)
        || (strlen($collected) === strlen((string) PHP_INT_MAX) && strcmp($collected, (string) PHP_INT_MAX) > 0)
        || !is_bool($totals['pending_income'] ?? null)
        || ($checked !== null && (!is_string($checked) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $checked)))
        || !is_string($goal) || ($goal !== '' && !preg_match('/^[1-9][0-9]{0,8}$/D', $goal))) {
        return null;
    }
    $goal_kopeks = $goal === '' ? null : (int) $goal * 100;
    return [
        'collected_kopeks' => $collected,
        'goal_kopeks' => $goal_kopeks === null ? null : (string) $goal_kopeks,
        // Multiply only below the bounded, ruble-integer goal to avoid overflow.
        'percent' => $goal_kopeks === null ? null : ((int) $collected >= $goal_kopeks ? 100 : intdiv((int) $collected * 100, $goal_kopeks)),
        'pending_income' => $totals['pending_income'],
        'checked_at' => $checked,
    ];
}

function linka_newyear_public_progress(): ?array
{
    // The root loader is installed last during rolling updates.
    if (!function_exists('linka_newyear_totals')) {
        return null;
    }
    $totals = linka_newyear_totals();
    return is_array($totals) ? linka_newyear_progress(linka_newyear_settings(), $totals) : null;
}

function linka_newyear_money(string $kopeks): string
{
    $digits = str_pad($kopeks, 3, '0', STR_PAD_LEFT);
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', substr($digits, 0, -2)) . ',' . substr($digits, -2) . ' ₽';
}

function linka_newyear_amounts(string $input): ?array
{
    $parts = preg_split('/\s*,\s*/', trim($input));
    if (!$parts || count($parts) > 8) {
        return null;
    }
    $amounts = [];
    foreach ($parts as $part) {
        if (!preg_match('/^[1-9][0-9]{2,5}$/D', $part) || (int) $part > 300000) {
            return null;
        }
        $amounts[] = (int) $part;
    }
    return in_array(2000, $amounts, true) && count(array_unique($amounts)) === count($amounts) ? $amounts : null;
}

function linka_newyear_assets(): string
{
    return content_url('/mu-plugins/linka-newyear');
}

function linka_newyear_supporters_html(string $content): string
{
    if (trim($content) === '') {
        return '';
    }
    $html = force_balance_tags(wp_kses_post($content));
    $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return preg_match('/[^\s\x{00a0}]/u', $text) || preg_match('/<img\b/i', $html) ? $html : '';
}

function linka_newyear_photo_style(array $settings, string $photo): string
{
    $x = max(0, min(100, (int) ($settings[$photo . '_x'] ?? 50)));
    $y = max(0, min(100, (int) ($settings[$photo . '_y'] ?? 50)));
    $scale = max(1, min(2, (float) ($settings[$photo . '_scale'] ?? 1)));
    return "object-position:{$x}% {$y}%;transform:scale({$scale});transform-origin:{$x}% {$y}%";
}

function linka_newyear_links_input($input, string $kind): ?array
{
    if (!is_array($input) || count($input) > 20) {
        return null;
    }
    $result = [];
    foreach ($input as $row) {
        if (!is_array($row)) {
            return null;
        }
        foreach (['name' => 160, 'url' => 2048, 'alt' => 200] as $key => $limit) {
            if (!is_string($row[$key] ?? '') || mb_strlen($row[$key] ?? '') > $limit) {
                return null;
            }
        }
        $name = sanitize_text_field($row['name'] ?? '');
        $url = trim($row['url'] ?? '');
        $visible = $row['visible'] ?? '0';
        if (!in_array($visible, ['0', '1', 0, 1, false, true], true)) {
            return null;
        }
        if ($url !== '') {
            $parts = wp_parse_url($url);
            if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || preg_match('/[\x00-\x20\x7f]/', $url) || esc_url_raw($url) !== $url) {
                return null;
            }
        }
        $item = ['name' => $name, 'url' => $url, 'visible' => (bool) $visible];
        if ($kind === 'partners') {
            $id = filter_var($row['logo_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($id === false || ($id && (get_post_type($id) !== 'attachment' || !current_user_can('edit_post', $id)
                || !in_array(get_post_mime_type($id), ['image/jpeg', 'image/png', 'image/webp'], true)))) {
                return null;
            }
            $item['logo_id'] = $id;
            $item['alt'] = sanitize_text_field($row['alt'] ?? '');
        } else {
            $icon = $row['icon'] ?? 'link';
            if (!in_array($icon, ['telegram', 'vk', 'link'], true)) {
                return null;
            }
            $item['icon'] = $icon;
        }
        if ($item['visible'] && ($name === '' || ($kind === 'socials' && $url === ''))) {
            return null;
        }
        if ($name !== '' || $url !== '' || !empty($item['logo_id']) || !empty($item['alt'])) {
            $result[] = $item;
        }
    }
    return $result;
}

function linka_newyear_social_icon(string $icon): string
{
    $shapes = [
        'telegram' => '<path d="m3 11 18-8-5 18-5-7-8-3Zm8 3 10-11M11 14v6l3-3"/>',
        'vk' => '<path d="M3 6c1 8 5 12 10 12v-5c3 0 5 2 6 5h3c-1-3-3-5-5-6 2-1 4-4 5-6h-4c-1 3-3 5-5 5V6h-3v9C7 14 6 10 6 6Z"/>',
        'link' => '<path d="m9 15 6-6m-7 3-2 2a4 4 0 0 0 6 6l3-3m1-5 2-2a4 4 0 0 0-6-6L9 7"/>',
    ];
    $icon = isset($shapes[$icon]) ? $icon : 'link';
    return '<svg data-social-icon="' . $icon . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true">' . $shapes[$icon] . '</svg>';
}

function linka_newyear_links_html(array $rows, string $kind): string
{
    $html = '';
    foreach ($rows as $item) {
        if (empty($item['visible']) || empty($item['name'])) {
            continue;
        }
        $name = esc_html($item['name']);
        if ($kind === 'partners') {
            $logo = !empty($item['logo_id']) ? wp_get_attachment_url($item['logo_id']) : false;
            $content = $logo ? '<img src="' . esc_url($logo) . '" alt="' . esc_attr($item['alt'] ?: $item['name']) . '" loading="lazy">' : $name;
        } else {
            $content = linka_newyear_social_icon($item['icon']) . '<span>' . $name . '</span>';
        }
        $class = $kind === 'partners' ? 'partner-link' : 'social-link';
        $html .= !empty($item['url'])
            ? '<a class="' . $class . '" href="' . esc_url($item['url']) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr($item['name']) . '">' . $content . '</a>'
            : '<span class="' . $class . '">' . $content . '</span>';
    }
    return $html;
}

function linka_newyear_photo_url(array $settings, string $photo, string $asset_url = ''): string
{
    $files = ['hero' => 'hero.webp?v=20261208-nina', 'people' => 'tech-people.webp', 'screen' => 'tech-screen.webp'];
    return !empty($settings[$photo]) ? $settings[$photo] : ($photo === 'founder' ? '' : ($asset_url ?: linka_newyear_assets() . '/assets') . '/' . $files[$photo]);
}

function linka_newyear_photo_input(array $input, array $current): ?array
{
    $photos = [];
    foreach (['hero', 'people', 'screen', 'founder'] as $name) {
        $url = $input[$name] ?? $current[$name] ?? '';
        if (!is_string($url)) {
            return null;
        }
        foreach (['_id', '_original_id'] as $suffix) {
            $id = filter_var($input[$name . $suffix] ?? $current[$name . $suffix] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($id === false || ($id && (get_post_type($id) !== 'attachment' || !current_user_can('edit_post', $id)
                || !in_array(get_post_mime_type($id), ['image/jpeg', 'image/png', 'image/webp'], true)))) {
                return null;
            }
            $photos[$name . $suffix] = $id;
        }
        if ($photos[$name . '_id']) {
            $url = wp_get_attachment_url($photos[$name . '_id']);
            if (!$url || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
                return null;
            }
        } elseif ($url !== ($current[$name] ?? '') && !($name === 'founder' && $url === '')) {
            // Legacy URLs may stay, but new pictures must come from the media library.
            return null;
        }
        $photos[$name] = esc_url_raw($url);
        if ($name === 'founder') {
            $alt = $input['founder_alt'] ?? $current['founder_alt'] ?? '';
            if (!is_string($alt) || mb_strlen($alt) > 200) {
                return null;
            }
            $photos['founder_alt'] = sanitize_text_field($alt);
        }
        foreach (['scale', 'x', 'y'] as $key) {
            $value = $input[$name . '_' . $key] ?? $current[$name . '_' . $key] ?? ($key === 'scale' ? 1 : 50);
            $value = filter_var($value, $key === 'scale' ? FILTER_VALIDATE_FLOAT : FILTER_VALIDATE_INT);
            if ($value === false || !is_finite((float) $value)
                || $value < ($key === 'scale' ? 1 : 0) || $value > ($key === 'scale' ? 2 : 100)) {
                return null;
            }
            $photos[$name . '_' . $key] = $value;
        }
    }
    return $photos;
}

/** A missing/partial release disables video, never the donation form or local NET. */
function linka_newyear_video_manifest(): ?array
{
    static $loaded = false, $video = null;
    if ($loaded) {
        return $video;
    }
    $loaded = true;
    try {
        $json = @file_get_contents(__DIR__ . '/draft-20261221.json', false, null, 0, 65537);
        if (!is_string($json) || strlen($json) > 65536) {
            return null;
        }
        $draft = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (($draft['version'] ?? null) !== 1 || !is_array($draft['assets'] ?? null)
            || !is_string($draft['hero_video_transcript'] ?? null)
            || trim($draft['hero_video_transcript']) === '' || mb_strlen($draft['hero_video_transcript']) > 4000) {
            return null;
        }
        $assets = array_column($draft['assets'], null, 'key');
        $item = $assets['video'] ?? [];
        $captions = $assets['captions'] ?? [];
        if (($item['path'] ?? '') !== 'assets/hero-demo.mp4' || ($item['mime'] ?? '') !== 'video/mp4'
            || !is_string($item['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $item['sha256'])
            || !is_int($item['width'] ?? null) || !is_int($item['height'] ?? null)
            || min($item['width'], $item['height']) < 1 || max($item['width'], $item['height']) > 16384
            || ($captions['path'] ?? '') !== 'assets/hero-demo.ru.vtt'
            || ($captions['mime'] ?? '') !== 'text/vtt'
            || !is_string($captions['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $captions['sha256'])
            || !is_file(__DIR__ . '/' . $captions['path'])
            || hash_file('sha256', __DIR__ . '/' . $captions['path']) !== $captions['sha256']) {
            return null;
        }
        $video = ['sha256' => $item['sha256'], 'width' => $item['width'], 'height' => $item['height'],
            'transcript' => $draft['hero_video_transcript'], 'captions_path' => $captions['path']];
        return $video;
    } catch (Throwable $error) {
        return null;
    }
}

function linka_newyear_media_input(array $input, array $current): ?array
{
    if (!isset($input['hero_video_present'])) {
        return ['hero_video_id' => (int) ($current['hero_video_id'] ?? 0)];
    }
    $id = filter_var($input['hero_video_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($id === false) {
        return null;
    }
    if ($id && (!current_user_can('edit_post', $id) || linka_newyear_video_url(['hero_video_id' => $id]) === '')) {
        return null;
    }
    return ['hero_video_id' => $id];
}

function linka_newyear_video_url(array $settings): string
{
    $id = (int) ($settings['hero_video_id'] ?? 0);
    if (!$id) {
        return '';
    }
    $manifest = linka_newyear_video_manifest();
    if ($manifest === null || get_post_type($id) !== 'attachment' || get_post_mime_type($id) !== 'video/mp4'
        || get_post_meta($id, '_linka_newyear_draft_sha256', true) !== $manifest['sha256']) {
        return '';
    }
    $url = wp_get_attachment_url($id);
    return is_string($url) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) ? $url : '';
}

function linka_newyear_tables(): array
{
    global $wpdb;
    return ['attribution' => $wpdb->prefix . 'linka_newyear_attribution', 'events' => $wpdb->prefix . 'linka_newyear_events'];
}

/** Explicit installation only; no DDL in payment or public requests. */
function linka_newyear_install(): bool
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $tables = linka_newyear_tables();
    dbDelta("CREATE TABLE {$tables['attribution']} (
        payment_id bigint unsigned NOT NULL,
        subscription_id bigint unsigned NULL,
        source varchar(20) NOT NULL,
        utm text NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (payment_id),
        KEY subscription_id (subscription_id)
    ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');
    dbDelta("CREATE TABLE {$tables['events']} (
        day date NOT NULL,
        source varchar(20) NOT NULL,
        channel varchar(64) NOT NULL,
        event varchar(32) NOT NULL,
        total bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (day,source,channel,event)
    ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');
    foreach ($tables as $table) {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return false;
        }
    }
    update_option('linka_newyear_installed', '1', false);
    return true;
}

function linka_newyear_utm(array $input): array
{
    $result = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $name) {
        $value = $input[$name] ?? '';
        // Identifiers only: do not collect free text, URLs, emails or donor data.
        if (is_string($value) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $value)) {
            $result[$name] = $value;
        }
    }
    return $result;
}

/** Called inside the existing payment transaction, after payment/outbox inserts. */
function linka_newyear_attribute(int $payment_id, ?int $subscription_id, array $request): bool
{
    if (($request['newyear_source'] ?? '') !== '1') {
        return true;
    }
    if (get_option('linka_newyear_installed') !== '1') {
        return false;
    }
    global $wpdb;
    return $wpdb->insert(linka_newyear_tables()['attribution'], [
        'payment_id' => $payment_id,
        'subscription_id' => $subscription_id,
        'source' => linka_newyear_settings()['seasonal'] ? 'newyear-2026' : 'evergreen',
        'utm' => wp_json_encode(linka_newyear_utm($request)),
        'created_at' => gmdate('Y-m-d H:i:s'),
    ]) === 1;
}

function linka_newyear_attribution(int $payment_id): ?object
{
    global $wpdb;
    if (get_option('linka_newyear_installed') !== '1') {
        return null;
    }
    $table = linka_newyear_tables()['attribution'];
    $payments = linka_nko_donation_tables()['payments'];
    return $wpdb->get_row($wpdb->prepare(
        "SELECT a.* FROM {$table} a INNER JOIN {$payments} p ON p.id = %d
        WHERE a.payment_id = p.id OR (p.subscription_id IS NOT NULL AND a.subscription_id = p.subscription_id)
        ORDER BY a.payment_id ASC LIMIT 1", $payment_id
    ));
}

function linka_newyear_result_key(int $payment_id): string
{
    return hash_hmac('sha256', 'newyear-result:' . $payment_id, wp_salt('auth'));
}

function linka_newyear_payment_payload(array $payload, int $payment_id, array $request): array
{
    if (($request['newyear_source'] ?? '') === '1') {
        $payload['confirmation']['return_url'] = home_url('/newyear-result/?p=' . $payment_id . '&key=' . linka_newyear_result_key($payment_id));
        $payload['metadata']['fundraising_source'] = linka_newyear_settings()['seasonal'] ? 'newyear-2026' : 'evergreen';
    }
    return $payload;
}

function linka_newyear_event(string $event, array $input): void
{
    if (get_option('linka_newyear_installed') !== '1'
        || !in_array($event, ['visit', 'donation_click', 'share', 'payment_start'], true)) {
        return;
    }
    global $wpdb;
    $table = linka_newyear_tables()['events'];
    $utm = linka_newyear_utm($input);
    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$table} (day,source,channel,event,total) VALUES (%s,%s,%s,%s,1)
        ON DUPLICATE KEY UPDATE total=total+1",
        gmdate('Y-m-d'), linka_newyear_settings()['seasonal'] ? 'newyear-2026' : 'evergreen',
        $utm['utm_source'] ?? 'direct', $event
    ));
}

function linka_newyear_document_start(string $title): void
{
    $url = linka_newyear_assets();
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta name="robots" content="noindex"><meta name="referrer" content="no-referrer"><title>' . esc_html($title) . '</title>';
    echo '<link rel="stylesheet" href="' . esc_url($url . '/form.css?v=20261208-nina-2') . '"></head><body>';
}

function linka_newyear_html(bool $preview = false): string
{
    $settings = linka_newyear_settings();
    $settings['progress'] = linka_newyear_public_progress();
    $base_url = 'https://newyear.nkolinka.ru';
    // Same-origin fonts on the public landing; the embedded form stays on nkolinka.ru.
    $asset_url = $preview ? linka_newyear_assets() . '/assets' : $base_url . '/wp-content/mu-plugins/linka-newyear/assets';
    $form_url = home_url('/newyear-form/');
    ob_start();
    require __DIR__ . '/landing.php';
    $html = (string) ob_get_clean();
    if (!empty($settings['copy'])) {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        foreach ((new DOMXPath($document))->query('//body//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::svg) and not(ancestor::*[@id="supporters" or @id="socials" or @id="founder-appeal" or @id="founder-photo-credit" or @id="donation-progress" or @id="hero-media"])]') as $node) {
            $key = linka_newyear_copy_key($node);
            $value = $settings['copy'][$key] ?? (linka_newyear_copy_id($node) === null
                ? ($settings['copy'][hash('sha256', trim($node->nodeValue))] ?? '') : '');
            if ($value !== '') {
                preg_match('/^(\s*)(.*?)(\s*)$/us', $node->nodeValue, $parts);
                $node->nodeValue = ($parts[1] ?? '') . $value . ($parts[3] ?? '');
            }
        }
        $html = str_replace('<?xml encoding="UTF-8">', '', $document->saveHTML());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    // Append after editable-copy HTML processing; privacy controls are not editable campaign copy.
    if (!$preview && function_exists('linka_nko_render_cookie_notice')) {
        ob_start();
        linka_nko_render_cookie_notice(true);
        $html = str_replace('</body>', (string) ob_get_clean() . '</body>', $html);
    }
    return $html;
}

function linka_newyear_copy_key(DOMNode $node): string
{
    $id = linka_newyear_copy_id($node);
    if ($id !== null) {
        return hash('sha256', 'v2|' . $id);
    }
    return hash('sha256', $node->getNodePath() . '|' . trim($node->nodeValue));
}

function linka_newyear_copy_id(DOMNode $node): ?string
{
    for ($parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
        if ($parent->hasAttribute('data-copy-id')) {
            $id = $parent->getAttribute('data-copy-id');
            return preg_match('/^[a-z][a-z0-9.-]{0,79}$/D', $id) ? $id : null;
        }
    }
    return null;
}

function linka_newyear_route(): void
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!in_array($path, ['/newyear/', '/newyear-form/', '/newyear-result/', '/newyear-event/', '/newyear-progress/'], true)) {
        return;
    }
    status_header(200);
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    if ($path === '/newyear-progress/') {
        header('Cache-Control: no-store');
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            header('Allow: GET');
            wp_send_json(['error' => 'method_not_allowed'], 405);
        }
        $progress = linka_newyear_public_progress();
        wp_send_json($progress ?? ['error' => 'progress_unavailable'], $progress === null ? 503 : 200);
    }
    if ($path === '/newyear-event/') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST'
            && ($_SERVER['HTTP_ORIGIN'] ?? '') === 'https://newyear.nkolinka.ru') {
            linka_newyear_event(is_string($_POST['event'] ?? null) ? $_POST['event'] : '', $_POST);
        }
        status_header(204);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        status_header(405);
        header('Allow: GET, HEAD');
        exit;
    }
    if ($path === '/newyear/') {
        header('Content-Type: text/html; charset=UTF-8');
        echo linka_newyear_html();
    } elseif ($path === '/newyear-form/') {
        header_remove('X-Frame-Options');
        header("Content-Security-Policy: frame-ancestors 'self' https://newyear.nkolinka.ru");
        linka_newyear_document_start('Поддержать «Линку»');
        echo linka_nko_render_donation_fields(null, true);
        echo '<script src="' . esc_url(linka_newyear_assets() . '/form.js?v=20261208-nina') . '" defer></script></body></html>';
    } else {
        header("Content-Security-Policy: frame-ancestors 'none'");
        linka_newyear_result();
    }
    exit;
}

function linka_newyear_result(): void
{
    $id = isset($_GET['p']) && is_string($_GET['p']) && ctype_digit($_GET['p']) ? (int) $_GET['p'] : 0;
    $key = $_GET['key'] ?? '';
    $valid = $id > 0 && is_string($key) && hash_equals(linka_newyear_result_key($id), $key);
    $payment = $valid ? linka_nko_get_payment_by_id($id) : null;
    if ($payment === null) {
        status_header(404);
    }
    linka_newyear_document_start('Ваше пожертвование — Линка');
    echo '<main class="result"><a class="wordmark" href="https://newyear.nkolinka.ru">Линка</a>';
    if ($payment === null) {
        echo '<h1>Не удалось найти платёж</h1><p>Проверьте ссылку из платёжной системы или напишите на feedback@linka.su.</p>';
    } elseif ($payment->status === 'succeeded') {
        echo '<h1>Спасибо, что верите в нас!</h1><p>Благодарим вас за поддержку нашего проекта. Благодаря вам мы можем продолжать своё дело, развивать технологии и открывать новые возможности для людей с инвалидностью.</p><p>Вместе мы можем больше!</p><p>С уважением и благодарностью,<br>команда «Линки»</p>';
        echo '<p><a class="button" href="https://t.me/share/url?url=https%3A%2F%2Fnewyear.nkolinka.ru%2F%3Futm_source%3Dshare%26utm_medium%3Dtelegram">Поделиться кампанией ♡</a></p>';
    } elseif (in_array($payment->status, ['canceled', 'cancelled', 'failed'], true)) {
        echo '<h1>Платёж не завершён</h1><p>Деньги не подтверждены. Можно вернуться к форме и попробовать снова. Если деньги списались, не повторяйте оплату до проверки — напишите на feedback@linka.su.</p>';
    } else {
        echo '<h1>Проверяем оплату</h1><p>Подтверждение может прийти чуть позже. Само возвращение с платёжной страницы ещё не означает, что платёж завершён. Обновите страницу через некоторое время. Повторно платить не нужно.</p><p><button class="button" onclick="location.reload()">Проверить ещё раз</button></p>';
    }
    echo '<p><a href="https://newyear.nkolinka.ru/#donate">Вернуться к кампании</a> · <a href="https://nkolinka.ru/">Основной сайт</a></p></main></body></html>';
}

function linka_newyear_error($message, $title = '', $args = []): void
{
    $status = is_array($args) ? (int) ($args['response'] ?? 500) : 500;
    status_header($status >= 400 && $status <= 599 ? $status : 500);
    nocache_headers();
    linka_newyear_document_start('Не удалось продолжить оплату — Линка');
    echo '<main class="result"><a class="wordmark" href="https://newyear.nkolinka.ru">Линка</a><h1>Не удалось продолжить оплату</h1><p>';
    echo esc_html(is_string($message) ? wp_strip_all_tags($message) : 'Попробуйте позднее.');
    echo '</p><p>Если деньги уже списались, не повторяйте оплату до проверки. Напишите на feedback@linka.su.</p><a class="button" href="https://newyear.nkolinka.ru/#donate">Вернуться к форме</a></main></body></html>';
    exit;
}
