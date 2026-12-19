<?php
/**
 * Optional public analytics, loaded only after explicit consent.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_footer', 'linka_nko_render_cookie_notice', 20);
add_filter('the_content', 'linka_nko_analytics_privacy_notice');

function linka_nko_analytics_privacy_notice(string $content): string
{
    if (!is_admin() && is_page('privacy-policy') && is_main_query() && in_the_loop()) {
        $content .= '<section id="linka-analytics-privacy"><h2>Cookies и Яндекс Метрика</h2>'
            . '<p>На публичных страницах nkolinka.ru и newyear.nkolinka.ru только с вашего разрешения используется Яндекс Метрика (ООО «ЯНДЕКС», счётчик 115214375): cookies, технические сведения о браузере и устройстве, просмотры страниц и согласованные метки источника кампании. Они помогают оценивать посещаемость и источники переходов. Технически необходимые cookies работают независимо от этого выбора.</p>'
            . '<p>Вебвизор, запись форм и автоматическое отслеживание ссылок отключены. ФИО, email, сообщения жертвователей, сведения о платежах и подписках в Метрику не передаются. Страницы форм пожертвования, подписок и результатов платежей исключены. Параметры адреса, кроме согласованных меток источника кампании, якорь и полный адрес предыдущей страницы не передаются.</p>'
            . '<p>Можно разрешить или отклонить аналитику в уведомлении cookies и изменить решение кнопкой «Настройки cookies» внизу страницы. Выбор сохраняется в этом браузере на этом домене на 6 месяцев; отказ не ограничивает работу сайта. Отзыв прекращает дальнейший сбор, но не удаляет ранее переданные Яндексу сведения. Об обработке данных: <a href="https://yandex.ru/legal/confidential/" rel="noopener noreferrer">политика Яндекса</a>. По вопросам удаления данных: feedback@linka.su.</p></section>';
    }
    return $content;
}

function linka_nko_render_cookie_notice(bool $standalone = false): void
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_admin() || is_user_logged_in()
        || (!$standalone && (is_404() || is_search() || is_preview()))
        || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
        || !is_string($path)
        || preg_match('~^/(?:wp-|internal(?:/|$)|newyear-(?:form|result|event|progress)(?:/|$)|donat(?:e|ion-subscription|ion-thanks)(?:/|$))~i', $path)) {
        return;
    }
    ?>
    <button type="button" class="linka-cookie-settings" aria-controls="linka-cookie-notice" aria-expanded="false" hidden>Настройки cookies</button>
    <aside id="linka-cookie-notice" class="linka-cookie-notice" role="region" aria-label="Настройки cookies" hidden>
      <p>Технические cookies нужны для работы сайта. Разрешить Яндекс Метрику для статистики посещений? Без вашего разрешения она не загружается. Подробнее в <a href="https://nkolinka.ru/privacy-policy/">политике обработки персональных данных</a>.</p>
      <button type="button" class="linka-cookie-notice__button" data-consent="allow">Разрешить аналитику</button>
      <button type="button" class="linka-cookie-notice__button" data-consent="decline">Отклонить аналитику</button>
    </aside>
    <style>
      .linka-cookie-notice[hidden],.linka-cookie-settings[hidden]{display:none!important}
      .linka-cookie-settings{display:block;margin:16px auto;padding:10px 18px;font:inherit;cursor:pointer}
      .linka-cookie-notice{position:fixed;z-index:1000;right:20px;bottom:20px;display:flex;align-items:center;gap:18px;width:min(720px,calc(100% - 40px));padding:18px 20px;color:#17313a;background:#fff;border:1px solid #d9e8e5;border-radius:18px;box-shadow:0 12px 36px rgba(23,49,58,.18)}
      .linka-cookie-notice{flex-wrap:wrap;max-height:85vh;overflow:auto;box-sizing:border-box}
      .linka-cookie-notice p{margin:0}.linka-cookie-notice__button{flex:0 0 auto;padding:10px 18px;color:#fff;background:#0e7a83;border:0;border-radius:999px;font:inherit;font-weight:700;cursor:pointer}.linka-cookie-notice__button:focus{outline:3px solid #9cc449;outline-offset:3px}
      @media(max-width:640px){.linka-cookie-notice{right:16px;bottom:16px;align-items:stretch;flex-direction:column;width:calc(100% - 32px)}.linka-cookie-notice__button{align-self:flex-start}}
    </style>
    <script>
      (() => {
        if (window.top !== window || location.protocol !== 'https:'
          || !['nkolinka.ru', 'newyear.nkolinka.ru'].includes(location.hostname)) return;
        const notice = document.getElementById('linka-cookie-notice');
        const settings = document.querySelector('.linka-cookie-settings');
        const buttons = notice.querySelectorAll('[data-consent]');
        const cookieName = 'linka_analytics_consent_v1';
        const readChoice = () => document.cookie.split('; ').find(row => row.startsWith(cookieName + '='))?.split('=')[1];
        let choice = readChoice();
        let started = false;
        // Only published public routes and explicitly approved campaign labels may reach the vendor.
        const publicPath = location.hostname === 'newyear.nkolinka.ru' ? location.pathname === '/'
          : /^\/(?:newyear\/|about\/|contacts\/|documents\/|reports\/|requisites\/|privacy-policy\/|donation-consent\/|donation-offer\/|fundraising\/|publications\/|(?:articles|programs)\/(?:[a-z0-9-]+\/)?)?$/.test(location.pathname);
        const labels = {
          utm_source: ['corporate_partner', 'share', 'telegram', 'vk', 'qr', 'website'],
          utm_medium: ['print', 'telegram', 'vk', 'copy', 'native', 'social', 'qr', 'referral', 'email'],
          utm_campaign: ['newyear_2026', 'newyear-2026', 'evergreen'],
          utm_content: ['postcard']
        };
        const incoming = new URLSearchParams(location.search);
        const attribution = {};
        let safeQuery = true;
        for (const [key, value] of incoming) {
          if (!Object.hasOwn(labels, key) || !labels[key].includes(value) || Object.hasOwn(attribution, key)) {
            safeQuery = false;
          } else {
            attribution[key] = value;
          }
        }
        function start() {
          if (started || choice !== 'allow' || readChoice() !== 'allow' || !publicPath || !safeQuery
            || !['', '#donate'].includes(location.hash) || document.querySelector('form')) return;
          started = true;
          // Also suppress the HTTP Referer on vendor requests, not just the hit's referer field.
          const meta = document.createElement('meta');
          meta.name = 'referrer';
          meta.content = 'no-referrer';
          document.head.appendChild(meta);
          window.ym = window.ym || function () { (window.ym.a = window.ym.a || []).push(arguments); };
          window.ym.l = Date.now();
          const script = document.createElement('script');
          script.async = true;
          script.referrerPolicy = 'no-referrer';
          script.src = 'https://mc.yandex.ru/metrika/tag.js';
          script.onload = () => {
            if (choice !== 'allow' || readChoice() !== 'allow') return;
            window.ym(115214375, 'init', {
              defer: true, webvisor: false, clickmap: false, trackLinks: false,
              trackHash: false, accurateTrackBounce: false, ecommerce: false,
              childIframe: false, sendTitle: false, disableYtm: true
            });
            const page = new URL(location.origin + location.pathname);
            page.search = new URLSearchParams(attribution).toString();
            window.ym(115214375, 'hit', page.href, {
              referer: location.origin + '/', title: 'Линка'
            });
          };
          document.head.appendChild(script);
        }
        settings.hidden = false;
        function show(open, focus = false) {
          notice.hidden = !open;
          settings.setAttribute('aria-expanded', String(open));
          if (open && focus) buttons[0].focus();
        }
        settings.addEventListener('click', () => show(notice.hidden, true));
        buttons.forEach(button => button.addEventListener('click', () => {
          choice = button.dataset.consent;
          document.cookie = cookieName + '=' + choice + '; Path=/; Max-Age=15552000; SameSite=Lax; Secure';
          show(false);
          settings.focus();
          // Reload after revocation to remove the already loaded vendor and its handlers.
          if (choice === 'decline' && started) {
            if (window.ym) window.ym(115214375, 'destruct');
            location.reload();
          } else {
            start();
          }
        }));
        show(!['allow', 'decline'].includes(choice));
        start();
      })();
    </script>
    <?php
}
