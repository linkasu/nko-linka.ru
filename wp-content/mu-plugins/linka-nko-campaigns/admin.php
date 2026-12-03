<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('init', 'linka_nko_campaign_register', 5);
add_action('add_meta_boxes_linka_campaign', 'linka_nko_campaign_meta_boxes');
add_action('load-post.php', 'linka_nko_campaign_admin_preflight');
add_filter('wp_insert_post_data', 'linka_nko_campaign_guard_post', PHP_INT_MAX, 4);
add_action('save_post_linka_campaign', 'linka_nko_campaign_save_post', PHP_INT_MAX, 3);
add_filter('pre_delete_post', 'linka_nko_campaign_pre_delete', 10, 3);
add_filter('pre_trash_post', 'linka_nko_campaign_pre_trash', 10, 3);
add_action('deleted_post', 'linka_nko_campaign_deleted', 10, 2);
add_filter('post_row_actions', 'linka_nko_campaign_row_actions', 10, 2);
add_filter('map_meta_cap', 'linka_nko_campaign_caps', 10, 4);
add_action('admin_notices', 'linka_nko_campaign_admin_notice');
add_action('admin_enqueue_scripts', 'linka_nko_campaign_admin_assets');
add_action('pre_get_posts', 'linka_nko_campaign_exclude_feeds');
add_action('shutdown', 'linka_nko_campaign_rollback');

function linka_nko_campaign_register(): void
{
    $caps = [];
    foreach (['edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts',
        'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts',
        'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts'] as $cap) {
        $caps[$cap] = 'manage_options';
    }
    register_post_type('linka_campaign', [
        'labels' => ['name' => 'Целевые сборы', 'singular_name' => 'Целевой сбор', 'add_new_item' => 'Новый сбор'],
        'public' => true, 'show_in_rest' => false, 'has_archive' => false, 'exclude_from_search' => true,
        'rewrite' => ['slug' => 'fundraising', 'with_front' => false, 'feeds' => false], 'menu_icon' => 'dashicons-heart',
        'supports' => ['title', 'editor', 'thumbnail', 'revisions'],
        'capabilities' => $caps, 'map_meta_cap' => false,
    ]);
}

function linka_nko_campaign_exclude_feeds($query): void
{
    if (!$query->is_feed()) {
        return;
    }
    $types = $query->get('post_type');
    if ($types === 'any') {
        $types = array_values(get_post_types(['public' => true]));
    }
    if ($types === 'linka_campaign') {
        $query->set('post__in', [0]);
    } elseif (is_array($types) && in_array('linka_campaign', $types, true)) {
        $types = array_values(array_diff($types, ['linka_campaign']));
        $query->set('post_type', $types ?: 'post');
        if (!$types) {
            $query->set('post__in', [0]);
        }
    }
}

function linka_nko_campaign_admin_assets(string $hook): void
{
    $screen = get_current_screen();
    if (!in_array($hook, ['post.php', 'post-new.php'], true) || !$screen
        || $screen->post_type !== 'linka_campaign' || !current_user_can('manage_options')) {
        return;
    }
    wp_enqueue_media();
    wp_add_inline_script('media-editor', <<<'JS'
jQuery(function ($) {
    var picker;
    $('#linka-campaign-photo-select').on('click', function () {
        if (!picker) {
            picker = wp.media({title: 'Фото для целевого сбора', button: {text: 'Выбрать фото'}, library: {type: 'image'}, multiple: false});
            picker.on('select', function () {
                var photo = picker.state().get('selection').first().toJSON();
                $('#linka-campaign-photo').val(photo.id);
                $('#linka-campaign-photo-preview').attr('src', photo.sizes && photo.sizes.medium ? photo.sizes.medium.url : photo.url).prop('hidden', false);
            });
        }
        picker.open();
    });
    $('#linka-campaign-photo-remove').on('click', function () {
        $('#linka-campaign-photo').val('0');
        $('#linka-campaign-photo-preview').removeAttr('src').prop('hidden', true);
    });
});
JS
    );
}

function linka_nko_campaign_admin_money(int $kopeks): string
{
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', (string) intdiv($kopeks, 100)) . ','
        . str_pad((string) ($kopeks % 100), 2, '0', STR_PAD_LEFT) . ' ₽';
}

function linka_nko_campaign_meta_boxes($post): void
{
    remove_meta_box('postimagediv', 'linka_campaign', 'side');
    add_meta_box('linka-campaign-state', 'Параметры целевого сбора', 'linka_nko_campaign_meta_box', 'linka_campaign', 'normal', 'high');
}

function linka_nko_campaign_meta_box($post): void
{
    if (!current_user_can('manage_options') || !linka_nko_campaign_schema_ready()) {
        echo '<p>Редактирование недоступно: требуется администратор и готовая схема сборов.</p>';
        return;
    }
    $row = linka_nko_campaign_get((int) $post->ID);
    if (!$row) {
        echo '<p>Состояние сбора не создано. Перезагрузите страницу после проверки схемы.</p>';
        return;
    }
    wp_nonce_field('linka_campaign_save_' . $post->ID, 'linka_campaign_nonce');
    echo '<input type="hidden" name="linka_campaign_version" value="' . esc_attr($row->version) . '">';
    $states = ['draft' => 'Черновик', 'active' => 'Открыт', 'closed' => 'Закрыт'];
    echo '<h3>Состояние и поступления</h3><p>Состояние: <strong>' . esc_html($states[$row->state] ?? 'Неизвестно') . '</strong>. Закрытие необратимо. '
        . 'Для снятия персональных материалов с публикации выберите видимость «Личное»: учёт платежей сохранится.</p>';
    try {
        $totals = linka_nko_campaign_totals([(int) $post->ID])[(int) $post->ID];
        echo '<p><strong>Собрано после возвратов:</strong> ' . esc_html(linka_nko_campaign_admin_money($totals['collected_kopeks']))
            . '<br><strong>Цель:</strong> ' . esc_html(linka_nko_campaign_admin_money((int) $row->goal_kopeks))
            . '<br><strong>Подтверждение поступлений:</strong> '
            . esc_html($totals['pending_income'] ? 'Есть платежи, ожидающие подтверждения суммы поступления.' : 'Нет платежей, ожидающих подтверждения.') . '</p>';
    } catch (RuntimeException $error) {
        echo '<p>Итоги поступлений временно недоступны. Это не означает нулевой сбор.</p>';
    }
    $payments_url = add_query_arg(['page' => 'linka-nko-donations', 'dn_campaign' => (int) $post->ID], admin_url('admin.php'));
    echo '<p><a href="' . esc_url($payments_url) . '">Посмотреть платежи этого сбора</a></p><h3>Материалы и назначение</h3>';
    echo '<p>После первой публикации вид, назначение и получатель неизменны. '
        . 'Неполный сбор сохраняется черновиком. Реальные платежи включаются отдельно.</p>';
    $immutable = !empty($row->published_at);
    echo '<p><label>Вид <select name="linka_campaign_kind"' . ($immutable ? ' disabled' : '') . '>';
    foreach (['project' => 'Проект', 'person' => 'Персональный сбор'] as $value => $label) {
        echo '<option value="' . esc_attr($value) . '"' . selected($row->kind, $value, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select></label></p>';
    if ($immutable) {
        echo '<input type="hidden" name="linka_campaign_kind" value="' . esc_attr($row->kind) . '">';
    }
    foreach (['purpose' => 'Назначение пожертвований', 'beneficiary' => 'Получатель помощи (обязательно для любого сбора)'] as $key => $label) {
        echo '<p><label>' . esc_html($label) . '<br><textarea class="widefat" rows="2" name="linka_campaign_' . esc_attr($key) . '"'
            . ($immutable ? ' readonly' : '') . '>' . esc_textarea($row->$key) . '</textarea></label></p>';
    }
    echo '<p><label>Цель, целые рубли <input type="text" inputmode="numeric" name="linka_campaign_goal" value="'
        . esc_attr((int) $row->goal_kopeks ? (string) intdiv((int) $row->goal_kopeks, 100) : '') . '"></label></p>';
    $thumbnail = (int) get_post_thumbnail_id($post);
    $photo_url = $thumbnail ? wp_get_attachment_image_url($thumbnail, 'medium') : false;
    echo '<p><strong>Фото сбора (обязательно для публикации)</strong><br><img id="linka-campaign-photo-preview" alt="Фото сбора" style="max-width:300px;height:auto"'
        . ($photo_url ? ' src="' . esc_url($photo_url) . '"' : ' hidden') . '><br>'
        . '<input type="hidden" id="linka-campaign-photo" name="linka_campaign_thumbnail" value="' . esc_attr((string) $thumbnail) . '">'
        . '<button type="button" class="button" id="linka-campaign-photo-select">Выбрать фото из медиатеки</button> '
        . '<button type="button" class="button" id="linka-campaign-photo-remove">Убрать фото</button></p>';
    foreach (['consent_confirmed' => 'Подтверждаю наличие согласия на публикацию персональных материалов',
        'legal_checked' => 'Юридическая проверка назначения, оферты и персональных материалов выполнена'] as $key => $label) {
        echo '<p><label><input type="checkbox" name="linka_campaign_' . esc_attr($key) . '" value="1"'
            . checked((int) $row->$key, 1, false) . '> ' . esc_html($label) . '</label></p>';
    }
    if ($row->state === 'active') {
        echo '<p><label><input type="checkbox" name="linka_campaign_close" value="1"> Необратимо закрыть сбор</label></p>';
    }
    echo '<details><summary>История изменений</summary><pre style="white-space:pre-wrap">'
        . esc_html($row->history) . '</pre></details>';
}

function linka_nko_campaign_admin_fields(array $input): array
{
    $values = [];
    foreach (['kind' => 'project', 'purpose' => '', 'beneficiary' => '', 'goal' => '', 'version' => '', 'thumbnail' => '0',
        'consent_confirmed' => '', 'legal_checked' => '', 'close' => ''] as $key => $default) {
        $value = $input['linka_campaign_' . $key] ?? $default;
        if (!is_string($value) || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Некорректные параметры сбора.');
        }
        $values[$key] = trim(wp_unslash($value));
    }
    foreach (['version', 'thumbnail'] as $key) {
        if (!preg_match('/^(0|[1-9][0-9]{0,17})$/D', $values[$key])) {
            throw new InvalidArgumentException('Некорректная версия или обложка сбора.');
        }
        $values[$key] = (int) $values[$key];
    }
    foreach (['consent_confirmed', 'legal_checked', 'close'] as $key) {
        if (!in_array($values[$key], ['', '1'], true)) {
            throw new InvalidArgumentException('Некорректное подтверждение.');
        }
        $values[$key] = (int) ($values[$key] === '1');
    }
    $values['goal_kopeks'] = linka_nko_campaign_goal($values['goal']);
    unset($values['goal']);
    foreach (['purpose', 'beneficiary'] as $key) {
        $values[$key] = sanitize_textarea_field($values[$key]);
        if (strlen($values[$key]) > 12000) {
            throw new InvalidArgumentException('Назначение и получатель ограничены 12000 байт каждый.');
        }
    }
    return $values;
}

function linka_nko_campaign_abort(string $message, int $status = 409): void
{
    linka_nko_campaign_rollback();
    wp_die(esc_html($message), 'Целевой сбор', ['response' => $status, 'back_link' => true]);
}

function linka_nko_campaign_rollback(): void
{
    global $wpdb;
    if (!empty($GLOBALS['linka_nko_campaign_edit'])) {
        $wpdb->query('ROLLBACK');
        clean_post_cache($GLOBALS['linka_nko_campaign_edit']['id']);
        unset($GLOBALS['linka_nko_campaign_edit']);
    }
    if (!empty($GLOBALS['linka_nko_campaign_delete'])) {
        $wpdb->query('ROLLBACK');
        clean_post_cache($GLOBALS['linka_nko_campaign_delete']);
        unset($GLOBALS['linka_nko_campaign_delete']);
    }
}

/** Before core edit_post() writes thumbnail/meta or the WordPress post. */
function linka_nko_campaign_admin_preflight(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_POST['action'] ?? '') !== 'editpost') {
        return;
    }
    $id = (int) ($_POST['post_ID'] ?? 0);
    if (get_post_type($id) === 'linka_campaign') {
        linka_nko_campaign_begin_edit($id);
    }
}

function linka_nko_campaign_begin_edit(int $id): void
{
    global $wpdb;
    if (!empty($GLOBALS['linka_nko_campaign_edit'])) {
        if ($GLOBALS['linka_nko_campaign_edit']['id'] !== $id) {
            linka_nko_campaign_abort('Вложенное изменение другого сбора запрещено.');
        }
        return;
    }
    if (!current_user_can('manage_options') || !is_string($_POST['linka_campaign_nonce'] ?? null)
        || !wp_verify_nonce($_POST['linka_campaign_nonce'], 'linka_campaign_save_' . $id)) {
        linka_nko_campaign_abort('Используйте полную форму редактора сбора. REST, быстрое редактирование и восстановление ревизий запрещены.', 403);
    }
    if (!linka_nko_campaign_schema_ready()) {
        linka_nko_campaign_abort('Схема сборов не готова.', 503);
    }
    try {
        $fields = linka_nko_campaign_admin_fields($_POST);
        $thumbnail = $fields['thumbnail'];
        if ($thumbnail && (!wp_attachment_is_image($thumbnail) || !current_user_can('edit_post', $thumbnail))) {
            throw new InvalidArgumentException('Выберите доступное изображение из медиатеки.');
        }
        foreach ([$wpdb->posts, $wpdb->postmeta] as $table) {
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table));
            if (!$status || strcasecmp($status->Engine, 'InnoDB') !== 0) {
                throw new RuntimeException('Для атомарного сохранения таблицы WordPress должны использовать InnoDB.');
            }
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            throw new RuntimeException('Не удалось начать сохранение.');
        }
        $GLOBALS['linka_nko_campaign_edit'] = ['id' => $id];
        $row = linka_nko_campaign_get($id, true);
        if (!$row || (int) $row->version !== $fields['version']) {
            throw new RuntimeException('Сбор уже изменён. Перезагрузите редактор: ваши изменения не сохранены.');
        }
        $GLOBALS['linka_nko_campaign_edit'] += ['row' => $row, 'fields' => $fields];
    } catch (Throwable $error) {
        linka_nko_campaign_abort($error->getMessage());
    }
}

function linka_nko_campaign_guard_post(array $data, array $postarr, array $unsanitized = [], bool $update = false): array
{
    $id = (int) ($postarr['ID'] ?? 0);
    if ($update && $id && get_post_type($id) === 'linka_campaign' && ($data['post_type'] ?? '') !== 'linka_campaign') {
        linka_nko_campaign_abort('Нельзя менять тип записи целевого сбора.', 403);
    }
    if (($data['post_type'] ?? '') !== 'linka_campaign') {
        return $data;
    }
    if (!current_user_can('manage_options')) {
        linka_nko_campaign_abort('Доступно только администраторам.', 403);
    }
    // Core creates an empty auto-draft before the first full editor form exists.
    if (!$update && ($data['post_status'] ?? '') === 'auto-draft') {
        if (!linka_nko_campaign_schema_ready()) {
            linka_nko_campaign_abort('Схема сборов не готова.', 503);
        }
        return $data;
    }
    linka_nko_campaign_begin_edit($id);
    try {
        $context = &$GLOBALS['linka_nko_campaign_edit'];
        $row = $context['row'];
        $fields = $context['fields'];
        $domain = array_intersect_key($fields, array_flip(['kind', 'purpose', 'beneficiary', 'goal_kopeks', 'consent_confirmed', 'legal_checked']));
        // A fresh transaction starts above, so this is not an old REPEATABLE READ snapshot.
        $collected = 0;
        if ($row->state !== 'draft') {
            $collected = linka_nko_campaign_totals([$id])[$id]['collected_kopeks'];
        }
        $publish = ($data['post_status'] ?? '') === 'publish';
        $next = linka_nko_campaign_transition($row, $domain, $publish, $collected, (bool) $fields['close']);
        $content_complete = trim(wp_strip_all_tags(wp_unslash($data['post_title']))) !== ''
            && trim(wp_strip_all_tags(wp_unslash($data['post_content']))) !== '' && $fields['thumbnail'] > 0;
        if ($publish && (!$next['publish_allowed'] || !$content_complete)) {
            $data['post_status'] = empty($row->published_at) ? 'draft' : 'private';
            if ($row->state === 'draft') {
                $next['state'] = 'draft';
            }
            set_transient('linka_campaign_notice_' . get_current_user_id(), 'Сбор не опубликован: заполните заголовок, описание, назначение, получателя, цель, выберите фото и отметьте подтверждения.', 120);
        }
        if (!in_array($data['post_status'], ['draft', 'pending', 'publish', 'private'], true)) {
            throw new InvalidArgumentException('Используйте черновик, публикацию или личную видимость.');
        }
        // Publishing again never changes the financial terminal state.
        $next['published_at'] = $row->published_at ?: ($data['post_status'] === 'publish' ? gmdate('Y-m-d H:i:s') : null);
        $next['closed_at'] = $row->closed_at ?: ($next['state'] === 'closed' ? gmdate('Y-m-d H:i:s') : null);
        $next['materials_public'] = (int) ($data['post_status'] === 'publish' && ($data['post_password'] ?? '') === '');
        unset($next['publish_allowed']);
        $context['next'] = $next;
        $context['post_changes'] = [
            'title' => wp_unslash($data['post_title']), 'content' => wp_unslash($data['post_content']),
            'visibility' => $data['post_status'], 'thumbnail' => $fields['thumbnail'],
        ];
    } catch (Throwable $error) {
        linka_nko_campaign_abort($error->getMessage());
    }
    return $data;
}

function linka_nko_campaign_save_post(int $id, $post, bool $update): void
{
    global $wpdb;
    if (!$update && $post->post_status === 'auto-draft') {
        if ($wpdb->insert(linka_nko_campaign_table(), [
            'campaign_id' => $id, 'purpose' => '', 'beneficiary' => '', 'history' => '[]',
        ]) === false) {
            linka_nko_campaign_abort('Не удалось создать состояние сбора.', 503);
        }
        return;
    }
    $context = $GLOBALS['linka_nko_campaign_edit'] ?? null;
    if (!$context || $context['id'] !== $id || empty($context['next'])) {
        linka_nko_campaign_abort('Сохранение сбора не прошло проверку.');
    }
    try {
        $next = $context['next'];
        $changes = [];
        foreach ($next as $key => $value) {
            if ((string) $context['row']->$key !== (string) $value) {
                $changes[$key] = [$context['row']->$key, $value];
            }
        }
        // WordPress revisions retain text; the ledger history only records edit hashes.
        foreach ($context['post_changes'] as $key => $value) {
            $changes['post_' . $key] = $key === 'content' ? hash('sha256', $value) : $value;
        }
        $next['version'] = (int) $context['row']->version + 1;
        $next['history'] = linka_nko_campaign_history($context['row'], $changes, 'admin_edit');
        if ($wpdb->update(linka_nko_campaign_table(), $next, ['campaign_id' => $id, 'version' => (int) $context['row']->version]) !== 1) {
            throw new RuntimeException('Не удалось сохранить состояние сбора.');
        }
        $thumbnail = $context['fields']['thumbnail'];
        if ($thumbnail) {
            set_post_thumbnail($id, $thumbnail);
        } else {
            delete_post_thumbnail($id);
        }
        if ($wpdb->last_error || $wpdb->query('COMMIT') === false) {
            throw new RuntimeException('Не удалось завершить сохранение сбора.');
        }
        unset($GLOBALS['linka_nko_campaign_edit']);
    } catch (Throwable $error) {
        clean_post_cache($id);
        linka_nko_campaign_abort($error->getMessage());
    }
}

function linka_nko_campaign_pre_delete($delete, $post, $force_delete = false)
{
    global $wpdb;
    if ($post->post_type !== 'linka_campaign') {
        return $delete;
    }
    if (!current_user_can('manage_options') || !linka_nko_campaign_schema_ready()) {
        return false;
    }
    if (!empty($GLOBALS['linka_nko_campaign_edit']) || !empty($GLOBALS['linka_nko_campaign_delete'])
        || $wpdb->query('START TRANSACTION') === false) {
        return false;
    }
    $GLOBALS['linka_nko_campaign_delete'] = (int) $post->ID;
    try {
        $row = linka_nko_campaign_get((int) $post->ID, true);
        if (!$row || !empty($row->published_at) || $row->state !== 'draft') {
            linka_nko_campaign_rollback();
            return false;
        }
    } catch (Throwable $error) {
        linka_nko_campaign_rollback();
        return false;
    }
    return $delete;
}

function linka_nko_campaign_deleted(int $id, $post): void
{
    global $wpdb;
    if (($GLOBALS['linka_nko_campaign_delete'] ?? null) !== $id) {
        return;
    }
    if ($wpdb->delete(linka_nko_campaign_table(), ['campaign_id' => $id]) !== 1 || $wpdb->query('COMMIT') === false) {
        linka_nko_campaign_abort('Не удалось удалить черновик.');
    }
    unset($GLOBALS['linka_nko_campaign_delete']);
}

function linka_nko_campaign_pre_trash($trash, $post, $previous_status = '')
{
    return $post->post_type === 'linka_campaign' ? false : $trash;
}

function linka_nko_campaign_row_actions(array $actions, $post): array
{
    if ($post->post_type === 'linka_campaign') {
        unset($actions['inline hide-if-no-js'], $actions['trash'], $actions['delete']);
        $row = linka_nko_campaign_schema_ready() ? linka_nko_campaign_get((int) $post->ID) : null;
        if ($row && empty($row->published_at) && $row->state === 'draft' && current_user_can('manage_options')) {
            $actions['delete'] = '<a class="submitdelete" href="' . esc_url(get_delete_post_link($post->ID, '', true)) . '">Удалить черновик</a>';
        }
    }
    return $actions;
}

function linka_nko_campaign_caps(array $caps, string $cap, int $user_id, array $args): array
{
    // Core's thumbnail AJAX mutates metadata outside the versioned editor transaction.
    if (in_array($cap, ['edit_post', 'delete_post', 'read_post'], true) && isset($args[0])
        && get_post_type((int) $args[0]) === 'linka_campaign') {
        if (($_REQUEST['action'] ?? '') === 'set-post-thumbnail') {
            return ['do_not_allow'];
        }
        return ['manage_options'];
    }
    return $caps;
}

function linka_nko_campaign_admin_notice(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $key = 'linka_campaign_notice_' . get_current_user_id();
    $notice = get_transient($key);
    if ($notice) {
        delete_transient($key);
        echo '<div class="notice notice-warning"><p>' . esc_html($notice) . '</p></div>';
    }
}
