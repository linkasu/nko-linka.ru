<?php
/** Standalone domain/store checks; never contacts WordPress, providers or real money. */
define('ABSPATH', __DIR__ . '/');
define('DB_NAME', 'campaign_test');
function add_action(...$args): void {}
function get_option($key) { return $GLOBALS['options'][$key] ?? false; }
function update_option($key, $value, ...$args): void { $GLOBALS['options'][$key] = $value; }
function linka_nko_campaign_payments_enabled(): bool { return getenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED') === '1'; }
function get_current_user_id(): int { return 7; }
function get_post_status($id): string { return $GLOBALS['visibility'] ?? 'publish'; }
function wp_json_encode($value, $flags = 0): string { return json_encode($value, $flags); }
function campaign_check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-campaigns/state.php';
require __DIR__ . '/../wp-content/mu-plugins/linka-nko-campaigns/store.php';

campaign_check(linka_nko_campaign_goal('123') === 12300 && linka_nko_campaign_goal('') === 0, 'Exact ruble parser');
foreach (['0', '-1', '+1', '01', '1.00', '1e3', ' 1', [], null, '92233720368547759'] as $bad) {
    try {
        linka_nko_campaign_goal($bad);
        throw new LogicException('Invalid goal accepted');
    } catch (InvalidArgumentException $expected) {}
}
$row = (object) [
    'campaign_id' => 42, 'state' => 'draft', 'goal_kopeks' => 10000, 'version' => 1,
    'kind' => 'person', 'purpose' => 'Средства коммуникации', 'beneficiary' => 'Получатель',
    'published_at' => null, 'closed_at' => null, 'history' => '[]', 'legal_checked' => 1, 'consent_confirmed' => 1, 'materials_public' => 1,
];
$fields = array_intersect_key((array) $row, array_flip(['kind', 'purpose', 'beneficiary', 'goal_kopeks', 'consent_confirmed', 'legal_checked']));
campaign_check(linka_nko_campaign_transition($row, $fields, true, 0)['state'] === 'active', 'Complete draft publishes');
$project_without_beneficiary = array_replace($fields, ['kind' => 'project', 'beneficiary' => '']);
campaign_check(!linka_nko_campaign_transition($row, $project_without_beneficiary, true, 0)['publish_allowed'], 'Project requires beneficiary too');
$fields['consent_confirmed'] = 0;
campaign_check(linka_nko_campaign_transition($row, $fields, true, 0)['state'] === 'draft', 'Person requires consent');
$fields['consent_confirmed'] = 1;
$fields['legal_checked'] = 0;
campaign_check(!linka_nko_campaign_transition($row, $fields, true, 0)['publish_allowed'], 'Legal gate required');
$fields['legal_checked'] = 1;
$row->state = 'active';
$row->published_at = '2026-12-03 00:00:00';
foreach (['kind' => 'project', 'purpose' => 'Other purpose', 'beneficiary' => 'Other person', 'goal_kopeks' => 0] as $key => $value) {
    try {
        linka_nko_campaign_transition($row, array_replace($fields, [$key => $value]), true, 0);
        throw new LogicException('Immutable/positive field accepted');
    } catch (InvalidArgumentException $expected) {}
}
campaign_check(linka_nko_campaign_transition($row, $fields, true, 10000)['state'] === 'closed', 'Exact goal closes');
campaign_check(linka_nko_campaign_transition($row, array_replace($fields, ['goal_kopeks' => 5000]), true, 6000)['state'] === 'closed', 'Lowered goal closes');
campaign_check(linka_nko_campaign_transition($row, $fields, false, 0, true)['state'] === 'closed', 'Manual close');
$row->state = 'closed';
campaign_check(linka_nko_campaign_transition($row, array_replace($fields, ['goal_kopeks' => 50000]), true, 0)['state'] === 'closed', 'Refunds/raised goal cannot reopen');
putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED=1');
$row->state = 'active';
campaign_check(linka_nko_campaign_can_receive($row), 'Verified active campaign accepts payment');
$row->materials_public = 0;
campaign_check(!linka_nko_campaign_can_receive($row), 'Authoritative withdrawal flag defeats stale WordPress post caches');
$row->materials_public = 1;
$GLOBALS['visibility'] = 'private';
campaign_check(!linka_nko_campaign_can_receive($row), 'Private withdrawal blocks new payments');
unset($GLOBALS['visibility']);
foreach (['', 'true', '0'] as $flag) {
    putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED=' . $flag);
    campaign_check(!linka_nko_campaign_can_receive($row), 'Exact runtime gate required');
}
putenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED');

class CampaignStateDb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public array $queries = [];
    public array $updates = [];
    public array $totals = [];
    public object $row;
    public bool $fail = false;
    public string $engine = 'InnoDB';
    public bool $missing_column = false;
    public bool $wrong_type = false;
    public bool $lock_available = true;
    public function get_var($sql)
    {
        $this->queries[] = $sql;
        return $this->lock_available ? '1' : '0';
    }
    public function get_charset_collate(): string { return 'DEFAULT CHARSET=utf8mb4'; }
    public function query($sql)
    {
        $this->queries[] = $sql;
        if (str_contains($sql, 'ADD COLUMN `version`')) {
            $this->missing_column = false;
        }
        return 1;
    }
    public function prepare($sql, ...$args): string
    {
        return preg_replace_callback('/%[ds]/', static function ($match) use (&$args) {
            $value = array_shift($args);
            return $match[0] === '%d' ? (string) (int) $value : "'" . $value . "'";
        }, $sql);
    }
    public function get_row($sql)
    {
        $this->queries[] = $sql;
        return str_contains($sql, 'SHOW TABLE STATUS') ? (object) ['Engine' => $this->engine] : clone $this->row;
    }
    public function get_results($sql)
    {
        $this->queries[] = $sql;
        if (str_contains($sql, 'SHOW COLUMNS')) {
            $columns = [];
            foreach (linka_nko_campaign_columns() as $name => $definition) {
                if ($this->missing_column && $name === 'version') {
                    continue;
                }
                $type = strtolower(preg_split('/ (?:NOT NULL|NULL)/', $definition)[0]);
                if ($this->wrong_type && $name === 'goal_kopeks') {
                    $type = 'int unsigned';
                }
                preg_match("/ DEFAULT '?([^' ]+)'?$/", $definition, $default);
                $columns[] = (object) ['Field' => $name, 'Type' => $type, 'Null' => str_contains($definition, 'NOT NULL') ? 'NO' : 'YES',
                    'Default' => $default[1] ?? null];
            }
            return $columns;
        }
        if (str_contains($sql, 'SHOW INDEX')) {
            return [(object) ['Column_name' => 'campaign_id']];
        }
        return $this->fail ? null : $this->totals;
    }
    public function update($table, $values, $where)
    {
        $this->updates[] = [$table, $values, $where];
        foreach ($values as $key => $value) {
            $this->row->$key = $value;
        }
        return $this->fail ? false : 1;
    }
}
$wpdb = new CampaignStateDb();
$wpdb->row = clone $row;
campaign_check(linka_nko_campaign_schema_ready(), 'Actual InnoDB schema validates');
foreach (['engine' => 'MyISAM', 'missing_column' => true, 'wrong_type' => true] as $property => $value) {
    $previous = $wpdb->$property;
    $wpdb->$property = $value;
    unset($GLOBALS['linka_nko_campaign_schema_ready']);
    campaign_check(!linka_nko_campaign_schema_ready(), 'Invalid actual schema cannot use version marker');
    $wpdb->$property = $previous;
}
$wpdb->missing_column = true;
unset($GLOBALS['linka_nko_campaign_schema_ready']);
linka_nko_campaign_install();
campaign_check(linka_nko_campaign_schema_ready(), 'Additive install repairs a missing column');
$ddl = array_filter($wpdb->queries, static function ($sql) { return str_starts_with($sql, 'CREATE') || str_starts_with($sql, 'ALTER'); });
campaign_check(count($ddl) === 2 && !array_filter($ddl, static function ($sql) {
    return str_contains($sql, 'DROP') || str_contains($sql, 'MODIFY') || str_contains($sql, 'donation_payments');
}), 'Installer adds only its own missing column and never rewrites payment schema');
linka_nko_campaign_install();
$again = array_filter($wpdb->queries, static function ($sql) { return str_starts_with($sql, 'CREATE') || str_starts_with($sql, 'ALTER'); });
campaign_check(count($again) === count($ddl), 'Ready schema installation is idempotent');
$queries = count($wpdb->queries);
unset($GLOBALS['linka_nko_campaign_schema_ready']);
linka_nko_campaign_install();
campaign_check(count($wpdb->queries) === $queries, 'Version marker skips metadata queries during public initialization');
$wpdb->wrong_type = true;
campaign_check(!linka_nko_campaign_schema_ready(), 'Version marker cannot replace actual critical-write readiness checks');
$wpdb->wrong_type = false;
unset($GLOBALS['linka_nko_campaign_schema_ready']);
campaign_check(linka_nko_campaign_schema_ready(), 'Correct schema is ready after marker fast path');
unset($GLOBALS['options']['linka_nko_campaign_schema_version']);
$wpdb->lock_available = false;
$queries = count($wpdb->queries);
linka_nko_campaign_install();
campaign_check(count($wpdb->queries) === $queries + 1, 'Parallel installer that cannot claim lock performs no DDL');
$wpdb->lock_available = true;
$wpdb->totals = [(object) ['campaign_id' => 42, 'collected_kopeks' => '10000', 'pending_income' => '1']];
$totals = linka_nko_campaign_totals([42, 43, 42, 0]);
campaign_check($totals[42] === ['collected_kopeks' => 10000, 'pending_income' => true]
    && $totals[43] === ['collected_kopeks' => 0, 'pending_income' => false], 'Totals keyed, zero-filled, exact kopeks');
$sql = end($wpdb->queries);
campaign_check(str_contains($sql, "status = 'succeeded'") && str_contains($sql, 'campaign_test = 0')
    && str_contains($sql, 'campaign_test IS NULL') && str_contains($sql, 'campaign_income_kopeks IS NULL')
    && str_contains($sql, 'campaign_refunded_kopeks'), 'Income/test/refund aggregation contract');
campaign_check(str_contains($sql, 'WHEN campaign_income_kopeks > COALESCE(campaign_refunded_kopeks, 0)')
    && !str_contains($sql, 'GREATEST'), 'Refund subtraction only runs in the non-underflow branch');
campaign_check(linka_nko_campaign_refresh_locked(42), 'Reached goal closes locked row');
campaign_check($wpdb->row->state === 'closed' && $wpdb->row->version === 2, 'Close updates version');
campaign_check(linka_nko_campaign_refresh_locked(42), 'Closed refresh succeeds idempotently');
campaign_check((bool) array_filter($wpdb->queries, static function ($sql) { return str_ends_with($sql, 'FOR UPDATE'); }), 'Lock is a locking read');
$wpdb->fail = true;
try {
    linka_nko_campaign_totals([42]);
    throw new LogicException('Failed aggregate hidden as zero');
} catch (RuntimeException $expected) {
    campaign_check(!$expected instanceof LogicException, 'Read errors must fail closed');
}
echo "Campaign state/store tests passed\n";
