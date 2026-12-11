<?php
/** Native financial fixtures; refuse every database except the dedicated hosted CI one. */
if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci'
    || getenv('WORDPRESS_DB_USER') !== 'campaign_test'
    || getenv('WORDPRESS_DB_HOST') !== '127.0.0.1:33306') {
    throw new RuntimeException('An isolated New Year financial test database is required.');
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
$_SERVER['HTTP_HOST'] = 'campaigns.test';
require '/var/www/html/wp-load.php';
if (DB_NAME !== 'campaigns_ci' || DB_USER !== 'campaign_test' || DB_HOST !== '127.0.0.1:33306') {
    throw new RuntimeException('WordPress must use the isolated financial test database.');
}

function ny_fin_check(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

$tables = linka_nko_donation_tables();
$attribution = linka_newyear_tables()['attribution'];
$payment_ids = [];
$subscription_ids = [];
$saved_options = [];
foreach (['linka_newyear_settings', 'linka_newyear_financial_cursor'] as $name) {
    $saved_options[$name] = get_option($name, null);
}
$saved_environment = [];
foreach (['YOOKASSA_SHOP_ID', 'YOOKASSA_SECRET_KEY'] as $name) {
    $saved_environment[$name] = getenv($name);
}
putenv('YOOKASSA_SHOP_ID=ci-newyear-shop');
putenv('YOOKASSA_SECRET_KEY=ci-not-a-real-key');
$receipts = [];
$refund_receipts = [];
$requests = [];
$mail_count = 0;
$post_receipt = null;
$throw_provider = null;
$http_fake = static function ($pre, array $args, string $url)
    use (&$receipts, &$refund_receipts, &$requests, &$post_receipt, &$throw_provider) {
    $requests[] = [$args['method'] ?? '', $url];
    if ($throw_provider !== null && $url === 'https://api.yookassa.ru/v3/payments/' . $throw_provider) {
        throw new RuntimeException('Synthetic transport exception.');
    }
    if ($post_receipt !== null && ($args['method'] ?? '') === 'POST'
        && $url === 'https://api.yookassa.ru/v3/payments') {
        $payload = json_decode($args['body'] ?? '', true);
        ny_fin_check(($payload['metadata']['local_payment_id'] ?? null)
            === $post_receipt['metadata']['local_payment_id'], 'Unexpected synthetic charge payload.');
        return ['headers' => [], 'response' => ['code' => 200], 'body' => wp_json_encode($post_receipt)];
    }
    if (($args['method'] ?? '') === 'GET'
        && preg_match('~^https://api\.yookassa\.ru/v3/refunds/(ci-refund-[0-9]+)$~D', $url, $refund_match)
        && isset($refund_receipts[$refund_match[1]])) {
        return ['headers' => [], 'response' => ['code' => 200],
            'body' => wp_json_encode($refund_receipts[$refund_match[1]])];
    }
    if (($args['method'] ?? '') !== 'GET'
        || !preg_match('~^https://api\.yookassa\.ru/v3/payments/(ci-net-[0-9]+)$~D', $url, $match)
        || !isset($receipts[$match[1]])) {
        return new WP_Error('ci_external_blocked', 'Unexpected external request blocked.');
    }
    return ['headers' => [], 'response' => ['code' => 200],
        'body' => wp_json_encode($receipts[$match[1]])];
};
$mail_fake = static function () use (&$mail_count) {
    $mail_count++;
    return true;
};
add_filter('pre_http_request', $http_fake, PHP_INT_MAX, 3);
add_filter('pre_wp_mail', $mail_fake);
$query_fault = null;
$other_db = null;
$lock_name = 'linka_newyear_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 40);

try {
    ny_fin_check(get_option('linka_newyear_installed') === '1' && linka_newyear_financial_fields_ready(),
        'Existing New Year and payment schemas must be installed by CI first.');
    $baseline = linka_newyear_totals();
    ny_fin_check(is_array($baseline), 'Initial financial read failed.');
    $base = (int) $baseline['collected_kopeks'];
    $new_payment = static function (?string $source = 'newyear-2026', ?int $subscription = null, array $fields = [])
        use (&$payment_ids, $tables, $attribution, $wpdb): int {
        $id = linka_nko_insert_payment(1000, 'Synthetic net fixture', 'net@example.test',
            $subscription === null ? 'one_time' : 'monthly', $subscription, '', array_replace([
                'status' => 'succeeded', 'offer_version' => '2026-12-04',
                'consent_version' => 'synthetic-old-consent',
                'privacy_version' => 'synthetic-old-privacy',
                'offer_accepted_at' => '2026-12-04 01:02:03',
                'consent_at' => '2026-12-04 01:02:04',
                'paid_at' => '2026-12-04 01:02:05',
            ], $fields));
        ny_fin_check(is_int($id), 'Fixture insert failed.');
        $payment_ids[] = $id;
        ny_fin_check($wpdb->update($tables['payments'], ['yookassa_payment_id' => 'ci-net-' . $id], ['id' => $id]) !== false,
            'Fixture provider ID failed.');
        if ($source !== null) {
            ny_fin_check($wpdb->insert($attribution, ['payment_id' => $id, 'subscription_id' => $subscription,
                'source' => $source, 'utm' => '{}', 'created_at' => '2026-12-04 01:02:03']) === 1,
                'Fixture attribution failed.');
        }
        return $id;
    };
    $receipt = static function (int $id, ?string $income = '960.17', ?string $refund = '0.00'): array {
        $body = ['id' => 'ci-net-' . $id, 'status' => 'succeeded', 'paid' => true, 'test' => false,
            'amount' => ['value' => '1000.00', 'currency' => 'RUB'],
            'recipient' => ['account_id' => 'ci-newyear-shop'],
            'metadata' => ['local_payment_id' => (string) $id, 'site' => home_url('/'),
                'purpose' => 'statutory_voluntary_donation']];
        if ($income !== null) {
            $body['income_amount'] = ['value' => $income, 'currency' => 'RUB'];
        }
        if ($refund !== null) {
            $body['refunded_amount'] = ['value' => $refund, 'currency' => 'RUB'];
        }
        return $body;
    };
    $expect_total = static function (int $delta, ?bool $pending = null) use ($base): void {
        $total = linka_newyear_totals();
        ny_fin_check(is_array($total) && $total['collected_kopeks'] === (string) ($base + $delta),
            'NET must be exact integer cents with each payment counted once.');
        if ($pending !== null) {
            ny_fin_check($total['pending_income'] === $pending, 'Unexpected pending commission flag.');
        }
    };
    $one = $new_payment();
    $subscription = linka_nko_insert_subscription(1000, 'Synthetic net fixture', 'net@example.test');
    ny_fin_check(is_int($subscription), 'Subscription fixture failed.');
    $subscription_ids[] = $subscription;
    $parent = $new_payment('newyear-2026', $subscription);
    update_option('linka_newyear_settings', ['seasonal' => false], false);
    $child = $new_payment(null, $subscription);
    // A later contradictory attribution must never replace the original monthly source.
    $later = $new_payment('evergreen', $subscription);
    $evergreen = $new_payment('evergreen');
    $evergreen_subscription = linka_nko_insert_subscription(1000, 'Synthetic evergreen fixture', 'evergreen-net@example.test');
    ny_fin_check(is_int($evergreen_subscription), 'Evergreen subscription fixture failed.');
    $subscription_ids[] = $evergreen_subscription;
    $evergreen_monthly = [
        $new_payment('evergreen', $evergreen_subscription),
        $new_payment('newyear-2026', $evergreen_subscription),
        $new_payment(null, $evergreen_subscription),
    ];
    $target = $new_payment('newyear-2026', null, ['campaign_id' => 987654321]);
    $test = $new_payment();
    $unknown = $new_payment();
    $unknown_test = $new_payment('newyear-2026', null, ['campaign_income_kopeks' => 96017]);
    $zero = $new_payment();
    $clamped = $new_payment();
    $excluded = [];
    foreach (['pending', 'canceled', 'failed'] as $status) {
        $excluded[] = $new_payment('newyear-2026', null, ['status' => $status]);
    }
    $expect_total(0, true);
    $snapshot = (array) linka_nko_get_payment_by_id($one);
    $subscription_snapshot = linka_nko_get_subscription_by_id($subscription);
    $outbox_before = $wpdb->get_results("SELECT * FROM {$tables['fundraising_outbox']} ORDER BY id", ARRAY_A);
    ny_fin_check(linka_newyear_capture_financials($receipt($one)), 'Valid onetime capture failed.');
    $financial_fields = array_flip(['campaign_income_kopeks', 'campaign_refunded_kopeks', 'campaign_test', 'campaign_reconciled_at']);
    ny_fin_check(array_diff_key((array) linka_nko_get_payment_by_id($one), $financial_fields)
        === array_diff_key($snapshot, $financial_fields), 'Capture changed a non-financial field or old acceptance.');
    foreach ([$parent, $child, $later] as $id) {
        ny_fin_check(linka_newyear_attribution($id)->source === 'newyear-2026'
            && linka_newyear_capture_financials($receipt($id)), 'Monthly original attribution was lost after season switch.');
    }
    foreach (array_merge([$evergreen, $target], $evergreen_monthly) as $id) {
        $before = linka_nko_get_payment_by_id($id);
        ny_fin_check(linka_newyear_capture_financials($receipt($id))
            && linka_nko_get_payment_by_id($id) == $before, 'Other sources must be untouched no-ops.');
    }
    $body = $receipt($test);
    $body['test'] = true;
    ny_fin_check(linka_newyear_capture_financials($body), 'Verified test receipt failed.');
    ny_fin_check(linka_newyear_capture_financials($receipt($unknown, null)), 'Missing income must stay unknown.');
    ny_fin_check(linka_newyear_capture_financials($receipt($zero, '0.00')), 'Known zero income failed.');
    ny_fin_check(linka_newyear_capture_financials($receipt($clamped, '960.17', '1000.00')), 'Full refund failed.');
    foreach ($excluded as $id) {
        ny_fin_check(linka_newyear_capture_financials($receipt($id)), 'Financial capture must not rewrite a local non-success.');
        ny_fin_check(linka_nko_get_payment_by_id($id)->status !== 'succeeded', 'Capture promoted a canonical status.');
    }
    $expect_total(4 * 96017, true);
    ny_fin_check(linka_newyear_totals()['checked_at'] !== null, 'Successful captures must expose UTC check time.');
    ny_fin_check(linka_newyear_capture_financials($receipt($one, '960.17', '100.03')), 'Partial refund failed.');
    ny_fin_check(linka_newyear_capture_financials($receipt($one, '960.17', '0.00'))
        && linka_newyear_capture_financials($receipt($one, null, null)), 'Duplicate/out-of-order receipt failed.');
    $expect_total(4 * 96017 - 10003, true);
    $good = $receipt($one, '960.17', '100.03');
    $bad_receipts = [];
    foreach ([
        ['test', 0], ['test', true], ['paid', 1], ['paid', false], ['status', 'failed'], ['id', 'different-provider'],
    ] as [$field, $value]) {
        $bad = $good;
        $bad[$field] = $value;
        $bad_receipts[] = $bad;
    }
    foreach ([
        ['metadata', 'local_payment_id', (string) $parent],
        ['metadata', 'local_payment_id', (float) $one],
        ['metadata', 'site', 'https://other.example/'],
        ['metadata', 'purpose', 'other'],
        ['metadata', 'campaign_id', '123'],
        ['recipient', 'account_id', 'other-shop'],
        ['amount', 'currency', 'USD'], ['amount', 'value', '999.99'],
        ['amount', 'value', 1000], ['income_amount', 'value', '960.18'],
        ['income_amount', 'value', '1000.01'], ['income_amount', 'currency', 'USD'],
        ['income_amount', 'value', 960.17], ['refunded_amount', 'value', '-1.00'],
        ['refunded_amount', 'value', '1000.01'], ['refunded_amount', 'currency', 'USD'],
    ] as [$field, $key, $value]) {
        $bad = $good;
        $bad[$field][$key] = $value;
        $bad_receipts[] = $bad;
    }
    foreach (['income_amount', 'refunded_amount', 'metadata', 'recipient', 'amount'] as $field) {
        $bad = $good;
        $bad[$field] = null;
        $bad_receipts[] = $bad;
    }
    foreach ($bad_receipts as $bad) {
        $before = linka_nko_get_payment_by_id($one);
        $before_parent = linka_nko_get_payment_by_id($parent);
        ny_fin_check(linka_newyear_capture_financials($bad) === false, 'Invalid binding/type/conflicting fact was accepted.');
        ny_fin_check(linka_nko_get_payment_by_id($one) == $before
            && linka_nko_get_payment_by_id($parent) == $before_parent, 'Rejected receipt changed financial facts.');
    }
    foreach (['update', 'commit', 'exception'] as $failure) {
        $before = linka_nko_get_payment_by_id($one);
        $query_fault = static function (string $sql) use ($failure, $tables): string {
            if (($failure === 'commit' && $sql === 'COMMIT')
                || ($failure !== 'commit' && str_starts_with($sql, "UPDATE `{$tables['payments']}`"))) {
                if ($failure === 'exception') {
                    throw new RuntimeException('Synthetic adapter exception.');
                }
                return 'INVALID CI SQL';
            }
            return $sql;
        };
        add_filter('query', $query_fault);
        $ok = linka_newyear_capture_financials($receipt($one, '960.17', '200.00'));
        remove_filter('query', $query_fault);
        $query_fault = null;
        ny_fin_check($ok === false && linka_nko_get_payment_by_id($one) == $before,
            'Write/commit/adapter failure must return false and roll back all four fields.');
    }
    $query_fault = static fn(string $sql): string => str_contains($sql, 'AS collected') ? 'INVALID CI SQL' : $sql;
    add_filter('query', $query_fault);
    ny_fin_check(is_wp_error(linka_newyear_totals()), 'Read errors must never become zero totals.');
    remove_filter('query', $query_fault);
    $query_fault = null;
    ny_fin_check($wpdb->update($tables['payments'], ['campaign_income_kopeks' => (string) PHP_INT_MAX], ['id' => $zero]) !== false,
        'Overflow fixture failed.');
    ny_fin_check(is_wp_error(linka_newyear_totals()), 'SUM overflow must fail closed.');
    $wpdb->update($tables['payments'], ['campaign_income_kopeks' => 0], ['id' => $zero]);
    ny_fin_check(linka_nko_get_subscription_by_id($subscription) == $subscription_snapshot
        && $wpdb->get_results("SELECT * FROM {$tables['fundraising_outbox']} ORDER BY id", ARRAY_A) === $outbox_before
        && $mail_count === 0 && $requests === [], 'Financial reads/capture must not touch subscription, outbox, mail or API.');

    foreach ($payment_ids as $id) {
        $receipts['ci-net-' . $id] = $receipt($id, $id === $zero ? '0.00' : '960.17');
    }
    // More than one batch proves the independent cursor and bounded round-robin.
    for ($i = 0; $i < 23; $i++) {
        $id = $new_payment();
        $receipts['ci-net-' . $id] = $receipt($id);
    }
    $canonical_before = [];
    foreach ($payment_ids as $id) {
        $canonical_before[$id] = array_diff_key((array) linka_nko_get_payment_by_id($id), $financial_fields);
    }
    $outbox_before_reconcile = $wpdb->get_results("SELECT * FROM {$tables['fundraising_outbox']} ORDER BY id", ARRAY_A);
    update_option('linka_newyear_financial_cursor', 0, false);
    $cursor_before = linka_newyear_financial_cursor();
    $calls_before = count($requests);
    ny_fin_check(is_wp_error(linka_newyear_reconcile(hrtime(true) - 1))
        && count($requests) === $calls_before && linka_newyear_financial_cursor() === $cursor_before,
        'Expired deadline must do no provider work and preserve the cursor.');
    $other_db = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    ny_fin_check((string) $other_db->get_var($other_db->prepare('SELECT GET_LOCK(%s, 0)', $lock_name)) === '1',
        'Second-session lock fixture failed.');
    $busy = linka_newyear_reconcile();
    ny_fin_check(is_array($busy) && ($busy['busy'] ?? false) && count($requests) === $calls_before,
        'Busy reconciler must skip all work.');
    $other_db->get_var($other_db->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
    $other_db->close();
    $other_db = null;

    // First row fails validation, but the cursor must advance through all 20 visited rows.
    $receipts['ci-net-' . $one]['recipient']['account_id'] = 'wrong-shop';
    $result = linka_newyear_reconcile();
    ny_fin_check(is_wp_error($result) && count($requests) - $calls_before === 20
        && linka_newyear_financial_cursor() > $one, 'A failed first receipt must not starve the batch.');
    $first_cursor = linka_newyear_financial_cursor();
    $result = linka_newyear_reconcile();
    ny_fin_check(is_array($result) && $result['newyear_payments_processed'] > 0
        && $result['newyear_payments_processed'] <= 20 && linka_newyear_financial_cursor() > $first_cursor,
        'Next reconciliation must continue after the saved cursor.');
    $receipts['ci-net-' . $one] = $good;
    $calls_before = count($requests);
    $result = linka_newyear_reconcile();
    ny_fin_check(is_array($result) && count($requests) - $calls_before === 20
        && $requests[$calls_before][1] === 'https://api.yookassa.ru/v3/payments/ci-net-' . $one,
        'End of ledger must wrap to retry failed rows.');
    $forbidden = array_merge([$evergreen, $target, $test], $evergreen_monthly, $excluded);
    foreach ($requests as [$method, $url]) {
        ny_fin_check($method === 'GET', 'Reconciler attempted a provider mutation.');
        foreach ($forbidden as $id) {
            ny_fin_check($url !== 'https://api.yookassa.ru/v3/payments/ci-net-' . $id,
                'Reconciler visited an excluded source/status/test.');
        }
    }
    update_option('linka_newyear_financial_cursor', 0, false);
    $throw_provider = 'ci-net-' . $one;
    $calls_before = count($requests);
    ny_fin_check(is_wp_error(linka_newyear_reconcile()) && count($requests) - $calls_before === 20
        && linka_newyear_financial_cursor() > $one, 'Transport exceptions must not strand the cursor on a bad row.');
    $throw_provider = null;
    update_option('linka_newyear_financial_cursor', 0, false);
    $query_fault = static function (string $sql) use ($wpdb): string {
        return str_starts_with($sql, "UPDATE `{$wpdb->options}`")
            && str_contains($sql, 'linka_newyear_financial_cursor') ? 'INVALID CI SQL' : $sql;
    };
    add_filter('query', $query_fault);
    ny_fin_check(is_wp_error(linka_newyear_reconcile()), 'Cursor write failure must report an error.');
    remove_filter('query', $query_fault);
    $query_fault = null;
    foreach (['fields', 'scope', 'cursor'] as $failure) {
        $query_fault = static function (string $sql) use ($failure): string {
            $fail = ($failure === 'fields' && str_starts_with($sql, 'SELECT campaign_income_kopeks,'))
                || ($failure === 'scope' && str_starts_with($sql, 'SELECT p.id, p.yookassa_payment_id'))
                || ($failure === 'cursor' && str_starts_with($sql, 'SELECT option_value FROM')
                    && str_contains($sql, 'linka_newyear_financial_cursor'));
            return $fail ? 'INVALID CI SQL' : $sql;
        };
        add_filter('query', $query_fault);
        ny_fin_check(is_wp_error(linka_newyear_reconcile()), 'Schema/scope/cursor SQL failure must return WP_Error.');
        remove_filter('query', $query_fault);
        $query_fault = null;
        ny_fin_check((string) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lock_name)) === '1',
            'Read/schema failure leaked the reconciliation lock.');
    }
    ny_fin_check((string) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lock_name)) === '1',
        'Reconciliation must release its lock after errors.');
    ny_fin_check($mail_count === 0 && linka_nko_get_subscription_by_id($subscription) == $subscription_snapshot,
        'Financial reconciliation must never send mail or change subscriptions.');
    foreach ($canonical_before as $id => $before) {
        ny_fin_check(array_diff_key((array) linka_nko_get_payment_by_id($id), $financial_fields) === $before,
            'Reconciliation changed canonical status, acceptance or another non-financial field.');
    }
    ny_fin_check($wpdb->get_results("SELECT * FROM {$tables['fundraising_outbox']} ORDER BY id", ARRAY_A)
        === $outbox_before_reconcile, 'Reconciliation changed the outbox.');

    // Observe committed canonical state from a different connection before the capture starts.
    $other_db = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    $verified = $new_payment('newyear-2026', null, [
        'status' => 'pending', 'paid_at' => null, 'thank_you_email_sent_at' => '2026-12-04 01:02:06',
    ]);
    $events = [];
    $query_fault = static function (string $sql) use (&$events, $other_db, $tables, $verified): string {
        if (in_array($sql, ['START TRANSACTION', 'COMMIT', 'ROLLBACK'], true)) {
            $events[] = $sql;
            if ($sql === 'START TRANSACTION' && count($events) === 3) {
                $row = $other_db->get_row($other_db->prepare(
                    "SELECT status, campaign_income_kopeks FROM {$tables['payments']} WHERE id = %d", $verified));
                ny_fin_check($row !== null && $row->status === 'succeeded' && $row->campaign_income_kopeks === null,
                    'Verified wrapper must commit canonical state before opening the financial transaction.');
            }
        }
        return $sql;
    };
    add_filter('query', $query_fault);
    $verified_ok = linka_nko_sync_verified_payment_from_yookassa($receipt($verified), $verified);
    remove_filter('query', $query_fault);
    $query_fault = null;
    ny_fin_check($verified_ok && $events === ['START TRANSACTION', 'COMMIT', 'START TRANSACTION', 'COMMIT']
        && (string) linka_nko_get_payment_by_id($verified)->campaign_income_kopeks === '96017',
        'Verified wrapper must capture in an independent post-COMMIT transaction.');

    $rolled = $new_payment('newyear-2026', null, [
        'status' => 'pending', 'paid_at' => null, 'thank_you_email_sent_at' => '2026-12-04 01:02:06',
    ]);
    $query_fault = static fn(string $sql): string => $sql === 'COMMIT' ? 'INVALID CI SQL' : $sql;
    add_filter('query', $query_fault);
    $suppressed = $wpdb->suppress_errors(true);
    $rolled_ok = linka_nko_sync_verified_payment_from_yookassa($receipt($rolled), $rolled);
    $wpdb->suppress_errors($suppressed);
    remove_filter('query', $query_fault);
    $query_fault = null;
    $row = linka_nko_get_payment_by_id($rolled);
    ny_fin_check(!$rolled_ok && $row->status === 'pending' && $row->campaign_income_kopeks === null,
        'Failed canonical COMMIT must not invoke capture or persist financial facts.');

    $metric_failed = $new_payment('newyear-2026', null, [
        'status' => 'pending', 'paid_at' => null, 'thank_you_email_sent_at' => '2026-12-04 01:02:06',
    ]);
    $query_fault = static function (string $sql) use ($tables): string {
        if (str_starts_with($sql, "UPDATE `{$tables['payments']}`") && str_contains($sql, '`campaign_income_kopeks`')) {
            throw new RuntimeException('Synthetic metric failure after commit.');
        }
        return $sql;
    };
    add_filter('query', $query_fault);
    $metric_ok = linka_nko_sync_verified_payment_from_yookassa($receipt($metric_failed), $metric_failed);
    remove_filter('query', $query_fault);
    $query_fault = null;
    $row = linka_nko_get_payment_by_id($metric_failed);
    ny_fin_check($metric_ok && $row->status === 'succeeded' && $row->campaign_income_kopeks === null,
        'Optional capture failure must not undo the committed payment or canonical return.');

    $recurring = $new_payment(null, $subscription, ['status' => 'pending', 'paid_at' => null]);
    $claim = wp_generate_uuid4();
    ny_fin_check($wpdb->update($tables['subscriptions'], [
        'status' => 'charging', 'last_payment_id' => $recurring, 'payment_method_id' => 'ci-saved-method',
        'charge_claim_token' => $claim, 'charge_lease_until' => gmdate('Y-m-d H:i:s', time() + 600),
    ], ['id' => $subscription]) !== false, 'Direct recurring claim fixture failed.');
    $post_receipt = $receipt($recurring);
    $post_receipt['payment_method'] = ['id' => 'ci-saved-method', 'saved' => true];
    $events = [];
    $query_fault = static function (string $sql) use (&$events, $other_db, $tables, $recurring): string {
        if (in_array($sql, ['START TRANSACTION', 'COMMIT', 'ROLLBACK'], true)) {
            $events[] = $sql;
            if ($sql === 'START TRANSACTION' && count($events) === 3) {
                $row = $other_db->get_row($other_db->prepare(
                    "SELECT status, campaign_income_kopeks FROM {$tables['payments']} WHERE id = %d", $recurring));
                ny_fin_check($row !== null && $row->status === 'succeeded' && $row->campaign_income_kopeks === null,
                    'Direct recurring canonical state must be committed before financial capture.');
            }
        }
        return $sql;
    };
    add_filter('query', $query_fault);
    $recurring_ok = linka_nko_submit_recurring_payment(linka_nko_get_subscription_by_id($subscription),
        linka_nko_get_payment_by_id($recurring), $claim);
    remove_filter('query', $query_fault);
    $query_fault = null;
    $post_receipt = null;
    ny_fin_check($recurring_ok && $events === ['START TRANSACTION', 'COMMIT', 'START TRANSACTION', 'COMMIT']
        && (string) linka_nko_get_payment_by_id($recurring)->campaign_income_kopeks === '96017'
        && linka_nko_get_subscription_by_id($subscription)->status === 'active' && $mail_count === 0,
        'Direct recurring path must capture only after commit and preserve canonical finalization.');
    $other_db->close();
    $other_db = null;
    $refund_id = 'ci-refund-' . $one;
    $refund_receipts[$refund_id] = ['id' => $refund_id, 'status' => 'succeeded',
        'payment_id' => 'ci-net-' . $one, 'amount' => ['value' => '150.06', 'currency' => 'RUB']];
    $receipts['ci-net-' . $one] = $receipt($one, '960.17', '250.09');
    $before = array_diff_key((array) linka_nko_get_payment_by_id($one), $financial_fields);
    ny_fin_check(linka_nko_campaign_refund_webhook($refund_id)
        && (string) linka_nko_get_payment_by_id($one)->campaign_refunded_kopeks === '25009'
        && array_diff_key((array) linka_nko_get_payment_by_id($one), $financial_fields) === $before,
        'General refund hook must capture verified cumulative refund without canonical changes.');
    echo "New Year financial integration fixtures passed.\n";
} finally {
    if ($query_fault !== null) {
        remove_filter('query', $query_fault);
    }
    if ($other_db !== null) {
        $other_db->get_var($other_db->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        $other_db->close();
    }
    $wpdb->query('ROLLBACK');
    // Delete only IDs created by this fixture; never clear another test's ledger.
    foreach ($payment_ids as $id) {
        $wpdb->delete($attribution, ['payment_id' => $id]);
        foreach (['payment_created', 'payment_succeeded', 'recurring_charge_succeeded'] as $kind) {
            $wpdb->delete($tables['fundraising_outbox'], [
                'event_key' => linka_nko_fundraising_event_key('payment', $id, $kind),
            ]);
        }
        $wpdb->delete($tables['payments'], ['id' => $id]);
    }
    foreach ($subscription_ids as $id) {
        $wpdb->delete($tables['subscriptions'], ['id' => $id]);
    }
    foreach ($saved_options as $name => $value) {
        if ($value === null) {
            delete_option($name);
        } else {
            update_option($name, $value, false);
        }
    }
    foreach ($saved_environment as $name => $value) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
    remove_filter('pre_http_request', $http_fake, PHP_INT_MAX);
    remove_filter('pre_wp_mail', $mail_fake);
}
