<?php
/** Standalone protected editor checks, including writes bypassing the editor UI. */
define('ABSPATH', __DIR__ . '/');
function add_action(...$args): void {}
function add_filter(...$args): void {}
function current_user_can(...$args): bool { return $GLOBALS['allowed'] ?? true; }
function wp_verify_nonce($nonce, $action): bool { return $nonce === 'valid'; }
function wp_unslash($value) { return $value; }
function sanitize_textarea_field($value): string { return trim(strip_tags($value)); }
function wp_strip_all_tags($value): string { return strip_tags($value); }
function wp_die($message, ...$args): void { throw new RuntimeException($message); }
function esc_html($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_url($value): string { return esc_html($value); }
function esc_attr($value): string { return esc_html($value); }
function esc_textarea($value): string { return esc_html($value); }
function selected($actual, $expected, $echo = false): string { return $actual === $expected ? ' selected' : ''; }
function checked($actual, $expected, $echo = false): string { return $actual === $expected ? ' checked' : ''; }
function wp_nonce_field(...$args): void {}
function get_post_thumbnail_id($post): int { return 99; }
function wp_get_attachment_image_url($id, $size): string { return '/photo.jpg'; }
function add_query_arg($args, $url): string { return $url . '?' . http_build_query($args); }
function admin_url($path): string { return '/wp-admin/' . $path; }
function get_current_screen(): object { return (object) ['post_type' => 'linka_campaign']; }
function wp_enqueue_media(): void { $GLOBALS['media_enqueued'] = true; }
function wp_add_inline_script($handle, $js): void { $GLOBALS['media_js'] = $js; }
function get_delete_post_link($id, ...$args): string { return '/delete/' . $id; }
function wp_attachment_is_image($id): bool { return $id === 99; }
function clean_post_cache($id): void {}
function get_current_user_id(): int { return 7; }
function wp_json_encode($value, $flags = 0): string { return json_encode($value, $flags); }
function set_transient($key, $value, $ttl): void { $GLOBALS['notice'] = $value; }
function set_post_thumbnail($id, $thumbnail): void { $GLOBALS['thumbnail'] = $thumbnail; }
function delete_post_thumbnail($id): void { $GLOBALS['thumbnail'] = 0; }
function get_post_type($id): string { return $id === 42 ? 'linka_campaign' : 'attachment'; }
function register_post_type($type, $args): void { $GLOBALS['cpt'] = $args; }
function get_post_types($args): array { return ['post', 'page', 'linka_campaign']; }
function admin_check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new LogicException($message);
    }
}
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-campaigns/state.php';
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-campaigns/store.php';
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-campaigns/admin.php';

class CampaignAdminDb
{
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public string $last_error = '';
    public object $row;
    public array $queries = [];
    public int $collected = 0;
    public bool $fail_update = false;
    public bool $row_deleted = false;
    public function prepare($sql, ...$args): string
    {
        return preg_replace_callback('/%[ds]/', static function ($match) use (&$args) {
            $value = array_shift($args);
            return $match[0] === '%d' ? (string) (int) $value : "'" . $value . "'";
        }, $sql);
    }
    public function query($sql) { $this->queries[] = $sql; return 1; }
    public function get_row($sql)
    {
        $this->queries[] = $sql;
        return str_contains($sql, 'SHOW TABLE STATUS') ? (object) ['Engine' => 'InnoDB'] : clone $this->row;
    }
    public function get_results($sql): array
    {
        $this->queries[] = $sql;
        return [(object) ['campaign_id' => 42, 'collected_kopeks' => (string) $this->collected, 'pending_income' => 0]];
    }
    public function update($table, $values, $where)
    {
        if ($this->fail_update) {
            return false;
        }
        foreach ($values as $key => $value) {
            $this->row->$key = $value;
        }
        return 1;
    }
    public function delete($table, $where) { $this->row_deleted = true; return 1; }
}
function admin_reset(): void
{
    $GLOBALS['wpdb'] = new CampaignAdminDb();
    $GLOBALS['wpdb']->row = (object) [
        'campaign_id' => 42, 'state' => 'draft', 'goal_kopeks' => 10000, 'version' => 3,
        'kind' => 'person', 'purpose' => 'Средства коммуникации', 'beneficiary' => 'Получатель',
        'consent_confirmed' => 1, 'legal_checked' => 1, 'materials_public' => 0, 'published_at' => null, 'closed_at' => null, 'history' => '[]',
    ];
    $GLOBALS['linka_nko_campaign_schema_ready'] = true;
    $GLOBALS['allowed'] = true;
    unset($GLOBALS['linka_nko_campaign_edit'], $GLOBALS['linka_nko_campaign_delete'], $GLOBALS['notice']);
    $_POST = [
        'linka_campaign_nonce' => 'valid', 'linka_campaign_version' => '3', 'linka_campaign_kind' => 'person',
        'linka_campaign_goal' => '100', 'linka_campaign_purpose' => 'Средства коммуникации',
        'linka_campaign_beneficiary' => 'Получатель', 'linka_campaign_consent_confirmed' => '1',
        'linka_campaign_legal_checked' => '1', 'linka_campaign_thumbnail' => '99',
    ];
}
function admin_data(string $status = 'publish'): array
{
    return ['post_type' => 'linka_campaign', 'post_status' => $status, 'post_title' => 'Сбор', 'post_content' => 'Описание'];
}
function admin_rejected(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (RuntimeException | InvalidArgumentException $expected) {
        return;
    }
    throw new LogicException($message);
}

linka_nko_campaign_register();
admin_check(!$GLOBALS['cpt']['show_in_rest'] && in_array('revisions', $GLOBALS['cpt']['supports'], true), 'Classic editor with native revisions');
admin_check(!$GLOBALS['cpt']['has_archive'] && $GLOBALS['cpt']['rewrite']['slug'] === 'fundraising'
    && $GLOBALS['cpt']['exclude_from_search'] && !$GLOBALS['cpt']['rewrite']['feeds'], 'Fundraising page owns listing; no CPT archive, search or feeds');
admin_check(count(array_unique($GLOBALS['cpt']['capabilities'])) === 1
    && $GLOBALS['cpt']['capabilities']['edit_posts'] === 'manage_options', 'All CPT access is administrator-only');
class CampaignFeedQuery
{
    public array $values;
    public function __construct($types) { $this->values = ['post_type' => $types]; }
    public function is_feed(): bool { return true; }
    public function get($key) { return $this->values[$key] ?? null; }
    public function set($key, $value): void { $this->values[$key] = $value; }
}
$feed = new CampaignFeedQuery('linka_campaign');
linka_nko_campaign_exclude_feeds($feed);
admin_check($feed->values['post__in'] === [0], 'Explicit campaign feed cannot expose materials');
$feed = new CampaignFeedQuery('any');
linka_nko_campaign_exclude_feeds($feed);
admin_check($feed->values['post_type'] === ['post', 'page'] && !isset($feed->values['post__in']), 'Mixed feeds retain unrelated posts');
admin_reset();
linka_nko_campaign_admin_assets('post.php');
admin_check($GLOBALS['media_enqueued'] && str_contains($GLOBALS['media_js'], 'wp.media(')
    && !str_contains($GLOBALS['media_js'], 'set-post-thumbnail'), 'Normal media picker only changes the versioned form');
ob_start();
linka_nko_campaign_meta_box((object) ['ID' => 42]);
$markup = ob_get_clean();
admin_check(str_contains($markup, 'Собрано после возвратов') && str_contains($markup, 'Подтверждение поступлений')
    && str_contains($markup, 'dn_campaign=42') && str_contains($markup, 'Черновик'), 'Admin summary and filtered payment link');
admin_check(str_contains($markup, 'type="hidden" id="linka-campaign-photo"')
    && str_contains($markup, 'Выбрать фото из медиатеки'), 'Photo is selected normally, not an id-only input');
admin_check(linka_nko_campaign_admin_money(PHP_INT_MAX) === '92 233 720 368 547 758,07 ₽', 'Admin money formatting preserves integer precision');
foreach (['linka_campaign_goal' => [], 'linka_campaign_version' => '3.1', 'linka_campaign_close' => 'yes',
    'linka_campaign_thumbnail' => '-1', 'linka_campaign_kind' => ['project']] as $key => $value) {
    admin_reset();
    $_POST[$key] = $value;
    admin_rejected(static function () { linka_nko_campaign_admin_fields($_POST); }, 'Malformed admin input accepted');
}
foreach (['nonce', 'permission', 'stale', 'revision', 'quick', 'thumbnail'] as $case) {
    admin_reset();
    if ($case === 'permission') { $GLOBALS['allowed'] = false; }
    if ($case === 'stale') { $_POST['linka_campaign_version'] = '2'; }
    if ($case === 'thumbnail') { $_POST['linka_campaign_thumbnail'] = '10'; }
    if (in_array($case, ['nonce', 'revision', 'quick'], true)) { unset($_POST['linka_campaign_nonce']); }
    admin_rejected(static function () { linka_nko_campaign_guard_post(admin_data(), ['ID' => 42], [], true); }, 'Bypass accepted: ' . $case);
    admin_check(empty($GLOBALS['linka_nko_campaign_edit']), 'Rejected save releases transaction');
}
admin_reset();
admin_rejected(static function () {
    linka_nko_campaign_guard_post(array_replace(admin_data(), ['post_type' => 'post']), ['ID' => 42], [], true);
}, 'Changing the CPT bypassed campaign guards');
admin_reset();
linka_nko_campaign_begin_edit(42);
admin_check(in_array('START TRANSACTION', $wpdb->queries, true)
    && str_ends_with(end($wpdb->queries), 'FOR UPDATE'), 'Editor preflight locks row before core can write title/meta');
$data = linka_nko_campaign_guard_post(admin_data(), ['ID' => 42], [], true);
linka_nko_campaign_save_post(42, (object) $data, true);
admin_check($wpdb->row->state === 'active' && $wpdb->row->version === 4 && $GLOBALS['thumbnail'] === 99
    && !empty($wpdb->row->published_at) && end($wpdb->queries) === 'COMMIT', 'Atomic publish updates domain and version');
admin_check(str_contains($wpdb->row->history, 'post_content') && !str_contains($wpdb->row->history, 'Описание'), 'History retains edit hash; text belongs to WP revisions');

foreach (['linka_campaign_goal', 'linka_campaign_consent_confirmed', 'linka_campaign_legal_checked', 'linka_campaign_beneficiary', 'linka_campaign_thumbnail'] as $missing) {
    admin_reset();
    $_POST[$missing] = $missing === 'linka_campaign_thumbnail' ? '0' : '';
    $data = linka_nko_campaign_guard_post(admin_data(), ['ID' => 42], [], true);
    admin_check($data['post_status'] === 'draft' && $GLOBALS['linka_nko_campaign_edit']['next']['state'] === 'draft', 'Incomplete publication remains a draft');
    linka_nko_campaign_rollback();
}
foreach (['project', 'person'] as $kind) {
    foreach (['beneficiary', 'thumbnail'] as $missing) {
        admin_reset();
        $_POST['linka_campaign_kind'] = $kind;
        $_POST['linka_campaign_' . $missing] = $missing === 'thumbnail' ? '0' : '';
        $data = linka_nko_campaign_guard_post(admin_data(), ['ID' => 42], [], true);
        admin_check($data['post_status'] === 'draft', 'Both kinds require beneficiary and photo before publication');
        linka_nko_campaign_rollback();
    }
}
admin_reset();
$wpdb->row->published_at = '2026-12-03 00:00:00';
$wpdb->row->state = 'active';
$_POST['linka_campaign_beneficiary'] = 'Someone else';
admin_rejected(static function () { linka_nko_campaign_guard_post(admin_data(), ['ID' => 42], [], true); }, 'Published beneficiary changed');
admin_reset();
$wpdb->row->published_at = '2026-12-03 00:00:00';
$wpdb->row->state = 'active';
$wpdb->collected = 5000;
$_POST['linka_campaign_goal'] = '40';
$data = linka_nko_campaign_guard_post(admin_data('private'), ['ID' => 42], [], true);
linka_nko_campaign_save_post(42, (object) $data, true);
admin_check($wpdb->row->state === 'closed' && $data['post_status'] === 'private' && !$wpdb->row->materials_public, 'Goal lowering closes, withdrawal retains ledger');
admin_check(linka_nko_campaign_pre_delete(null, (object) ['ID' => 42, 'post_type' => 'linka_campaign'], true) === false, 'Ever-published cannot be deleted');
admin_reset();
$post = (object) ['ID' => 42, 'post_type' => 'linka_campaign'];
admin_check(linka_nko_campaign_pre_delete(null, $post, true) === null, 'Never-published draft can be deleted under row lock');
linka_nko_campaign_deleted(42, $post);
admin_check($wpdb->row_deleted && end($wpdb->queries) === 'COMMIT', 'Draft deletion is committed with its domain row');
admin_reset();
$wpdb->fail_update = true;
$data = linka_nko_campaign_guard_post(admin_data(), ['ID' => 42], [], true);
admin_rejected(static function () use ($data) { linka_nko_campaign_save_post(42, (object) $data, true); }, 'Failed domain save was committed');
admin_check(in_array('ROLLBACK', $wpdb->queries, true) && empty($GLOBALS['linka_nko_campaign_edit']), 'Domain write failure rolls back WordPress write too');
echo "Campaign admin tests passed\n";
