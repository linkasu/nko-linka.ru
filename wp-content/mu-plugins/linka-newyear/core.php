<?php
if (!defined('ABSPATH')) {
    exit;
}

function linka_newyear_settings(): array
{
    return array_replace([
        'seasonal' => true, 'total' => '', 'total_date' => '', 'goal' => '',
        'hero' => '', 'people' => '', 'screen' => '',
        'hero_scale' => 1, 'hero_x' => 50, 'hero_y' => 0,
        'copy' => [], 'supporters' => '', 'amounts' => [500, 1000, 2000, 3000, 5000],
    ], (array) get_option('linka_newyear_settings', []));
}

function linka_newyear_progress(array $settings): ?array
{
    $total = $settings['total'] ?? '';
    $goal = $settings['goal'] ?? '';
    if (!is_string($total) || !is_string($goal)
        || !preg_match('/^(0|[1-9][0-9]{0,8})$/D', $total)
        || !preg_match('/^[1-9][0-9]{0,8}$/D', $goal)) {
        return null;
    }
    return [
        'collected' => number_format((int) $total, 0, ',', ' '),
        'goal' => number_format((int) $goal, 0, ',', ' '),
        'percent' => min(100, (int) floor((int) $total * 100 / (int) $goal)),
    ];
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
    return in_array(1000, $amounts, true) && count(array_unique($amounts)) === count($amounts) ? $amounts : null;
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

function linka_newyear_photo_url(array $settings, string $photo, string $asset_url = ''): string
{
    $files = ['hero' => 'hero.webp?v=20261208-nina', 'people' => 'tech-people.webp', 'screen' => 'tech-screen.webp'];
    return !empty($settings[$photo]) ? $settings[$photo] : ($asset_url ?: linka_newyear_assets() . '/assets') . '/' . $files[$photo];
}

function linka_newyear_photo_input(array $input, array $current): ?array
{
    $photos = [];
    foreach (['hero', 'people', 'screen'] as $name) {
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
        } elseif ($url !== ($current[$name] ?? '')) {
            // Legacy URLs may stay, but new pictures must come from the media library.
            return null;
        }
        $photos[$name] = esc_url_raw($url);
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
    $settings['progress'] = linka_newyear_progress($settings);
    $settings['total'] = $settings['total'] !== '' ? number_format((float) $settings['total'], 0, ',', ' ') : null;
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
        foreach ((new DOMXPath($document))->query('//body//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::svg) and not(ancestor::*[@id="supporters"])]') as $node) {
            $key = linka_newyear_copy_key($node);
            $value = $settings['copy'][$key] ?? $settings['copy'][hash('sha256', trim($node->nodeValue))] ?? '';
            if ($value !== '') {
                preg_match('/^(\s*)(.*?)(\s*)$/us', $node->nodeValue, $parts);
                $node->nodeValue = ($parts[1] ?? '') . $value . ($parts[3] ?? '');
            }
        }
        $html = str_replace('<?xml encoding="UTF-8">', '', $document->saveHTML());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    return $html;
}

function linka_newyear_copy_key(DOMNode $node): string
{
    return hash('sha256', $node->getNodePath() . '|' . trim($node->nodeValue));
}

function linka_newyear_route(): void
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!in_array($path, ['/newyear/', '/newyear-form/', '/newyear-result/', '/newyear-event/'], true)) {
        return;
    }
    status_header(200);
    nocache_headers();
    header('Referrer-Policy: no-referrer');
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
