<?php
if (!defined('ABSPATH')) {
    exit;
}

function linka_newyear_admin_menu(): void
{
    add_options_page('Новогодняя кампания LINKa', 'Новогодняя кампания', 'manage_options', 'linka-newyear', 'linka_newyear_admin');
}

function linka_newyear_admin(): void
{
    if (!current_user_can('manage_options')) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    $settings = linka_newyear_settings();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('linka_newyear_settings');
        $input = wp_unslash($_POST);
        $photos = linka_newyear_photo_input($input, $settings);
        $supporters = $input['supporters'] ?? $settings['supporters'];
        $total = is_string($input['total'] ?? null) ? trim($input['total']) : '';
        $date = is_string($input['total_date'] ?? null) ? $input['total_date'] : '';
        $goal = is_string($input['goal'] ?? null) ? trim($input['goal']) : '';
        $amounts = linka_newyear_amounts(is_string($input['amounts'] ?? null) ? $input['amounts'] : '');
        $valid_date = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($photos === null) {
            echo '<div class="notice notice-error"><p>Выберите доступную фотографию JPEG, PNG или WebP из медиатеки. Масштаб должен быть от 100 до 200%, положение — от 0 до 100%. Изменения не сохранены.</p></div>';
        } elseif (isset($input['save_photos'])) {
            $settings = array_replace($settings, $photos);
            update_option('linka_newyear_settings', array_replace((array) get_option('linka_newyear_settings', []), $photos), false);
            echo '<div class="notice notice-success"><p>Фотографии сохранены. Остальные настройки страницы не изменены.</p></div>';
        } elseif (!is_string($supporters) || strlen($supporters) > 20000) {
            echo '<div class="notice notice-error"><p>Содержимое блока партнёров должно быть текстом не длиннее 20 КБ. Изменения не сохранены.</p></div>';
        } elseif ($amounts === null) {
            echo '<div class="notice notice-error"><p>Укажите до 8 разных целых сумм от 100 до 300 000 ₽ через запятую. Включите 1000 ₽ — сумму по умолчанию.</p></div>';
        } elseif ($goal !== '' && !preg_match('/^[1-9][0-9]{0,8}$/D', $goal)) {
            echo '<div class="notice notice-error"><p>Укажите цель положительным целым числом рублей или оставьте поле пустым.</p></div>';
        } elseif ($total !== '' && (!preg_match('/^(0|[1-9][0-9]{0,8})$/D', $total)
            || !$valid_date || $valid_date->format('Y-m-d') !== $date || $date > gmdate('Y-m-d'))) {
            echo '<div class="notice notice-error"><p>Укажите подтверждённую сумму в целых рублях и дату сверки не позднее сегодняшней.</p></div>';
        } else {
            $settings['seasonal'] = isset($input['seasonal']);
            $settings['total'] = $total;
            $settings['total_date'] = $total === '' ? '' : $date;
            $settings['goal'] = $goal;
            $settings['amounts'] = $amounts;
            $settings['supporters'] = linka_newyear_supporters_html($supporters);
            $settings = array_replace($settings, $photos);
            foreach ((array) ($input['copy'] ?? []) as $key => $value) {
                if (preg_match('/^[a-f0-9]{64}$/D', $key) && is_string($value) && strlen($value) <= 12000) {
                    $settings['copy'][$key] = sanitize_textarea_field($value);
                }
            }
            update_option('linka_newyear_settings', $settings, false);
            echo '<div class="notice notice-success"><p>Сохранено. Проверьте фотографию на компьютере и телефоне.</p></div>';
        }
    }
    echo '<div class="wrap"><h1>Новогодняя кампания «Линки»</h1><p><a href="https://newyear.nkolinka.ru/" target="_blank" rel="noopener">Открыть лендинг ↗</a></p>';
    echo '<p>Пожертвования — на уставную деятельность АНО, без срока окончания. Цель шкалы не меняет правовое назначение пожертвований и не закрывает форму автоматически.</p>';
    echo '<form method="post">';
    wp_nonce_field('linka_newyear_settings');
    linka_newyear_photo_editor($settings);
    echo '<h2>Сезон и подтверждённый итог</h2><p><label><input type="checkbox" name="seasonal" value="1" ' . checked((bool) $settings['seasonal'], true, false) . '> Новогодние тексты и декор</label></p>';
    echo '<p>После отключения новые платежи относятся к постоянному сбору. Старые подписки остаются в новогодней кампании. Публичный итог всегда относится к новогодней кампании.</p>';
    echo '<p><label>Подтверждённое поступление, ₽ <input name="total" type="number" min="0" max="999999999" step="1" value="' . esc_attr($settings['total']) . '"></label> <label>Дата сверки <input name="total_date" type="date" max="' . esc_attr(gmdate('Y-m-d')) . '" value="' . esc_attr($settings['total_date']) . '"></label></p>';
    echo '<p>Оставьте сумму пустой, чтобы её не показывать. Включайте только поступившие после комиссии средства, вычитая подтверждённые возвраты. Переводы по реквизитам — только по выписке с подтверждённой принадлежностью кампании. Сумма не обновляется автоматически.</p>';
    echo '<p><label>Цель для шкалы, ₽ <input name="goal" type="number" min="1" max="999999999" step="1" value="' . esc_attr($settings['goal']) . '"></label> Оставьте пустой, чтобы убрать шкалу и цель.</p>';
    echo '<p><label>Предложенные суммы через запятую <input class="large-text" style="max-width:600px" name="amounts" value="' . esc_attr(implode(', ', $settings['amounts'])) . '"></label></p>';
    echo '<h2><label for="ny_supporters">Нас поддерживают</label></h2><p>Добавьте только подтверждённые названия, ссылки и логотипы через «Добавить медиафайл». Пока поле пустое, блока на сайте нет. Для публикации используйте «Сохранить страницу».</p>';
    wp_editor($settings['supporters'], 'ny_supporters', ['textarea_name' => 'supporters', 'textarea_rows' => 5, 'teeny' => true]);
    echo '<h2>Тексты страницы</h2><p>Изменения не затрагивают рамки, фотографии и форму. Юридические согласия и ограничения платежей редактируются отдельно.</p>';
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $saved_copy = $settings['copy'];
    // Enumerate original text nodes so IDs survive edits and seasonal switching.
    $settings['copy'] = [];
    $settings['progress'] = linka_newyear_progress($settings);
    $asset_url = linka_newyear_assets() . '/assets';
    $base_url = 'https://newyear.nkolinka.ru';
    $form_url = home_url('/newyear-form/');
    ob_start();
    require __DIR__ . '/landing.php';
    $document->loadHTML('<?xml encoding="UTF-8">' . ob_get_clean());
    $seen = [];
    foreach ((new DOMXPath($document))->query('//main//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::svg) and not(ancestor::*[@id="supporters"])]') as $node) {
        $text = trim($node->nodeValue);
        if (mb_strlen($text) < 2 || is_numeric(str_replace(' ', '', $text))) {
            continue;
        }
        $key = linka_newyear_copy_key($node);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        echo '<p style="max-width:850px"><label><span>' . esc_html(mb_strimwidth($text, 0, 130, '…')) . '</span><textarea class="large-text" rows="2" name="copy[' . $key . ']">' . esc_textarea($saved_copy[$key] ?? $saved_copy[hash('sha256', $text)] ?? $text) . '</textarea></label></p>';
    }
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    submit_button('Сохранить страницу');
    echo '</form>';
    linka_newyear_admin_report();
    echo '</div>';
}

function linka_newyear_photo_editor(array $settings): void
{
    echo '<section id="ny-photo-editor"><h2>Фотографии и предпросмотр</h2>';
    echo '<p>Загрузите оригинал или выберите его из медиатеки. Обрезка создаёт отдельную копию — исходник не меняется. Рамки, гирлянда, веточки и звёзды остаются отдельными.</p>';
    echo '<p>Для главного фото оставьте в фокусе мальчика и сотрудницу. Используйте только обычное кадрирование, без изменения людей и дорисовывания фона.</p>';
    echo '<noscript><p>Для медиатеки и живого предпросмотра необходимо включить JavaScript.</p></noscript>';
    echo '<div class="ny-editor-layout"><div class="ny-editor-controls">';
    foreach (['hero' => 'Главное фото', 'people' => 'Девочка со взрослыми', 'screen' => 'Экран программы'] as $name => $label) {
        $default_url = linka_newyear_photo_url([], $name);
        echo '<fieldset data-photo="' . $name . '" data-default-url="' . esc_url($default_url) . '"><legend>' . esc_html($label) . '</legend>';
        echo '<img class="ny-editor-thumb" src="' . esc_url(linka_newyear_photo_url($settings, $name)) . '" alt="' . esc_attr($label) . ' — файл фотографии">';
        echo '<input type="hidden" id="ny-' . $name . '" name="' . $name . '" value="' . esc_attr($settings[$name] ?? '') . '">';
        foreach (['id', 'original-id'] as $suffix) {
            $key = $name . '_' . str_replace('-', '_', $suffix);
            echo '<input type="hidden" id="ny-' . $name . '-' . $suffix . '" name="' . $key . '" value="' . esc_attr((string) ($settings[$key] ?? 0)) . '">';
        }
        echo '<p><button class="button" type="button" data-photo-action="select">Выбрать или загрузить</button> <button class="button" type="button" data-photo-action="crop">Кадрировать оригинал</button></p>';
        echo '<p><button class="button" type="button" data-photo-action="restore">Восстановить оригинал</button> <button class="button" type="button" data-photo-action="reset">Сбросить положение</button></p>';
        foreach (['scale' => ['Масштаб', 1, 2, .05, 1], 'x' => ['По горизонтали', 0, 100, 1, 50], 'y' => ['По вертикали', 0, 100, 1, 50]] as $key => [$title, $min, $max, $step, $default]) {
            $field = $name . '_' . $key;
            echo '<p><label for="ny-' . $name . '-' . $key . '">' . esc_html($title) . '</label> <output for="ny-' . $name . '-' . $key . '"></output>';
            echo '<input type="range" id="ny-' . $name . '-' . $key . '" name="' . $field . '" data-setting="' . $key . '" min="' . $min . '" max="' . $max . '" step="' . $step . '" value="' . esc_attr((string) ($settings[$field] ?? $default)) . '"></p>';
        }
        echo '</fieldset>';
    }
    echo '<button id="ny-save-photos" class="button button-primary" type="submit" name="save_photos" value="1" formnovalidate>Сохранить фотографии</button>';
    echo '<p id="ny-photo-status" role="status" aria-live="polite">До сохранения изменения видны только в предпросмотре.</p></div>';
    echo '<div class="ny-preview-panel"><h3>Предпросмотр сайта</h3>';
    echo '<p><button class="button" type="button" data-preview-width="1440" aria-pressed="true">Компьютер · 1440 px</button> <button class="button" type="button" data-preview-width="390" aria-pressed="false">Телефон · 390 px</button></p>';
    echo '<div class="ny-preview-shell"><iframe id="ny-photo-preview" title="Предпросмотр лендинга без публикации" sandbox="allow-same-origin" srcdoc="' . esc_attr(linka_newyear_html(true)) . '"></iframe></div>';
    echo '<p>Внутри предпросмотра можно прокручивать страницу. Платежи, ссылки и аналитика отключены.</p></div></div></section>';
}

function linka_newyear_admin_report(): void
{
    global $wpdb;
    if (get_option('linka_newyear_installed') !== '1') {
        echo '<p>Учёт ещё не установлен. Не включайте форму до установки таблиц.</p>';
        return;
    }
    $table = linka_newyear_tables()['attribution'];
    $payments = linka_nko_donation_tables()['payments'];
    $rows = $wpdb->get_results("SELECT a.source,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.utm,'$.utm_source')),'direct') AS channel,p.frequency,p.status,COUNT(*) AS payments,SUM(p.amount_value) AS amount
        FROM {$table} a INNER JOIN {$payments} p ON p.id=a.payment_id OR (a.subscription_id IS NOT NULL AND p.subscription_id=a.subscription_id)
        GROUP BY a.source,channel,p.frequency,p.status ORDER BY a.source,channel,p.status");
    echo '<h2>Учёт онлайн-платежей</h2><p>Включает последующие списания по подпискам исходной кампании. Суммы здесь до комиссии, без вычитания возвратов — это не публичное «Собрано». Для чистого итога нужна сверка с ЮKassa и банковской выпиской.</p><div class="ny-report-table" role="region" aria-label="Учёт онлайн-платежей" tabindex="0"><table class="widefat striped"><thead><tr><th>Источник</th><th>UTM-канал</th><th>Периодичность</th><th>Статус</th><th>Платежей</th><th>Сумма до комиссии, ₽</th></tr></thead><tbody>';
    foreach ((array) $rows as $row) {
        echo '<tr>';
        foreach ([$row->source, $row->channel, $row->frequency, $row->status, $row->payments, $row->amount] as $value) {
            echo '<td>' . esc_html((string) $value) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div><h2>Источники и действия за последние 90 дней</h2><p>Обезличенные счётчики действий, не уникальные посетители. IP, cookies, ФИО и email в эти счётчики не сохраняются.</p>';
    $events = linka_newyear_tables()['events'];
    $rows = $wpdb->get_results("SELECT source,channel,event,SUM(total) AS total FROM {$events} WHERE day >= UTC_DATE() - INTERVAL 90 DAY GROUP BY source,channel,event ORDER BY source,channel,event");
    echo '<div class="ny-report-table" role="region" aria-label="Источники и действия" tabindex="0"><table class="widefat striped"><thead><tr><th>Кампания</th><th>Канал</th><th>Действие</th><th>Количество</th></tr></thead><tbody>';
    foreach ((array) $rows as $row) {
        echo '<tr>';
        foreach ([$row->source, $row->channel, $row->event, $row->total] as $value) {
            echo '<td>' . esc_html((string) $value) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
