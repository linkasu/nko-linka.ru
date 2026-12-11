<?php
/** Targeted payments use local rows as their ledger; provider notifications are only hints. */

add_action('admin_post_nopriv_linka_nko_create_campaign_donation', 'linka_nko_create_donation');
add_action('admin_post_linka_nko_create_campaign_donation', 'linka_nko_create_donation');

function linka_nko_campaign_positive_int($value): ?int
{
    return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]{0,17}$/D', (string) $value) ? (int) $value : null;
}

function linka_nko_campaign_money($value): ?int
{
    if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $parts)) {
        return null;
    }
    return (int) $parts[1] * 100 + (int) $parts[2];
}

function linka_nko_campaign_payment_schema_ready(): bool
{
    return function_exists('linka_nko_campaign_schema_ready') && linka_nko_campaign_schema_ready()
        && linka_nko_campaign_payment_columns_ready();
}

function linka_nko_campaign_payment_columns_ready(): bool
{
    global $wpdb;
    $table = linka_nko_donation_tables()['payments'];
    $rows = $wpdb->get_results("SHOW COLUMNS FROM {$table}");
    if (!is_array($rows) || $wpdb->last_error !== '') {
        return false;
    }
    $columns = array_column($rows, null, 'Field');
    foreach (['campaign_id', 'campaign_version', 'campaign_goal_kopeks', 'campaign_income_kopeks',
        'campaign_refunded_kopeks', 'campaign_test', 'campaign_reconciled_at'] as $name) {
        $column = $columns[$name] ?? null;
        $type = $column ? preg_replace('/\(\d+\)/', '', strtolower($column->Type)) : '';
        $expected = $name === 'campaign_test' ? 'tinyint' : ($name === 'campaign_reconciled_at' ? 'datetime' : 'bigint unsigned');
        if ($type !== $expected || $column->Null !== ($name === 'campaign_refunded_kopeks' ? 'NO' : 'YES')
            || ($name === 'campaign_refunded_kopeks' ? (string) $column->Default !== '0' : $column->Default !== null)) {
            return false;
        }
    }
    $indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'campaign_reconcile'");
    if (!is_array($indexes) || array_column($indexes, 'Column_name') !== ['campaign_id', 'campaign_reconciled_at', 'id']) {
        return false;
    }
    foreach ([$table, linka_nko_donation_tables()['fundraising_outbox']] as $transactional_table) {
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $transactional_table));
        if (!$status || strcasecmp((string) ($status->Engine ?? ''), 'InnoDB') !== 0) {
            return false;
        }
    }
    return $wpdb->last_error === '';
}

function linka_nko_campaign_payments_enabled(): bool
{
    return getenv('LINKA_CAMPAIGNS_PAYMENTS_ENABLED') === '1'
        && linka_nko_campaign_offer_version() !== ''
        && linka_nko_yookassa_configured() && linka_nko_campaign_payment_schema_ready();
}

function linka_nko_campaign_offer_version(): string
{
    $version = trim((string) getenv('LINKA_CAMPAIGNS_OFFER_VERSION'));
    return preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,31}$/D', $version) ? $version : '';
}

function linka_nko_campaign_nonce_action(int $id, int $version): string
{
    return "linka_nko_campaign_donation:{$id}:{$version}:" . linka_nko_campaign_offer_version();
}

function linka_nko_render_campaign_donation_form(int $id): string
{
    if (!linka_nko_campaign_payments_enabled()) {
        return '<p>Целевые пожертвования временно недоступны. Можно поддержать уставную деятельность на <a href="' . esc_url(home_url('/donate/')) . '">странице пожертвований</a>.</p>';
    }
    $campaign = linka_nko_campaign_get($id);
    if ($campaign === null || !linka_nko_campaign_can_receive($campaign)) {
        return '<p>Этот сбор не принимает новые пожертвования.</p>';
    }
    return linka_nko_render_donation_fields($campaign);
}

function linka_nko_campaign_payment_payload(array $payload, int $id, int $version): array
{
    $payload['description'] = 'Добровольное пожертвование на целевой сбор АНО Линка № ' . $id;
    $payload['metadata'] = [
        'purpose' => 'statutory_voluntary_donation',
        'local_payment_id' => (string) $payload['metadata']['local_payment_id'],
        'campaign_id' => (string) $id,
        'campaign_version' => (string) $version,
        'site' => home_url('/'),
    ];
    if (isset($payload['receipt']['items'])) {
        foreach ($payload['receipt']['items'] as &$item) {
            $item['description'] = 'Добровольное пожертвование на уставную деятельность';
        }
        unset($item);
    }
    return $payload;
}

function linka_nko_campaign_payment_binding(array $payment, object $local): bool
{
    $meta = $payment['metadata'] ?? null;
    $provider_id = $payment['id'] ?? null;
    return is_array($meta) && is_string($provider_id)
        && preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $provider_id)
        && ((string) $local->yookassa_payment_id === '' || (string) $local->yookassa_payment_id === $provider_id)
        && ($meta['purpose'] ?? null) === 'statutory_voluntary_donation'
        && ($meta['site'] ?? null) === home_url('/')
        && linka_nko_campaign_positive_int($meta['local_payment_id'] ?? null) === (int) $local->id
        && linka_nko_campaign_positive_int($meta['campaign_id'] ?? null) === (int) $local->campaign_id
        && linka_nko_campaign_positive_int($meta['campaign_version'] ?? null) === (int) $local->campaign_version
        && ($payment['recipient']['account_id'] ?? null) === trim((string) getenv('YOOKASSA_SHOP_ID'))
        && isset($payment['test']) && is_bool($payment['test'])
        && ($payment['amount']['currency'] ?? null) === 'RUB'
        && linka_nko_campaign_money((string) $local->amount_value) > 0
        && linka_nko_campaign_money($payment['amount']['value'] ?? null) === linka_nko_campaign_money((string) $local->amount_value)
        && in_array($payment['status'] ?? null, ['pending', 'waiting_for_capture', 'succeeded', 'canceled'], true)
        && (int) $local->subscription_id === 0 && (string) $local->frequency === 'one_time';
}

function linka_nko_campaign_definitive_rejection(int $status, $body): bool
{
    return $status >= 400 && $status < 500 && !in_array($status, [408, 409, 429], true)
        && is_array($body) && ($body['type'] ?? null) === 'error'
        && is_string($body['code'] ?? null) && $body['code'] !== ''
        && !isset($body['object']) && !isset($body['status']) && !isset($body['amount']);
}

/** Rejection cannot demote a concurrent verified success or touch subscriptions. */
function linka_nko_campaign_mark_rejected(int $id, int $campaign_id): bool
{
    global $wpdb;
    if ($wpdb->query('START TRANSACTION') === false) {
        return false;
    }
    $ok = false;
    try {
        if (linka_nko_campaign_get($campaign_id, true) === null) {
            return false;
        }
        $table = linka_nko_donation_tables()['payments'];
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'failed', cancellation_reason = 'provider_rejected', updated_at = %s
             WHERE id = %d AND campaign_id = %d AND status IN ('pending','waiting_for_capture')
             AND (yookassa_payment_id IS NULL OR yookassa_payment_id = '')
             AND (subscription_id IS NULL OR subscription_id = 0) AND anonymized_at IS NULL",
            linka_nko_utc_now(), $id, $campaign_id
        ));
        if ($changed === false) {
            return false;
        }
        $ok = $wpdb->query('COMMIT') !== false;
    } catch (Throwable $error) {
        return false;
    } finally {
        if (!$ok) {
            $wpdb->query('ROLLBACK');
        }
    }
    return $ok;
}

/** null means the existing general-donation synchronizer owns this payment. */
function linka_nko_campaign_payment_route(array $payment, ?int $fallback): ?bool
{
    global $wpdb;
    $id = linka_nko_campaign_positive_int($payment['metadata']['local_payment_id'] ?? null) ?? $fallback;
    $local = $id ? linka_nko_get_payment_by_id($id) : linka_nko_get_payment_by_yookassa_id(linka_nko_scalar_string($payment['id'] ?? ''));
    if ((string) ($wpdb->last_error ?? '') !== '') {
        return false;
    }
    if ($fallback !== null && $id !== $fallback) {
        return false;
    }
    if ($local === null) {
        return isset($payment['metadata']['campaign_id']) ? false : null;
    }
    if (empty($local->campaign_id)) {
        return isset($payment['metadata']['campaign_id']) ? false : null;
    }
    if (!empty($local->anonymized_at)) {
        return true;
    }
    return linka_nko_campaign_sync_payment($payment, $local);
}

function linka_nko_campaign_sync_payment(array $payment, object $hint, bool $recover_missing_id = false): bool
{
    global $wpdb;
    if (!linka_nko_campaign_payment_schema_ready() || $wpdb->query('START TRANSACTION') === false) {
        return false;
    }
    $table = linka_nko_donation_tables()['payments'];
    $ok = false;
    try {
        // A locking read avoids the pre-lock hint becoming a repeatable-read snapshot.
        $campaign = linka_nko_campaign_get((int) $hint->campaign_id, true);
        $local = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d FOR UPDATE", (int) $hint->id));
        if ($local !== null && !empty($local->anonymized_at)) {
            return true;
        }
        if ($recover_missing_id && $local !== null
            && ((string) $local->yookassa_payment_id !== '' || in_array((string) $local->status, ['failed', 'canceled'], true))) {
            return true;
        }
        if ($campaign === null || $local === null || (int) $local->campaign_id !== (int) $hint->campaign_id
            || !linka_nko_campaign_payment_binding($payment, $local)) {
            return false;
        }
        $income = $local->campaign_income_kopeks === null ? null : (int) $local->campaign_income_kopeks;
        if (($payment['status'] ?? '') === 'succeeded') {
            if (($payment['paid'] ?? null) !== true) {
                return false;
            }
            if (isset($payment['income_amount'])) {
                if (($payment['income_amount']['currency'] ?? null) !== 'RUB'
                    || ($verified_income = linka_nko_campaign_money($payment['income_amount']['value'] ?? null)) === null
                    || $verified_income > linka_nko_campaign_money((string) $local->amount_value)
                    || ($income !== null && $income !== $verified_income)) {
                    return false;
                }
                $income = $verified_income;
            }
        }
        $refunded = 0;
        if (isset($payment['refunded_amount'])) {
            if (($payment['refunded_amount']['currency'] ?? null) !== 'RUB'
                || ($refunded = linka_nko_campaign_money($payment['refunded_amount']['value'] ?? null)) === null
                || $refunded > linka_nko_campaign_money((string) $local->amount_value)) {
                return false;
            }
        }
        $status = (string) $local->status === 'succeeded' ? 'succeeded' : (string) $payment['status'];
        if ((string) $local->status === 'canceled' && $status !== 'succeeded') {
            $status = 'canceled';
        }
        $data = [
            'yookassa_payment_id' => $payment['id'], 'status' => $status,
            'campaign_income_kopeks' => $income,
            'campaign_refunded_kopeks' => max((int) $local->campaign_refunded_kopeks, $refunded),
            'campaign_test' => $payment['test'] ? 1 : 0,
            'campaign_reconciled_at' => linka_nko_utc_now(),
        ];
        if ($local->campaign_test !== null && (int) $local->campaign_test !== $data['campaign_test']) {
            return false;
        }
        if ($status === 'succeeded') {
            $data['paid_at'] = $local->paid_at ?: (linka_nko_yookassa_datetime_to_mysql(linka_nko_scalar_string($payment['captured_at'] ?? '')) ?: linka_nko_utc_now());
        }
        foreach (['status', 'campaign_income_kopeks', 'campaign_refunded_kopeks', 'campaign_test'] as $field) {
            if (($local->$field === null) !== ($data[$field] === null) || (string) $local->$field !== (string) $data[$field]) {
                $data['updated_at'] = linka_nko_utc_now();
                break;
            }
        }
        if ($wpdb->update($table, $data, ['id' => (int) $local->id]) === false) {
            return false;
        }
        if (in_array($status, ['succeeded', 'canceled'], true)) {
            $kind = $status === 'succeeded' ? 'payment_succeeded' : 'payment_cancelled';
            $key = linka_nko_fundraising_event_key('payment', (int) $local->id, $kind);
            $outbox = linka_nko_donation_tables()['fundraising_outbox'];
            $existing_key = $wpdb->get_var($wpdb->prepare("SELECT event_key FROM {$outbox} WHERE event_key = %s FOR UPDATE", $key));
            if ($wpdb->last_error !== '' || ($existing_key !== $key
                && !linka_nko_enqueue_payment_fundraising_event((int) $local->id, $kind))) {
                return false;
            }
        }
        if (!linka_nko_campaign_refresh_locked((int) $local->campaign_id) || $wpdb->last_error !== '') {
            return false;
        }
        $ok = $wpdb->query('COMMIT') !== false;
    } catch (Throwable $error) {
        error_log('Campaign payment synchronization failed.');
        return false;
    } finally {
        if (!$ok) {
            $wpdb->query('ROLLBACK');
        }
    }
    if ($ok && $status === 'succeeded') {
        linka_nko_maybe_send_one_time_thank_you_email((int) $local->id);
    }
    return $ok;
}

function linka_nko_campaign_api_get(string $path, ?int $deadline = null): ?array
{
    $timeout = $deadline === null ? 10 : min(10, intdiv($deadline - hrtime(true), 1000000000));
    if ($timeout < 1) {
        return null;
    }
    $response = linka_nko_yookassa_request('GET', $path, null, $timeout);
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    return is_array($body) ? $body : null;
}

function linka_nko_campaign_refund_webhook(string $id): bool
{
    if (!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $id)) {
        return false;
    }
    $refund = linka_nko_campaign_api_get('refunds/' . rawurlencode($id));
    if ($refund === null || ($refund['id'] ?? null) !== $id || ($refund['status'] ?? null) !== 'succeeded'
        || !is_string($refund['payment_id'] ?? null)
        || ($refund['amount']['currency'] ?? null) !== 'RUB'
        || linka_nko_campaign_money($refund['amount']['value'] ?? null) === null) {
        return false;
    }
    $payment = linka_nko_campaign_api_get('payments/' . rawurlencode($refund['payment_id']));
    if ($payment === null || ($payment['id'] ?? null) !== $refund['payment_id']
        || ($payment['refunded_amount']['currency'] ?? null) !== 'RUB'
        || linka_nko_campaign_money($payment['refunded_amount']['value'] ?? null) === null
        || linka_nko_campaign_money($payment['refunded_amount']['value']) < linka_nko_campaign_money($refund['amount']['value'])) {
        return false;
    }
    $result = linka_nko_campaign_payment_route($payment, null);
    if ($result === null && function_exists('linka_newyear_capture_financials')) {
        return linka_newyear_capture_financials($payment);
    }
    return $result === null || $result;
}

/** Only recover local unresolved rows, never replay the provider's historical ledger. */
function linka_nko_campaign_recover_missing_ids(int $deadline, int &$processed): bool
{
    global $wpdb;
    $table = linka_nko_donation_tables()['payments'];
    $unresolved = $wpdb->get_var("SELECT 1 FROM {$table} WHERE campaign_id IS NOT NULL AND anonymized_at IS NULL
        AND (yookassa_payment_id IS NULL OR yookassa_payment_id = '') AND (campaign_test IS NULL OR campaign_test = 0)
        AND status IN ('pending','waiting_for_capture','succeeded') LIMIT 1");
    if ($wpdb->last_error !== '') {
        return false;
    }
    if (!$unresolved) {
        return true;
    }
    $cursor = (string) get_option('linka_nko_campaign_recovery_cursor', '');
    $page = linka_nko_campaign_api_get('payments?limit=100' . ($cursor !== '' ? '&cursor=' . rawurlencode($cursor) : ''), $deadline);
    if ($page === null || !is_array($page['items'] ?? null)) {
        return false;
    }
    $ok = true;
    foreach ($page['items'] as $payment) {
        if (hrtime(true) >= $deadline) {
            return false; // Retry this page rather than skip its unvisited items.
        }
        if (!is_array($payment) || ($payment['test'] ?? null) !== false
            || ($payment['metadata']['site'] ?? null) !== home_url('/')
            || !linka_nko_campaign_positive_int($payment['metadata']['campaign_id'] ?? null)
            || !($id = linka_nko_campaign_positive_int($payment['metadata']['local_payment_id'] ?? null))) {
            continue;
        }
        $local = linka_nko_get_payment_by_id($id);
        if ($wpdb->last_error !== '') {
            $ok = false;
            continue;
        }
        if (!$local || empty($local->campaign_id) || !empty($local->anonymized_at)
            || (string) $local->yookassa_payment_id !== '' || (string) $local->campaign_test === '1'
            || in_array((string) $local->status, ['failed', 'canceled'], true)) {
            continue;
        }
        if (linka_nko_campaign_sync_payment($payment, $local, true)) {
            $processed++;
        } else {
            $ok = false;
        }
    }
    // Advance despite a failed match: unresolved rows retry on the next full rotation.
    $next = linka_nko_scalar_string($page['next_cursor'] ?? '');
    update_option('linka_nko_campaign_recovery_cursor', $next, false);
    return get_option('linka_nko_campaign_recovery_cursor', null) === $next && $ok;
}

/** Recovery runs first so slow known payments cannot starve missing provider IDs. */
function linka_nko_campaign_reconcile(?int $deadline = null)
{
    global $wpdb;
    $deadline = min($deadline ?? PHP_INT_MAX, hrtime(true) + 120000000000);
    if (!linka_nko_campaign_payment_schema_ready()) {
        return new WP_Error('campaign_schema', 'Campaign payment schema unavailable.');
    }
    $processed = 0;
    $ok = hrtime(true) < $deadline && linka_nko_campaign_recover_missing_ids($deadline, $processed);
    $table = linka_nko_donation_tables()['payments'];
    $after_id = max(0, (int) get_option('linka_nko_campaign_payment_cursor', 0));
    $filter = "campaign_id IS NOT NULL AND anonymized_at IS NULL AND (campaign_test IS NULL OR campaign_test = 0)
        AND yookassa_payment_id IS NOT NULL AND yookassa_payment_id <> ''";
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE {$filter} AND id > %d ORDER BY id ASC LIMIT 20", $after_id));
    if (is_array($rows) && $rows === [] && $after_id > 0 && $wpdb->last_error === '') {
        $rows = $wpdb->get_results("SELECT * FROM {$table} WHERE {$filter} ORDER BY id ASC LIMIT 20");
    }
    if (!is_array($rows) || $wpdb->last_error !== '') {
        return new WP_Error('campaign_read', 'Campaign payment query failed.');
    }
    $visited = null;
    foreach ($rows as $local) {
        if ($deadline - hrtime(true) < 1000000000) {
            $ok = false;
            break;
        }
        $visited = (int) $local->id;
        $payment = linka_nko_campaign_api_get('payments/' . rawurlencode((string) $local->yookassa_payment_id), $deadline);
        if ($payment === null || ($payment['id'] ?? null) !== (string) $local->yookassa_payment_id
            || hrtime(true) >= $deadline || !linka_nko_campaign_sync_payment($payment, $local)) {
            $ok = false;
        } else {
            $processed++;
        }
    }
    if ($visited !== null) {
        update_option('linka_nko_campaign_payment_cursor', $visited, false);
        $ok = (int) get_option('linka_nko_campaign_payment_cursor', -1) === $visited && $ok;
    }
    return !$ok || hrtime(true) >= $deadline ? new WP_Error('campaign_sync', 'Campaign reconciliation incomplete.')
        : ['payments_synced' => true, 'campaign_payments_processed' => $processed];
}
