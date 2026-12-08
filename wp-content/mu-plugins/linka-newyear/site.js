(() => {
  'use strict';
  const menu = document.getElementById('navigation');
  const toggle = document.querySelector('.menu-toggle');
  const closeMenu = () => {
    menu.classList.remove('is-open');
    toggle.setAttribute('aria-expanded', 'false');
  };
  toggle.addEventListener('click', () => {
    const expanded = toggle.getAttribute('aria-expanded') !== 'true';
    toggle.setAttribute('aria-expanded', String(expanded));
    menu.classList.toggle('is-open', expanded);
  });
  menu.addEventListener('click', (event) => {
    if (event.target.closest('a')) closeMenu();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
      closeMenu();
      toggle.focus();
    }
  });
  document.addEventListener('click', (event) => {
    if (!menu.contains(event.target) && !toggle.contains(event.target)) closeMenu();
  });

  const iframe = document.getElementById('donation-form');
  const formURL = new URL(iframe.src);
  const query = new URLSearchParams(window.location.search);
  // Only attribution crosses the boundary; campaign selection belongs to the backend.
  const allowedUTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
  const attribution = new URLSearchParams();
  allowedUTM.forEach((key) => {
    const value = query.get(key);
    if (value && /^[a-zA-Z0-9_-]{1,64}$/.test(value)) {
      formURL.searchParams.set(key, value);
      attribution.set(key, value);
    }
  });
  if (formURL.origin === 'https://nkolinka.ru' && formURL.href !== iframe.src) {
    iframe.src = formURL.href;
    document.querySelector('.donation-fallback a').href = formURL.href;
  }
  window.addEventListener('message', (event) => {
    if (event.origin !== 'https://nkolinka.ru' || event.source !== iframe.contentWindow) return;
    const message = event.data;
    if (!message || message.type !== 'linka-newyear-height') return;
    if (typeof message.height !== 'number' || !Number.isFinite(message.height)) return;
    iframe.style.height = `${Math.ceil(Math.min(6000, Math.max(120, message.height)))}px`;
  });

  const track = (event) => {
    const body = new URLSearchParams(attribution);
    body.set('event', event);
    fetch('https://nkolinka.ru/newyear-event/', {
      method: 'POST',
      body,
      keepalive: true,
      credentials: 'omit',
      mode: 'no-cors',
      referrerPolicy: 'no-referrer',
    }).catch(() => {});
  };
  track('visit');
  document.querySelectorAll('a[href="#donate"]').forEach((link) => {
    link.addEventListener('click', () => track('donation_click'));
  });
  document.querySelector('.donation-fallback a').addEventListener('click', () => track('donation_click'));

  const canonical = document.body.dataset.canonical;
  const seasonal = document.body.dataset.seasonal === 'true';
  const shareURL = (medium) => {
    const url = new URL(canonical);
    url.searchParams.set('utm_source', 'share');
    url.searchParams.set('utm_medium', medium);
    if (seasonal) url.searchParams.set('utm_campaign', 'newyear-2026');
    return url.href;
  };
  const title = 'Каждому есть что сказать';
  const status = document.getElementById('share-status');
  document.getElementById('share-telegram').href = `https://t.me/share/url?url=${encodeURIComponent(shareURL('telegram'))}&text=${encodeURIComponent(title)}`;
  document.getElementById('share-vk').href = `https://vk.com/share.php?url=${encodeURIComponent(shareURL('vk'))}&title=${encodeURIComponent(title)}`;
  ['share-telegram', 'share-vk'].forEach((id) => {
    document.getElementById(id).addEventListener('click', () => track('share'));
  });
  const copyLink = async () => {
    track('share');
    try {
      await navigator.clipboard.writeText(shareURL('copy'));
      status.textContent = 'Ссылка скопирована. Спасибо за поддержку!';
    } catch {
      status.replaceChildren();
      const label = document.createElement('label');
      label.textContent = 'Скопируйте ссылку: ';
      const input = document.createElement('input');
      input.type = 'text';
      input.readOnly = true;
      input.value = shareURL('copy');
      input.style.cssText = 'display:block;width:100%;min-width:0;font:inherit;padding:8px;border:1px solid #234839;background:#f8f3eb;color:#234839';
      label.append(input);
      status.append(label);
      input.focus();
      input.select();
    }
  };
  document.getElementById('copy-link').addEventListener('click', copyLink);
  document.getElementById('native-share').addEventListener('click', async () => {
    if (!navigator.share) {
      await copyLink();
      return;
    }
    track('share');
    try {
      await navigator.share({ title, url: shareURL('native') });
      status.textContent = 'Спасибо, что рассказываете о LINKa!';
    } catch (error) {
      if (error.name !== 'AbortError') status.textContent = 'Не удалось поделиться. Можно скопировать ссылку ниже.';
    }
  });
})();
