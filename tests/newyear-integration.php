<?php
if (PHP_SAPI !== 'cli' || getenv('WORDPRESS_DB_NAME') !== 'campaigns_ci'
    || getenv('WORDPRESS_DB_USER') !== 'campaign_test'
    || !in_array(getenv('WORDPRESS_DB_HOST'), ['127.0.0.1:33306', '127.0.0.1:3306'], true)) {
    throw new RuntimeException('An isolated campaign test database is required.');
}
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
$_SERVER['HTTP_HOST'] = 'campaigns.test';
require '/var/www/html/wp-load.php';
add_filter('pre_wp_mail', '__return_true');
function ny_check(bool $result, string $reason): void {
    if (!$result) { throw new RuntimeException($reason); }
}
ny_check(linka_newyear_install(), 'Additive schema installation failed.');
ny_check(linka_newyear_install(), 'Installation must be idempotent.');
$wpdb->query('START TRANSACTION');
$subscription = linka_nko_insert_subscription(1000, 'Synthetic', 'newyear@example.test');
$acceptance = [
    'offer_version' => '2026-12-04',
    'offer_accepted_at' => '2026-12-04 01:02:03',
    'consent_at' => '2026-12-04 01:02:04',
    'consent_version' => 'synthetic-old-consent',
    'privacy_version' => 'synthetic-old-privacy',
    'consent_subject_hash' => hash('sha256', 'synthetic-old-subject'),
];
$first = linka_nko_insert_payment(1000, 'Synthetic', 'newyear@example.test', 'monthly', $subscription, 'Original message', array_merge($acceptance, [
    'status' => 'succeeded', 'created_at' => '2026-12-04 01:02:05',
]));
ny_check($first !== null && linka_newyear_attribute($first, $subscription, ['newyear_source' => '1', 'utm_source' => 'ci']), 'Initial payment must save its attribution.');
$wpdb->query('COMMIT');
update_option('linka_newyear_settings', ['seasonal' => false], false);
$tables = linka_nko_donation_tables();
ny_check($wpdb->update($tables['subscriptions'], [
    'status' => 'active', 'next_charge_at' => '2026-12-05 01:02:03', 'last_payment_id' => $first,
], ['id' => $subscription]) === 1, 'Synthetic subscription must become due.');
$original = linka_nko_get_payment_by_id($first);
$before_charge = linka_nko_utc_now();
$claim = linka_nko_prepare_subscription_charge(linka_nko_get_subscription_by_id($subscription));
ny_check($claim !== null, 'Due subscription must prepare an actual recurring charge.');
$next = (int) $claim['payment']->id;
foreach ($acceptance as $field => $value) {
    ny_check($claim['payment']->$field === $value, 'Recurring charge must inherit original ' . $field . '.');
}
ny_check($next !== $first && $claim['payment']->amount_value === $original->amount_value
    && $claim['payment']->created_at >= $before_charge && $claim['payment']->created_at <= linka_nko_utc_now()
    && $claim['payment']->status === 'pending' && $claim['payment']->donation_message === null,
    'Recurring charge must keep its own identity, creation time, status and empty message without changing the amount.');
ny_check(linka_nko_get_payment_by_id($first) == $original, 'Preparing a recurring charge must not rewrite the original payment.');
ny_check(linka_newyear_attribution($next)->source === 'newyear-2026', 'Later recurring charge must retain original source.');
$new = linka_nko_insert_payment(1000, 'Synthetic', 'newyear@example.test', 'one_time', null);
ny_check(LINKA_NKO_DONATION_OFFER_VERSION === '2026-12-18'
    && linka_nko_get_payment_by_id($new)->offer_version === '2026-12-18', 'New donations must record the current offer.');
ny_check(linka_newyear_attribute($new, null, ['newyear_source' => '1']), 'Evergreen insert failed.');
ny_check(linka_newyear_attribution($new)->source === 'evergreen', 'New payment must use new season.');
$orphan = linka_nko_insert_subscription(1000, 'Synthetic', 'orphan@example.test');
ny_check($orphan !== null && $wpdb->update($tables['subscriptions'], [
    'status' => 'active', 'next_charge_at' => '2026-12-05 01:02:03',
], ['id' => $orphan]) === 1, 'Synthetic subscription without an originating payment must become due.');
$orphan_before = linka_nko_get_subscription_by_id($orphan);
$payments_before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables['payments']}");
ny_check(linka_nko_prepare_subscription_charge($orphan_before) === null, 'Missing originating payment must reject the charge.');
ny_check(linka_nko_get_subscription_by_id($orphan) == $orphan_before
    && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables['payments']}") === $payments_before,
    'Missing originating payment must roll back the claim and leave no new payment.');
$legacy_acceptance = array_fill_keys(array_keys($acceptance), null);
$legacy_first = linka_nko_insert_payment(1000, 'Synthetic', 'orphan@example.test', 'monthly', $orphan, '', $legacy_acceptance);
ny_check($legacy_first !== null, 'Synthetic legacy originating payment must be inserted.');
$legacy_original = linka_nko_get_payment_by_id($legacy_first);
$legacy_claim = linka_nko_prepare_subscription_charge($orphan_before);
ny_check($legacy_claim !== null, 'Legacy originating payment with null evidence must remain chargeable.');
foreach ($legacy_acceptance as $field => $value) {
    ny_check($legacy_claim['payment']->$field === $value, 'Recurring charge must not invent legacy ' . $field . '.');
}
ny_check(linka_nko_get_payment_by_id($legacy_first) == $legacy_original, 'Preparing a legacy charge must not stamp fresh evidence on its origin.');
ny_check(LINKA_NKO_DONATION_NONCE_ACTION === 'linka_nko_create_donation:2026-12-18'
    && wp_verify_nonce(wp_create_nonce(LINKA_NKO_DONATION_NONCE_ACTION), LINKA_NKO_DONATION_NONCE_ACTION) !== false
    && wp_verify_nonce(wp_create_nonce('linka_nko_create_donation:2026-12-11'), LINKA_NKO_DONATION_NONCE_ACTION) === false
    && wp_verify_nonce(wp_create_nonce('linka_nko_create_donation:2026-12-10'), LINKA_NKO_DONATION_NONCE_ACTION) === false
    && wp_verify_nonce(wp_create_nonce('linka_nko_create_donation:2026-12-04'), LINKA_NKO_DONATION_NONCE_ACTION) === false,
    'General donation nonce must accept the current offer and reject previous offers.');
$old = linka_nko_insert_payment(1000, 'Synthetic', 'legacy@example.test', 'one_time', null);
ny_check(linka_newyear_attribution($old) === null, 'Existing general payment must remain untagged.');
$html = linka_newyear_html();
ny_check(!str_contains($html, 'donation-total'), 'Unverified total must be absent.');
ny_check(str_contains($html, 'data-newyear-progress') && str_contains($html, 'Есть подтверждённые пожертвования, ожидающие расчёта комиссии'), 'Unknown income must leave a live counter and pending explanation.');
ny_check(!str_contains($html, '838'), 'Unconfirmed third statistic must be absent.');
$document = new DOMDocument();
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
$xpath = new DOMXPath($document);
ny_check(!str_contains($xpath->query('//body')->item(0)->textContent, 'LINK'), 'Public brand copy must use Cyrillic, not the technical Latin name.');
ny_check($xpath->evaluate('normalize-space(//section[@id="results"]//h2)') === 'За каждой цифрой — история человека', 'Nina’s direct heading correction takes precedence over the archived copy.');
ny_check($xpath->query('//*[@data-copy-id="wishes.item.1" and text()="Сам выбирает фильм"]')->length === 1, 'The wishes must match the approved December 21 copy.');
ny_check($xpath->evaluate('normalize-space(//p[@class="results-intro"])') === 'Программами «Линка» уже пользуются тысячи людей.', 'The results introduction must match the final copy.');
ny_check($xpath->evaluate('normalize-space(//section[@id="donate"]/h2)') === 'Станьте частью истории «Линки»', 'The donation heading must match the final copy.');
ny_check($xpath->query('//footer//a[@href="mailto:nb@nkolinka.ru"]')->length === 1, 'Only the public footer contact must use the approved new email.');
ny_check($xpath->query('//p[@class="statistic-description"]')->length === 2, 'Both confirmed programs must explain their purpose.');
ny_check(!str_contains($html, 'club82453180') && str_contains($html, 'https://vk.com/share.php'), 'Remove the unconfirmed group, not the independent VK sharing action.');
ny_check(str_ends_with($xpath->query('//div[@class="footer-registration"]/p[last()]/text()')->item(0)->getNodePath(), '/p[3]/text()'), 'Removing the community link must not invalidate an unchanged footer text key.');
ny_check($xpath->query('//div[@class="technology-photos"]/figure/img')->length === 2, 'Both technology photographs must remain in evergreen mode.');
ny_check($xpath->query('//img[@data-photo="screen" and starts-with(@alt,"Рисунок: цветущее дерево")]')->length === 1, 'The second drawing must have its approved description.');
ny_check($xpath->query('//div[@class="letter-copy"]/p[@class="signature"]/following-sibling::a[@href="#donate"]')->length === 1, 'The team letter must end with an anchor to the existing form.');
ny_check($xpath->query('//section[contains(@class,"farewell")]//a[@href="#donate"]')->length === 0, 'The final greeting must not gain a payment CTA.');
$form = linka_nko_render_donation_fields(null, true);
ny_check(str_contains($form, 'value="2000"') && str_contains($form, 'name="newyear_source"'), 'Newyear preset or source missing.');
$saved_recurring = getenv('YOOKASSA_RECURRING_ENABLED');
$saved_defaults_settings = get_option('linka_newyear_settings');
putenv('YOOKASSA_RECURRING_ENABLED=true');
$defaults = static function (string $html): DOMXPath {
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($doc);
};
$df = $defaults(linka_nko_render_donation_fields(null, true));
ny_check($df->query('//input[@name="donation_amount" and @value="2000" and @checked]')->length === 1
    && $df->query('//input[@name="donation_frequency" and @value="monthly" and @checked]')->length === 1,
    'Only the New Year form must default to 2000 monthly.');
ny_check($df->query('//input[@type="checkbox" and @checked]')->length === 0, 'Monthly defaults must never imply consent.');
ny_check(trim($df->evaluate('string(//button[@type="submit"])')) === 'Пожертвовать ♡', 'Without JavaScript the button must stay neutral when amount or frequency is changed.');
foreach ([null, (object) ['campaign_id' => 99999, 'version' => 1, 'purpose' => 'CI defaults']] as $target) {
    $ordinary = $defaults(linka_nko_render_donation_fields($target));
    ny_check($ordinary->query('//input[@name="donation_amount" and @value="1000" and @checked]')->length === 1
        && $ordinary->query('//input[@name="donation_frequency" and @value="one_time" and (@checked or @type="hidden")]')->length === 1
        && $ordinary->query('//input[@name="donation_frequency" and @value="monthly" and @checked]')->length === 0,
        'General and targeted donation defaults must remain unchanged.');
}
update_option('linka_newyear_settings', ['amounts' => [500, 1000]], false);
$legacy_default = $defaults(linka_nko_render_donation_fields(null, true));
ny_check($legacy_default->query('//input[@name="donation_amount" and @value="custom" and @checked]')->length === 1
    && $legacy_default->query('//input[@name="custom_amount" and @value="2000"]')->length === 1,
    'Legacy presets without 2000 must still select an effective amount of 2000.');
update_option('linka_newyear_settings', $saved_defaults_settings, false);
putenv('YOOKASSA_RECURRING_ENABLED=false');
$disabled_recurring = $defaults(linka_nko_render_donation_fields(null, true));
ny_check($disabled_recurring->query('//input[@name="donation_frequency" and @type="hidden" and @value="one_time"]')->length === 1
    && $disabled_recurring->query('//input[@name="donation_frequency" and @value="monthly"]')->length === 0,
    'New defaults must not bypass the runtime recurring gate.');
putenv($saved_recurring === false ? 'YOOKASSA_RECURRING_ENABLED' : 'YOOKASSA_RECURRING_ENABLED=' . $saved_recurring);
ny_check(str_contains($form, 'name="personal_data_consent"') && str_contains($form, 'name="offer_accepted"'), 'Separate legal consents lost.');
ny_check(!str_contains($form, 'name="campaign_id"'), 'General donation incorrectly became targeted.');
$rolled = null;
$wpdb->query('START TRANSACTION');
$rolled = linka_nko_insert_payment(1000, 'Synthetic', 'rollback@example.test', 'one_time', null);
ny_check(linka_newyear_attribute($rolled, null, ['newyear_source' => '1']), 'Transactional insert failed.');
$wpdb->query('ROLLBACK');
ny_check(linka_newyear_attribution($rolled) === null, 'Attribution survived rolled-back payment.');
foreach ([99, 300001] as $amount) {
    ny_check(linka_nko_get_donation_amount(['donation_amount' => 'custom', 'custom_amount' => (string) $amount]) === null, 'Out-of-range amount accepted.');
}
foreach ([100, 2000, 300000] as $amount) {
    ny_check(linka_nko_get_donation_amount(['donation_amount' => 'custom', 'custom_amount' => (string) $amount]) === $amount, 'Valid amount rejected.');
}
update_option('linka_newyear_settings', ['seasonal' => true, 'total' => '320000', 'goal' => '1500000', 'total_date' => '2026-12-08'], false);
$financial_before = array_intersect_key((array) linka_nko_get_payment_by_id($first), array_flip([
    'campaign_income_kopeks', 'campaign_refunded_kopeks', 'campaign_test', 'campaign_reconciled_at',
]));
ny_check($wpdb->update($tables['payments'], [
    'campaign_income_kopeks' => 96500, 'campaign_refunded_kopeks' => 0,
    'campaign_test' => 0, 'campaign_reconciled_at' => '2026-12-11 00:00:00',
], ['id' => $first]) === 1, 'Synthetic verified NET must fit the original 1000 ruble payment.');
$html = linka_newyear_html();
ny_check(str_contains($html, 'aria-valuenow="0"') && str_contains($html, '965,00 ₽') && str_contains($html, '1 500 000,00 ₽')
    && !str_contains($html, '320 000'), 'SSR must use exact verified NET, never historical manual total.');
ny_check(str_contains($html, 'Поступило на счёт:') && str_contains($html, 'За вычетом комиссии и подтверждённых возвратов.'), 'The confirmed net figure must not be presented as gross donations.');
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
$net_node = (new DOMXPath($document))->query('//*[@data-newyear-collected]/text()')->item(0);
$net_settings = get_option('linka_newyear_settings');
$net_settings['copy'] = [
    linka_newyear_copy_key($net_node) => '999 999 999 ₽',
    hash('sha256', 'За вычетом комиссии и подтверждённых возвратов. Обновляется автоматически.') => 'Not NET',
];
update_option('linka_newyear_settings', $net_settings, false);
ny_check(!str_contains(linka_newyear_html(), '999 999 999 ₽') && !str_contains(linka_newyear_html(), 'Not NET'), 'Neither current copy keys nor legacy text hashes may overwrite financial subtree.');
update_option('linka_newyear_settings', ['seasonal' => true, 'total' => '320000', 'goal' => '', 'total_date' => '2026-12-08'], false);
$html = linka_newyear_html();
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
ny_check((new DOMXPath($document))->query('//*[@data-newyear-track and @hidden]')->length === 1
    && str_contains($html, '965,00 ₽'), 'Removing the goal must retain NET and hide the progress bar.');
update_option('linka_newyear_settings', ['seasonal' => false, 'total' => '320000', 'goal' => '1500000', 'total_date' => '2026-12-08'], false);
$html = linka_newyear_html();
ny_check(str_contains($html, '965,00 ₽') && str_contains($html, 'Новогодняя кампания: поступило на')
    && !str_contains($html, '320 000'), 'Evergreen mode must keep automatic New Year NET separate from new evergreen payments.');
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
ny_check((new DOMXPath($document))->query('//*[@data-newyear-track and @hidden]')->length === 1, 'Evergreen mode must retain its amount-only presentation.');
update_option('linka_newyear_settings', ['seasonal' => true], false);
$_SERVER['REQUEST_METHOD'] = 'GET';
wp_set_current_user(get_user_by('login', 'campaign_admin')->ID);
require_once ABSPATH . 'wp-admin/includes/template.php';
ob_start();
linka_newyear_admin();
$admin = ob_get_clean();
ny_check($wpdb->last_error === '' && str_contains($admin, 'newyear-2026') && str_contains($admin, 'evergreen'), 'Admin accounting must show historical and current sources.');
ny_check(str_contains($admin, '>сказать</textarea>') && str_contains($admin, '>что</textarea>'), 'Every word of the heading must be editable, including short text nodes.');
ny_check(!preg_match('/<textarea[^>]*>[^<]*(?:965,00|Поступило на счёт|расчёта комиссии|Обновляется автоматически)/u', $admin), 'Financial subtree must not enter the copy editor.');
ny_check(str_contains($admin, 'name="total" type="hidden"') && str_contains($admin, 'Автоматический итог'), 'Admin must retain manual history hidden and expose automatic NET read-only.');
foreach (['screen', 'screen_scale', 'screen_x', 'screen_y'] as $field) {
    ny_check(str_contains($admin, 'name="' . $field . '"'), 'The screen photo must retain native media and framing controls.');
}
update_option('linka_newyear_settings', ['seasonal' => true, 'screen' => 'https://example.test/screen.jpg', 'screen_scale' => 1.5, 'screen_x' => 20, 'screen_y' => 80], false);
$html = linka_newyear_html();
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
$screen = (new DOMXPath($document))->query('//div[@class="technology-photos"]/figure[2]/img')->item(0);
ny_check($screen !== null && $screen->getAttribute('src') === 'https://example.test/screen.jpg'
    && $screen->getAttribute('style') === linka_newyear_photo_style(linka_newyear_settings(), 'screen'), 'The configured screen photo and framing must render independently.');
ny_check((new DOMXPath($document))->query('//p[@class="letter-important"]/svg')->length === 0, 'The letter emphasis must not contain a warning/calendar icon.');
update_option('linka_newyear_settings', ['seasonal' => true, 'copy' => [
    hash('sha256', 'v2|letter.support') => 'Тест <script>alert(1)</script>',
]], false);
$html = linka_newyear_html();
ny_check(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>alert(1)</script>'), 'Edited copy must remain text, not executable markup.');
update_option('linka_newyear_settings', ['seasonal' => true], false);
$document = new DOMDocument();
@$document->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$nodes = (new DOMXPath($document))->query('//a[@class="wordmark"]/text()[normalize-space(.)="Линка"]');
ny_check($nodes->length === 2, 'The fixture must cover equal legacy words in different locations.');
$key = linka_newyear_copy_key($nodes->item(0));
update_option('linka_newyear_settings', ['seasonal' => true, 'copy' => [$key => 'Линка CI']], false);
$html = linka_newyear_html();
@$document->loadHTML('<?xml encoding="UTF-8">' . $html);
$xpath = new DOMXPath($document);
ny_check($xpath->query('//a[@class="wordmark"]/text()[normalize-space(.)="Линка CI"]')->length === 1 && $xpath->query('//a[@class="wordmark"]/text()[normalize-space(.)="Линка"]')->length === 1, 'Editing one legacy leaf must not change another equal word.');
update_option('linka_newyear_settings', ['seasonal' => true], false);
$baseline = new DOMDocument();
@$baseline->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$share_node = (new DOMXPath($baseline))->query('//*[@id="copy-link"]/text()')->item(0);
$share_key = linka_newyear_copy_key($share_node);
foreach (['', " \n", '<p><br></p>', '<p>&nbsp;</p>'] as $empty) {
    update_option('linka_newyear_settings', ['seasonal' => true, 'supporters' => $empty], false);
    ny_check(!str_contains(linka_newyear_html(), 'id="supporters"'), 'Empty rich text must not publish a supporters block.');
}
update_option('linka_newyear_settings', ['seasonal' => true,
    'supporters' => '<p>Компания для CI</p><p><img src="https://example.test/logo.png" alt="Логотип" onerror="alert(1)"></p><script>alert(1)</script>',
    'copy' => [$share_key => 'Тестовая ссылка'],
], false);
$supported = new DOMDocument();
@$supported->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$sx = new DOMXPath($supported);
ny_check($sx->query('//aside[@id="supporters"]')->length === 1
    && $sx->query('//*[@id="supporters"]//img[@alt="Логотип"]')->length === 1, 'Supporters must render approved names and logos.');
ny_check($sx->query('//*[@id="supporters"]//script | //*[@id="supporters"]//*[@onerror]')->length === 0, 'Supporter HTML must remove scripts and event handlers.');
ny_check($sx->evaluate('normalize-space(//*[@id="copy-link"])') === 'Тестовая ссылка', 'Supporters must not change existing copy node paths.');
update_option('linka_newyear_settings', ['seasonal' => true,
    'partners' => [['name' => 'CI партнёр', 'url' => '', 'visible' => true, 'logo_id' => 0, 'alt' => '']],
    'socials' => [['name' => 'CI канал', 'url' => 'https://example.test/social', 'visible' => true, 'icon' => 'telegram']],
    'copy' => [$share_key => 'Тестовая ссылка'],
], false);
$linked = new DOMDocument();
@$linked->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$lx = new DOMXPath($linked);
ny_check($lx->query('//*[@id="results"]/following-sibling::*[1][@id="supporters"]/following-sibling::*[1][@class="support-layout wrap"]')->length === 1, 'Partners must appear after results and before the letter.');
ny_check($lx->query('//main/*[last()][@id="socials"]/preceding-sibling::*[1][contains(@class,"farewell")]')->length === 1, 'Social links must appear after the greeting before the legal footer.');
ny_check($lx->evaluate('normalize-space(//*[@id="socials"]/h2)') === 'Будем на связи!'
    && $lx->evaluate('normalize-space(//*[@id="socials"]/p)') === 'Следите за нашими новостями.', 'Social copy must match the final archive.');
ny_check($lx->query('//*[@id="socials"]//a[@rel="noopener noreferrer"]')->length === 1
    && $lx->evaluate('normalize-space(//*[@id="copy-link"])') === 'Тестовая ссылка', 'New sections must preserve link safety and existing copy paths.');
update_option('linka_newyear_settings', ['partners' => [['name' => 'Draft', 'visible' => false]], 'socials' => [['name' => 'Draft', 'visible' => false]]], false);
ny_check(!str_contains(linka_newyear_html(), 'id="supporters"') && !str_contains(linka_newyear_html(), 'id="socials"'), 'All hidden records must hide both complete sections.');
update_option('linka_newyear_settings', ['seasonal' => true, 'total' => '0', 'goal' => '1500000', 'total_date' => '2026-12-09'], false);
ny_check(str_contains(linka_newyear_html(), '965,00 ₽'), 'A historical manual zero must not replace verified NET.');
ny_check($wpdb->update($tables['payments'], $financial_before, ['id' => $first]) === 1, 'Financial fixtures must be restored before later editor checks.');
update_option('linka_newyear_settings', ['seasonal' => true], false);
$final = new DOMDocument();
@$final->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$wish_texts = [];
foreach ((new DOMXPath($final))->query('//div[@class="wish-note"]/p') as $node) $wish_texts[] = $node->textContent;
ny_check($wish_texts === ['Самостоятельно выбрать подарок', 'Выучить и рассказать новогоднее стихотворение', 'Поздравить друга', 'Сказать близким: «Я вас люблю»'], 'All four final wishes must match exactly, without trailing periods.');
$before_founder = get_option('linka_newyear_settings');
$base_founder_doc = new DOMDocument();
@$base_founder_doc->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$base_founder_x = new DOMXPath($base_founder_doc);
$cta_node = $base_founder_x->query('//a[contains(@class,"letter-action")]/text()')->item(0);
$cta_key = linka_newyear_copy_key($cta_node);
$founder_defaults = linka_newyear_founder_defaults();
update_option('linka_newyear_settings', array_replace($before_founder, $founder_defaults, ['founder_visible' => true]), false);
$founder_doc = new DOMDocument();
@$founder_doc->loadHTML('<?xml encoding="UTF-8">' . linka_newyear_html());
$fx = new DOMXPath($founder_doc);
$paragraphs = [];
foreach ($fx->query('//*[@id="founder-appeal"]//*[@class="founder-paragraphs"]/p') as $node) $paragraphs[] = $node->textContent;
ny_check($paragraphs === [
    'Когда я начинал разрабатывать программы, мне хотелось решить проблему, с которой я сам сталкиваюсь каждый день. Сегодня этими программами пользуются тысячи людей, и для меня это огромная радость.',
    'Мне очень хочется, чтобы технологии оставались доступными для всех, кто в них нуждается, независимо от жизненных обстоятельств и финансовых возможностей.',
    'В преддверии Нового года хочу поблагодарить каждого, кто верит в наше дело и помогает нам двигаться вперёд.',
    'Пусть наступающий год принесёт вам много хорошего!',
], 'Founder paragraphs must match COPY.md exactly.');
ny_check($fx->evaluate('normalize-space(//*[@class="founder-signature"]/strong)') === 'Иван Бакаидов'
    && $fx->evaluate('normalize-space(//*[@class="founder-signature"]/span)') === 'Основатель АНО «Линка», программист с ДЦП', 'Founder signature must match approved copy.');
ny_check($fx->query('//div[@class="letter-copy"]/p[@class="signature"]/following-sibling::*[1][@id="founder-appeal"]/following-sibling::*[1][contains(@class,"letter-action")]')->length === 1, 'Founder appeal must be inside the letter after its signature and before the existing CTA.');
ny_check($fx->query('//*[@id="founder-appeal"]//figure | //*[@id="founder-appeal"]//h2 | //*[@id="founder-appeal"]//a')->length === 0, 'Without a portrait no placeholder, extra heading or CTA may appear.');
ny_check($fx->query('//footer/*[@id="founder-photo-credit" and @hidden]')->length === 1
    && $fx->evaluate('normalize-space(//*[@id="founder-photo-credit"])') === '', 'Text-only appeal must not show photo attribution.');
ny_check(linka_newyear_copy_key($fx->query('//a[contains(@class,"letter-action")]/text()')->item(0)) === $cta_key, 'Founder addition must preserve the existing CTA copy key.');
$appeal = $fx->query('//*[@id="founder-appeal"]')->item(0);
$appeal->parentNode->removeChild($appeal);
ny_check(preg_replace('/\s+/u', ' ', $fx->evaluate('string(//body)')) === preg_replace('/\s+/u', ' ', $base_founder_x->evaluate('string(//body)')), 'Every existing public text must remain unchanged.');
$founder_input = ['founder_present' => '1', 'founder_visible' => '1', 'founder_name' => 'Иван Бакаидов',
    'founder_role' => $founder_defaults['founder_role'], 'founder_paragraphs' => $founder_defaults['founder_paragraphs']];
ny_check(linka_newyear_founder_input($founder_input, $founder_defaults)['founder_visible'], 'Approved founder text must be editable.');
foreach ([['founder_name' => []], ['founder_role' => ''], ['founder_visible' => 'maybe'],
    ['founder_paragraphs' => ['one']], ['founder_paragraphs' => [[], '', '', '']]] as $bad) {
    ny_check(linka_newyear_founder_input(array_replace($founder_input, $bad), $founder_defaults) === null, 'Invalid founder input must be rejected.');
}
update_option('linka_newyear_settings', $before_founder, false);
$_GET = ['p' => (string) $first, 'key' => linka_newyear_result_key($first)];
foreach (['pending' => 'Проверяем оплату', 'succeeded' => 'Спасибо, что верите в нас!', 'canceled' => 'Платёж не завершён'] as $status => $heading) {
    $wpdb->update(linka_nko_donation_tables()['payments'], ['status' => $status], ['id' => $first]);
    ob_start();
    linka_newyear_result();
    $result = ob_get_clean();
    ny_check(str_contains($result, $heading) && !str_contains($result, 'LINKa'), 'Result copy must use Cyrillic and reflect the server-confirmed payment status.');
}
$_GET = [];
echo "Newyear WordPress integration checks passed\n";
