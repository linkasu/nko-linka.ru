<?php
/** Financial facts for the original New Year source, not a targeted campaign. */

/** Fixed scope shared by the read-only total and the financial reconciler. */
function linka_newyear_financial_scope(): string
{
    $payments = linka_nko_donation_tables()['payments'];
    $attribution = linka_newyear_tables()['attribution'];
    return "(p.campaign_id IS NULL OR p.campaign_id = 0) AND p.id IN (
        SELECT a.payment_id FROM {$attribution} a
        INNER JOIN {$payments} original ON original.id = a.payment_id
        WHERE original.subscription_id IS NULL AND a.source = 'newyear-2026'
        UNION
        SELECT child.id FROM {$payments} child
        INNER JOIN {$attribution} a ON a.subscription_id = child.subscription_id
        WHERE child.subscription_id IS NOT NULL AND a.source = 'newyear-2026'
        AND a.payment_id = (
            SELECT MIN(earliest.payment_id) FROM {$attribution} earliest
            WHERE earliest.subscription_id = child.subscription_id
        )
    )";
}

/** Probe existing columns only: never install or migrate on a payment/public path. */
function linka_newyear_financial_fields_ready(): bool
{
    global $wpdb;
    $table = linka_nko_donation_tables()['payments'];
    return $wpdb->query("SELECT campaign_income_kopeks, campaign_refunded_kopeks,
        campaign_test, campaign_reconciled_at FROM {$table} LIMIT 0") !== false
        && $wpdb->last_error === '';
}

/** Called only after the canonical payment transaction has completed. */
function linka_newyear_capture_financials(array $payment): bool
{
    global $wpdb;
    $suppressed = null;
    $started = false;
    $committed = false;
    try {
        $suppressed = $wpdb->suppress_errors(true);
        $id = linka_nko_campaign_positive_int($payment['metadata']['local_payment_id'] ?? null);
        $provider = $payment['id'] ?? null;
        if (!is_string($provider) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $provider)) {
            return false;
        }
        $local = $id ? linka_nko_get_payment_by_id($id) : linka_nko_get_payment_by_yookassa_id($provider);
        if ($wpdb->last_error !== '') {
            return false;
        }
        if ($local === null) {
            return false;
        }
        if (!empty($local->campaign_id)) {
            return true;
        }
        $source = linka_newyear_attribution((int) $local->id);
        if ($wpdb->last_error !== '') {
            return false;
        }
        if ($source === null || $source->source !== 'newyear-2026') {
            return true;
        }
        if (!linka_newyear_financial_fields_ready() || $wpdb->query('START TRANSACTION') === false) {
            return false;
        }
        $started = true;
        $table = linka_nko_donation_tables()['payments'];
        $local = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d FOR UPDATE", (int) $local->id));
        if ($local === null || $wpdb->last_error !== '' || !empty($local->campaign_id)) {
            return false;
        }
        $source = linka_newyear_attribution((int) $local->id);
        if ($wpdb->last_error !== '' || $source === null || $source->source !== 'newyear-2026') {
            return false;
        }
        $meta = $payment['metadata'] ?? null;
        $gross = linka_nko_campaign_money((string) $local->amount_value);
        $shop = trim((string) getenv('YOOKASSA_SHOP_ID'));
        if (!is_array($meta) || $id !== (int) $local->id
            || (string) $local->yookassa_payment_id !== $provider
            || ($meta['purpose'] ?? null) !== 'statutory_voluntary_donation'
            || ($meta['site'] ?? null) !== home_url('/')
            || isset($meta['campaign_id'])
            || $shop === '' || ($payment['recipient']['account_id'] ?? null) !== $shop
            || !is_bool($payment['test'] ?? null)
            || ($payment['amount']['currency'] ?? null) !== 'RUB'
            || (string) $local->currency !== 'RUB' || $gross === null || $gross <= 0
            || linka_nko_campaign_money($payment['amount']['value'] ?? null) !== $gross
            || !in_array($payment['status'] ?? null, ['pending', 'waiting_for_capture', 'succeeded', 'canceled'], true)
            || (($payment['status'] ?? null) === 'succeeded' && ($payment['paid'] ?? null) !== true)) {
            return false;
        }
        $income = $local->campaign_income_kopeks === null ? null : (int) $local->campaign_income_kopeks;
        if (array_key_exists('income_amount', $payment)) {
            if (($payment['income_amount']['currency'] ?? null) !== 'RUB'
                || ($verified = linka_nko_campaign_money($payment['income_amount']['value'] ?? null)) === null
                || $verified > $gross || ($income !== null && $income !== $verified)) {
                return false;
            }
            if ($payment['status'] === 'succeeded') {
                $income = $verified;
            }
        }
        $refunded = (int) $local->campaign_refunded_kopeks;
        if (array_key_exists('refunded_amount', $payment)) {
            if (($payment['refunded_amount']['currency'] ?? null) !== 'RUB'
                || ($verified = linka_nko_campaign_money($payment['refunded_amount']['value'] ?? null)) === null
                || $verified > $gross) {
                return false;
            }
            $refunded = max($refunded, $verified);
        }
        $test = $payment['test'] ? 1 : 0;
        if ($local->campaign_test !== null && (int) $local->campaign_test !== $test) {
            return false;
        }
        if ($wpdb->update($table, [
            'campaign_income_kopeks' => $income,
            'campaign_refunded_kopeks' => $refunded,
            'campaign_test' => $test,
            'campaign_reconciled_at' => linka_nko_utc_now(),
        ], ['id' => (int) $local->id]) === false) {
            return false;
        }
        $committed = $wpdb->query('COMMIT') !== false;
        return $committed;
    } catch (Throwable $error) {
        return false;
    } finally {
        try {
            if ($started && !$committed) {
                $wpdb->query('ROLLBACK');
            }
        } catch (Throwable $error) {
            // A metric callback must never interrupt canonical payment finalization.
        }
        try {
            if ($suppressed !== null) {
                $wpdb->suppress_errors($suppressed);
            }
        } catch (Throwable $error) {
            // Preserve the callback's boolean contract even when the DB adapter fails.
        }
    }
}

/** Local, exact NET only. Unknown commission/test never becomes estimated income. */
function linka_newyear_totals()
{
    global $wpdb;
    $suppressed = $wpdb->suppress_errors(true);
    try {
        if (!linka_newyear_financial_fields_ready() || get_option('linka_newyear_installed') !== '1') {
            return new WP_Error('newyear_schema', 'New Year financial ledger unavailable.');
        }
        $table = linka_nko_donation_tables()['payments'];
        $scope = linka_newyear_financial_scope();
        $row = $wpdb->get_row("SELECT
            COALESCE(SUM(CASE WHEN p.campaign_test = 0 AND p.campaign_income_kopeks IS NOT NULL
                THEN GREATEST(0, CAST(p.campaign_income_kopeks AS DECIMAL(30,0))
                    - CAST(p.campaign_refunded_kopeks AS DECIMAL(30,0))) ELSE 0 END), 0) AS collected,
            COALESCE(MAX(CASE WHEN p.campaign_test IS NULL
                OR (p.campaign_test = 0 AND p.campaign_income_kopeks IS NULL) THEN 1 ELSE 0 END), 0) AS pending,
            MAX(p.campaign_reconciled_at) AS checked_at
            FROM {$table} p WHERE {$scope} AND p.status = 'succeeded'
            AND (p.campaign_test IS NULL OR p.campaign_test = 0)");
        if ($row === null || $wpdb->last_error !== '') {
            return new WP_Error('newyear_read', 'New Year total query failed.');
        }
        $total = (string) $row->collected;
        $limit = (string) PHP_INT_MAX;
        if (!preg_match('/^(0|[1-9][0-9]*)$/D', $total)
            || strlen($total) > strlen($limit)
            || (strlen($total) === strlen($limit) && strcmp($total, $limit) > 0)) {
            return new WP_Error('newyear_overflow', 'New Year total exceeds the supported range.');
        }
        return ['collected_kopeks' => $total, 'pending_income' => (bool) $row->pending,
            'checked_at' => $row->checked_at === null ? null : (string) $row->checked_at];
    } catch (Throwable $error) {
        return new WP_Error('newyear_read', 'New Year total query failed.');
    } finally {
        $wpdb->suppress_errors($suppressed);
    }
}

/** Read cursor from SQL rather than trusting a possibly stale option cache. */
function linka_newyear_financial_cursor()
{
    global $wpdb;
    $row = $wpdb->get_row("SELECT option_value FROM {$wpdb->options}
        WHERE option_name = 'linka_newyear_financial_cursor'");
    if ($wpdb->last_error !== '') {
        return new WP_Error('newyear_cursor', 'New Year cursor read failed.');
    }
    if ($row === null) {
        return 0;
    }
    $value = (string) $row->option_value;
    if ($value !== '0' && linka_nko_campaign_positive_int($value) === null) {
        return new WP_Error('newyear_cursor', 'Invalid New Year cursor.');
    }
    return (int) $value;
}

/** GET-only financial refresh: no canonical sync, charges, outbox or email. */
function linka_newyear_reconcile(?int $deadline = null)
{
    global $wpdb;
    $deadline = min($deadline ?? PHP_INT_MAX, hrtime(true) + 45000000000);
    $suppressed = $wpdb->suppress_errors(true);
    $lock = 'linka_newyear_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 40);
    $locked = false;
    try {
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock));
        if ($wpdb->last_error !== '' || $acquired === null) {
            return new WP_Error('newyear_lock', 'New Year reconciliation lock unavailable.');
        }
        if ((string) $acquired === '0') {
            return ['payments_synced' => true, 'newyear_payments_processed' => 0, 'busy' => true];
        }
        $locked = true;
        if (!linka_newyear_financial_fields_ready() || get_option('linka_newyear_installed') !== '1') {
            return new WP_Error('newyear_schema', 'New Year financial ledger unavailable.');
        }
        $cursor = linka_newyear_financial_cursor();
        if (is_wp_error($cursor)) {
            return $cursor;
        }
        $table = linka_nko_donation_tables()['payments'];
        $scope = linka_newyear_financial_scope();
        $filter = "{$scope} AND p.status = 'succeeded'
            AND (p.campaign_test IS NULL OR p.campaign_test = 0)
            AND p.yookassa_payment_id IS NOT NULL AND p.yookassa_payment_id <> ''";
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.id, p.yookassa_payment_id FROM {$table} p WHERE {$filter}
            AND p.id > %d ORDER BY p.id ASC LIMIT 20", $cursor
        ));
        if (is_array($rows) && $rows === [] && $cursor > 0 && $wpdb->last_error === '') {
            $rows = $wpdb->get_results("SELECT p.id, p.yookassa_payment_id FROM {$table} p
                WHERE {$filter} ORDER BY p.id ASC LIMIT 20");
        }
        if (!is_array($rows) || $wpdb->last_error !== '') {
            return new WP_Error('newyear_read', 'New Year reconciliation query failed.');
        }
        $ok = true;
        $processed = 0;
        foreach ($rows as $local) {
            if ($deadline - hrtime(true) < 1000000000) {
                $ok = false;
                break;
            }
            try {
                $payment = linka_nko_campaign_api_get('payments/' . rawurlencode((string) $local->yookassa_payment_id), $deadline);
                if ($payment === null || ($payment['id'] ?? null) !== (string) $local->yookassa_payment_id
                    || hrtime(true) >= $deadline || !linka_newyear_capture_financials($payment)) {
                    $ok = false;
                } else {
                    $processed++;
                }
            } catch (Throwable $error) {
                $ok = false;
            }
            // Advance even failed receipts so a permanently bad row cannot starve the next one.
            update_option('linka_newyear_financial_cursor', (int) $local->id, false);
            $write_failed = $wpdb->last_error !== '';
            $saved = linka_newyear_financial_cursor();
            if ($write_failed || is_wp_error($saved) || $saved !== (int) $local->id) {
                return new WP_Error('newyear_cursor', 'New Year cursor write failed.');
            }
        }
        return !$ok || hrtime(true) >= $deadline
            ? new WP_Error('newyear_sync', 'New Year reconciliation incomplete.')
            : ['payments_synced' => true, 'newyear_payments_processed' => $processed];
    } catch (Throwable $error) {
        return new WP_Error('newyear_sync', 'New Year reconciliation failed.');
    } finally {
        if ($locked) {
            try {
                $released = $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
                if ($wpdb->last_error !== '' || (string) $released !== '1') {
                    return new WP_Error('newyear_lock', 'New Year reconciliation lock release failed.');
                }
            } catch (Throwable $error) {
                return new WP_Error('newyear_lock', 'New Year reconciliation lock release failed.');
            } finally {
                $wpdb->suppress_errors($suppressed);
            }
        } else {
            $wpdb->suppress_errors($suppressed);
        }
    }
}
