<?php
/**
 * Read-only donation CSV for administrators and explicitly authorized users.
 */
if (!defined('ABSPATH')) {
    exit;
}

// WordPress derives the submenu hook from the already registered parent menu.
add_action('admin_menu', 'linka_nko_register_donations_export_page', 20);
add_action('admin_post_linka_nko_download_donations_export', 'linka_nko_download_donations_export');

function linka_nko_donations_export_allowed(): bool
{
    return current_user_can('manage_options') || current_user_can('export_linka_donations');
}

function linka_nko_register_donations_export_page(): void
{
    if (!linka_nko_donations_export_allowed()) {
        return;
    }
    add_submenu_page(
        'linka-nko-registries',
        'Выгрузка пожертвований с email',
        'Выгрузка с email',
        current_user_can('manage_options') ? 'manage_options' : 'export_linka_donations',
        'linka-nko-donations-export',
        'linka_nko_donations_export_page'
    );
}

function linka_nko_donations_export_page(): void
{
    if (!linka_nko_donations_export_allowed()) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    require_once __DIR__ . '/linka-nko-donations-admin.php';
    $defaults = linka_nko_donations_admin_filters([]);
    ?>
    <div class="wrap">
      <h1>Выгрузка пожертвований с email</h1>
      <p>Одна строка на платёж, все статусы: дата, сумма в рублях, статус, имя и email. Повторные email не объединяются; обезличенные данные не восстанавливаются.</p>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="linka_nko_download_donations_export">
        <?php wp_nonce_field('linka_nko_download_donations_export'); ?>
        <p><label>С даты <input type="date" name="dn_start" value="<?php echo esc_attr($defaults['start']); ?>" required></label></p>
        <p><label>По дату <input type="date" name="dn_end" value="<?php echo esc_attr($defaults['end']); ?>" required></label></p>
        <p>Обе даты включительно, до 366 дней, часовой пояс сайта: <?php echo esc_html(wp_timezone()->getName()); ?>. До 10 000 платежей за одну выгрузку; для большего количества разделите период.</p>
        <?php submit_button('Скачать CSV с email'); ?>
      </form>
      <p><strong>Для подсчёта поступлений учитывайте только статус <code>succeeded</code>.</strong> Остальные статусы не означают получение денег. Суммы до вычета возвратов и комиссии; для сверки используйте ЮKassa и банковскую выписку.</p>
      <p>Успешные платежи отбираются по дате оплаты (если её нет — создания), остальные — по дате создания. Это локальные записи сайта, не банковский отчёт.</p>
      <p>CSV содержит персональные данные: храните его с ограниченным доступом и не публикуйте. Наличие email не означает согласия на рекламную рассылку.</p>
    </div>
    <?php
}

/** @return resource */
function linka_nko_donations_export_csv(array $filters)
{
    if (!linka_nko_donations_export_allowed()) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    require_once __DIR__ . '/linka-nko-donations-admin.php';
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $effective = "CASE WHEN status = 'succeeded' THEN COALESCE(paid_at, created_at) ELSE created_at END";
    $payments = $wpdb->get_results($wpdb->prepare(
        "SELECT id, $effective AS effective_at, amount_value, status, donor_name, donor_email, anonymized_at
         FROM {$tables['payments']} WHERE $effective >= %s AND $effective < %s
         ORDER BY effective_at DESC, id DESC LIMIT 10001",
        $filters['since'], $filters['until']
    ));
    if ($wpdb->last_error !== '' || !is_array($payments)) {
        throw new RuntimeException('Не удалось загрузить платежи. Повторите попытку позже.');
    }
    if (count($payments) > 10000) {
        throw new RuntimeException('Больше 10 000 платежей. Выберите меньший период.', 400);
    }
    $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
    if ($stream === false) {
        throw new RuntimeException('Не удалось подготовить CSV.');
    }
    try {
        if (fwrite($stream, "\xEF\xBB\xBF") !== 3
            || fputcsv($stream, ['Дата', 'Сумма, RUB', 'Статус', 'Имя', 'Email'], ';', '"', '') === false) {
            throw new RuntimeException('Не удалось подготовить CSV.');
        }
        foreach ($payments as $payment) {
            $anonymous = !empty($payment->anonymized_at);
            $values = [
                linka_nko_format_admin_datetime((string) $payment->effective_at),
                str_replace(' ', '', linka_nko_donations_admin_money(linka_nko_donations_admin_kopeks((string) $payment->amount_value))),
                (string) $payment->status,
                $anonymous ? '' : (string) $payment->donor_name,
                $anonymous ? '' : (string) $payment->donor_email,
            ];
            if (fputcsv($stream, array_map('linka_nko_registry_safe_csv_value', $values), ';', '"', '') === false) {
                throw new RuntimeException('Не удалось подготовить CSV.');
            }
        }
        if (!rewind($stream)) {
            throw new RuntimeException('Не удалось подготовить CSV.');
        }
        return $stream;
    } catch (Throwable $error) {
        fclose($stream);
        throw $error;
    }
}

function linka_nko_download_donations_export(): void
{
    if (!linka_nko_donations_export_allowed()) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Скачивание доступно только через форму.', '', ['response' => 405]);
    }
    check_admin_referer('linka_nko_download_donations_export');
    require_once __DIR__ . '/linka-nko-donations-admin.php';
    try {
        $filters = linka_nko_donations_admin_filters([
            'dn_period' => 'custom',
            'dn_start' => $_POST['dn_start'] ?? '',
            'dn_end' => $_POST['dn_end'] ?? '',
        ]);
        $stream = linka_nko_donations_export_csv($filters);
    } catch (InvalidArgumentException $error) {
        wp_die(esc_html($error->getMessage()), '', ['response' => 400]);
    } catch (RuntimeException $error) {
        wp_die(esc_html($error->getMessage()), '', ['response' => $error->getCode() === 400 ? 400 : 500]);
    }
    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="linka-donations-' . $filters['start'] . '-' . $filters['end'] . '.csv"');
    header('X-Content-Type-Options: nosniff');
    fpassthru($stream);
    fclose($stream);
    exit;
}
