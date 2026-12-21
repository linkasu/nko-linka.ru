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
        $media = linka_newyear_media_input($input, $settings);
        if ($photos !== null && $media !== null) {
            $photos = array_replace($photos, $media);
        }
        $founder = linka_newyear_founder_input($input, $settings);
        $supporters = $input['supporters'] ?? $settings['supporters'];
        $links = [];
        foreach (['partners', 'socials'] as $kind) {
            $links[$kind] = isset($input[$kind . '_present'])
                ? linka_newyear_links_input($input[$kind] ?? [], $kind) : $settings[$kind];
        }
        $total = is_string($input['total'] ?? null) ? trim($input['total']) : '';
        $date = is_string($input['total_date'] ?? null) ? $input['total_date'] : '';
        $goal = is_string($input['goal'] ?? null) ? trim($input['goal']) : '';
        $amounts = linka_newyear_amounts(is_string($input['amounts'] ?? null) ? $input['amounts'] : '');
        $valid_date = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($media === null) {
            echo '<div class="notice notice-error"><p>Выберите согласованный MP4 с подготовленными субтитрами или отключите видео. Изменения не сохранены.</p></div>';
        } elseif ($photos === null) {
            echo '<div class="notice notice-error"><p>Выберите доступную фотографию JPEG, PNG или WebP из медиатеки. Масштаб должен быть от 100 до 200%, положение — от 0 до 100%. Изменения не сохранены.</p></div>';
        } elseif (isset($input['save_photos'])) {
            $settings = array_replace($settings, $photos);
            update_option('linka_newyear_settings', array_replace((array) get_option('linka_newyear_settings', []), $photos), false);
            echo '<div class="notice notice-success"><p>Фотографии сохранены. Остальные настройки страницы не изменены.</p></div>';
        } elseif ($founder === null) {
            echo '<div class="notice notice-error"><p>Проверьте обращение основателя: три или четыре абзаца до 2000 символов, имя до 160, подпись до 240. Для видимого блока заполните все поля. Изменения не сохранены.</p></div>';
        } elseif (in_array(null, $links, true)) {
            echo '<div class="notice notice-error"><p>Проверьте партнёров и соцсети: не более 20 записей каждого типа, корректные http(s)-ссылки и изображения. Видимой записи нужно название, соцсети — также ссылка. Изменения не сохранены.</p></div>';
        } elseif (!is_string($supporters) || strlen($supporters) > 20000) {
            echo '<div class="notice notice-error"><p>Содержимое блока партнёров должно быть текстом не длиннее 20 КБ. Изменения не сохранены.</p></div>';
        } elseif ($amounts === null) {
            echo '<div class="notice notice-error"><p>Укажите до 8 разных целых сумм от 100 до 300 000 ₽ через запятую. Включите 2000 ₽ — сумму по умолчанию.</p></div>';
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
            $settings = array_replace($settings, $links);
            $settings = array_replace($settings, $founder);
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
    $progress = linka_newyear_public_progress();
    echo '<p>Чистое поступление: <strong>' . ($progress ? esc_html(linka_newyear_money($progress['collected_kopeks'])) : 'Сумма временно недоступна') . '</strong></p>';
    echo '<p>Автоматический итог новогодних онлайн-платежей после комиссии и подтверждённых возвратов. Неизвестная комиссия не учитывается; ручная сумма не прибавляется. Цель не закрывает форму автоматически.</p>';
    if (!empty($progress['pending_income'])) {
        echo '<p>Есть подтверждённые пожертвования, ожидающие расчёта комиссии</p>';
    }
    echo '<input name="total" type="hidden" value="' . esc_attr($settings['total']) . '"><input name="total_date" type="hidden" value="' . esc_attr($settings['total_date']) . '">';
    echo '<p>Историческая ручная сумма: ' . esc_html($settings['total'] === '' ? 'не задана' : $settings['total'] . ' ₽') . '; дата: ' . esc_html($settings['total_date']) . '. Сохранены для истории, не используются в публичном итоге.</p>';
    echo '<p><label>Цель для шкалы, ₽ <input name="goal" type="number" min="1" max="999999999" step="1" value="' . esc_attr($settings['goal']) . '"></label> Оставьте пустой, чтобы убрать шкалу и цель.</p>';
    echo '<p><label>Предложенные суммы через запятую <input class="large-text" style="max-width:600px" name="amounts" value="' . esc_attr(implode(', ', $settings['amounts'])) . '"></label></p>';
    linka_newyear_links_editor($settings);
    if (linka_newyear_supporters_html($settings['supporters']) !== '') {
        echo '<h3>Прежний текст партнёров</h3><p>Сохранён без потери данных. Используется, пока новый список пуст. После переноса в записи очистите это поле.</p>';
        wp_editor($settings['supporters'], 'ny_supporters', ['textarea_name' => 'supporters', 'textarea_rows' => 5, 'teeny' => true]);
    }
    echo '<h2>Тексты страницы</h2><p>Изменения не затрагивают рамки, фотографии и форму. Юридические согласия и ограничения платежей редактируются отдельно.</p>';
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $saved_copy = $settings['copy'];
    // Enumerate original text nodes so IDs survive edits and seasonal switching.
    $settings['copy'] = [];
    $settings['progress'] = $progress;
    $asset_url = linka_newyear_assets() . '/assets';
    $base_url = 'https://newyear.nkolinka.ru';
    $form_url = home_url('/newyear-form/');
    ob_start();
    require __DIR__ . '/landing.php';
    $document->loadHTML('<?xml encoding="UTF-8">' . ob_get_clean());
    $seen = [];
    foreach ((new DOMXPath($document))->query('//main//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::svg) and not(ancestor::*[@id="supporters" or @id="socials" or @id="founder-appeal" or @id="donation-progress" or @id="hero-media"])]') as $node) {
        $text = trim($node->nodeValue);
        if (mb_strlen($text) < 2 || is_numeric(str_replace(' ', '', $text))) {
            continue;
        }
        $key = linka_newyear_copy_key($node);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $value = $saved_copy[$key] ?? (linka_newyear_copy_id($node) === null ? ($saved_copy[hash('sha256', $text)] ?? $text) : $text);
        echo '<p style="max-width:850px"><label><span>' . esc_html(mb_strimwidth($text, 0, 130, '…')) . '</span><textarea class="large-text" rows="2" name="copy[' . $key . ']">' . esc_textarea($value) . '</textarea></label></p>';
    }
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    submit_button('Сохранить страницу');
    echo '</form>';
    linka_newyear_admin_report();
    echo '</div>';
}

function linka_newyear_link_row(string $kind, string $index, array $row): void
{
    $prefix = $kind . '[' . $index . ']';
    echo '<fieldset class="ny-link-row" data-index="' . esc_attr($index) . '"><legend>' . ($kind === 'partners' ? 'Партнёр' : 'Соцсеть') . '</legend>';
    foreach (['name' => 'Название', 'url' => $kind === 'partners' ? 'Ссылка (необязательно)' : 'Официальная ссылка'] as $key => $label) {
        echo '<p><label>' . $label . '<input data-field="' . $key . '" name="' . esc_attr($prefix . '[' . $key . ']') . '" type="' . ($key === 'url' ? 'url' : 'text') . '" maxlength="' . ($key === 'url' ? 2048 : 160) . '" value="' . esc_attr($row[$key] ?? '') . '"></label></p>';
    }
    if ($kind === 'partners') {
        $id = (int) ($row['logo_id'] ?? 0);
        $url = $id ? wp_get_attachment_url($id) : false;
        echo '<input data-field="logo_id" type="hidden" name="' . esc_attr($prefix . '[logo_id]') . '" value="' . $id . '">';
        echo '<img class="ny-link-logo" alt="Предпросмотр логотипа" ' . ($url ? 'src="' . esc_url($url) . '"' : 'hidden') . '>';
        echo '<p><button type="button" class="button" data-link-action="logo">Выбрать логотип</button> <button type="button" class="button" data-link-action="clear-logo">Без логотипа</button></p>';
        echo '<p><label>Alt логотипа (по умолчанию название)<input data-field="alt" name="' . esc_attr($prefix . '[alt]') . '" maxlength="200" value="' . esc_attr($row['alt'] ?? '') . '"></label></p>';
    } else {
        echo '<p><label>Иконка <select data-field="icon" name="' . esc_attr($prefix . '[icon]') . '">';
        foreach (['telegram' => 'Telegram', 'vk' => 'ВКонтакте', 'link' => 'Ссылка'] as $icon => $label) {
            echo '<option value="' . $icon . '" ' . selected($row['icon'] ?? 'link', $icon, false) . '>' . $label . '</option>';
        }
        echo '</select></label></p>';
    }
    echo '<input type="hidden" name="' . esc_attr($prefix . '[visible]') . '" value="0"><p><label><input data-field="visible" type="checkbox" name="' . esc_attr($prefix . '[visible]') . '" value="1" ' . checked(!empty($row['visible']), true, false) . '> Показывать на сайте</label></p>';
    echo '<p><button type="button" class="button" data-link-action="up" aria-label="Переместить запись выше">↑ Выше</button> <button type="button" class="button" data-link-action="down" aria-label="Переместить запись ниже">↓ Ниже</button> <button type="button" class="button" data-link-action="delete">Удалить запись</button></p></fieldset>';
}

function linka_newyear_links_editor(array $settings): void
{
    echo '<section id="ny-links-editor"><h2>Партнёры и социальные сети</h2><p>Только подтверждённые компании и официальные страницы. До 20 записей каждого типа. Новые записи скрыты: заполните поля и включите «Показывать на сайте». Скрытые записи сохраняются; пустые секции на сайте отсутствуют. Порядок задаётся кнопками ↑/↓. Публикация — «Сохранить страницу».</p>';
    foreach (['partners' => 'Нас поддерживают', 'socials' => 'Будем на связи!'] as $kind => $title) {
        echo '<div class="ny-link-group" data-kind="' . $kind . '" data-legacy="' . ($kind === 'partners' && linka_newyear_supporters_html($settings['supporters']) !== '' ? '1' : '0') . '"><h3>' . $title . '</h3><input type="hidden" name="' . $kind . '_present" value="1"><div class="ny-link-rows">';
        foreach ($settings[$kind] as $index => $row) {
            linka_newyear_link_row($kind, (string) $index, $row);
        }
        echo '</div><template>';
        linka_newyear_link_row($kind, '__index__', []);
        echo '</template><p><button type="button" class="button" data-link-action="add">Добавить запись</button> <button type="button" class="button" data-link-action="preview">Предпросмотр</button></p></div>';
    }
    echo '<template id="ny-legacy-supporters">' . linka_newyear_supporters_html($settings['supporters']) . '</template><template id="ny-social-icons">';
    foreach (['telegram', 'vk', 'link'] as $icon) {
        echo linka_newyear_social_icon($icon);
    }
    echo '</template><p id="ny-links-status" role="status" aria-live="polite">Предпросмотр использует те же размеры компьютера/телефона, что и редактор фото. Ссылки и платежи в нём отключены.</p></section>';
}

function linka_newyear_photo_editor(array $settings): void
{
    echo '<section id="ny-photo-editor"><h2>Фотографии и предпросмотр</h2>';
    echo '<p>Загрузите оригинал или выберите его из медиатеки. Обрезка создаёт отдельную копию — исходник не меняется. Рамки, гирлянда, веточки и звёзды остаются отдельными.</p>';
    echo '<p>Постер служит резервным изображением для видео. Не обрезайте лица и рисунки; исходные файлы сохраняются. Видео и звук не воспроизводятся в предпросмотре.</p>';
    echo '<noscript><p>Для медиатеки и живого предпросмотра необходимо включить JavaScript.</p></noscript>';
    echo '<div class="ny-editor-layout"><div class="ny-editor-controls">';
    foreach (['hero' => 'Постер / резервное фото', 'people' => 'Рисунок: часовня', 'screen' => 'Рисунок: дерево', 'founder' => 'Личное обращение Ивана'] as $name => $label) {
        $default_url = linka_newyear_photo_url([], $name);
        $url = linka_newyear_photo_url($settings, $name);
        $credit = $name === 'founder' ? wp_strip_all_tags(linka_newyear_founder_credit($settings)) : '';
        echo '<fieldset data-photo="' . $name . '" data-default-url="' . esc_url($default_url) . '" data-credit="' . esc_attr($credit) . '"><legend>' . esc_html($label) . '</legend>';
        if ($name === 'hero') {
            echo '<input type="hidden" name="hero_video_present" value="1"><input type="hidden" id="ny-hero-video-id" name="hero_video_id" value="' . (int) $settings['hero_video_id'] . '">';
            echo '<p>Только согласованный ролик с подготовленными субтитрами. Другие MP4 требуют отдельной подготовки и не сохранятся.</p><p><button class="button" type="button" data-video-action="select">Выбрать ролик</button> <button class="button" type="button" data-video-action="clear">Без видео</button></p><p id="ny-video-status" role="status">Видео: ' . ((int) $settings['hero_video_id'] ?: 'не выбрано') . '</p>';
        }
        if ($name === 'founder') {
            echo '<input type="hidden" name="founder_present" value="1"><input type="hidden" name="founder_visible" value="0"><p><label><input id="ny-founder-visible" data-founder-field type="checkbox" name="founder_visible" value="1" ' . checked($settings['founder_visible'], true, false) . '> Показывать обращение</label></p>';
            foreach (['name' => ['Имя', 160], 'role' => ['Подпись', 240]] as $key => [$title, $limit]) {
                echo '<p><label for="ny-founder-' . $key . '">' . $title . '</label><input class="widefat" data-founder-field id="ny-founder-' . $key . '" name="founder_' . $key . '" maxlength="' . $limit . '" value="' . esc_attr($settings['founder_' . $key]) . '"></p>';
            }
            foreach ($settings['founder_paragraphs'] as $index => $paragraph) {
                echo '<p><label for="ny-founder-paragraph-' . $index . '">Абзац ' . ($index + 1) . '</label><textarea class="widefat" data-founder-field data-founder-paragraph id="ny-founder-paragraph-' . $index . '" name="founder_paragraphs[]" rows="3" maxlength="2000">' . esc_textarea($paragraph) . '</textarea></p>';
            }
            echo '<p>Текст, подпись и видимость публикуются кнопкой «Сохранить страницу». Кнопка «Сохранить фотографии» меняет только фото и alt. Без фото блок становится текстовым. Источник и лицензия выводятся из подписи исходника в медиатеке.</p>';
            echo '<p><label for="ny-founder-alt">Alt портрета</label><input class="widefat" id="ny-founder-alt" data-founder-field name="founder_alt" maxlength="200" value="' . esc_attr($settings['founder_alt']) . '"></p>';
        }
        echo '<img class="ny-editor-thumb" ' . ($url ? 'src="' . esc_url($url) . '"' : 'hidden') . ' alt="' . esc_attr($label) . ' — файл фотографии">';
        echo '<input type="hidden" id="ny-' . $name . '" name="' . $name . '" value="' . esc_attr($settings[$name] ?? '') . '">';
        foreach (['id', 'original-id'] as $suffix) {
            $key = $name . '_' . str_replace('-', '_', $suffix);
            echo '<input type="hidden" id="ny-' . $name . '-' . $suffix . '" name="' . $key . '" value="' . esc_attr((string) ($settings[$key] ?? 0)) . '">';
        }
        echo '<p><button class="button" type="button" data-photo-action="select">Выбрать или загрузить</button> <button class="button" type="button" data-photo-action="crop">Кадрировать оригинал</button></p>';
        echo '<p><button class="button" type="button" data-photo-action="restore">Восстановить оригинал</button> <button class="button" type="button" data-photo-action="reset">Сбросить положение</button></p>';
        if ($name === 'founder') {
            echo '<p><button class="button" type="button" data-photo-action="remove">Убрать фото из блока</button> <button class="button" type="button" data-photo-action="preview">Предпросмотр обращения</button></p>';
        }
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
