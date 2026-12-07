<?php
/** Public campaign views; loaded by the campaign bootstrap. */
defined('ABSPATH') || exit;

function linka_nko_campaign_public_record(int $id): ?object
{
    $post = get_post($id);
    if (!$post || $post->post_type !== 'linka_campaign' || $post->post_status !== 'publish' || $post->post_password !== '') {
        return null;
    }
    try {
        $campaign = linka_nko_campaign_get($id);
    } catch (Throwable $error) {
        return null;
    }
    if (!$campaign || empty($campaign->materials_public) || empty($campaign->legal_checked)
        || ($campaign->kind === 'person' && empty($campaign->consent_confirmed))) {
        return null;
    }
    return in_array($campaign->state, ['active', 'closed'], true) ? $campaign : null;
}

function linka_nko_campaign_preview_record(int $id): ?object
{
    if (!is_preview() || !current_user_can('manage_options') || !current_user_can('edit_post', $id)) {
        return null;
    }
    $post = get_post($id);
    if (!$post || $post->post_type !== 'linka_campaign') {
        return null;
    }
    try {
        return linka_nko_campaign_get($id);
    } catch (Throwable $error) {
        return null;
    }
}

function linka_nko_campaign_public_totals(array $ids): array
{
    try {
        return $ids ? linka_nko_campaign_totals($ids) : [];
    } catch (Throwable $error) {
        return [];
    }
}

function linka_nko_campaign_public_percent(int $collected, int $goal): int
{
    return $goal > 0 ? (int) max(0, min(100, floor(($collected / $goal) * 100))) : 0;
}

function linka_nko_campaign_public_money($kopeks): string
{
    $value = (string) (int) $kopeks;
    $sign = str_starts_with($value, '-') ? '-' : '';
    $value = ltrim($value, '-');
    $value = str_pad($value, 3, '0', STR_PAD_LEFT);
    return $sign . preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', substr($value, 0, -2)) . ',' . substr($value, -2) . ' ₽';
}

function linka_nko_campaign_public_summary(int $id, object $campaign, ?array $total, bool $show_form = false): string
{
    $closed = $campaign->state === 'closed';
    $html = '<div class="campaign-summary">';
    $html .= '<p data-campaign-state>' . ($campaign->state === 'draft' ? 'Черновик' : ($closed ? 'Сбор закрыт' : 'Сбор открыт')) . '</p>';
    $html .= '<p data-campaign-counts' . ($total === null ? ' hidden' : '') . '>Собрано: <strong data-campaign-collected>' . ($total === null ? '' : esc_html(linka_nko_campaign_public_money($total['collected_kopeks']))) . '</strong>';
    $html .= ' из <span data-campaign-goal>' . esc_html(linka_nko_campaign_public_money($campaign->goal_kopeks)) . '</span></p>';
    $percent = $total === null ? 0 : linka_nko_campaign_public_percent((int) $total['collected_kopeks'], (int) $campaign->goal_kopeks);
    $html .= '<div data-campaign-progress-wrap' . ($total === null ? ' hidden' : '') . '><progress data-campaign-progress max="100" value="' . $percent . '" aria-label="Прогресс сбора">' . $percent . '%</progress> <span data-campaign-percent>' . $percent . '%</span></div>';
    $html .= '<p class="campaign-note">Чистая сумма после комиссий и возвратов.</p>';
    $html .= '<p data-campaign-pending' . (empty($total['pending_income']) ? ' hidden' : '') . '>Есть поступления, ожидающие учёта.</p>';
    $html .= '<p data-campaign-refresh role="status" aria-live="polite">' . ($total === null ? 'Данные о поступлениях временно недоступны.' : '') . '</p>';
    if ($show_form && $campaign->state === 'active') {
        $form = $total !== null && linka_nko_campaign_payments_enabled() ? linka_nko_render_campaign_donation_form($id) : '';
        if ($form !== '') {
            $html .= '<details data-campaign-form><summary class="button">Сделать пожертвование</summary>' . $form . '</details>';
        }
        $html .= '<p data-campaign-payment-note' . ($form !== '' ? ' hidden' : '') . '>Приём пожертвований в этот сбор пока недоступен.</p>';
    }
    return $html . '</div>';
}

function linka_nko_campaign_public_attributes(int $id): string
{
    return ' data-campaign-id="' . esc_attr((string) $id) . '" data-campaign-endpoint="' . esc_url(rest_url('linka/v1/campaigns/progress')) . '"';
}

function linka_nko_campaigns_shortcode($attributes = []): string
{
    $attributes = shortcode_atts(['scope' => 'all'], is_array($attributes) ? $attributes : [], 'linka_campaigns');
    $query = new WP_Query([
        'post_type' => 'linka_campaign', 'post_status' => 'publish',
        'has_password' => false, 'posts_per_page' => -1, 'fields' => 'ids',
        'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true,
    ]);
    $groups = ['active' => [], 'closed' => []];
    foreach ($query->posts as $id) {
        $record = linka_nko_campaign_public_record((int) $id);
        if ($record && ($attributes['scope'] !== 'active' || $record->state === 'active')) {
            $groups[$record->state][(int) $id] = $record;
        }
    }
    $ids = array_merge(array_keys($groups['active']), array_keys($groups['closed']));
    $totals = linka_nko_campaign_public_totals($ids);
    $html = '<div class="campaign-list">';
    foreach ($groups as $state => $records) {
        if ($state === 'closed' && $attributes['scope'] === 'active') {
            continue;
        }
        $html .= '<section><h2>' . ($state === 'active' ? 'Открытые сборы' : 'Архив сборов') . '</h2>';
        if (!$records) {
            $html .= '<p>' . ($state === 'active' ? 'Сейчас открытых сборов нет.' : 'Завершённых сборов пока нет.') . '</p>';
        }
        foreach ($records as $id => $record) {
            $html .= '<article class="campaign-card"' . linka_nko_campaign_public_attributes($id) . '>';
            $html .= '<div data-campaign-personal><h3><a href="' . esc_url(get_permalink($id)) . '">' . esc_html(get_the_title($id)) . '</a></h3>';
            $html .= get_the_post_thumbnail($id, 'medium');
            $html .= '<p>' . esc_html(get_the_excerpt($id)) . '</p></div>';
            $html .= linka_nko_campaign_public_summary($id, $record, $totals[$id] ?? null);
            $html .= '<p><a href="' . esc_url(get_permalink($id)) . '">Подробнее о сборе</a></p>';
            $html .= '</article>';
        }
        $html .= '</section>';
    }
    return $html . '</div>';
}
add_shortcode('linka_campaigns', 'linka_nko_campaigns_shortcode');

function linka_nko_campaign_public_rest($request)
{
    nocache_headers();
    $ids = $request->get_param('ids');
    if (!is_array($ids) || !$ids || count($ids) > 50) {
        return new WP_Error('campaign_ids', 'Нужно указать от 1 до 50 идентификаторов.', ['status' => 400]);
    }
    foreach ($ids as $id) {
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]*$/D', (string) $id) || (string) (int) $id !== (string) $id) {
            return new WP_Error('campaign_ids', 'Некорректный идентификатор.', ['status' => 400]);
        }
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $public = [];
    foreach ($ids as $id) {
        $record = linka_nko_campaign_public_record($id);
        if ($record) {
            $public[$id] = $record;
        }
    }
    $totals = linka_nko_campaign_public_totals(array_keys($public));
    if (array_diff(array_keys($public), array_keys($totals))) {
        return new WP_Error('campaign_totals_unavailable', 'Данные о поступлениях временно недоступны.', ['status' => 503]);
    }
    $items = [];
    $payments_enabled = $public && linka_nko_campaign_payments_enabled();
    foreach ($ids as $id) {
        if (!isset($public[$id])) {
            $items[] = ['id' => $id, 'state' => 'unavailable'];
            continue;
        }
        $record = $public[$id];
        $total = $totals[$id];
        $items[] = [
            'id' => $id, 'state' => $record->state,
            'goal_kopeks' => (string) $record->goal_kopeks,
            'collected_kopeks' => (string) $total['collected_kopeks'],
            'pending_income' => (bool) $total['pending_income'],
            'percent' => linka_nko_campaign_public_percent((int) $total['collected_kopeks'], (int) $record->goal_kopeks),
            'payments_enabled' => $record->state === 'active' && $payments_enabled,
        ];
    }
    $response = new WP_REST_Response(['campaigns' => $items]);
    $response->header('Cache-Control', 'no-store, private, max-age=0');
    $response->header('Pragma', 'no-cache');
    return $response;
}

add_action('rest_api_init', static function (): void {
    register_rest_route('linka/v1', '/campaigns/progress', [
        'methods' => 'GET', 'callback' => 'linka_nko_campaign_public_rest',
        'permission_callback' => '__return_true',
    ]);
});

add_action('template_redirect', static function (): void {
    if (is_singular('linka_campaign')) {
        nocache_headers();
        if (!linka_nko_campaign_public_record((int) get_queried_object_id()) && !linka_nko_campaign_preview_record((int) get_queried_object_id())) {
            wp_die('Сбор недоступен.', 'Сбор недоступен', ['response' => 404]);
        }
    } elseif (is_page()) {
        $post = get_queried_object();
        if ($post && has_shortcode($post->post_content, 'linka_campaigns')) {
            nocache_headers();
        }
    }
}, 0);

add_action('wp_enqueue_scripts', static function (): void {
    $post = get_queried_object();
    if (!is_singular('linka_campaign') && (!$post || !has_shortcode((string) ($post->post_content ?? ''), 'linka_campaigns'))) {
        return;
    }
    wp_enqueue_style('linka-campaigns-public', plugins_url('public.css', __FILE__), [], (string) filemtime(__DIR__ . '/public.css'));
    wp_enqueue_script('linka-campaigns-public', plugins_url('public.js', __FILE__), [], (string) filemtime(__DIR__ . '/public.js'), true);
});
