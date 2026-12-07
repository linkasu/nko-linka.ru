<?php
/** Standalone public allowlist/SSR contract checks; no WordPress or network. */
define('ABSPATH', __DIR__ . '/');
function add_action(...$args): void {}
function add_shortcode(...$args): void {}
function nocache_headers(): void {}
function is_preview(): bool { return $GLOBALS['preview'] ?? false; }
function current_user_can($cap, ...$args): bool { return $GLOBALS['administrator'] ?? false; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function linka_nko_campaign_get(int $id, bool $lock = false): ?object {
    if ($GLOBALS['record_error'] ?? false) throw new RuntimeException('database unavailable');
    return $GLOBALS['rows'][$id] ?? null;
}
function linka_nko_campaign_totals(array $ids): array {
    if ($GLOBALS['totals_error'] ?? false) throw new RuntimeException('database unavailable');
    $GLOBALS['total_ids'] = $ids;
    return array_fill_keys($ids, ['collected_kopeks' => 12345, 'pending_income' => true]);
}
function linka_nko_render_campaign_donation_form(int $id): string { return '<form>FORM-' . $id . '</form>'; }
function linka_nko_campaign_payments_enabled(): bool {
    return getenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED') === '1' && ($GLOBALS['offer_approved'] ?? true);
}
function esc_html($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value): string { return esc_html($value); }
function esc_url($value): string { return esc_html($value); }
function rest_url($path): string { return '/wp-json/' . $path; }
function shortcode_atts($defaults, $attributes, $tag): array { return array_merge($defaults, $attributes); }
function get_permalink($id): string { return '/fundraising/' . $id . '/'; }
function get_the_title($id): string { return 'Title ' . $id; }
function get_the_excerpt($id): string { return 'Description ' . $id; }
function get_the_post_thumbnail($id, $size): string { return '<img alt="" src="/image-' . $id . '.jpg">'; }
class WP_Query {
    public array $posts;
    public function __construct($args) { $this->posts = array_keys($GLOBALS['posts']); }
}
class WP_Error {
    public function __construct(public string $code, public string $message, public array $data) {}
}
class WP_REST_Response {
    public array $headers = [];
    public function __construct(public array $data) {}
    public function header($name, $value): void { $this->headers[$name] = $value; }
}
class CampaignRequest {
    public function __construct(private $ids) {}
    public function get_param($key) { return $this->ids; }
}
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-campaigns/public.php';
foreach (range(1, 7) as $id) {
    $GLOBALS['posts'][$id] = (object) ['post_type' => 'linka_campaign', 'post_status' => 'publish', 'post_password' => ''];
    $GLOBALS['rows'][$id] = (object) [
        'campaign_id' => $id, 'state' => 'active', 'goal_kopeks' => 500000,
        'version' => 1, 'kind' => 'person', 'purpose' => 'PRIVATE PURPOSE', 'beneficiary' => 'PRIVATE BENEFICIARY',
        'materials_public' => 1, 'legal_checked' => 1, 'consent_confirmed' => 1,
    ];
}
$GLOBALS['rows'][2]->state = 'closed';
$GLOBALS['rows'][3]->state = 'draft';
$GLOBALS['posts'][4]->post_status = 'private';
$GLOBALS['posts'][5]->post_password = 'secret';
$GLOBALS['posts'][6]->post_type = 'page';
unset($GLOBALS['rows'][7]);
$GLOBALS['rows'][1]->materials_public = 0;
check(linka_nko_campaign_public_record(1) === null, 'Withdrawal takes effect even with cached published post');
$GLOBALS['rows'][1]->materials_public = 1;
foreach ([3, 4, 5, 6, 7, 99] as $id) {
    check(linka_nko_campaign_public_record($id) === null, 'Private record excluded');
}
foreach ([null, '1', [], range(1, 51), ['01'], ['-1'], ['1.5'], [true], [[]], ['99999999999999999999999']] as $invalid) {
    check(linka_nko_campaign_public_rest(new CampaignRequest($invalid)) instanceof WP_Error, 'Reject invalid IDs');
}
putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED=0');
$response = linka_nko_campaign_public_rest(new CampaignRequest(['1', '2', '3', '4', '5', '99']));
check($GLOBALS['total_ids'] === [1, 2], 'Totals only queried for public records');
check(str_contains($response->headers['Cache-Control'], 'no-store'), 'Never cache public counters');
$items = $response->data['campaigns'];
check($items[0]['collected_kopeks'] === '12345' && $items[0]['goal_kopeks'] === '500000', 'Integer kopeks serialized as strings');
check($items[0]['pending_income'] === true && $items[0]['payments_enabled'] === false, 'Pending and public gate');
check($items[0]['percent'] === 2, 'Progress integer percentage');
check($items[1]['state'] === 'closed', 'Closed totals remain visible');
check($items[2] === ['id' => 3, 'state' => 'unavailable'], 'No private fields or distinguishable private state');
check(!str_contains(json_encode($response->data), 'PRIVATE'), 'No beneficiary or purpose in JSON');
$html = linka_nko_campaigns_shortcode();
check(str_contains($html, 'Title 1') && str_contains($html, 'Title 2'), 'Active and archive SSR');
check(!str_contains($html, 'Title 3') && !str_contains($html, '<form>'), 'No draft or gated form');
check(str_contains($html, '123,45 ₽') && str_contains($html, 'ожидающие учёта'), 'Visible exact SSR counters and pending');
$active = linka_nko_campaigns_shortcode(['scope' => 'active']);
check(!str_contains($active, 'Title 2') && !str_contains($active, 'Архив сборов'), 'Donate active scope');
putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED=1');
$html = linka_nko_campaigns_shortcode();
check(!str_contains($html, 'FORM-'), 'Listing never renders donation forms');
check(str_contains($html, 'Подробнее о сборе') && str_contains($html, '/fundraising/1/'), 'Listing links to single page');
check(str_contains($html, '<progress') && str_contains($html, 'aria-label="Прогресс сбора"'), 'Accessible SSR progress');
check(str_contains(linka_nko_campaigns_shortcode(''), 'Title 1'), 'WordPress empty shortcode attributes');
$single = linka_nko_campaign_public_summary(1, $GLOBALS['rows'][1], ['collected_kopeks' => 12345, 'pending_income' => false], true);
check(str_contains($single, 'FORM-1'), 'Single page may render enabled active form');
check(str_contains($single, '<details data-campaign-form>') && str_contains($single, 'data-campaign-payment-note hidden'), 'Enabled campaign has an accessible donation control');
$GLOBALS['offer_approved'] = false;
check(str_contains(linka_nko_campaign_public_summary(1, $GLOBALS['rows'][1], ['collected_kopeks' => 0, 'pending_income' => false], true), '<p data-campaign-payment-note>'), 'Explain missing payment form on the campaign page');
check(!str_contains(linka_nko_campaign_public_summary(1, $GLOBALS['rows'][1], ['collected_kopeks' => 0, 'pending_income' => false], true), 'FORM-'), 'Shared offer/payment gate disables form');
check(linka_nko_campaign_public_rest(new CampaignRequest(['1']))->data['campaigns'][0]['payments_enabled'] === false, 'Shared offer/payment gate in JSON');
$GLOBALS['offer_approved'] = true;
check(!str_contains(linka_nko_campaign_public_summary(2, $GLOBALS['rows'][2], ['collected_kopeks' => 0, 'pending_income' => false], true), 'FORM-'), 'Closed page cannot render form');
check(linka_nko_campaign_public_percent(-1, 100) === 0 && linka_nko_campaign_public_percent(200, 100) === 100, 'Progress clamp');
check(linka_nko_campaign_public_percent(100, 0) === 0, 'Invalid goal safe progress');
check(str_contains(linka_nko_campaign_public_attributes(1), '/linka/v1/campaigns/progress'), 'Approved endpoint');
$GLOBALS['totals_error'] = true;
$failed = linka_nko_campaign_public_rest(new CampaignRequest(['1']));
check($failed instanceof WP_Error && $failed->data['status'] === 503, 'REST fails closed on totals DB failure');
$failedHtml = linka_nko_campaigns_shortcode();
check(str_contains($failedHtml, 'Данные о поступлениях временно недоступны.') && !str_contains($failedHtml, '0,00 ₽</strong>'), 'SSR never invents zero during DB failure');
check(!str_contains(linka_nko_campaign_public_summary(1, $GLOBALS['rows'][1], null, true), 'FORM-'), 'Unavailable totals cannot show payment form');
$GLOBALS['totals_error'] = false;
$GLOBALS['record_error'] = true;
check(linka_nko_campaign_public_record(1) === null, 'Store exceptions do not leak records');
$GLOBALS['record_error'] = false;
$GLOBALS['preview'] = true;
check(linka_nko_campaign_preview_record(3) === null, 'Anonymous cannot preview');
$GLOBALS['administrator'] = true;
check(linka_nko_campaign_preview_record(3) === $GLOBALS['rows'][3], 'Administrator can privately preview draft');
check(linka_nko_campaign_public_record(3) === null, 'Preview never expands public allowlist');
check(!str_contains(linka_nko_campaign_public_summary(3, $GLOBALS['rows'][3], ['collected_kopeks' => 0, 'pending_income' => false]), 'FORM-'), 'Draft preview has no payment');
$template = file_get_contents(__DIR__ . '/../wp-content/themes/linka-nko/single-linka_campaign.php');
check(str_contains($template, 'id="main-content" tabindex="-1"'), 'Keyboard skip target');
check(str_contains($template, 'esc_html((string) $campaign->purpose)') && str_contains($template, 'esc_html((string) $campaign->beneficiary)'), 'Escaped donor intent fields');
check(linka_nko_campaign_public_money(PHP_INT_MAX) === '92 233 720 368 547 758,07 ₽', 'No floating point money');
check(linka_nko_campaign_public_money(-1) === '-0,01 ₽', 'Do not hide negative net after fees/refunds');
putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED');
echo "Campaign public checks passed\n";
