<?php
/**
 * Local, read-only donation analytics. No payment API or synchronization.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_enqueue_scripts', 'linka_nko_donations_admin_assets');

function linka_nko_donations_admin_assets(string $hook): void
{
    if ($hook !== 'toplevel_page_linka-nko-donations' || !current_user_can('manage_options')) {
        return;
    }
    $base = plugins_url('linka-nko-donations-admin/', __FILE__);
    wp_enqueue_style('linka-donations-admin', $base . 'admin.css', [], '1');
    wp_enqueue_script('linka-donations-chart', $base . 'chart.umd.min.js', [], '4.5.1', true);
    wp_enqueue_script('linka-donations-admin', $base . 'admin.js', ['linka-donations-chart'], '1', true);
}

function linka_nko_donations_admin_filters(array $input, ?DateTimeImmutable $now = null): array
{
    $values = [];
    foreach (['email' => '', 'status' => '', 'period' => '30', 'start' => '', 'end' => '', 'page' => '1', 'campaign' => ''] as $key => $default) {
        $value = array_key_exists('dn_' . $key, $input) ? $input['dn_' . $key] : $default;
        if (!is_string($value) || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Параметры фильтра должны быть строками.');
        }
        $values[$key] = trim(wp_unslash($value));
    }
    $email_length = preg_match_all('/./us', $values['email']);
    if ($email_length === false || $email_length > 190) {
        throw new InvalidArgumentException('Поиск по email ограничен 190 символами.');
    }
    if (!in_array($values['status'], ['', 'succeeded', 'pending', 'waiting_for_capture', 'failed', 'canceled'], true)) {
        throw new InvalidArgumentException('Неизвестный статус платежа.');
    }
    if (!in_array($values['period'], ['7', '30', '90', 'custom'], true)) {
        throw new InvalidArgumentException('Выберите период 7, 30, 90 дней или произвольный.');
    }
    if (!preg_match('/^[1-9][0-9]{0,8}$/D', $values['page'])) {
        throw new InvalidArgumentException('Некорректный номер страницы.');
    }
    if ($values['campaign'] !== '' && !filter_var($values['campaign'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
        throw new InvalidArgumentException('Укажите положительный ID целевого сбора.');
    }
    $timezone = wp_timezone();
    $today = ($now ?? new DateTimeImmutable('now', $timezone))->setTimezone($timezone)->setTime(0, 0);
    foreach (['start', 'end'] as $key) {
        if ($values[$key] !== '') {
            if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $values[$key]) || substr($values[$key], 0, 4) < '1000') {
                throw new InvalidArgumentException('Укажите существующие даты в формате ГГГГ-ММ-ДД.');
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $values[$key], $timezone);
            if (!$date || $date->format('Y-m-d') !== $values[$key]) {
                throw new InvalidArgumentException('Укажите существующие даты в формате ГГГГ-ММ-ДД.');
            }
        }
    }
    if ($values['period'] === 'custom') {
        if ($values['start'] === '' || $values['end'] === '') {
            throw new InvalidArgumentException('Для произвольного периода укажите обе даты.');
        }
        $start = new DateTimeImmutable($values['start'], $timezone);
        $end = new DateTimeImmutable($values['end'], $timezone);
    } else {
        $end = $today;
        $start = $end->modify('-' . ((int) $values['period'] - 1) . ' days');
    }
    $utc = new DateTimeZone('UTC');
    $calendar_start = new DateTimeImmutable($start->format('Y-m-d'), $utc);
    $calendar_end = new DateTimeImmutable($end->format('Y-m-d'), $utc);
    if ($calendar_start > $calendar_end || (int) $calendar_start->diff($calendar_end)->days >= 366 || $end->format('Y-m-d') === '9999-12-31') {
        throw new InvalidArgumentException('Начало должно быть не позже конца; максимальный период — 366 дней.');
    }
    $days = [];
    // Iterate date labels, not local instants: a skipped midnight must not shift later days to 01:00.
    for ($day = $calendar_start; $day <= $calendar_end; $day = $day->modify('+1 day')) {
        $date = $day->format('Y-m-d');
        $next = $day->modify('+1 day')->format('Y-m-d');
        $days[$date] = [
            (new DateTimeImmutable($date, $timezone))->setTimezone($utc)->format('Y-m-d H:i:s'),
            (new DateTimeImmutable($next, $timezone))->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }
    return array_merge($values, [
        'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'),
        'page' => (int) $values['page'], 'days' => $days,
        'since' => reset($days)[0], 'until' => end($days)[1],
    ]);
}

function linka_nko_donations_admin_money(int $kopeks): string
{
    $rubles = preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', (string) intdiv($kopeks, 100));
    return $rubles . ',' . str_pad((string) ($kopeks % 100), 2, '0', STR_PAD_LEFT);
}

function linka_nko_donations_admin_average(int $total, int $count): int
{
    return $count === 0 ? 0 : intdiv($total, $count) + (int) (($total % $count) >= intdiv($count, 2) + ($count % 2));
}

function linka_nko_donations_admin_kopeks(string $amount): int
{
    // DECIMAL(12,2) stays exact; never pass payment values through a float.
    if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,2}))?$/D', $amount, $parts)) {
        throw new RuntimeException('Некорректная сумма в локальных данных.');
    }
    return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
}

function linka_nko_donations_admin_data(array $filters): array
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $effective = "CASE WHEN status = 'succeeded' THEN COALESCE(paid_at, created_at) ELSE created_at END";
    $where = "$effective >= %s AND $effective < %s";
    $args = [$filters['since'], $filters['until']];
    $campaign_schema = get_option('linka_nko_donation_schema_version') === LINKA_NKO_DONATION_SCHEMA_VERSION;
    if ($filters['email'] !== '') {
        $where .= ' AND donor_email LIKE %s';
        $args[] = '%' . $wpdb->esc_like($filters['email']) . '%';
    }
    if ($filters['status'] !== '') {
        $where .= ' AND status = %s';
        $args[] = $filters['status'];
    }
    if ($filters['campaign'] !== '') {
        if (!$campaign_schema) {
            throw new RuntimeException('Обновляется учёт целевых сборов. Повторите попытку позже.');
        }
        $where .= ' AND campaign_id = %d';
        $args[] = (int) $filters['campaign'];
    }
    $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tables['payments']} WHERE $where", ...$args));
    if ($wpdb->last_error !== '' || $count === null) {
        throw new RuntimeException('Не удалось загрузить локальные платежи. Повторите попытку позже.');
    }
    $pages = max(1, (int) ceil((int) $count / 25));
    $page = min($filters['page'], $pages);
    $campaign_columns = $campaign_schema ? ', campaign_id, campaign_income_kopeks, campaign_refunded_kopeks, campaign_test' : '';
    $payments = $wpdb->get_results($wpdb->prepare(
        "SELECT id, $effective AS effective_at, amount_value, frequency, status, donor_name, donor_email,
            donation_message, yookassa_payment_id, thank_you_email_sent_at, anonymized_at $campaign_columns
         FROM {$tables['payments']} WHERE $where ORDER BY effective_at DESC, id DESC LIMIT 25 OFFSET %d",
        ...array_merge($args, [($page - 1) * 25])
    ));
    if ($wpdb->last_error !== '' || !is_array($payments)) {
        throw new RuntimeException('Не удалось загрузить локальные платежи. Повторите попытку позже.');
    }
    // PHP-derived UTC boundaries handle DST without MySQL timezone tables.
    $case = 'CASE';
    $bucket_args = [];
    foreach ($filters['days'] as $date => [$since, $until]) {
        $case .= ' WHEN COALESCE(paid_at, created_at) >= %s AND COALESCE(paid_at, created_at) < %s THEN %s';
        array_push($bucket_args, $since, $until, $date);
    }
    $case .= ' END';
    $groups = $wpdb->get_results($wpdb->prepare(
        "SELECT $case AS day, frequency, SUM(CAST(amount_value * 100 AS SIGNED)) AS kopeks, COUNT(*) AS payments
         FROM {$tables['payments']} WHERE $where AND status = 'succeeded' GROUP BY day, frequency",
        ...array_merge($bucket_args, $args)
    ));
    if ($wpdb->last_error !== '' || !is_array($groups)) {
        throw new RuntimeException('Не удалось загрузить аналитику. Повторите попытку позже.');
    }
    $daily = array_fill_keys(array_keys($filters['days']), 0);
    $frequencies = ['one_time' => 0, 'monthly' => 0];
    $total = 0;
    $successful_count = 0;
    foreach ($groups as $group) {
        $kopeks = filter_var($group->kopeks, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($kopeks === false || $total > PHP_INT_MAX - $kopeks) {
            throw new RuntimeException('Сумма превышает допустимый диапазон аналитики.');
        }
        $daily[$group->day] += $kopeks;
        if (isset($frequencies[$group->frequency])) {
            $frequencies[$group->frequency] += $kopeks;
        }
        $total += $kopeks;
        $successful_count += (int) $group->payments;
    }
    return [
        'total' => $total, 'count' => $successful_count, 'average' => linka_nko_donations_admin_average($total, $successful_count),
        'daily' => $daily, 'frequencies' => $frequencies, 'payments' => $payments,
        'records' => (int) $count, 'pages' => $pages, 'page' => $page,
    ];
}

function linka_nko_donations_admin_page(): void
{
    if (!current_user_can('manage_options')) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    echo '<div class="wrap linka-donations-admin"><h1>Пожертвования</h1>';
    echo '<p class="linka-admin-intro">Локальные платежи и поддержка Линки. YooKassa остаётся источником истины для сверки.</p>';
    try {
        $filters = linka_nko_donations_admin_filters($_GET);
        linka_nko_donations_admin_filters_form($filters);
        linka_nko_donations_admin_analytics($filters);
    } catch (InvalidArgumentException $error) {
        echo '<div class="notice notice-error" role="alert"><p>' . esc_html($error->getMessage()) . '</p></div>';
        echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=linka-nko-donations')) . '">Сбросить фильтры</a></p>';
    }
    linka_nko_render_donations_admin_support_sections();
    echo '</div>';
}

function linka_nko_donations_admin_filters_form(array $filters): void
{
    ?>
    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="linka-admin-filters" aria-label="Фильтры пожертвований">
      <input type="hidden" name="page" value="linka-nko-donations">
      <label>Email содержит<input type="search" name="dn_email" maxlength="190" value="<?php echo esc_attr($filters['email']); ?>" placeholder="Часть адреса"></label>
      <label>ID целевого сбора<input type="number" min="1" step="1" name="dn_campaign" value="<?php echo esc_attr($filters['campaign']); ?>" placeholder="Все сборы"></label>
      <label>Статус<select name="dn_status">
        <?php foreach (['' => 'Все статусы', 'succeeded' => 'Успешен', 'pending' => 'Ожидает оплаты', 'waiting_for_capture' => 'Ожидает подтверждения', 'failed' => 'Ошибка', 'canceled' => 'Отменён'] as $value => $label) : ?>
          <option value="<?php echo esc_attr($value); ?>"<?php echo $filters['status'] === $value ? ' selected' : ''; ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>Период<select name="dn_period">
        <?php foreach (['7' => '7 дней', '30' => '30 дней', '90' => '90 дней', 'custom' => 'Произвольный'] as $value => $label) : ?>
          <option value="<?php echo esc_attr((string) $value); ?>"<?php echo $filters['period'] === (string) $value ? ' selected' : ''; ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>С даты<input type="date" name="dn_start" value="<?php echo esc_attr($filters['start']); ?>"></label>
      <label>По дату<input type="date" name="dn_end" value="<?php echo esc_attr($filters['end']); ?>"></label>
      <button type="submit" class="button button-primary">Применить</button>
      <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=linka-nko-donations')); ?>">Сбросить</a>
      <p class="description">Сегодня включено. Произвольный период — до 366 дней, обе даты включительно. Даты учитываются в часовом поясе сайта: <?php echo esc_html(wp_timezone()->getName()); ?>. Поля дат используются только для произвольного периода.</p>
    </form>
    <?php
}

function linka_nko_donations_admin_analytics(array $filters): void
{
    if (!current_user_can('manage_options')) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }
    try {
        $data = linka_nko_donations_admin_data($filters);
    } catch (RuntimeException $error) {
        echo '<div class="notice notice-error" role="alert"><p>' . esc_html($error->getMessage()) . '</p></div>';
        return;
    }
    ?>
    <section aria-label="Сводка успешных платежей">
      <h2>Поддержка за выбранный период</h2>
      <p>Валовая сумма успешных локальных платежей, без вычета возвратов. Email, статус и период одинаково ограничивают сводку, графики и таблицу платежей.</p>
      <div class="linka-donations-admin__summary">
        <?php foreach ([
            [linka_nko_donations_admin_money($data['total']) . ' ₽', 'Сумма успешных'],
            [(string) $data['count'], 'Успешных платежей'],
            [linka_nko_donations_admin_money($data['average']) . ' ₽', 'Средний успешный платёж'],
        ] as [$value, $label]) : ?>
          <div><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong></div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php if ($data['count'] === 0) : ?>
      <p class="linka-admin-empty" role="status">Успешных платежей по выбранным фильтрам нет.</p>
    <?php endif; ?>
    <div class="linka-admin-charts">
      <section class="linka-admin-panel" aria-labelledby="linka-daily-title">
        <h2 id="linka-daily-title">Успешные пожертвования по дням</h2>
        <div class="linka-admin-canvas" hidden><canvas id="linka-donations-daily" role="img" aria-label="Линейный график сумм по дням; точные данные в таблице ниже"></canvas></div>
        <details><summary>Суммы по дням — таблица</summary>
          <div class="linka-admin-scroll" tabindex="0" role="region" aria-label="Суммы по дням">
            <table class="widefat striped"><caption class="screen-reader-text">Успешные платежи, рубли</caption><thead><tr><th scope="col">Дата</th><th scope="col">Сумма, ₽</th></tr></thead><tbody>
            <?php foreach ($data['daily'] as $date => $kopeks) : ?>
              <tr><th scope="row"><?php echo esc_html($date); ?></th><td><?php echo esc_html(linka_nko_donations_admin_money($kopeks)); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
          </div>
        </details>
      </section>
      <section class="linka-admin-panel" aria-labelledby="linka-frequency-title">
        <h2 id="linka-frequency-title">Разовые и ежемесячные</h2>
        <div class="linka-admin-canvas" hidden><canvas id="linka-donations-frequency" role="img" aria-label="Кольцевая диаграмма сумм по периодичности; точные данные в таблице ниже"></canvas></div>
        <table class="widefat"><caption class="screen-reader-text">Успешные платежи по периодичности</caption><thead><tr><th scope="col">Периодичность</th><th scope="col">Сумма, ₽</th></tr></thead><tbody>
          <?php foreach ($data['frequencies'] as $frequency => $kopeks) : ?>
            <tr><th scope="row"><?php echo esc_html(linka_nko_frequency_label($frequency)); ?></th><td><?php echo esc_html(linka_nko_donations_admin_money($kopeks)); ?></td></tr>
          <?php endforeach; ?>
        </tbody></table>
      </section>
    </div>
    <script type="application/json" id="linka-donations-chart-data"><?php
        echo wp_json_encode([
            'daily' => $data['daily'], 'frequencies' => $data['frequencies'],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?></script>
    <h2>Платежи <span class="linka-admin-muted">(<?php echo esc_html((string) $data['records']); ?>)</span></h2>
    <p>Для успешных — дата оплаты (при её отсутствии дата создания), для остальных — дата создания.</p>
    <div class="linka-admin-scroll" tabindex="0" role="region" aria-label="Таблица платежей">
      <table class="widefat striped linka-admin-payments-table">
        <thead><tr><?php foreach (['ID', 'Дата', 'Сумма', 'Периодичность', 'Статус', 'Жертвователь', 'Email', 'Добрые слова', 'YooKassa', 'Письмо'] as $heading) : ?><th scope="col"><?php echo esc_html($heading); ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <?php if ($data['payments'] === []) : ?><tr><td colspan="10">Платежей по выбранным фильтрам нет.</td></tr><?php endif; ?>
          <?php foreach ($data['payments'] as $payment) : $anonymous = !empty($payment->anonymized_at); ?>
            <tr>
              <td><?php echo esc_html((string) $payment->id); ?></td>
              <td><?php echo esc_html(linka_nko_format_admin_datetime((string) $payment->effective_at)); ?></td>
              <td class="linka-admin-money"><?php echo esc_html(linka_nko_donations_admin_money(linka_nko_donations_admin_kopeks((string) $payment->amount_value))); ?> ₽
                <?php if (!empty($payment->campaign_id)) : ?>
                  <small>Сбор № <?php echo esc_html((string) $payment->campaign_id); ?>
                    <?php if ($payment->status === 'succeeded' && (string) $payment->campaign_test === '0') : ?>
                      · <?php echo $payment->campaign_income_kopeks === null ? 'сумма уточняется' : esc_html(linka_nko_donations_admin_money(max(0, (int) $payment->campaign_income_kopeks - (int) $payment->campaign_refunded_kopeks)) . ' ₽ к сбору'); ?>
                    <?php endif; ?>
                  </small>
                <?php endif; ?>
              </td>
              <td><?php echo esc_html(linka_nko_frequency_label((string) $payment->frequency)); ?></td>
              <td><span class="linka-admin-status" data-status="<?php echo esc_attr((string) $payment->status); ?>"><?php echo esc_html((string) $payment->status === 'waiting_for_capture' ? 'Ожидает подтверждения' : linka_nko_payment_status_label((string) $payment->status)); ?></span></td>
              <td><?php echo esc_html($anonymous ? 'обезличено' : ((string) $payment->donor_name ?: '—')); ?></td>
              <td><?php if (!$anonymous && (string) $payment->donor_email !== '') : ?><a href="mailto:<?php echo esc_attr((string) $payment->donor_email); ?>"><?php echo esc_html((string) $payment->donor_email); ?></a><?php else : ?>—<?php endif; ?></td>
              <td><?php echo $anonymous ? '—' : nl2br(esc_html((string) $payment->donation_message)); ?></td>
              <td><?php echo esc_html($anonymous ? '—' : ((string) $payment->yookassa_payment_id ?: '—')); ?></td>
              <td><?php echo esc_html(!empty($payment->thank_you_email_sent_at) ? linka_nko_format_admin_datetime((string) $payment->thank_you_email_sent_at) : '—'); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <nav class="linka-admin-pagination" aria-label="Страницы платежей">
      <span>Страница <?php echo esc_html((string) $data['page']); ?> из <?php echo esc_html((string) $data['pages']); ?> · по 25 записей</span>
      <?php foreach ([$data['page'] - 1 => '← Назад', $data['page'] + 1 => 'Вперёд →'] as $page => $label) :
          if ($page < 1 || $page > $data['pages']) { continue; }
          $query = ['page' => 'linka-nko-donations', 'dn_page' => $page];
           foreach (['email', 'status', 'period', 'start', 'end', 'campaign'] as $key) { $query['dn_' . $key] = $filters[$key]; }
      ?>
        <a class="button" href="<?php echo esc_url(add_query_arg($query, admin_url('admin.php'))); ?>"><?php echo esc_html($label); ?></a>
      <?php endforeach; ?>
    </nav>
    <?php
}
