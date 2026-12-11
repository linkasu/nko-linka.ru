<?php
/**
 * Voluntary donation form and YooKassa redirect integration.
 */

require_once __DIR__ . '/linka-nko-recurring-state.php';
require_once __DIR__ . '/linka-nko-retention.php';
require_once __DIR__ . '/linka-nko-internal-auth.php';
require_once __DIR__ . '/linka-nko-campaigns/payments.php';

const LINKA_NKO_DONATION_AMOUNTS = [500, 1000, 3000, 5000];
const LINKA_NKO_DONATION_MIN_AMOUNT = 100;
const LINKA_NKO_DONATION_MAX_AMOUNT = 300000;
const LINKA_NKO_DONATION_SCHEMA_VERSION = '20261203-campaigns-1';
const LINKA_NKO_DONATION_MESSAGE_MAX_LENGTH = 500;
const LINKA_NKO_DONATION_MESSAGE_CONSENT_VERSION = 'donation-message-2026-10-08';
const LINKA_NKO_PRIVACY_VERSION = 'order-5-2026-08-19';
const LINKA_NKO_DONATION_CONSENT_VERSION = 'tracker-29-2026-08-24';
const LINKA_NKO_DONATION_OFFER_VERSION = '2026-12-11';
const LINKA_NKO_DONATION_NONCE_ACTION = 'linka_nko_create_donation:' . LINKA_NKO_DONATION_OFFER_VERSION;
const LINKA_NKO_DONATION_FREQUENCY_ONE_TIME = 'one_time';
const LINKA_NKO_DONATION_FREQUENCY_MONTHLY = 'monthly';
const LINKA_NKO_DONATION_SUBSCRIPTION_PATH = 'donation-subscription';
const LINKA_NKO_RECURRING_INTERNAL_PATH = 'internal/run-recurring-donations';
const LINKA_NKO_DONATION_SYNC_INTERNAL_PATH = 'internal/sync-donations';
const LINKA_NKO_CHARGE_LEASE_SECONDS = 300;
const LINKA_NKO_ACTIVATION_LEASE_SECONDS = 300;
const LINKA_NKO_MANAGEMENT_TOKEN_AFTER_CANCELLATION_SECONDS = 2592000;
const LINKA_NKO_FUNDRAISING_OUTBOX_MAX_ATTEMPTS = 8;
const LINKA_NKO_FUNDRAISING_OUTBOX_DRAIN_LIMIT = 5;
const LINKA_NKO_FUNDRAISING_OUTBOX_LEASE_SECONDS = 60;

add_action('init', 'linka_nko_ensure_donation_schema', 1);
add_action('init', 'linka_nko_maybe_expire_management_tokens', 2);
add_action('init', 'linka_nko_schedule_retention_cleanup', 3);
add_action('linka_nko_daily_retention_cleanup', 'linka_nko_execute_scheduled_retention_cleanup');
add_shortcode('linka_donation_form', 'linka_nko_render_donation_form');
add_shortcode('linka_donation_subscription', 'linka_nko_render_subscription_page');
add_shortcode('linka_donation_total', static fn(): string => '');
add_action('admin_menu', 'linka_nko_register_donations_admin_page');
add_action('admin_post_linka_nko_retention_dry_run', 'linka_nko_retention_dry_run_admin');

add_action('admin_post_nopriv_linka_nko_create_donation', 'linka_nko_create_donation');
add_action('admin_post_linka_nko_create_donation', 'linka_nko_create_donation');
add_action('admin_post_nopriv_linka_nko_cancel_subscription', 'linka_nko_cancel_subscription');
add_action('admin_post_linka_nko_cancel_subscription', 'linka_nko_cancel_subscription');
add_action('admin_post_nopriv_linka_nko_yookassa_webhook', 'linka_nko_yookassa_webhook');
add_action('admin_post_linka_nko_yookassa_webhook', 'linka_nko_yookassa_webhook');
add_action('template_redirect', 'linka_nko_run_internal_recurring_path', 1);
add_action('template_redirect', 'linka_nko_run_internal_donation_sync_path', 1);
add_action('template_redirect', 'linka_nko_render_subscription_path');

function linka_nko_render_donation_form($attributes = []): string
{
    if (is_array($attributes) && isset($attributes['campaign_id'])) {
        return linka_nko_render_campaign_donation_form((int) $attributes['campaign_id']);
    }
    return linka_nko_render_donation_fields();
}

function linka_nko_render_donation_fields(?object $target = null, bool $newyear = false): string
{
    $shop_id = trim((string) getenv('YOOKASSA_SHOP_ID'));
    $secret_key = trim((string) getenv('YOOKASSA_SECRET_KEY'));
    $is_configured = $shop_id !== '' && $secret_key !== '';
    $recurring_enabled = linka_nko_recurring_enabled();
    if ($target !== null) {
        $is_configured = $is_configured && linka_nko_campaign_payments_enabled();
        $recurring_enabled = false;
    }
    $amounts = $newyear ? linka_newyear_settings()['amounts'] : LINKA_NKO_DONATION_AMOUNTS;
    $default_amount = $newyear ? 2000 : 1000;
    $custom_default = !in_array($default_amount, $amounts, true);
    $raw_status = $_GET['donation'] ?? '';
    $status = is_scalar($raw_status) ? sanitize_key((string) wp_unslash($raw_status)) : '';

    ob_start();
    ?>
    <section class="donation-form" aria-labelledby="donation-form-title">
      <h2 id="donation-form-title">Сделать пожертвование</h2>

      <?php if ($status === 'started') : ?>
        <p class="notice notice-success">Платеж создан. Если страница оплаты не открылась, попробуйте отправить форму еще раз.</p>
      <?php elseif ($status === 'cancelled') : ?>
        <p class="notice">Платеж не завершен. Вы можете попробовать еще раз.</p>
      <?php endif; ?>

      <?php if (!$is_configured) : ?>
        <p class="notice">Прием пожертвований одобрен и сейчас настраивается. Платежная форма будет включена после добавления ключей YooKassa.</p>
      <?php endif; ?>

      <form class="donation-form__form" method="post" <?php if ($newyear) { echo 'target="_top"'; } ?> action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php if ($newyear) : ?>
          <input type="hidden" name="newyear_source" value="1">
          <?php foreach (linka_newyear_utm($_GET) as $key => $value) : ?>
            <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>">
          <?php endforeach; ?>
        <?php endif; ?>
        <input type="hidden" name="action" value="<?php echo $target !== null ? 'linka_nko_create_campaign_donation' : 'linka_nko_create_donation'; ?>">
        <?php if ($target !== null) : ?>
          <input type="hidden" name="campaign_id" value="<?php echo esc_attr((string) $target->campaign_id); ?>">
          <input type="hidden" name="campaign_version" value="<?php echo esc_attr((string) $target->version); ?>">
          <input type="hidden" name="campaign_offer_version" value="<?php echo esc_attr(linka_nko_campaign_offer_version()); ?>">
          <p>Целевое пожертвование: <?php echo esc_html((string) $target->purpose); ?>. Принимаю условия сбора версии <?php echo esc_html((string) $target->version); ?> и оферты <?php echo esc_html(linka_nko_campaign_offer_version()); ?>.</p>
        <?php endif; ?>
        <?php wp_nonce_field($target !== null ? linka_nko_campaign_nonce_action((int) $target->campaign_id, (int) $target->version) : LINKA_NKO_DONATION_NONCE_ACTION, 'linka_nko_donation_nonce'); ?>

        <?php if ($recurring_enabled) : ?>
          <fieldset class="donation-form__frequency">
            <legend>Периодичность</legend>
            <label>
              <input type="radio" name="donation_frequency" value="<?php echo esc_attr(LINKA_NKO_DONATION_FREQUENCY_ONE_TIME); ?>" <?php checked($newyear, false); ?>>
              Разово
            </label>
            <label>
              <input type="radio" name="donation_frequency" value="<?php echo esc_attr(LINKA_NKO_DONATION_FREQUENCY_MONTHLY); ?>" <?php checked($newyear, true); ?>>
              Ежемесячно
            </label>
          </fieldset>
        <?php else : ?>
          <input type="hidden" name="donation_frequency" value="<?php echo esc_attr(LINKA_NKO_DONATION_FREQUENCY_ONE_TIME); ?>">
          <div class="donation-form__frequency-status" aria-label="Периодичность пожертвования">
            <strong>Разовое пожертвование</strong>
            <span><?php echo $target !== null ? 'Целевые пожертвования принимаются только разово.' : 'Ежемесячные пожертвования появятся после подключения автоплатежей YooKassa.'; ?></span>
          </div>
        <?php endif; ?>

        <fieldset class="donation-form__amounts">
          <legend>Сумма пожертвования</legend>
          <?php foreach ($amounts as $amount) : ?>
            <label>
              <input type="radio" name="donation_amount" value="<?php echo esc_attr((string) $amount); ?>" <?php checked($amount, $default_amount); ?>>
              <?php echo esc_html(number_format($amount, 0, '.', ' ')); ?> ₽
            </label>
          <?php endforeach; ?>
          <label>
            <input type="radio" name="donation_amount" value="custom" <?php checked($custom_default, true); ?>>
            Другая сумма
          </label>
          <label class="donation-form__custom-amount">
            <span>Введите сумму в рублях</span>
            <input type="number" name="custom_amount" min="<?php echo esc_attr((string) LINKA_NKO_DONATION_MIN_AMOUNT); ?>" max="<?php echo esc_attr((string) LINKA_NKO_DONATION_MAX_AMOUNT); ?>" step="1" inputmode="numeric" value="<?php echo $custom_default ? esc_attr((string) $default_amount) : ''; ?>">
          </label>
        </fieldset>

        <label>
          <span>ФИО жертвователя</span>
          <input type="text" name="donor_name" autocomplete="name" required maxlength="160">
        </label>

        <label>
          <span>Email для уведомлений</span>
          <input type="email" name="donor_email" autocomplete="email" required maxlength="190">
        </label>

        <?php if (!$newyear) : ?>
        <label>
          <span>Добрые слова (необязательно)</span>
          <textarea name="donation_message" rows="4" maxlength="<?php echo esc_attr((string) LINKA_NKO_DONATION_MESSAGE_MAX_LENGTH); ?>" aria-describedby="donation-message-hint"></textarea>
          <small id="donation-message-hint">Текст увидят только администраторы АНО «Линка». Пожалуйста, не указывайте сведения о здоровье и данные других людей.</small>
        </label>

        <label class="donation-form__consent">
          <input type="checkbox" name="donation_message_consent" value="1">
          <span>Если я оставил(а) добрые слова, согласен(на) на хранение их текста вместе с моим пожертвованием и просмотр администраторами АНО «Линка» согласно <a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>" target="_blank" rel="noopener">политике обработки персональных данных</a>. Я могу запросить удаление текста по адресу feedback@linka.su. Без сообщения согласие не требуется.</span>
        </label>
        <?php endif; ?>

        <label class="donation-form__consent">
          <input type="checkbox" name="offer_accepted" value="1" required>
          <span>
            <strong>Принимаю условия пожертвования</strong>
            <span>Я принимаю условия <a href="<?php echo esc_url(home_url('/donation-offer/')); ?>" target="_blank" rel="noopener">публичной оферты</a> и понимаю, что пожертвование не является оплатой товаров или услуг.</span>
            <?php if ($recurring_enabled) : ?>
              <span>Для ежемесячного пожертвования я также принимаю условия сохранения способа оплаты YooKassa и последующих ежемесячных списаний выбранной суммы до самостоятельного отключения по ссылке управления.</span>
            <?php endif; ?>
          </span>
        </label>

        <label class="donation-form__consent">
          <input type="checkbox" name="personal_data_consent" value="1" required>
          <span>
            <strong>Согласен на обработку персональных данных</strong>
            <span>Я даю <a href="<?php echo esc_url(home_url('/donation-consent/')); ?>" target="_blank" rel="noopener">согласие на обработку персональных данных</a> и ознакомился с <a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>" target="_blank" rel="noopener">политикой обработки персональных данных</a>.</span>
          </span>
        </label>

        <p class="donation-form__note">После нажатия кнопки откроется платежная страница YooKassa со всеми доступными для магазина способами оплаты.</p>

        <button class="button" type="submit" <?php disabled(!$is_configured); ?>><?php echo $newyear ? 'Пожертвовать ♡' : 'Пожертвовать'; ?></button>
      </form>
    </section>
    <?php
    return (string) ob_get_clean();
}

function linka_nko_render_subscription_path(): void
{
    if (is_page(LINKA_NKO_DONATION_SUBSCRIPTION_PATH)) {
        return;
    }

    $path = trim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
    if ($path !== LINKA_NKO_DONATION_SUBSCRIPTION_PATH) {
        return;
    }

    status_header(200);
    nocache_headers();
    get_header();
    echo '<main class="content"><div class="wrap"><article>';
    echo '<h1>Управление ежемесячным пожертвованием</h1>';
    echo linka_nko_render_subscription_page();
    echo '</article></div></main>';
    get_footer();
    exit;
}

function linka_nko_render_subscription_page(): string
{
    $token = linka_nko_get_request_token($_GET['token'] ?? '');
    $raw_status = $_GET['subscription'] ?? '';
    $status = is_scalar($raw_status) ? sanitize_key((string) wp_unslash($raw_status)) : '';

    ob_start();
    ?>
    <section class="donation-subscription" aria-labelledby="donation-subscription-title">
      <h2 id="donation-subscription-title">Ежемесячное пожертвование</h2>

      <?php if ($status === 'cancelled') : ?>
        <p class="notice notice-success">Ежемесячное пожертвование отключено. Сохраненный способ оплаты удален из нашей системы.</p>
      <?php endif; ?>

      <?php if ($token === '') : ?>
        <p class="notice">Откройте страницу по ссылке управления из письма о подключении ежемесячного пожертвования.</p>
        <p>Если ссылка недоступна, напишите нам на <a href="mailto:feedback@linka.su">feedback@linka.su</a>.</p>
      <?php else : ?>
        <?php $subscription = linka_nko_get_subscription_by_token($token); ?>
        <?php if ($subscription === null) : ?>
          <p class="notice">Ссылка управления не найдена или устарела.</p>
          <p>Проверьте ссылку из письма. Если проблема повторяется, напишите нам на <a href="mailto:feedback@linka.su">feedback@linka.su</a>.</p>
        <?php else : ?>
          <?php echo linka_nko_render_subscription_details($subscription, $token); ?>
        <?php endif; ?>
      <?php endif; ?>
    </section>
    <?php

    return (string) ob_get_clean();
}

function linka_nko_render_subscription_details(object $subscription, string $token): string
{
    $status = (string) $subscription->status;
    $amount = linka_nko_format_amount((float) $subscription->amount_value);
    $next_charge = linka_nko_format_date((string) $subscription->next_charge_at);
    $email = linka_nko_mask_email((string) $subscription->donor_email);

    ob_start();
    ?>
    <div class="donation-subscription__card">
      <dl class="donation-subscription__details">
        <div>
          <dt>Статус</dt>
          <dd><?php echo esc_html(linka_nko_subscription_status_label($status)); ?></dd>
        </div>
        <div>
          <dt>Сумма</dt>
          <dd><?php echo esc_html($amount); ?> ₽</dd>
        </div>
        <div>
          <dt>Периодичность</dt>
          <dd>Один раз в месяц</dd>
        </div>
        <div>
          <dt>Email</dt>
          <dd><?php echo esc_html($email); ?></dd>
        </div>
        <?php if ($next_charge !== '') : ?>
          <div>
            <dt>Следующее списание</dt>
            <dd><?php echo esc_html($next_charge); ?></dd>
          </div>
        <?php endif; ?>
      </dl>

      <?php if (in_array($status, ['active', 'charging'], true) && (string) $subscription->payment_method_id !== '') : ?>
        <p>Вы можете в любой момент отключить ежемесячное пожертвование. После отключения сохраненный способ оплаты будет удален из нашей системы, новые списания выполняться не будут.</p>
        <form class="donation-subscription__form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <input type="hidden" name="action" value="linka_nko_cancel_subscription">
          <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
          <?php wp_nonce_field('linka_nko_cancel_subscription', 'linka_nko_cancel_subscription_nonce'); ?>
          <button class="button donation-subscription__cancel" type="submit">Отключить ежемесячное пожертвование и отвязать способ оплаты</button>
        </form>
      <?php elseif ($status === 'canceled') : ?>
        <p class="notice notice-success">Ежемесячное пожертвование уже отключено. Сохраненный способ оплаты удален из нашей системы.</p>
      <?php elseif ($status === 'pending') : ?>
        <p class="notice">Мы ожидаем подтверждение первого платежа YooKassa. После успешного платежа управление ежемесячным пожертвованием станет доступно по этой ссылке.</p>
      <?php else : ?>
        <p class="notice">Ежемесячное пожертвование сейчас не активно. Если у вас есть вопросы, напишите нам на <a href="mailto:feedback@linka.su">feedback@linka.su</a>.</p>
      <?php endif; ?>
    </div>
    <?php

    return (string) ob_get_clean();
}

function linka_nko_create_donation(): void
{
    $target_request = linka_nko_scalar_string($_POST['action'] ?? '') === 'linka_nko_create_campaign_donation';
    $campaign_id = $target_request ? linka_nko_campaign_positive_int($_POST['campaign_id'] ?? null) : null;
    $campaign_version = $target_request ? linka_nko_campaign_positive_int($_POST['campaign_version'] ?? null) : null;
    $nonce_action = $target_request ? linka_nko_campaign_nonce_action($campaign_id ?? 0, $campaign_version ?? 0) : LINKA_NKO_DONATION_NONCE_ACTION;
    if (!wp_verify_nonce(linka_nko_scalar_string($_POST['linka_nko_donation_nonce'] ?? ''), $nonce_action)) {
        wp_die('Обновите страницу пожертвования и проверьте условия перед оплатой.', '', ['response' => 400]);
    }
    if ($target_request && (!$campaign_id || !$campaign_version || !linka_nko_campaign_payments_enabled()
        || linka_nko_scalar_string($_POST['campaign_offer_version'] ?? '') !== linka_nko_campaign_offer_version()
        || linka_nko_scalar_string($_POST['donation_frequency'] ?? '') !== LINKA_NKO_DONATION_FREQUENCY_ONE_TIME)) {
        wp_die('Целевые платежи недоступны.', '', ['response' => 503]);
    }

    if (!linka_nko_yookassa_configured()) {
        wp_die('Прием пожертвований еще настраивается.', '', ['response' => 503]);
    }

    $request = wp_unslash($_POST);
    $amount = linka_nko_get_donation_amount($request);
    $frequency = linka_nko_get_donation_frequency($request);
    $donor_name = linka_nko_sanitize_donor_name(linka_nko_scalar_string($request['donor_name'] ?? ''));
    $donor_email = sanitize_email(linka_nko_scalar_string($request['donor_email'] ?? ''));
    $message = linka_nko_donation_message($request['donation_message'] ?? '');
    $has_message_consent = isset($request['donation_message_consent']) && linka_nko_scalar_string($request['donation_message_consent']) === '1';
    $has_offer_acceptance = isset($request['offer_accepted']) && linka_nko_scalar_string($request['offer_accepted']) === '1';
    $has_personal_data_consent = isset($request['personal_data_consent']) && linka_nko_scalar_string($request['personal_data_consent']) === '1';

    if ($frequency === LINKA_NKO_DONATION_FREQUENCY_MONTHLY && !linka_nko_recurring_enabled()) {
        wp_die('Ежемесячные пожертвования будут включены после подключения автоплатежей YooKassa.', '', ['response' => 503]);
    }

    if ($amount === null || $donor_name === '' || $donor_email === '' || !is_email($donor_email) || !linka_nko_message_consent_valid($message, $has_message_consent) || !$has_offer_acceptance || !$has_personal_data_consent) {
        wp_die('Проверьте сумму, ФИО, email и согласия. Чтобы оставить добрые слова, отметьте отдельное согласие на хранение сообщения.', '', ['response' => 400]);
    }

    global $wpdb;
    if ($wpdb->query('START TRANSACTION') === false) {
        wp_die('Не удалось подготовить платеж.', '', ['response' => 503]);
    }
    if ($target_request) {
        $campaign = linka_nko_campaign_get($campaign_id, true);
        if ($campaign === null || !linka_nko_campaign_can_receive($campaign) || (int) $campaign->version !== $campaign_version) {
            $wpdb->query('ROLLBACK');
            wp_die('Условия сбора изменились или сбор закрыт. Обновите страницу.', '', ['response' => 409]);
        }
    }

    $subscription_id = null;
    if ($frequency === LINKA_NKO_DONATION_FREQUENCY_MONTHLY) {
        $subscription_id = linka_nko_insert_subscription($amount, $donor_name, $donor_email);
        if ($subscription_id === null) {
            $wpdb->query('ROLLBACK');
            wp_die('Не удалось подготовить ежемесячное пожертвование. Попробуйте позже.', '', ['response' => 500]);
        }
    }

    $target_fields = $target_request ? [
        'campaign_id' => $campaign_id,
        'campaign_version' => $campaign_version,
        'campaign_goal_kopeks' => (int) $campaign->goal_kopeks,
        'offer_version' => linka_nko_campaign_offer_version(),
    ] : [];
    $payment_id = linka_nko_insert_payment($amount, $donor_name, $donor_email, $frequency, $subscription_id, $message, $target_fields);
    if ($payment_id === null) {
        $wpdb->query('ROLLBACK');
        wp_die('Не удалось подготовить платеж. Попробуйте позже.', '', ['response' => 500]);
    }
    if (!$target_request && function_exists('linka_newyear_attribute') && !linka_newyear_attribute($payment_id, $subscription_id, $request)) {
        $wpdb->query('ROLLBACK');
        wp_die('Не удалось сохранить источник пожертвования. Попробуйте позже.', '', ['response' => 503]);
    }
    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        wp_die('Не удалось сохранить платеж.', '', ['response' => 503]);
    }
    if (!$target_request && ($request['newyear_source'] ?? '') === '1' && function_exists('linka_newyear_event')) {
        linka_newyear_event('payment_start', $request);
    }

    $local_payment = linka_nko_get_payment_by_id($payment_id);
    if ($local_payment === null || (string) $local_payment->idempotence_key === '') {
        if (!$target_request) {
            linka_nko_mark_payment_failed($payment_id, 'missing_idempotence_key');
        }
        wp_die('Не удалось подготовить платеж. Попробуйте позже.', '', ['response' => 500]);
    }

    $payload = linka_nko_build_yookassa_payload($amount, $donor_name, $donor_email, $frequency, $payment_id, $subscription_id);
    if ($target_request) {
        $payload = linka_nko_campaign_payment_payload($payload, $campaign_id, $campaign_version);
    }
    if (!$target_request && function_exists('linka_newyear_payment_payload')) {
        $payload = linka_newyear_payment_payload($payload, $payment_id, $request);
    }
    $response = linka_nko_yookassa_request('POST', 'payments', $payload, 20, (string) $local_payment->idempotence_key);

    if (is_wp_error($response)) {
        error_log('YooKassa donation error: ' . $response->get_error_message());
        if (!$target_request) {
            linka_nko_mark_payment_failed($payment_id, 'request_error');
        }
        wp_die('Не удалось создать платеж. Попробуйте позже.', '', ['response' => 502]);
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($status_code < 200 || $status_code >= 300 || !is_array($body)) {
        linka_nko_log_bad_yookassa_response($status_code, $body);
        if (!$target_request) {
            linka_nko_mark_payment_failed($payment_id, 'bad_response');
        } elseif (linka_nko_campaign_definitive_rejection($status_code, $body)
            && !linka_nko_campaign_mark_rejected($payment_id, $campaign_id)) {
            wp_die('Не удалось сохранить результат платежа. Попробуйте позже.', '', ['response' => 503]);
        }
        wp_die('Платежный провайдер вернул ошибку. Попробуйте позже.', '', ['response' => 502]);
    }

    if (!linka_nko_sync_verified_payment_from_yookassa($body, $payment_id)) {
        wp_die('Не удалось подтвердить платеж. Попробуйте позже.', '', ['response' => 502]);
    }

    $confirmation_url = $body['confirmation']['confirmation_url'] ?? '';
    if (!is_string($confirmation_url) || $confirmation_url === '') {
        error_log('YooKassa donation missing confirmation_url');
        wp_die('Платеж создан без ссылки подтверждения. Напишите нам на feedback@linka.su.', '', ['response' => 502]);
    }

    wp_redirect(esc_url_raw($confirmation_url), 303);
    exit;
}

function linka_nko_cancel_subscription(): void
{
    if (!isset($_POST['linka_nko_cancel_subscription_nonce']) || !wp_verify_nonce((string) $_POST['linka_nko_cancel_subscription_nonce'], 'linka_nko_cancel_subscription')) {
        wp_die('Некорректный запрос.', '', ['response' => 400]);
    }

    $token = linka_nko_get_request_token($_POST['token'] ?? '');
    if ($token === '') {
        wp_die('Ссылка управления не найдена.', '', ['response' => 400]);
    }

    $subscription = linka_nko_get_subscription_by_token($token);
    if ($subscription === null) {
        wp_die('Ежемесячное пожертвование не найдено.', '', ['response' => 404]);
    }

    if (!linka_nko_cancel_subscription_record($subscription)) {
        wp_die('Не удалось отключить ежемесячное пожертвование. Попробуйте позже.', '', ['response' => 503]);
    }
    linka_nko_drain_fundraising_outbox();

    wp_redirect(esc_url_raw(linka_nko_subscription_manage_url($token, ['subscription' => 'cancelled'])), 303);
    exit;
}

function linka_nko_yookassa_webhook(): void
{
    $source = file_get_contents('php://input');
    $notification = json_decode((string) $source, true);
    if (!is_array($notification)) {
        status_header(400);
        echo 'bad request';
        exit;
    }

    $raw_event = $notification['event'] ?? '';
    $raw_payment_id = is_array($notification['object'] ?? null) ? ($notification['object']['id'] ?? '') : '';
    $event = is_scalar($raw_event) ? (string) $raw_event : '';
    $payment_id = is_scalar($raw_payment_id) ? (string) $raw_payment_id : '';
    if ($event === 'refund.succeeded') {
        $ok = linka_nko_campaign_refund_webhook($payment_id);
        status_header($ok ? 200 : 502);
        echo $ok ? 'OK' : 'verification failed';
        exit;
    }
    if (!in_array($event, ['payment.succeeded', 'payment.canceled', 'payment.waiting_for_capture'], true) || $payment_id === '') {
        status_header(200);
        echo 'ignored';
        exit;
    }

    $response = linka_nko_yookassa_request('GET', 'payments/' . rawurlencode($payment_id), null, 10);
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        error_log('YooKassa webhook verification failed for payment ' . substr($payment_id, 0, 80));
        status_header(502);
        echo 'verification failed';
        exit;
    }

    $payment = json_decode((string) wp_remote_retrieve_body($response), true);
    $synced = false;
    if (is_array($payment) && ($payment['id'] ?? null) === $payment_id) {
        $synced = linka_nko_sync_verified_payment_from_yookassa($payment, null);
    }
    linka_nko_drain_fundraising_outbox();
    if (!$synced) {
        status_header(502);
        echo 'sync failed';
        exit;
    }

    status_header(200);
    echo 'OK';
    exit;
}

function linka_nko_run_internal_recurring_path(): void
{
    $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if ($path !== '/' . LINKA_NKO_RECURRING_INTERNAL_PATH) {
        return;
    }

    linka_nko_require_internal_auth();

    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        wp_send_json(['ok' => false, 'error' => 'method not allowed'], 405);
    }

    if (!linka_nko_recurring_enabled()) {
        wp_send_json([
            'ok' => true,
            'enabled' => false,
            'processed' => 0,
            'management_tokens_expired' => linka_nko_expire_canceled_management_tokens(),
            'fundraising_outbox' => linka_nko_drain_fundraising_outbox(),
        ], 200);
    }

    $result = linka_nko_process_due_subscriptions();
    $result['fundraising_outbox'] = linka_nko_drain_fundraising_outbox();
    wp_send_json($result, !empty($result['ok']) ? 200 : 503);
}

function linka_nko_run_internal_donation_sync_path(): void
{
    $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if ($path !== '/' . LINKA_NKO_DONATION_SYNC_INTERNAL_PATH) {
        return;
    }

    linka_nko_require_internal_auth();

    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        wp_send_json(['ok' => false, 'error' => 'method not allowed'], 405);
    }

    $scope = linka_nko_scalar_string($_GET['scope'] ?? $_POST['scope'] ?? '');
    if ($scope === 'newyear') {
        $sync = function_exists('linka_newyear_reconcile')
            ? linka_newyear_reconcile()
            : new WP_Error('newyear_unavailable', 'Newyear reconciliation unavailable.');
    } else {
        $sync = $scope === 'campaigns'
            ? linka_nko_campaign_reconcile()
            : linka_nko_sync_successful_payments_from_yookassa();
    }
    $outbox = in_array($scope, ['campaigns', 'newyear'], true) ? [] : linka_nko_drain_fundraising_outbox();
    if (is_wp_error($sync)) {
        wp_send_json(['ok' => false, 'payments_synced' => false, 'fundraising_outbox' => $outbox], 502);
    }

    wp_send_json(array_merge(['ok' => true, 'fundraising_outbox' => $outbox], $sync), 200);
}

function linka_nko_sync_successful_payments_from_yookassa()
{
    $total = 0.0;
    $payment_count = 0;
    $cursor = '';

    for ($page = 0; $page < 20; $page++) {
        $path = 'payments?status=succeeded&limit=100';
        if ($cursor !== '') {
            $path .= '&cursor=' . rawurlencode($cursor);
        }

        $response = linka_nko_yookassa_request('GET', $path, null, 20);
        if (is_wp_error($response)) {
            error_log('YooKassa payment total sync failed: ' . $response->get_error_message());
            return $response;
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($status_code !== 200 || !is_array($body) || !is_array($body['items'] ?? null)) {
            linka_nko_log_bad_yookassa_response($status_code, $body);
            return new WP_Error('linka_nko_yookassa_total_sync_failed', 'YooKassa payment list is unavailable.');
        }

        foreach ($body['items'] as $payment) {
            if (!is_array($payment) || (string) ($payment['status'] ?? '') !== 'succeeded') {
                continue;
            }

            $metadata = is_array($payment['metadata'] ?? null) ? $payment['metadata'] : [];
            if (!empty($payment['test']) || (string) ($metadata['purpose'] ?? '') !== 'statutory_voluntary_donation') {
                continue;
            }

            $currency = (string) ($payment['amount']['currency'] ?? '');
            $amount = (float) ($payment['amount']['value'] ?? 0);
            $refunded = (float) ($payment['refunded_amount']['value'] ?? 0);
            if ($currency !== 'RUB' || $amount <= 0) {
                continue;
            }

            $total += max(0, $amount - $refunded);
            $payment_count++;
        }

        $cursor = isset($body['next_cursor']) && is_scalar($body['next_cursor']) ? (string) $body['next_cursor'] : '';
        if ($cursor === '') {
            break;
        }
    }

    if ($cursor !== '') {
        return new WP_Error('linka_nko_yookassa_total_sync_incomplete', 'YooKassa payment list pagination limit was reached.');
    }

    update_option('linka_nko_donation_total_api', number_format($total, 2, '.', ''), false);
    update_option('linka_nko_donation_total_synced_at', linka_nko_utc_now(), false);

    return [
        'payments_synced' => true,
        'successful_payments' => $payment_count,
        'donation_total' => number_format($total, 2, '.', ''),
    ];
}

function linka_nko_process_due_subscriptions(): array
{
    $activation_delivered = 0;
    $activation_failed = 0;
    foreach (linka_nko_get_pending_activation_subscriptions(20) as $subscription) {
        if (linka_nko_maybe_send_subscription_activation_email((int) $subscription->id)) {
            $activation_delivered++;
        } else {
            $activation_failed++;
        }
    }

    $cutoff = null;
    if ((string) getenv('LINKA_NKO_FUTURE_ONLY') === '1') {
        $cutoff = linka_nko_recurring_cutoff((string) get_option('linka_nko_recurring_cutover_at', ''));
        if ($cutoff === null) {
            return [
                'ok' => false,
                'enabled' => true,
                'error' => 'recurring_cutover_unavailable',
                'activation_delivered' => $activation_delivered,
                'activation_failed' => $activation_failed,
                'management_tokens_expired' => linka_nko_expire_canceled_management_tokens(),
                'skipped_before_cutoff' => 0,
                'skipped_charging_attempts' => 0,
                'recovered' => 0,
                'recovery_failed' => 0,
                'processed' => 0,
                'failed' => 0,
            ];
        }
    }

    $skipped_before_cutoff = $cutoff === null ? 0 : linka_nko_count_pre_cutoff_due_subscriptions($cutoff, 1000);
    $skipped_charging_attempts = $cutoff === null ? 0 : linka_nko_count_pre_cutoff_charging_attempts($cutoff, 1000);

    $recovered = 0;
    $recovery_failed = 0;
    foreach (linka_nko_get_charging_subscriptions(20, $cutoff) as $subscription) {
        if (linka_nko_recover_charging_subscription($subscription)) {
            $recovered++;
        } else {
            $recovery_failed++;
        }
    }

    $processed = 0;
    $failed = 0;
    foreach (linka_nko_get_due_subscriptions(20, $cutoff) as $subscription) {
        $result = linka_nko_charge_subscription($subscription, $cutoff);
        if ($result) {
            $processed++;
        } else {
            $failed++;
        }
    }

    return [
        'ok' => true,
        'enabled' => true,
        'activation_delivered' => $activation_delivered,
        'activation_failed' => $activation_failed,
        'management_tokens_expired' => linka_nko_expire_canceled_management_tokens(),
        'skipped_before_cutoff' => $skipped_before_cutoff,
        'skipped_charging_attempts' => $skipped_charging_attempts,
        'recovered' => $recovered,
        'recovery_failed' => $recovery_failed,
        'processed' => $processed,
        'failed' => $failed,
    ];
}

function linka_nko_charge_subscription(object $subscription, ?string $cutoff = null): bool
{
    $claim = linka_nko_prepare_subscription_charge($subscription, $cutoff);
    if ($claim === null) {
        return false;
    }

    return linka_nko_submit_recurring_payment($claim['subscription'], $claim['payment'], $claim['claim_token']);
}

function linka_nko_recover_charging_subscription(object $subscription): bool
{
    $claim = linka_nko_reclaim_subscription_charge($subscription);
    if ($claim === null) {
        return false;
    }

    $current_subscription = $claim['subscription'];
    $payment = $claim['payment'];
    if ((string) $payment->idempotence_key === '' || (string) $current_subscription->payment_method_id === '') {
        linka_nko_mark_payment_failed((int) $payment->id, 'invalid_recurring_recovery');
        return false;
    }

    $yookassa_payment_id = (string) $payment->yookassa_payment_id;
    if ($yookassa_payment_id === '') {
        return linka_nko_submit_recurring_payment($current_subscription, $payment, $claim['claim_token']);
    }

    $response = linka_nko_yookassa_request('GET', 'payments/' . rawurlencode($yookassa_payment_id), null, 10);
    if (is_wp_error($response)) {
        error_log('YooKassa recurring recovery error: ' . $response->get_error_message());
        return false;
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($status_code < 200 || $status_code >= 300 || !is_array($body)) {
        linka_nko_log_bad_yookassa_response($status_code, $body);
        if ($status_code >= 400 && $status_code < 500 && $status_code !== 429) {
            linka_nko_mark_payment_failed((int) $payment->id, 'recovery_rejected');
        }
        return false;
    }

    return linka_nko_sync_verified_payment_from_yookassa($body, (int) $payment->id);
}

function linka_nko_submit_recurring_payment(object $subscription, object $payment, string $claim_token): bool
{
    $payment_id = (int) $payment->id;
    if ($payment_id <= 0 || $claim_token === '') {
        linka_nko_mark_payment_failed($payment_id, 'invalid_recurring_attempt');
        return false;
    }

    global $wpdb;
    $wpdb->query('START TRANSACTION');
    $locked_subscription = linka_nko_get_subscription_by_id_for_update((int) $subscription->id);
    $current_payment = linka_nko_get_payment_by_id($payment_id);
    if ($locked_subscription === null
        || $current_payment === null
        || !linka_nko_recurring_state_can_submit_charge((array) $locked_subscription, $claim_token, $payment_id, linka_nko_utc_now())) {
        $wpdb->query('ROLLBACK');
        return false;
    }

    $amount = (int) $locked_subscription->amount_value;
    $payment_method_id = (string) $locked_subscription->payment_method_id;
    $idempotence_key = (string) $current_payment->idempotence_key;
    if ($amount <= 0 || $payment_method_id === '' || $idempotence_key === '') {
        linka_nko_mark_payment_failed($payment_id, 'invalid_recurring_attempt');
        $wpdb->query('COMMIT');
        return false;
    }

    $attempt_started_at = strtotime((string) $current_payment->created_at . ' UTC');
    if ($attempt_started_at === false || time() - $attempt_started_at >= 23 * HOUR_IN_SECONDS) {
        linka_nko_mark_payment_failed($payment_id, 'idempotence_window_expired');
        $wpdb->query('COMMIT');
        error_log('Recurring donation requires manual review for payment ' . $payment_id);
        return false;
    }

    $payload = linka_nko_build_recurring_charge_payload($amount, $payment_method_id, $payment_id, (int) $subscription->id);
    $response = linka_nko_yookassa_request('POST', 'payments', $payload, 20, $idempotence_key);
    if (is_wp_error($response)) {
        $wpdb->query('COMMIT');
        error_log('YooKassa recurring donation error: ' . $response->get_error_message());
        return false;
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($status_code < 200 || $status_code >= 300 || !is_array($body)) {
        linka_nko_log_bad_yookassa_response($status_code, $body);
        if ($status_code >= 400 && $status_code < 500 && $status_code !== 429) {
            linka_nko_mark_payment_failed($payment_id, 'recurring_rejected');
        }
        $wpdb->query('COMMIT');
        return false;
    }

    if (!linka_nko_sync_payment_from_yookassa($body, $payment_id)) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    if (function_exists('linka_newyear_capture_financials') && !linka_newyear_capture_financials($body)) {
        error_log('Newyear financial snapshot requires reconciliation.');
    }
    return true;
}

function linka_nko_build_yookassa_payload(int $amount, string $donor_name, string $donor_email, string $frequency, int $local_payment_id, ?int $subscription_id): array
{
    $formatted_amount = number_format($amount, 2, '.', '');
    $description = $frequency === LINKA_NKO_DONATION_FREQUENCY_MONTHLY
        ? 'Ежемесячное добровольное пожертвование на уставную деятельность АНО Линка'
        : 'Добровольное пожертвование на уставную деятельность АНО Линка';

    $payload = [
        'amount' => [
            'value' => $formatted_amount,
            'currency' => 'RUB',
        ],
        'capture' => true,
        'confirmation' => [
            'type' => 'redirect',
            'return_url' => getenv('YOOKASSA_RETURN_URL') ?: home_url('/donation-thanks/'),
        ],
        'description' => $description,
        'save_payment_method' => $frequency === LINKA_NKO_DONATION_FREQUENCY_MONTHLY,
        'metadata' => [
            'purpose' => 'statutory_voluntary_donation',
            'frequency' => $frequency,
            'local_payment_id' => (string) $local_payment_id,
            'site' => home_url('/'),
        ],
    ];

    if ($subscription_id !== null) {
        $payload['metadata']['subscription_id'] = (string) $subscription_id;
    }

    if (filter_var(getenv('YOOKASSA_SEND_RECEIPT'), FILTER_VALIDATE_BOOLEAN)) {
        $payload['receipt'] = linka_nko_build_receipt($formatted_amount, $donor_name, $donor_email);
    }

    return $payload;
}

function linka_nko_build_recurring_charge_payload(int $amount, string $payment_method_id, int $local_payment_id, int $subscription_id): array
{
    $formatted_amount = number_format($amount, 2, '.', '');
    $payload = [
        'amount' => [
            'value' => $formatted_amount,
            'currency' => 'RUB',
        ],
        'capture' => true,
        'payment_method_id' => $payment_method_id,
        'description' => 'Ежемесячное добровольное пожертвование на уставную деятельность АНО Линка',
        'metadata' => [
            'purpose' => 'statutory_voluntary_donation',
            'frequency' => LINKA_NKO_DONATION_FREQUENCY_MONTHLY,
            'local_payment_id' => (string) $local_payment_id,
            'subscription_id' => (string) $subscription_id,
            'site' => home_url('/'),
        ],
    ];

    if (filter_var(getenv('YOOKASSA_SEND_RECEIPT'), FILTER_VALIDATE_BOOLEAN)) {
        $payload['receipt'] = linka_nko_build_receipt($formatted_amount, '', '');
    }

    return $payload;
}

function linka_nko_build_receipt(string $formatted_amount, string $donor_name, string $donor_email): array
{
    $customer = [];
    if ($donor_name !== '') {
        $customer['full_name'] = $donor_name;
    }
    if ($donor_email !== '') {
        $customer['email'] = $donor_email;
    }

    $receipt = [
        'items' => [[
            'description' => 'Добровольное пожертвование на уставную деятельность',
            'quantity' => '1.00',
            'amount' => [
                'value' => $formatted_amount,
                'currency' => 'RUB',
            ],
            'vat_code' => (int) (getenv('YOOKASSA_VAT_CODE') ?: 1),
            'payment_mode' => 'full_payment',
            'payment_subject' => getenv('YOOKASSA_PAYMENT_SUBJECT') ?: 'another',
        ]],
    ];

    if ($customer !== []) {
        $receipt['customer'] = $customer;
    }

    $tax_system_code = getenv('YOOKASSA_TAX_SYSTEM_CODE');
    if ($tax_system_code !== false && $tax_system_code !== '') {
        $receipt['tax_system_code'] = (int) $tax_system_code;
    }

    return $receipt;
}

function linka_nko_yookassa_request(string $method, string $path, ?array $payload = null, int $timeout = 20, ?string $idempotence_key = null)
{
    $shop_id = trim((string) getenv('YOOKASSA_SHOP_ID'));
    $secret_key = trim((string) getenv('YOOKASSA_SECRET_KEY'));
    if ($shop_id === '' || $secret_key === '') {
        return new WP_Error('linka_nko_yookassa_not_configured', 'YooKassa is not configured.');
    }

    $args = [
        'method' => $method,
        'timeout' => $timeout,
        'headers' => [
            'Authorization' => 'Basic ' . base64_encode($shop_id . ':' . $secret_key),
            'Content-Type' => 'application/json',
            'Idempotence-Key' => $idempotence_key ?: wp_generate_uuid4(),
        ],
    ];

    if ($payload !== null) {
        $args['body'] = wp_json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    return wp_remote_request('https://api.yookassa.ru/v3/' . ltrim($path, '/'), $args);
}

function linka_nko_get_donation_amount(array $source): ?int
{
    $selected = sanitize_text_field(linka_nko_scalar_string($source['donation_amount'] ?? ''));
    if ($selected === 'custom') {
        $selected = linka_nko_scalar_string($source['custom_amount'] ?? '');
    }
    if (!preg_match('/^[1-9][0-9]{0,5}$/D', $selected)) {
        return null;
    }
    $amount = (int) $selected;

    if ($amount < LINKA_NKO_DONATION_MIN_AMOUNT || $amount > LINKA_NKO_DONATION_MAX_AMOUNT) {
        return null;
    }

    return $amount;
}

function linka_nko_get_donation_frequency(array $source): string
{
    $frequency = sanitize_key(linka_nko_scalar_string($source['donation_frequency'] ?? LINKA_NKO_DONATION_FREQUENCY_ONE_TIME));
    if ($frequency === LINKA_NKO_DONATION_FREQUENCY_MONTHLY) {
        return LINKA_NKO_DONATION_FREQUENCY_MONTHLY;
    }

    return LINKA_NKO_DONATION_FREQUENCY_ONE_TIME;
}

function linka_nko_scalar_string($value): string
{
    return is_scalar($value) ? (string) $value : '';
}

function linka_nko_sanitize_donor_name(string $name): string
{
    $name = trim(wp_strip_all_tags($name));
    $name = preg_replace('/\s+/u', ' ', $name) ?: '';
    if (function_exists('mb_substr')) {
        return mb_substr($name, 0, 160);
    }

    return substr($name, 0, 160);
}

function linka_nko_yookassa_configured(): bool
{
    return trim((string) getenv('YOOKASSA_SHOP_ID')) !== '' && trim((string) getenv('YOOKASSA_SECRET_KEY')) !== '';
}

function linka_nko_recurring_enabled(): bool
{
    return filter_var(getenv('YOOKASSA_RECURRING_ENABLED'), FILTER_VALIDATE_BOOLEAN);
}

function linka_nko_donation_message($value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $message = trim(sanitize_textarea_field($value));
    $length = function_exists('mb_strlen') ? mb_strlen($message, 'UTF-8') : strlen($message);
    return $length <= LINKA_NKO_DONATION_MESSAGE_MAX_LENGTH ? $message : null;
}

function linka_nko_message_consent_valid(?string $message, bool $consented): bool
{
    return $message !== null && ($message === '' || $consented);
}

function linka_nko_ensure_donation_schema(): void
{
    if (get_option('linka_nko_donation_schema_version') === LINKA_NKO_DONATION_SCHEMA_VERSION) {
        return;
    }

    global $wpdb;
    $lock = 'linka_donation_schema_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 32);
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') {
        return;
    }
    try {
        linka_nko_upgrade_donation_schema();
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function linka_nko_upgrade_donation_schema(): void
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta("CREATE TABLE {$tables['payments']} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        subscription_id bigint(20) unsigned NULL,
        campaign_id bigint(20) unsigned NULL,
        campaign_version bigint(20) unsigned NULL,
        campaign_goal_kopeks bigint(20) unsigned NULL,
        campaign_income_kopeks bigint(20) unsigned NULL,
        campaign_refunded_kopeks bigint(20) unsigned NOT NULL DEFAULT 0,
        campaign_test tinyint(1) NULL,
        campaign_reconciled_at datetime NULL,
        yookassa_payment_id varchar(80) NULL,
        idempotence_key char(36) NULL,
        amount_value decimal(12,2) NOT NULL,
        currency char(3) NOT NULL DEFAULT 'RUB',
        donor_name varchar(160) NOT NULL,
        donor_email varchar(190) NOT NULL,
        donation_message text NULL,
        donation_message_consent_at datetime NULL,
        donation_message_consent_version varchar(32) NULL,
        frequency varchar(20) NOT NULL DEFAULT 'one_time',
        status varchar(32) NOT NULL DEFAULT 'pending',
        payment_method_id varchar(128) NULL,
        payment_method_saved tinyint(1) NOT NULL DEFAULT 0,
        cancellation_reason varchar(100) NULL,
        consent_at datetime NULL,
        consent_version varchar(32) NULL,
        offer_accepted_at datetime NULL,
        privacy_version varchar(32) NULL,
        offer_version varchar(32) NULL,
        consent_subject_hash char(64) NULL,
        thank_you_email_sent_at datetime NULL,
        anonymized_at datetime NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        paid_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY yookassa_payment_id (yookassa_payment_id),
        UNIQUE KEY idempotence_key (idempotence_key),
        KEY subscription_id (subscription_id),
        KEY campaign_reconcile (campaign_id,campaign_reconciled_at,id),
        KEY status (status),
        KEY donor_email (donor_email)
    ) {$charset_collate};");

    dbDelta("CREATE TABLE {$tables['subscriptions']} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        amount_value decimal(12,2) NOT NULL,
        currency char(3) NOT NULL DEFAULT 'RUB',
        donor_name varchar(160) NOT NULL,
        donor_email varchar(190) NOT NULL,
        status varchar(32) NOT NULL DEFAULT 'pending',
        payment_method_id varchar(128) NULL,
        cancellation_token_hash char(64) NULL,
        management_token_ciphertext text NULL,
        management_token_expires_at datetime NULL,
        next_charge_at datetime NULL,
        last_charge_at datetime NULL,
        last_payment_id bigint(20) unsigned NULL,
        failed_attempts int(10) unsigned NOT NULL DEFAULT 0,
        charge_claim_token char(36) NULL,
        charge_lease_until datetime NULL,
        activation_email_sent_at datetime NULL,
        activation_email_claim_token char(36) NULL,
        activation_email_lease_until datetime NULL,
        activation_email_attempts int(10) unsigned NOT NULL DEFAULT 0,
        cancellation_email_sent_at datetime NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        canceled_at datetime NULL,
        anonymized_at datetime NULL,
        PRIMARY KEY  (id),
        KEY donor_email (donor_email),
        KEY due_subscriptions (status,next_charge_at),
        KEY charge_recovery (status,charge_lease_until),
        KEY activation_retry (status,activation_email_lease_until)
    ) {$charset_collate};");

    dbDelta("CREATE TABLE {$tables['retention_runs']} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        dry_run tinyint(1) NOT NULL DEFAULT 0,
        source varchar(32) NOT NULL,
        report_json longtext NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY created_at (created_at)
    ) {$charset_collate};");

    dbDelta("CREATE TABLE {$tables['fundraising_outbox']} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        batch_id char(36) NOT NULL,
        event_id char(36) NOT NULL,
        event_key char(64) NOT NULL,
        kind varchar(40) NOT NULL,
        amount decimal(12,2) NULL,
        frequency varchar(20) NOT NULL,
        attribution_source varchar(16) NOT NULL DEFAULT 'unknown',
        attribution_campaign varchar(32) NULL,
        failure_code varchar(32) NULL,
        occurred_at datetime(3) NOT NULL,
        sent_at datetime(3) NOT NULL,
        body longtext NOT NULL,
        attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
        delivery_lease_until datetime NULL,
        next_attempt_at datetime NULL,
        last_error_category varchar(32) NULL,
        delivered_at datetime NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY batch_id (batch_id),
        UNIQUE KEY event_key (event_key),
        KEY pending_delivery (delivered_at,next_attempt_at,delivery_lease_until)
    ) {$charset_collate};");

    $wpdb->query("UPDATE {$tables['subscriptions']} SET management_token_expires_at = DATE_ADD(COALESCE(canceled_at, updated_at), INTERVAL 30 DAY) WHERE status = 'canceled' AND cancellation_token_hash IS NOT NULL AND management_token_expires_at IS NULL");
    if (!linka_nko_migrate_payment_consent_evidence()) {
        return;
    }
    if (!linka_nko_migrate_separate_payment_acceptance_evidence()) {
        return;
    }

    if (linka_nko_campaign_payment_columns_ready()) {
        update_option('linka_nko_donation_schema_version', LINKA_NKO_DONATION_SCHEMA_VERSION, false);
    }
}

function linka_nko_donation_tables(): array
{
    global $wpdb;

    return [
        'payments' => $wpdb->prefix . 'linka_donation_payments',
        'subscriptions' => $wpdb->prefix . 'linka_donation_subscriptions',
        'retention_runs' => $wpdb->prefix . 'linka_donation_retention_runs',
        'fundraising_outbox' => $wpdb->prefix . 'linka_fundraising_outbox',
    ];
}

function linka_nko_enqueue_payment_fundraising_event(int $payment_id, string $kind, ?string $failure_code = null): bool
{
    $payment = linka_nko_get_payment_by_id($payment_id);
    if ($payment === null) {
        return false;
    }

    $occurred_at = $kind === 'payment_created'
        ? (string) $payment->created_at
        : ($kind === 'payment_succeeded' || $kind === 'recurring_charge_succeeded' ? (string) $payment->paid_at : (string) $payment->updated_at);

    return linka_nko_enqueue_fundraising_event(
        linka_nko_fundraising_event_key('payment', $payment_id, $kind),
        $kind,
        (string) $payment->amount_value,
        (string) $payment->frequency,
        $occurred_at,
        $failure_code
    );
}

function linka_nko_payment_terminal_fundraising_event_exists(int $payment_id, string $status): bool
{
    $kinds = $status === 'succeeded'
        ? ['payment_succeeded', 'recurring_charge_succeeded']
        : ['payment_cancelled', 'recurring_charge_failed'];

    global $wpdb;
    $tables = linka_nko_donation_tables();
    foreach ($kinds as $kind) {
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$tables['fundraising_outbox']} WHERE event_key = %s LIMIT 1",
            linka_nko_fundraising_event_key('payment', $payment_id, $kind)
        ));
        if ((string) $exists === '1') {
            return true;
        }
    }

    return false;
}

function linka_nko_enqueue_subscription_cancelled_fundraising_event(int $subscription_id, string $occurred_at): bool
{
    return linka_nko_enqueue_fundraising_event(
        linka_nko_fundraising_event_key('subscription', $subscription_id, 'subscription_cancelled'),
        'subscription_cancelled',
        null,
        LINKA_NKO_DONATION_FREQUENCY_MONTHLY,
        $occurred_at,
        null
    );
}

function linka_nko_enqueue_subscription_activated_fundraising_event(int $subscription_id, string $occurred_at): bool
{
    return linka_nko_enqueue_fundraising_event(
        linka_nko_fundraising_event_key('subscription', $subscription_id, 'recurring_activated'),
        'recurring_activated',
        null,
        LINKA_NKO_DONATION_FREQUENCY_MONTHLY,
        $occurred_at,
        null
    );
}

function linka_nko_fundraising_event_key(string $entity, int $id, string $kind): string
{
    return hash_hmac('sha256', $entity . ':' . $id . ':' . $kind, wp_salt('nonce'));
}

function linka_nko_enqueue_fundraising_event(string $event_key, string $kind, ?string $amount, string $frequency, string $occurred_at, ?string $failure_code): bool
{
    $allowed_kinds = [
        'payment_created', 'payment_succeeded', 'payment_cancelled',
        'recurring_activated', 'recurring_charge_succeeded', 'recurring_charge_failed', 'subscription_cancelled',
    ];
    $monetary_kinds = ['payment_created', 'payment_succeeded', 'payment_cancelled', 'recurring_charge_succeeded', 'recurring_charge_failed'];
    if (!in_array($kind, $allowed_kinds, true)
        || !in_array($frequency, [LINKA_NKO_DONATION_FREQUENCY_ONE_TIME, LINKA_NKO_DONATION_FREQUENCY_MONTHLY], true)
        || ($kind === 'recurring_charge_failed' && !in_array($failure_code, ['declined', 'insufficient_funds', 'expired', 'temporary_unavailable', 'processing_error', 'unknown'], true))
        || ($kind !== 'recurring_charge_failed' && $failure_code !== null)) {
        return false;
    }

    $is_monetary = in_array($kind, $monetary_kinds, true);
    $formatted_amount = $amount === null ? null : number_format((float) $amount, 2, '.', '');
    if (($is_monetary && ($formatted_amount === null || (float) $formatted_amount <= 0)) || (!$is_monetary && $formatted_amount !== null)) {
        return false;
    }

    $occurred = linka_nko_fundraising_timestamp($occurred_at);
    $sent = linka_nko_fundraising_timestamp(null);
    $batch_id = wp_generate_uuid4();
    $event_id = wp_generate_uuid4();
    $record = [
        'event_id' => $event_id,
        'occurred_at' => $occurred['rfc3339'],
        'kind' => $kind,
        'frequency' => $frequency,
        'attribution_source' => 'unknown',
        'attribution_campaign' => null,
    ];
    if ($is_monetary) {
        $record['amount'] = $formatted_amount;
        $record['currency'] = 'RUB';
    }
    if ($kind === 'recurring_charge_failed') {
        $record['failure_code'] = $failure_code;
    }
    $body = linka_nko_fundraising_body($batch_id, $sent['rfc3339'], $record);
    if ($body === '') {
        return false;
    }

    global $wpdb;
    $tables = linka_nko_donation_tables();
    // This table intentionally contains only the collector contract and delivery state, never payment-provider or donor data.
    $inserted = $wpdb->insert($tables['fundraising_outbox'], [
        'batch_id' => $batch_id,
        'event_id' => $event_id,
        'event_key' => $event_key,
        'kind' => $kind,
        'amount' => $formatted_amount,
        'frequency' => $frequency,
        'attribution_source' => 'unknown',
        'attribution_campaign' => null,
        'failure_code' => $failure_code,
        'occurred_at' => $occurred['mysql'],
        'sent_at' => $sent['mysql'],
        'body' => $body,
        'created_at' => linka_nko_utc_now(),
        'updated_at' => linka_nko_utc_now(),
    ], ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);
    if ($inserted !== false) {
        return true;
    }

    $existing_key = $wpdb->get_var($wpdb->prepare(
        "SELECT event_key FROM {$tables['fundraising_outbox']} WHERE event_key = %s LIMIT 1",
        $event_key
    ));
    return is_string($existing_key) && hash_equals($event_key, $existing_key);
}

function linka_nko_fundraising_timestamp(?string $mysql_datetime): array
{
    if ($mysql_datetime !== null && $mysql_datetime !== '') {
        $timestamp = strtotime($mysql_datetime . ' UTC');
        if ($timestamp !== false) {
            return [
                'mysql' => gmdate('Y-m-d H:i:s.000', $timestamp),
                'rfc3339' => gmdate('Y-m-d\\TH:i:s.000\\Z', $timestamp),
            ];
        }
    }

    $now = microtime(true);
    $seconds = (int) floor($now);
    $milliseconds = (int) floor(($now - $seconds) * 1000);
    $fraction = str_pad((string) $milliseconds, 3, '0', STR_PAD_LEFT);
    return [
        'mysql' => gmdate('Y-m-d H:i:s', $seconds) . '.' . $fraction,
        'rfc3339' => gmdate('Y-m-d\\TH:i:s', $seconds) . '.' . $fraction . 'Z',
    ];
}

function linka_nko_fundraising_body(string $batch_id, string $sent_at, array $record): string
{
    $body = wp_json_encode([
        'schema_version' => 1,
        'batch_id' => $batch_id,
        'sent_at' => $sent_at,
        'records' => [$record],
    ], JSON_UNESCAPED_SLASHES);

    return is_string($body) ? $body : '';
}

function linka_nko_fundraising_config(): ?array
{
    $url = trim((string) getenv('LINKA_METRICS_FUNDRAISING_URL'));
    $key_id = trim((string) getenv('LINKA_METRICS_DONATION_HMAC_KEY_ID'));
    $secret = (string) getenv('LINKA_METRICS_DONATION_HMAC_SECRET');
    if ($url === '' || $key_id === '' || $secret === '') {
        return null;
    }

    $parts = wp_parse_url($url);
    if (!is_array($parts)
        || ($parts['scheme'] ?? '') !== 'https'
        || !isset($parts['host'])
        || ($parts['path'] ?? '') !== '/internal/fundraising/batches'
        || isset($parts['query'])
        || isset($parts['fragment'])
        || !preg_match('/^[a-z][a-z0-9-]{0,31}$/', $key_id)
        || strlen($secret) < 32) {
        return null;
    }

    return ['url' => $url, 'key_id' => $key_id, 'secret' => $secret];
}

function linka_nko_fundraising_headers(string $key_id, string $secret, string $batch_id, string $body, string $timestamp): array
{
    $body_sha = hash('sha256', $body);
    $canonical = implode("\n", [
        'LINKA-HMAC-V2', 'v2', 'POST', '/internal/fundraising/batches', 'nko-donations', $key_id,
        $batch_id, $timestamp, $body_sha,
    ]);
    $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $canonical, $secret, true)), '+/', '-_'), '=');

    return [
        'Content-Type' => 'application/json',
        'Idempotency-Key' => $batch_id,
        'X-Linka-Signature-Version' => 'v2',
        'X-Linka-Key-ID' => $key_id,
        'X-Linka-Caller' => 'nko-donations',
        'X-Linka-Request-ID' => $batch_id,
        'X-Linka-Timestamp' => $timestamp,
        'X-Linka-Body-SHA256' => $body_sha,
        'X-Linka-Signature' => $signature,
    ];
}

function linka_nko_drain_fundraising_outbox(): array
{
    $config = linka_nko_fundraising_config();
    if ($config === null) {
        return ['configured' => false, 'attempted' => 0, 'delivered' => 0];
    }

    global $wpdb;
    $tables = linka_nko_donation_tables();
    $now = linka_nko_utc_now();
    $items = $wpdb->get_results($wpdb->prepare(
        "SELECT id, batch_id, body, attempts FROM {$tables['fundraising_outbox']} WHERE delivered_at IS NULL AND attempts < %d AND (next_attempt_at IS NULL OR next_attempt_at <= %s) AND (delivery_lease_until IS NULL OR delivery_lease_until <= %s) ORDER BY id ASC LIMIT %d",
        LINKA_NKO_FUNDRAISING_OUTBOX_MAX_ATTEMPTS,
        $now,
        $now,
        LINKA_NKO_FUNDRAISING_OUTBOX_DRAIN_LIMIT
    ));
    $attempted = 0;
    $delivered = 0;

    foreach ($items as $item) {
        $lease_until = linka_nko_utc_after(LINKA_NKO_FUNDRAISING_OUTBOX_LEASE_SECONDS);
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['fundraising_outbox']} SET attempts = attempts + 1, delivery_lease_until = %s, updated_at = %s WHERE id = %d AND attempts = %d AND delivered_at IS NULL AND attempts < %d AND (next_attempt_at IS NULL OR next_attempt_at <= %s) AND (delivery_lease_until IS NULL OR delivery_lease_until <= %s)",
            $lease_until,
            $now,
            (int) $item->id,
            (int) $item->attempts,
            LINKA_NKO_FUNDRAISING_OUTBOX_MAX_ATTEMPTS,
            $now,
            $now
        ));
        if ($claimed !== 1) {
            continue;
        }

        $attempted++;
        $attempt_number = (int) $item->attempts + 1;
        $response = wp_remote_post($config['url'], [
            'timeout' => 5,
            'redirection' => 0,
            'reject_unsafe_urls' => true,
            'headers' => linka_nko_fundraising_headers(
                $config['key_id'],
                $config['secret'],
                (string) $item->batch_id,
                (string) $item->body,
                (string) time()
            ),
            'body' => (string) $item->body,
        ]);

        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) >= 200 && (int) wp_remote_retrieve_response_code($response) < 300) {
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE {$tables['fundraising_outbox']} SET delivered_at = %s, delivery_lease_until = NULL, next_attempt_at = NULL, last_error_category = NULL, updated_at = %s WHERE id = %d AND attempts = %d AND delivery_lease_until = %s",
                linka_nko_utc_now(),
                linka_nko_utc_now(),
                (int) $item->id,
                $attempt_number,
                $lease_until
            ));
            if ($updated === 1) {
                $delivered++;
            }
            continue;
        }

        $category = linka_nko_fundraising_delivery_error_category($response);
        $delay = min(3600, 60 * (2 ** max(0, $attempt_number - 1)));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['fundraising_outbox']} SET delivery_lease_until = NULL, next_attempt_at = %s, last_error_category = %s, updated_at = %s WHERE id = %d AND attempts = %d AND delivery_lease_until = %s",
            linka_nko_utc_after($delay),
            $category,
            linka_nko_utc_now(),
            (int) $item->id,
            $attempt_number,
            $lease_until
        ));
    }

    return ['configured' => true, 'attempted' => $attempted, 'delivered' => $delivered];
}

function linka_nko_fundraising_delivery_error_category($response): string
{
    if (is_wp_error($response)) {
        return 'network_error';
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    return $status_code === 408 || $status_code === 429 || $status_code >= 500 ? 'remote_unavailable' : 'remote_rejected';
}

function linka_nko_fundraising_failure_code(string $reason): string
{
    if ($reason === 'insufficient_funds') {
        return 'insufficient_funds';
    }
    if ($reason === 'card_expired') {
        return 'expired';
    }
    if (in_array($reason, ['internal_timeout', 'payment_expired', 'expired_on_confirmation'], true)) {
        return 'temporary_unavailable';
    }
    if (in_array($reason, ['canceled_by_merchant', 'general_decline'], true)) {
        return 'declined';
    }

    return 'unknown';
}

function linka_nko_get_request_token($value): string
{
    if (!is_scalar($value)) {
        return '';
    }

    $token = sanitize_text_field((string) wp_unslash($value));
    $token = preg_replace('/[^A-Za-z0-9_-]/', '', $token) ?: '';

    if (strlen($token) < 32 || strlen($token) > 96) {
        return '';
    }

    return $token;
}

function linka_nko_generate_subscription_token(): string
{
    return wp_generate_password(48, false, false);
}

function linka_nko_hash_subscription_token(string $token): string
{
    return hash('sha256', $token);
}

function linka_nko_encrypt_subscription_token(string $token): ?string
{
    if ($token === '' || !function_exists('openssl_encrypt')) {
        return null;
    }

    try {
        $nonce = random_bytes(12);
    } catch (Throwable $error) {
        return null;
    }
    $tag = '';
    $key = hash('sha256', wp_salt('auth') . '|linka-nko-management-token', true);
    $ciphertext = openssl_encrypt($token, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
    if (!is_string($ciphertext) || strlen($tag) !== 16) {
        return null;
    }

    return base64_encode($nonce . $tag . $ciphertext);
}

function linka_nko_decrypt_subscription_token(string $encoded): ?string
{
    if ($encoded === '' || !function_exists('openssl_decrypt')) {
        return null;
    }

    $payload = base64_decode($encoded, true);
    if (!is_string($payload) || strlen($payload) <= 28) {
        return null;
    }

    $nonce = substr($payload, 0, 12);
    $tag = substr($payload, 12, 16);
    $ciphertext = substr($payload, 28);
    $key = hash('sha256', wp_salt('auth') . '|linka-nko-management-token', true);
    $token = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

    return is_string($token) && linka_nko_get_request_token($token) === $token ? $token : null;
}

function linka_nko_get_subscription_by_token(string $token): ?object
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$tables['subscriptions']} WHERE cancellation_token_hash = %s AND (management_token_expires_at IS NULL OR management_token_expires_at > %s) LIMIT 1",
        linka_nko_hash_subscription_token($token),
        linka_nko_utc_now()
    ));

    return is_object($subscription) ? $subscription : null;
}

function linka_nko_subscription_manage_url(string $token, array $params = []): string
{
    $params = array_merge(['token' => $token], $params);

    return add_query_arg($params, home_url('/' . LINKA_NKO_DONATION_SUBSCRIPTION_PATH . '/'));
}

function linka_nko_insert_subscription(int $amount, string $donor_name, string $donor_email): ?int
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $now = linka_nko_utc_now();
    $inserted = $wpdb->insert($tables['subscriptions'], [
        'amount_value' => number_format($amount, 2, '.', ''),
        'currency' => 'RUB',
        'donor_name' => $donor_name,
        'donor_email' => $donor_email,
        'status' => 'pending',
        'created_at' => $now,
        'updated_at' => $now,
    ], ['%f', '%s', '%s', '%s', '%s', '%s', '%s']);

    return $inserted ? (int) $wpdb->insert_id : null;
}

function linka_nko_insert_payment(int $amount, string $donor_name, string $donor_email, string $frequency, ?int $subscription_id, string $message = '', array $campaign_fields = []): ?int
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $now = linka_nko_utc_now();

    $inserted = $wpdb->insert($tables['payments'], array_replace([
        'subscription_id' => $subscription_id,
        'idempotence_key' => wp_generate_uuid4(),
        'amount_value' => number_format($amount, 2, '.', ''),
        'currency' => 'RUB',
        'donor_name' => $donor_name,
        'donor_email' => $donor_email,
        'donation_message' => $message !== '' ? $message : null,
        'donation_message_consent_at' => $message !== '' ? $now : null,
        'donation_message_consent_version' => $message !== '' ? LINKA_NKO_DONATION_MESSAGE_CONSENT_VERSION : null,
        'frequency' => $frequency,
        'status' => 'pending',
        'consent_at' => $now,
        'consent_version' => LINKA_NKO_DONATION_CONSENT_VERSION,
        'offer_accepted_at' => $now,
        'privacy_version' => LINKA_NKO_PRIVACY_VERSION,
        'offer_version' => LINKA_NKO_DONATION_OFFER_VERSION,
        'consent_subject_hash' => linka_nko_consent_subject_hash($donor_email),
        'created_at' => $now,
        'updated_at' => $now,
    ], $campaign_fields));

    if (!$inserted) {
        return null;
    }

    $payment_id = (int) $wpdb->insert_id;
    return linka_nko_enqueue_payment_fundraising_event($payment_id, 'payment_created') ? $payment_id : null;
}

function linka_nko_consent_subject_hash(string $email): string
{
    return hash_hmac('sha256', strtolower(trim($email)), wp_salt('auth'));
}

function linka_nko_migrate_payment_consent_evidence(): bool
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    for ($batch = 0; $batch < 20; $batch++) {
        $payments = $wpdb->get_results("SELECT id, donor_email, created_at FROM {$tables['payments']} WHERE consent_at IS NULL ORDER BY id ASC LIMIT 500");
        if (!is_array($payments) || $payments === []) {
            return true;
        }
        foreach ($payments as $payment) {
            $wpdb->update($tables['payments'], [
                'consent_at' => (string) $payment->created_at,
                'privacy_version' => 'legacy-migrated',
                'offer_version' => 'legacy-migrated',
                'consent_subject_hash' => linka_nko_consent_subject_hash((string) $payment->donor_email),
            ], ['id' => (int) $payment->id], ['%s', '%s', '%s', '%s'], ['%d']);
        }
    }

    return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables['payments']} WHERE consent_at IS NULL") === 0;
}

function linka_nko_migrate_separate_payment_acceptance_evidence(): bool
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    for ($batch = 0; $batch < 20; $batch++) {
        $payments = $wpdb->get_results("SELECT id, consent_at FROM {$tables['payments']} WHERE consent_at IS NOT NULL AND (consent_version IS NULL OR offer_accepted_at IS NULL) ORDER BY id ASC LIMIT 500");
        if (!is_array($payments) || $payments === []) {
            return true;
        }
        foreach ($payments as $payment) {
            $wpdb->update($tables['payments'], [
                'consent_version' => 'legacy-combined',
                'offer_accepted_at' => (string) $payment->consent_at,
            ], ['id' => (int) $payment->id], ['%s', '%s'], ['%d']);
        }
    }

    return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables['payments']} WHERE consent_at IS NOT NULL AND (consent_version IS NULL OR offer_accepted_at IS NULL)") === 0;
}

function linka_nko_sync_verified_payment_from_yookassa(array $payment, ?int $fallback_local_payment_id): bool
{
    global $wpdb;
    $route = linka_nko_campaign_payment_route($payment, $fallback_local_payment_id);
    if ($route !== null) {
        return $route;
    }

    $post_sync = [];
    if ($wpdb->query('START TRANSACTION') === false) {
        return false;
    }
    if (!linka_nko_sync_payment_from_yookassa($payment, $fallback_local_payment_id, true, $post_sync)) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        return false;
    }

    if (function_exists('linka_newyear_capture_financials') && !linka_newyear_capture_financials($payment)) {
        error_log('Newyear financial snapshot requires reconciliation.');
    }
    return linka_nko_finalize_payment_sync($post_sync);
}

function linka_nko_sync_payment_from_yookassa(array $payment, ?int $fallback_local_payment_id, bool $defer_post_sync = false, array &$post_sync = []): bool
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $yookassa_payment_id = isset($payment['id']) && is_scalar($payment['id']) ? (string) $payment['id'] : '';
    if ($yookassa_payment_id === '') {
        return false;
    }

    $metadata = isset($payment['metadata']) && is_array($payment['metadata']) ? $payment['metadata'] : [];
    $local_payment_id = isset($metadata['local_payment_id']) ? (int) $metadata['local_payment_id'] : 0;
    if ($local_payment_id <= 0 && $fallback_local_payment_id !== null) {
        $local_payment_id = $fallback_local_payment_id;
    }

    $incoming_status = sanitize_key((string) ($payment['status'] ?? 'pending'));
    $existing_payment = $local_payment_id > 0
        ? linka_nko_get_payment_by_id($local_payment_id)
        : linka_nko_get_payment_by_yookassa_id($yookassa_payment_id);
    $current_status = $existing_payment !== null ? (string) $existing_payment->status : 'pending';
    $status = linka_nko_payment_status_transition($current_status, $incoming_status);
    $recoverable_local_failure = $existing_payment !== null
        && $current_status === 'failed'
        && (string) $existing_payment->cancellation_reason === 'request_error';
    $subscription_id = isset($metadata['subscription_id']) ? (int) $metadata['subscription_id'] : 0;
    if ($subscription_id <= 0 && $existing_payment !== null) {
        $subscription_id = (int) $existing_payment->subscription_id;
    }
    $subscription = $subscription_id > 0 ? linka_nko_get_subscription_by_id($subscription_id) : null;
    $is_recurring_charge = $subscription !== null
        && (string) $subscription->status === 'charging'
        && (int) $subscription->last_payment_id === $local_payment_id;
    $payment_method = isset($payment['payment_method']) && is_array($payment['payment_method']) ? $payment['payment_method'] : [];
    $payment_method_id = isset($payment_method['id']) && is_scalar($payment_method['id']) ? (string) $payment_method['id'] : '';
    $payment_method_saved = !empty($payment_method['saved']) ? 1 : 0;
    $status_regressed = $existing_payment !== null && $status !== $incoming_status;
    if ($status_regressed) {
        $payment_method_id = (string) $existing_payment->payment_method_id;
        $payment_method_saved = (int) $existing_payment->payment_method_saved;
    }
    $paid_at = null;
    if ($status === 'succeeded') {
        $paid_at = linka_nko_yookassa_datetime_to_mysql((string) ($payment['captured_at'] ?? $payment['created_at'] ?? '')) ?: linka_nko_utc_now();
    }

    $data = [
        'yookassa_payment_id' => $yookassa_payment_id,
        'status' => $status,
        'payment_method_id' => $payment_method_id !== '' ? $payment_method_id : null,
        'payment_method_saved' => $payment_method_saved,
        'updated_at' => linka_nko_utc_now(),
    ];
    $format = ['%s', '%s', '%s', '%d', '%s'];
    if ($paid_at !== null) {
        $data['paid_at'] = $paid_at;
        $format[] = '%s';
    }

    $where = $local_payment_id > 0 ? ['id' => $local_payment_id] : ['yookassa_payment_id' => $yookassa_payment_id];
    $where_format = $local_payment_id > 0 ? ['%d'] : ['%s'];
    if (!$status_regressed) {
        $updated = $wpdb->update($tables['payments'], $data, $where, $format, $where_format);
        if ($updated === false) {
            return false;
        }
    }

    $reason = '';
    if ($status === 'canceled') {
        if (isset($payment['cancellation_details']['reason']) && is_scalar($payment['cancellation_details']['reason'])) {
            $reason = sanitize_key((string) $payment['cancellation_details']['reason']);
            $wpdb->update($tables['payments'], [
                'cancellation_reason' => $reason,
                'updated_at' => linka_nko_utc_now(),
            ], $where, ['%s', '%s'], $where_format);
        } elseif ($existing_payment !== null) {
            $reason = (string) $existing_payment->cancellation_reason;
        }
    }

    if ($local_payment_id > 0
        && ($status === 'succeeded' || $status === 'canceled')
        && !linka_nko_payment_terminal_fundraising_event_exists($local_payment_id, $status)) {
        $kind = $status === 'succeeded'
            ? ($is_recurring_charge ? 'recurring_charge_succeeded' : 'payment_succeeded')
            : ($is_recurring_charge ? 'recurring_charge_failed' : 'payment_cancelled');
        $failure_code = $kind === 'recurring_charge_failed' ? linka_nko_fundraising_failure_code($reason) : null;
        if (!linka_nko_enqueue_payment_fundraising_event($local_payment_id, $kind, $failure_code)) {
            return false;
        }
    }

    $post_sync = [
        'subscription' => $subscription,
        'subscription_id' => $subscription_id,
        'status' => $status,
        'payment_method_id' => $payment_method_id,
        'payment_method_saved' => $payment_method_saved,
        'local_payment_id' => $local_payment_id,
        'recoverable_local_failure' => $recoverable_local_failure,
        'tables' => $tables,
        'where' => $where,
        'where_format' => $where_format,
    ];
    if ($defer_post_sync) {
        return true;
    }

    return linka_nko_finalize_payment_sync($post_sync);
}

function linka_nko_finalize_payment_sync(array $post_sync): bool
{
    global $wpdb;
    $subscription = $post_sync['subscription'] ?? null;
    $subscription_id = (int) ($post_sync['subscription_id'] ?? 0);
    $status = (string) ($post_sync['status'] ?? '');
    $payment_method_id = (string) ($post_sync['payment_method_id'] ?? '');
    $payment_method_saved = !empty($post_sync['payment_method_saved']);
    $local_payment_id = (int) ($post_sync['local_payment_id'] ?? 0);
    $recoverable_local_failure = !empty($post_sync['recoverable_local_failure']);
    $tables = $post_sync['tables'] ?? [];
    $where = $post_sync['where'] ?? [];
    $where_format = $post_sync['where_format'] ?? [];

    if ($subscription !== null && (string) $subscription->status === 'canceled') {
        $wpdb->update($tables['payments'], [
            'payment_method_id' => null,
            'updated_at' => linka_nko_utc_now(),
        ], $where, ['%s', '%s'], $where_format);
        return true;
    }

    if ($subscription_id > 0) {
        linka_nko_sync_subscription_from_payment($subscription_id, $status, $payment_method_id, (bool) $payment_method_saved, $local_payment_id, $recoverable_local_failure);
    }

    if ($status === 'succeeded' && $local_payment_id > 0) {
        linka_nko_maybe_send_one_time_thank_you_email($local_payment_id);
    }

    return true;
}

function linka_nko_sync_subscription_from_payment(int $subscription_id, string $payment_status, string $payment_method_id, bool $payment_method_saved, int $local_payment_id, bool $recoverable_local_failure = false): void
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $now = linka_nko_utc_now();
    $subscription = linka_nko_get_subscription_by_id($subscription_id);
    if ($subscription !== null && (string) $subscription->status === 'canceled') {
        return;
    }

    if ($payment_status === 'succeeded'
        && $payment_method_saved
        && $payment_method_id !== ''
        && $subscription !== null
        && (in_array((string) $subscription->status, ['pending', 'activation_pending'], true) || ($recoverable_local_failure && (string) $subscription->status === 'failed'))) {
        $activation_statuses = $recoverable_local_failure ? "('pending', 'activation_pending', 'failed')" : "('pending', 'activation_pending')";
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET status = 'activation_pending', payment_method_id = %s, last_charge_at = %s, next_charge_at = NULL, last_payment_id = %d, failed_attempts = 0, charge_claim_token = NULL, charge_lease_until = NULL, updated_at = %s WHERE id = %d AND status IN {$activation_statuses}",
            $payment_method_id,
            $now,
            $local_payment_id,
            $now,
            $subscription_id
        ));
        linka_nko_maybe_send_subscription_activation_email($subscription_id);
        return;
    }

    if ($payment_status === 'succeeded'
        && $subscription !== null
        && (string) $subscription->status === 'charging'
        && (int) $subscription->last_payment_id === $local_payment_id
        && (string) $subscription->payment_method_id !== '') {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET status = 'active', last_charge_at = %s, next_charge_at = %s, failed_attempts = 0, charge_claim_token = NULL, charge_lease_until = NULL, updated_at = %s WHERE id = %d AND status = 'charging' AND last_payment_id = %d",
            $now,
            linka_nko_next_monthly_charge_at($now),
            $now,
            $subscription_id,
            $local_payment_id
        ));
        return;
    }

    if ($payment_status === 'succeeded' && $subscription !== null && in_array((string) $subscription->status, ['pending', 'activation_pending'], true)) {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET status = 'failed', last_charge_at = %s, last_payment_id = %d, failed_attempts = failed_attempts + 1, charge_claim_token = NULL, charge_lease_until = NULL, updated_at = %s WHERE id = %d AND status IN ('pending', 'activation_pending')",
            $now,
            $local_payment_id,
            $now,
            $subscription_id
        ));
        return;
    }

    if ($payment_status === 'canceled') {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET status = 'failed', failed_attempts = failed_attempts + 1, charge_claim_token = NULL, charge_lease_until = NULL, updated_at = %s WHERE id = %d AND (status IN ('pending', 'activation_pending') OR (status = 'charging' AND last_payment_id = %d))",
            $now,
            $subscription_id,
            $local_payment_id
        ));
    }
}

function linka_nko_get_subscription_by_id(int $subscription_id): ?object
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tables['subscriptions']} WHERE id = %d", $subscription_id));

    return is_object($subscription) ? $subscription : null;
}

function linka_nko_get_subscription_by_id_for_update(int $subscription_id): ?object
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tables['subscriptions']} WHERE id = %d FOR UPDATE", $subscription_id));

    return is_object($subscription) ? $subscription : null;
}

function linka_nko_get_payment_by_id(int $payment_id): ?object
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tables['payments']} WHERE id = %d", $payment_id));

    return is_object($payment) ? $payment : null;
}

function linka_nko_get_payment_by_yookassa_id(string $payment_id): ?object
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tables['payments']} WHERE yookassa_payment_id = %s", $payment_id));

    return is_object($payment) ? $payment : null;
}

function linka_nko_get_successful_donation_total(): float
{
    $api_total = get_option('linka_nko_donation_total_api', false);
    if ($api_total !== false && is_numeric($api_total)) {
        return (float) $api_total;
    }

    global $wpdb;
    $tables = linka_nko_donation_tables();
    $total = $wpdb->get_var("SELECT COALESCE(SUM(amount_value), 0) FROM {$tables['payments']} WHERE status = 'succeeded'");

    return (float) $total;
}

function linka_nko_register_donations_admin_page(): void
{
    add_menu_page(
        'Пожертвования',
        'Пожертвования',
        'manage_options',
        'linka-nko-donations',
        'linka_nko_render_donations_admin_page',
        'dashicons-heart',
        58
    );
}

function linka_nko_render_donations_admin_page(): void
{
    require_once __DIR__ . '/linka-nko-donations-admin.php';
    linka_nko_donations_admin_page();
}

function linka_nko_render_donations_admin_support_sections(): void
{
    if (!current_user_can('manage_options')) {
        wp_die('Недостаточно прав.', '', ['response' => 403]);
    }

    global $wpdb;
    $tables = linka_nko_donation_tables();
    $active_subscriptions = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables['subscriptions']} WHERE status = 'active'");
    $subscriptions = $wpdb->get_results("SELECT * FROM {$tables['subscriptions']} ORDER BY created_at DESC LIMIT 50");
    $retention_plan = linka_nko_retention_plan();
    $retention_runs = linka_nko_retention_recent_runs();
    ?>
      <h2>Ежемесячные пожертвования</h2>
      <p>Активных ежемесячных: <?php echo esc_html((string) $active_subscriptions); ?>. Последние 50 подписок; фильтры аналитики к этому разделу не применяются.</p>
      <div class="linka-admin-scroll" tabindex="0" role="region" aria-label="Ежемесячные пожертвования">
        <table class="widefat striped linka-admin-subscriptions-table">
        <thead><tr><th>ID</th><th>Создано</th><th>Сумма</th><th>Статус</th><th>Следующее списание</th><th>Жертвователь</th><th>Email</th><th>Payment method</th></tr></thead>
        <tbody>
          <?php if ($subscriptions === []) : ?>
            <tr><td colspan="8">Подписок пока нет.</td></tr>
          <?php else : ?>
            <?php foreach ($subscriptions as $subscription) : $anonymous = !empty($subscription->anonymized_at); ?>
              <tr>
                <td><?php echo esc_html((string) $subscription->id); ?></td>
                <td><?php echo esc_html(linka_nko_format_admin_datetime((string) $subscription->created_at)); ?></td>
                <td><?php echo esc_html(linka_nko_donations_admin_money(linka_nko_donations_admin_kopeks((string) $subscription->amount_value))); ?> ₽</td>
                <td><?php echo esc_html(linka_nko_subscription_status_label((string) $subscription->status)); ?></td>
                <td><?php echo esc_html(linka_nko_format_admin_datetime((string) $subscription->next_charge_at)); ?></td>
                <td><?php echo esc_html($anonymous ? 'обезличено' : ((string) $subscription->donor_name ?: '—')); ?></td>
                <td><?php if (!$anonymous && (string) $subscription->donor_email !== '') : ?><a href="mailto:<?php echo esc_attr((string) $subscription->donor_email); ?>"><?php echo esc_html((string) $subscription->donor_email); ?></a><?php else : ?>—<?php endif; ?></td>
                <td><?php echo esc_html($anonymous ? '—' : ((string) $subscription->payment_method_id ?: '—')); ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      </div>

      <h2>Хранение и обезличивание</h2>
      <?php if (isset($_GET['retention_dry_run']) && $_GET['retention_dry_run'] === '1') : ?>
        <div class="notice notice-success"><p>Dry-run выполнен. Персональные данные не изменялись; отчет сохранен в журнале ниже.</p></div>
      <?php endif; ?>
      <p>Ежедневная задача обезличивает просроченные записи. Dry-run только считает кандидатов и сохраняет неперсональный отчет.</p>
      <ul>
        <?php foreach ($retention_plan['counts'] as $retention_name => $retention_count) : ?>
          <li><code><?php echo esc_html((string) $retention_name); ?></code>: <?php echo esc_html((string) $retention_count); ?></li>
        <?php endforeach; ?>
      </ul>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="linka_nko_retention_dry_run">
        <?php wp_nonce_field('linka_nko_retention_dry_run'); ?>
        <button class="button" type="submit">Выполнить retention dry-run</button>
      </form>
      <div class="linka-admin-scroll" tabindex="0" role="region" aria-label="Журнал хранения и обезличивания">
      <table class="widefat striped">
        <thead><tr><th>Дата</th><th>Режим</th><th>Источник</th><th>Отчет</th></tr></thead>
        <tbody>
          <?php if ($retention_runs === []) : ?>
            <tr><td colspan="4">Запусков пока нет.</td></tr>
          <?php else : ?>
            <?php foreach ($retention_runs as $retention_run) : ?>
              <tr>
                <td><?php echo esc_html(linka_nko_format_admin_datetime((string) $retention_run->created_at)); ?></td>
                <td><?php echo !empty($retention_run->dry_run) ? 'dry-run' : 'apply'; ?></td>
                <td><?php echo esc_html((string) $retention_run->source); ?></td>
                <td><code><?php echo esc_html((string) $retention_run->report_json); ?></code></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      </div>
    <?php
}

function linka_nko_maybe_send_one_time_thank_you_email(int $payment_id): void
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $payment = linka_nko_get_payment_by_id($payment_id);
    if ($payment === null || !empty($payment->anonymized_at) || (string) $payment->frequency !== LINKA_NKO_DONATION_FREQUENCY_ONE_TIME) {
        return;
    }

    if ((string) $payment->status !== 'succeeded' || (string) $payment->thank_you_email_sent_at !== '') {
        return;
    }

    $now = linka_nko_utc_now();
    $updated_at_sql = empty($payment->campaign_id) ? $wpdb->prepare(', updated_at = %s', $now) : '';
    $claimed = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['payments']} SET thank_you_email_sent_at = %s{$updated_at_sql} WHERE id = %d AND thank_you_email_sent_at IS NULL AND anonymized_at IS NULL AND status = 'succeeded'",
        $now,
        $payment_id
    ));
    if ($claimed !== 1) {
        return;
    }

    if (!linka_nko_send_one_time_thank_you_email($payment)) {
        $reset = ['thank_you_email_sent_at' => null];
        if (empty($payment->campaign_id)) {
            $reset['updated_at'] = linka_nko_utc_now();
        }
        $wpdb->update($tables['payments'], $reset, ['id' => $payment_id]);
        error_log('Donation thank-you email failed for payment ' . $payment_id);
    }
}

function linka_nko_send_one_time_thank_you_email(object $payment): bool
{
    if (function_exists('linka_newyear_attribution') && linka_newyear_attribution((int) $payment->id) !== null) {
        return wp_mail((string) $payment->donor_email, 'Спасибо, что верите в нас!',
            "Спасибо, что верите в нас!\n\nБлагодарим вас за поддержку нашего проекта. Благодаря вам мы можем продолжать своё дело, развивать технологии и открывать новые возможности для людей с инвалидностью.\n\nВместе мы можем больше!\n\nС уважением и благодарностью,\nкоманда LINKa");
    }
    $amount = linka_nko_format_amount((float) $payment->amount_value);
    $purpose = empty($payment->campaign_id)
        ? 'поддержка уставной деятельности АНО «Линка»'
        : 'целевой сбор АНО «Линка» № ' . (int) $payment->campaign_id;
    $body = "Здравствуйте!\n\n"
        . "Спасибо за добровольное пожертвование в пользу АНО «Линка».\n\n"
        . "Сумма пожертвования: {$amount} ₽\n"
        . "Назначение: {$purpose}\n\n"
        . "Ваш вклад помогает развивать доступную среду и поддерживать программы альтернативной и дополнительной коммуникации для людей с ОВЗ.\n\n"
        . "Пожертвование не является оплатой товаров, работ или услуг.\n\n"
        . "Если у вас есть вопросы или пожертвование было отправлено ошибочно, напишите нам: feedback@linka.su\n\n"
        . "Спасибо!\nАНО «Линка»";

    return wp_mail((string) $payment->donor_email, 'Спасибо за пожертвование АНО «Линка»', $body);
}

function linka_nko_ensure_subscription_management_token(int $subscription_id): ?string
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription = linka_nko_get_subscription_by_id($subscription_id);
    if ($subscription === null || (string) $subscription->status !== 'activation_pending') {
        return null;
    }

    $existing_ciphertext = (string) $subscription->management_token_ciphertext;
    $existing_token = linka_nko_decrypt_subscription_token($existing_ciphertext);
    if ($existing_token !== null && hash_equals((string) $subscription->cancellation_token_hash, linka_nko_hash_subscription_token($existing_token))) {
        return $existing_token;
    }

    $token = linka_nko_generate_subscription_token();
    $ciphertext = linka_nko_encrypt_subscription_token($token);
    if ($ciphertext === null) {
        return null;
    }

    $now = linka_nko_utc_now();
    if ($existing_ciphertext === '') {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET cancellation_token_hash = %s, management_token_ciphertext = %s, management_token_expires_at = NULL, updated_at = %s WHERE id = %d AND status = 'activation_pending' AND management_token_ciphertext IS NULL",
            linka_nko_hash_subscription_token($token),
            $ciphertext,
            $now,
            $subscription_id
        ));
    } else {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET cancellation_token_hash = %s, management_token_ciphertext = %s, management_token_expires_at = NULL, updated_at = %s WHERE id = %d AND status = 'activation_pending' AND management_token_ciphertext = %s",
            linka_nko_hash_subscription_token($token),
            $ciphertext,
            $now,
            $subscription_id,
            $existing_ciphertext
        ));
    }

    $subscription = linka_nko_get_subscription_by_id($subscription_id);
    if ($subscription === null) {
        return null;
    }
    $stored_token = linka_nko_decrypt_subscription_token((string) $subscription->management_token_ciphertext);
    if ($stored_token === null || !hash_equals((string) $subscription->cancellation_token_hash, linka_nko_hash_subscription_token($stored_token))) {
        return null;
    }

    return $stored_token;
}

function linka_nko_maybe_send_subscription_activation_email(int $subscription_id): bool
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $token = linka_nko_ensure_subscription_management_token($subscription_id);
    if ($token === null) {
        return false;
    }

    $now = linka_nko_utc_now();
    $claim_token = wp_generate_uuid4();
    $lease_until = linka_nko_utc_after(LINKA_NKO_ACTIVATION_LEASE_SECONDS);
    $claimed = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['subscriptions']} SET activation_email_claim_token = %s, activation_email_lease_until = %s, activation_email_attempts = activation_email_attempts + 1, updated_at = %s WHERE id = %d AND status = 'activation_pending' AND activation_email_sent_at IS NULL AND management_token_ciphertext IS NOT NULL AND (activation_email_lease_until IS NULL OR activation_email_lease_until <= %s)",
        $claim_token,
        $lease_until,
        $now,
        $subscription_id,
        $now
    ));
    if ($claimed !== 1) {
        return false;
    }

    $wpdb->query('START TRANSACTION');
    $subscription = linka_nko_get_subscription_by_id_for_update($subscription_id);
    if ($subscription === null
        || (string) $subscription->status !== 'activation_pending'
        || !hash_equals((string) $subscription->activation_email_claim_token, $claim_token)) {
        $wpdb->query('ROLLBACK');
        return false;
    }

    if (!linka_nko_send_subscription_activation_email($subscription, $token)) {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET activation_email_claim_token = NULL, activation_email_lease_until = NULL, updated_at = %s WHERE id = %d AND status = 'activation_pending' AND activation_email_claim_token = %s",
            linka_nko_utc_now(),
            $subscription_id,
            $claim_token
        ));
        $wpdb->query('COMMIT');
        return false;
    }

    $sent_at = linka_nko_utc_now();
    $activated = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['subscriptions']} SET status = 'active', activation_email_sent_at = %s, activation_email_claim_token = NULL, activation_email_lease_until = NULL, next_charge_at = %s, updated_at = %s WHERE id = %d AND status = 'activation_pending' AND activation_email_claim_token = %s",
        $sent_at,
        linka_nko_next_monthly_charge_at($sent_at),
        $sent_at,
        $subscription_id,
        $claim_token
    ));
    if ($activated !== 1 || !linka_nko_enqueue_subscription_activated_fundraising_event($subscription_id, $sent_at)) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    $wpdb->query('COMMIT');

    return true;
}

function linka_nko_cancel_subscription_record(object $subscription): bool
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription_id = (int) $subscription->id;
    $now = linka_nko_utc_now();

    $wpdb->query('START TRANSACTION');
    $locked_subscription = linka_nko_get_subscription_by_id_for_update($subscription_id);
    if ($locked_subscription === null) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    if ((string) $locked_subscription->status !== 'canceled') {
        $canceled = $wpdb->update($tables['subscriptions'], [
            'status' => 'canceled',
            'payment_method_id' => null,
            'next_charge_at' => null,
            'charge_claim_token' => null,
            'charge_lease_until' => null,
            'activation_email_claim_token' => null,
            'activation_email_lease_until' => null,
            'management_token_expires_at' => linka_nko_utc_after(LINKA_NKO_MANAGEMENT_TOKEN_AFTER_CANCELLATION_SECONDS),
            'canceled_at' => $now,
            'updated_at' => $now,
        ], ['id' => $subscription_id], ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
        if ($canceled !== 1) {
            $wpdb->query('ROLLBACK');
            return false;
        }

        $payments_updated = $wpdb->update($tables['payments'], [
            'payment_method_id' => null,
            'updated_at' => $now,
        ], ['subscription_id' => $subscription_id], ['%s', '%s'], ['%d']);
        if ($payments_updated === false) {
            $wpdb->query('ROLLBACK');
            return false;
        }
        if (!linka_nko_enqueue_subscription_cancelled_fundraising_event($subscription_id, $now)) {
            $wpdb->query('ROLLBACK');
            return false;
        }
    }
    $wpdb->query('COMMIT');

    $subscription = linka_nko_get_subscription_by_id($subscription_id) ?: $subscription;
    $mail_claimed = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['subscriptions']} SET cancellation_email_sent_at = %s, updated_at = %s WHERE id = %d AND cancellation_email_sent_at IS NULL",
        $now,
        $now,
        $subscription_id
    ));
    if ($mail_claimed !== 1) {
        return true;
    }

    if (!linka_nko_send_subscription_cancellation_email($subscription)) {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET cancellation_email_sent_at = NULL, updated_at = %s WHERE id = %d AND cancellation_email_sent_at = %s",
            linka_nko_utc_now(),
            $subscription_id,
            $now
        ));
    }

    return true;
}

function linka_nko_expire_canceled_management_tokens(): int
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $expired = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['subscriptions']} SET cancellation_token_hash = NULL, management_token_ciphertext = NULL, management_token_expires_at = NULL, updated_at = %s WHERE status = 'canceled' AND management_token_expires_at IS NOT NULL AND management_token_expires_at <= %s AND (cancellation_token_hash IS NOT NULL OR management_token_ciphertext IS NOT NULL)",
        linka_nko_utc_now(),
        linka_nko_utc_now()
    ));

    return is_int($expired) && $expired > 0 ? $expired : 0;
}

function linka_nko_maybe_expire_management_tokens(): void
{
    $last_cleanup = (int) get_option('linka_nko_management_token_cleanup_at', 0);
    if ($last_cleanup > 0 && time() - $last_cleanup < DAY_IN_SECONDS) {
        return;
    }

    update_option('linka_nko_management_token_cleanup_at', time(), false);
    linka_nko_expire_canceled_management_tokens();
}

function linka_nko_send_subscription_activation_email(object $subscription, string $token): bool
{
    $amount = linka_nko_format_amount((float) $subscription->amount_value);
    $manage_url = linka_nko_subscription_manage_url($token);
    $body = "Здравствуйте!\n\n"
        . "Спасибо за поддержку АНО «Линка».\n\n"
        . "Вы подключили ежемесячное добровольное пожертвование:\n"
        . "Сумма: {$amount} ₽\n"
        . "Периодичность: один раз в месяц\n\n"
        . "Пожертвование не является оплатой товаров, работ или услуг.\n\n"
        . "Управлять ежемесячным пожертвованием и отключить последующие списания можно по ссылке:\n"
        . $manage_url . "\n\n"
        . "Если у вас есть вопросы, напишите нам: feedback@linka.su\n\n"
        . "Спасибо!\nАНО «Линка»";
    if (function_exists('linka_newyear_attribution') && !empty($subscription->last_payment_id)
        && linka_newyear_attribution((int) $subscription->last_payment_id) !== null) {
        $body = "Спасибо, что верите в нас!\n\nБлагодарим вас за поддержку нашего проекта. Благодаря вам мы можем продолжать своё дело, развивать технологии и открывать новые возможности для людей с инвалидностью.\n\nВместе мы можем больше!\n\nС уважением и благодарностью,\nкоманда LINKa\n\n" . $body;
    }

    return wp_mail((string) $subscription->donor_email, 'Ежемесячное пожертвование АНО «Линка» подключено', $body);
}

function linka_nko_send_subscription_cancellation_email(object $subscription): bool
{
    $body = "Здравствуйте!\n\n"
        . "Ежемесячное добровольное пожертвование отключено.\n\n"
        . "Сохраненный способ оплаты удален из нашей системы. Новых списаний по этому ежемесячному пожертвованию не будет.\n\n"
        . "Спасибо за поддержку АНО «Линка».\n\n"
        . "Если у вас есть вопросы, напишите нам: feedback@linka.su";

    return wp_mail((string) $subscription->donor_email, 'Ежемесячное пожертвование АНО «Линка» отключено', $body);
}

function linka_nko_subscription_status_label(string $status): string
{
    if ($status === 'active') {
        return 'Активно';
    }
    if ($status === 'canceled') {
        return 'Отключено';
    }
    if ($status === 'pending') {
        return 'Ожидает подтверждения';
    }
    if ($status === 'activation_pending') {
        return 'Ожидает отправки ссылки управления';
    }
    if ($status === 'charging') {
        return 'Выполняется списание';
    }

    return 'Не активно';
}

function linka_nko_payment_status_label(string $status): string
{
    if ($status === 'succeeded') {
        return 'Успешен';
    }
    if ($status === 'pending') {
        return 'Ожидает оплаты';
    }
    if ($status === 'canceled') {
        return 'Отменен';
    }
    if ($status === 'failed') {
        return 'Ошибка';
    }

    return $status;
}

function linka_nko_frequency_label(string $frequency): string
{
    if ($frequency === LINKA_NKO_DONATION_FREQUENCY_MONTHLY) {
        return 'Ежемесячно';
    }

    return 'Разово';
}

function linka_nko_format_amount(float $amount): string
{
    return number_format($amount, 0, ',', ' ');
}

function linka_nko_format_admin_datetime(string $mysql_datetime): string
{
    if ($mysql_datetime === '') {
        return '';
    }

    $timestamp = strtotime($mysql_datetime . ' UTC');
    if ($timestamp === false) {
        return '';
    }

    return wp_date('d.m.Y H:i', $timestamp);
}

function linka_nko_format_date(string $mysql_datetime): string
{
    if ($mysql_datetime === '') {
        return '';
    }

    $timestamp = strtotime($mysql_datetime . ' UTC');
    if ($timestamp === false) {
        return '';
    }

    return wp_date('d.m.Y', $timestamp);
}

function linka_nko_mask_email(string $email): string
{
    if (!is_email($email)) {
        return '';
    }

    [$local, $domain] = explode('@', $email, 2);
    $prefix = substr($local, 0, min(2, strlen($local)));

    return $prefix . str_repeat('*', max(2, strlen($local) - strlen($prefix))) . '@' . $domain;
}

function linka_nko_get_due_subscriptions(int $limit, ?string $cutoff = null): array
{
    global $wpdb;
    $tables = linka_nko_donation_tables();

    $cutoff_sql = $cutoff === null ? '' : $wpdb->prepare(' AND next_charge_at >= %s', $cutoff);
    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$tables['subscriptions']} WHERE status = 'active' AND next_charge_at IS NOT NULL{$cutoff_sql} AND next_charge_at <= %s ORDER BY next_charge_at ASC LIMIT %d",
        linka_nko_utc_now(),
        $limit
    ));
}

function linka_nko_get_charging_subscriptions(int $limit, ?string $cutoff = null): array
{
    global $wpdb;
    $tables = linka_nko_donation_tables();

    if ($cutoff === null) {
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$tables['subscriptions']} WHERE status = 'charging' AND (charge_lease_until IS NULL OR charge_lease_until <= %s) ORDER BY COALESCE(charge_lease_until, updated_at) ASC LIMIT %d",
            linka_nko_utc_now(),
            $limit
        ));
    }

    return $wpdb->get_results($wpdb->prepare(
        "SELECT subscriptions.* FROM {$tables['subscriptions']} subscriptions INNER JOIN {$tables['payments']} payments ON payments.id = subscriptions.last_payment_id WHERE subscriptions.status = 'charging' AND payments.created_at >= %s AND (subscriptions.charge_lease_until IS NULL OR subscriptions.charge_lease_until <= %s) ORDER BY COALESCE(subscriptions.charge_lease_until, subscriptions.updated_at) ASC LIMIT %d",
        $cutoff,
        linka_nko_utc_now(),
        $limit
    ));
}

function linka_nko_count_pre_cutoff_due_subscriptions(string $cutoff, int $limit): int
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM (SELECT id FROM {$tables['subscriptions']} WHERE status = 'active' AND next_charge_at IS NOT NULL AND next_charge_at < %s AND next_charge_at <= %s LIMIT %d) skipped",
        $cutoff,
        linka_nko_utc_now(),
        $limit
    ));
}

function linka_nko_count_pre_cutoff_charging_attempts(string $cutoff, int $limit): int
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM (SELECT subscriptions.id FROM {$tables['subscriptions']} subscriptions LEFT JOIN {$tables['payments']} payments ON payments.id = subscriptions.last_payment_id WHERE subscriptions.status = 'charging' AND (payments.created_at IS NULL OR payments.created_at < %s) LIMIT %d) skipped",
        $cutoff,
        $limit
    ));
}

function linka_nko_get_pending_activation_subscriptions(int $limit): array
{
    global $wpdb;
    $tables = linka_nko_donation_tables();

    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$tables['subscriptions']} WHERE status = 'activation_pending' AND activation_email_sent_at IS NULL AND (activation_email_lease_until IS NULL OR activation_email_lease_until <= %s) ORDER BY updated_at ASC LIMIT %d",
        linka_nko_utc_now(),
        $limit
    ));
}

function linka_nko_prepare_subscription_charge(object $subscription, ?string $cutoff = null): ?array
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription_id = (int) $subscription->id;
    $next_charge_at = (string) $subscription->next_charge_at;
    $now = linka_nko_utc_now();
    if ($subscription_id <= 0 || $next_charge_at === '' || !linka_nko_recurring_state_can_claim_charge((array) $subscription, $now, $cutoff)) {
        return null;
    }

    $claim_token = wp_generate_uuid4();
    $lease_until = linka_nko_utc_after(LINKA_NKO_CHARGE_LEASE_SECONDS);
    $wpdb->query('START TRANSACTION');
    $cutoff_sql = $cutoff === null ? '' : $wpdb->prepare(' AND next_charge_at >= %s', $cutoff);
    $claimed = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['subscriptions']} SET status = 'charging', charge_claim_token = %s, charge_lease_until = %s, updated_at = %s WHERE id = %d AND status = 'active' AND next_charge_at = %s{$cutoff_sql} AND next_charge_at <= %s AND (charge_lease_until IS NULL OR charge_lease_until <= %s)",
        $claim_token,
        $lease_until,
        $now,
        $subscription_id,
        $next_charge_at,
        $now,
        $now
    ));
    if ($claimed !== 1) {
        $wpdb->query('ROLLBACK');
        return null;
    }

    $acceptance = $wpdb->get_row($wpdb->prepare(
        "SELECT offer_version, offer_accepted_at, consent_at, consent_version, privacy_version, consent_subject_hash FROM {$tables['payments']} WHERE subscription_id = %d ORDER BY id ASC LIMIT 1",
        $subscription_id
    ), ARRAY_A);
    if ($wpdb->last_error !== '' || !is_array($acceptance)) {
        $wpdb->query('ROLLBACK');
        return null;
    }

    $payment_id = linka_nko_insert_payment(
        (int) $subscription->amount_value,
        (string) $subscription->donor_name,
        (string) $subscription->donor_email,
        LINKA_NKO_DONATION_FREQUENCY_MONTHLY,
        $subscription_id,
        '',
        $acceptance
    );
    if ($payment_id === null) {
        $wpdb->query('ROLLBACK');
        return null;
    }

    $linked = $wpdb->update($tables['subscriptions'], [
        'last_payment_id' => $payment_id,
        'updated_at' => $now,
    ], ['id' => $subscription_id, 'status' => 'charging', 'charge_claim_token' => $claim_token], ['%d', '%s'], ['%d', '%s', '%s']);
    if ($linked !== 1) {
        $wpdb->query('ROLLBACK');
        return null;
    }

    $wpdb->query('COMMIT');

    $claimed_subscription = linka_nko_get_subscription_by_id($subscription_id);
    $payment = linka_nko_get_payment_by_id($payment_id);
    if ($claimed_subscription === null || $payment === null) {
        return null;
    }

    return ['subscription' => $claimed_subscription, 'payment' => $payment, 'claim_token' => $claim_token];
}

function linka_nko_reclaim_subscription_charge(object $subscription): ?array
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription_id = (int) $subscription->id;
    $payment_id = (int) $subscription->last_payment_id;
    if ($subscription_id <= 0 || $payment_id <= 0) {
        return null;
    }

    $now = linka_nko_utc_now();
    $claim_token = wp_generate_uuid4();
    $lease_until = linka_nko_utc_after(LINKA_NKO_CHARGE_LEASE_SECONDS);
    $claimed = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['subscriptions']} SET charge_claim_token = %s, charge_lease_until = %s, updated_at = %s WHERE id = %d AND status = 'charging' AND last_payment_id = %d AND (charge_lease_until IS NULL OR charge_lease_until <= %s)",
        $claim_token,
        $lease_until,
        $now,
        $subscription_id,
        $payment_id,
        $now
    ));
    if ($claimed !== 1) {
        return null;
    }

    $claimed_subscription = linka_nko_get_subscription_by_id($subscription_id);
    $payment = linka_nko_get_payment_by_id($payment_id);
    if ($claimed_subscription === null || $payment === null) {
        return null;
    }

    return ['subscription' => $claimed_subscription, 'payment' => $payment, 'claim_token' => $claim_token];
}

function linka_nko_mark_payment_failed(int $payment_id, string $reason): void
{
    global $wpdb;
    $tables = linka_nko_donation_tables();
    $subscription_id = (int) $wpdb->get_var($wpdb->prepare("SELECT subscription_id FROM {$tables['payments']} WHERE id = %d", $payment_id));

    $changed = $wpdb->query($wpdb->prepare(
        "UPDATE {$tables['payments']} SET status = 'failed', cancellation_reason = %s, updated_at = %s WHERE id = %d AND status IN ('pending','waiting_for_capture')",
        $reason, linka_nko_utc_now(), $payment_id
    ));
    if (!$changed) {
        return;
    }

    if ($subscription_id > 0) {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$tables['subscriptions']} SET status = 'failed', failed_attempts = failed_attempts + 1, charge_claim_token = NULL, charge_lease_until = NULL, updated_at = %s WHERE id = %d AND (status IN ('pending', 'activation_pending') OR (status = 'charging' AND last_payment_id = %d))",
            linka_nko_utc_now(),
            $subscription_id,
            $payment_id
        ));
    }
}

function linka_nko_log_bad_yookassa_response(int $status_code, $body): void
{
    $error_details = [];
    if (is_array($body)) {
        foreach (['type', 'id', 'code', 'description', 'parameter'] as $field) {
            if (isset($body[$field]) && is_scalar($body[$field])) {
                $error_details[$field] = substr(wp_strip_all_tags((string) $body[$field]), 0, 300);
            }
        }
    }

    error_log('YooKassa donation bad response: HTTP ' . $status_code . ' ' . wp_json_encode($error_details, JSON_UNESCAPED_UNICODE));
}

function linka_nko_utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function linka_nko_utc_after(int $seconds): string
{
    return gmdate('Y-m-d H:i:s', time() + max(0, $seconds));
}

function linka_nko_next_monthly_charge_at(string $from): string
{
    $timestamp = strtotime($from . ' UTC +1 month');
    if ($timestamp === false) {
        $timestamp = time() + MONTH_IN_SECONDS;
    }

    return gmdate('Y-m-d H:i:s', $timestamp);
}

function linka_nko_yookassa_datetime_to_mysql(string $value): ?string
{
    if ($value === '') {
        return null;
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return null;
    }

    return gmdate('Y-m-d H:i:s', $timestamp);
}
