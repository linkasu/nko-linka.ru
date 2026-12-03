<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('init', 'linka_nko_campaign_install', 4);

function linka_nko_campaign_table(): string
{
    global $wpdb;
    return $wpdb->prefix . 'linka_campaigns';
}

function linka_nko_campaign_columns(): array
{
    return [
        'campaign_id' => 'bigint unsigned NOT NULL',
        'state' => "varchar(12) NOT NULL DEFAULT 'draft'",
        'goal_kopeks' => 'bigint unsigned NOT NULL DEFAULT 0',
        'version' => 'bigint unsigned NOT NULL DEFAULT 0',
        'kind' => "varchar(12) NOT NULL DEFAULT 'project'",
        'purpose' => 'text NOT NULL',
        'beneficiary' => 'text NOT NULL',
        'consent_confirmed' => 'tinyint unsigned NOT NULL DEFAULT 0',
        'legal_checked' => 'tinyint unsigned NOT NULL DEFAULT 0',
        'materials_public' => 'tinyint unsigned NOT NULL DEFAULT 0',
        'published_at' => 'datetime NULL',
        'closed_at' => 'datetime NULL',
        'history' => 'longtext NOT NULL',
    ];
}

/** Additive only: never rewrite the payment schema or convert an existing engine. */
function linka_nko_campaign_install(): void
{
    global $wpdb;
    $version = '1';
    if (get_option('linka_nko_campaign_schema_version') === $version) {
        return;
    }
    // A connection-scoped lock serializes additive DDL across concurrent cold starts.
    $lock = 'linka_campaign_schema_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 32);
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') {
        return;
    }
    try {
        unset($GLOBALS['linka_nko_campaign_schema_ready']);
        if (linka_nko_campaign_schema_ready()) {
            update_option('linka_nko_campaign_schema_version', $version, false);
            return;
        }
        linka_nko_campaign_install_columns();
        unset($GLOBALS['linka_nko_campaign_schema_ready']);
        if (linka_nko_campaign_schema_ready()) {
            update_option('linka_nko_campaign_schema_version', $version, false);
        }
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function linka_nko_campaign_install_columns(): void
{
    global $wpdb;
    $table = linka_nko_campaign_table();
    $columns = linka_nko_campaign_columns();
    $definitions = [];
    foreach ($columns as $name => $definition) {
        $definitions[] = "`$name` $definition";
    }
    $wpdb->query("CREATE TABLE IF NOT EXISTS `$table` (" . implode(',', $definitions)
        . ", PRIMARY KEY (campaign_id)) ENGINE=InnoDB " . $wpdb->get_charset_collate());
    $existing = $wpdb->get_results("SHOW COLUMNS FROM `$table`");
    if (!is_array($existing)) {
        return;
    }
    $names = array_column($existing, 'Field');
    foreach ($columns as $name => $definition) {
        if (!in_array($name, $names, true)) {
            $wpdb->query("ALTER TABLE `$table` ADD COLUMN `$name` $definition");
        }
    }
}

function linka_nko_campaign_schema_ready(): bool
{
    global $wpdb;
    if (array_key_exists('linka_nko_campaign_schema_ready', $GLOBALS)) {
        return $GLOBALS['linka_nko_campaign_schema_ready'];
    }
    $table = linka_nko_campaign_table();
    $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table));
    if (!$status) {
        return $GLOBALS['linka_nko_campaign_schema_ready'] = false;
    }
    $columns = $wpdb->get_results("SHOW COLUMNS FROM `$table`");
    $ready = $status && strcasecmp($status->Engine, 'InnoDB') === 0 && is_array($columns);
    $found = [];
    foreach ((array) $columns as $column) {
        $found[$column->Field] = $column;
    }
    foreach (linka_nko_campaign_columns() as $name => $definition) {
        $column = $found[$name] ?? null;
        $expected = preg_replace('/\b(bigint|tinyint)\(\d+\)/', '$1', strtolower($column->Type ?? ''));
        $type = strtolower(preg_split('/ (?:NOT NULL|NULL)/', $definition)[0]);
        $ready = $ready && $column && $expected === $type;
        if ($column) {
            $nullable = in_array($name, ['published_at', 'closed_at'], true);
            $ready = $ready && $column->Null === ($nullable ? 'YES' : 'NO');
            if (preg_match("/ DEFAULT '?([^' ]+)'?$/", $definition, $match)) {
                $ready = $ready && (string) $column->Default === $match[1];
            }
        }
    }
    $primary = $wpdb->get_results("SHOW INDEX FROM `$table` WHERE Key_name = 'PRIMARY'");
    $ready = $ready && count((array) $primary) === 1 && $primary[0]->Column_name === 'campaign_id';
    return $GLOBALS['linka_nko_campaign_schema_ready'] = (bool) $ready;
}

/** lock=true requires a transaction started by the caller, before any snapshot reads. */
function linka_nko_campaign_get(int $id, bool $lock = false): ?object
{
    global $wpdb;
    if ($lock && !linka_nko_campaign_schema_ready()) {
        throw new RuntimeException('Схема сборов не готова для записи.');
    }
    $table = linka_nko_campaign_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE campaign_id = %d" . ($lock ? ' FOR UPDATE' : ''), $id));
    if ($wpdb->last_error) {
        throw new RuntimeException('Не удалось прочитать состояние сбора.');
    }
    return $row ?: null;
}

function linka_nko_campaign_ledger_ready(): bool
{
    global $wpdb;
    $table = $wpdb->prefix . 'linka_donation_payments';
    $columns = $wpdb->get_results("SHOW COLUMNS FROM `$table`");
    return is_array($columns) && !array_diff(
        ['campaign_id', 'campaign_income_kopeks', 'campaign_refunded_kopeks', 'campaign_test', 'status'],
        array_column($columns, 'Field')
    );
}

/** Only verified real, succeeded income counts; unknown income/test flags are pending. */
function linka_nko_campaign_totals(array $ids): array
{
    global $wpdb;
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) { return $id > 0; })));
    $totals = array_fill_keys($ids, ['collected_kopeks' => 0, 'pending_income' => false]);
    if (!$ids) {
        return $totals;
    }
    $table = $wpdb->prefix . 'linka_donation_payments';
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT campaign_id,
         COALESCE(SUM(CASE WHEN campaign_test = 0 AND campaign_income_kopeks IS NOT NULL
            THEN CASE WHEN campaign_income_kopeks > COALESCE(campaign_refunded_kopeks, 0)
                THEN campaign_income_kopeks - COALESCE(campaign_refunded_kopeks, 0) ELSE 0 END ELSE 0 END), 0) AS collected_kopeks,
         MAX(CASE WHEN campaign_test IS NULL OR (campaign_test = 0 AND campaign_income_kopeks IS NULL) THEN 1 ELSE 0 END) AS pending_income
         FROM `$table` WHERE campaign_id IN ($placeholders) AND status = 'succeeded' GROUP BY campaign_id",
        ...$ids
    ));
    if (!is_array($rows) || $wpdb->last_error) {
        throw new RuntimeException('Не удалось прочитать итог сбора.');
    }
    foreach ($rows as $row) {
        $value = (string) $row->collected_kopeks;
        if (!ctype_digit($value) || strlen($value) > strlen((string) PHP_INT_MAX)
            || (strlen($value) === strlen((string) PHP_INT_MAX) && strcmp($value, (string) PHP_INT_MAX) > 0)) {
            throw new RuntimeException('Итог сбора вне допустимого диапазона.');
        }
        $totals[(int) $row->campaign_id] = [
            'collected_kopeks' => (int) $value,
            'pending_income' => (bool) $row->pending_income,
        ];
    }
    return $totals;
}

function linka_nko_campaign_history(object $row, array $changes, string $event): string
{
    // shortcut: history rewrites one JSON value; move to an event table if histories become large.
    $history = json_decode($row->history ?: '[]', true);
    if (!is_array($history)) {
        throw new RuntimeException('История сбора повреждена.');
    }
    $history[] = ['at' => gmdate('Y-m-d H:i:s'), 'actor' => get_current_user_id(), 'event' => $event, 'changes' => $changes];
    return wp_json_encode($history, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

/** Caller owns the row lock; true means refreshed successfully, including a no-op. */
function linka_nko_campaign_refresh_locked(int $id): bool
{
    global $wpdb;
    $row = linka_nko_campaign_get($id, true);
    if (!$row) {
        return false;
    }
    if ($row->state !== 'active') {
        return true;
    }
    $total = linka_nko_campaign_totals([$id])[$id];
    if ((int) $row->goal_kopeks <= 0 || $total['collected_kopeks'] < (int) $row->goal_kopeks) {
        return true;
    }
    $updated = $wpdb->update(linka_nko_campaign_table(), [
        'state' => 'closed', 'closed_at' => gmdate('Y-m-d H:i:s'),
        'version' => (int) $row->version + 1,
        'history' => linka_nko_campaign_history($row, ['state' => ['active', 'closed']], 'goal_reached'),
    ], ['campaign_id' => $id, 'version' => (int) $row->version]);
    if ($updated !== 1) {
        throw new RuntimeException('Не удалось закрыть сбор.');
    }
    return true;
}
