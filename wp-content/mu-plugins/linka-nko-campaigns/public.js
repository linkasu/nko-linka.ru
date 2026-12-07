(() => {
  'use strict';
  const money = (value) => {
    const number = BigInt(value);
    const digits = (number < 0n ? -number : number).toString().padStart(3, '0');
    return `${number < 0n ? '-' : ''}${digits.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, ' ')},${digits.slice(-2)} ₽`;
  };
  const nodes = () => [...document.querySelectorAll('[data-campaign-id]')];
  const visible = (node) => {
    const rect = node.getBoundingClientRect();
    return rect.bottom > 0 && rect.top < window.innerHeight && rect.right > 0 && rect.left < window.innerWidth;
  };
  const removeForm = (node) => {
    const form = node.querySelector('[data-campaign-form]');
    if (!form) return;
    const focused = form.contains(document.activeElement);
    form.querySelectorAll('input, button, select, textarea').forEach((input) => { input.disabled = true; });
    form.remove();
    if (focused) {
      const state = node.querySelector('[data-campaign-state]');
      state.tabIndex = -1;
      state.focus();
    }
  };
  const update = (node, item) => {
    if (item.state === 'unavailable') {
      const focused = node.contains(document.activeElement);
      removeForm(node);
      node.replaceChildren();
      const message = document.createElement('p');
      message.textContent = 'Сбор недоступен.';
      message.setAttribute('role', 'status');
      node.append(message);
      if (focused) {
        message.tabIndex = -1;
        message.focus();
      }
      if (node.classList.contains('campaign-single')) {
        document.title = 'Сбор недоступен — АНО «Линка»';
        document.querySelectorAll('meta[name="description"], meta[property^="og:"]').forEach((meta) => meta.remove());
      }
      delete node.dataset.campaignId;
      return;
    }
    if (!['active', 'closed'].includes(item.state) ||
        !/^-?\d+$/.test(item.collected_kopeks) || !/^\d+$/.test(item.goal_kopeks) ||
        typeof item.pending_income !== 'boolean' || typeof item.payments_enabled !== 'boolean' ||
        !Number.isInteger(item.percent) || item.percent < 0 || item.percent > 100) {
      throw new Error('Invalid campaign response');
    }
    node.querySelector('[data-campaign-collected]').textContent = money(item.collected_kopeks);
    node.querySelector('[data-campaign-goal]').textContent = money(item.goal_kopeks);
    node.querySelector('[data-campaign-counts]').hidden = false;
    node.querySelector('[data-campaign-progress-wrap]').hidden = false;
    const progress = node.querySelector('[data-campaign-progress]');
    progress.value = item.percent;
    progress.textContent = `${item.percent}%`;
    node.querySelector('[data-campaign-percent]').textContent = `${item.percent}%`;
    node.querySelector('[data-campaign-pending]').hidden = !item.pending_income;
    const state = node.querySelector('[data-campaign-state]');
    const label = item.state === 'closed' ? 'Сбор закрыт' : 'Сбор открыт';
    const changed = state.textContent !== label;
    state.textContent = label;
    node.querySelector('[data-campaign-refresh]').textContent = changed ? label : '';
    if (item.state === 'closed' || !item.payments_enabled) removeForm(node);
    const note = node.querySelector('[data-campaign-payment-note]');
    if (note) {
      note.hidden = item.state === 'closed' || !!node.querySelector('[data-campaign-form]');
      note.textContent = item.payments_enabled
        ? 'Обновите страницу, чтобы открыть форму пожертвования.'
        : 'Приём пожертвований в этот сбор пока недоступен.';
    }
  };
  let busy = false;
  let failures = 0;
  let timer;
  let controller;
  const poll = async () => {
    if (busy || document.hidden) return;
    busy = true;
    clearTimeout(timer);
    controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 10000);
    try {
      const groups = new Map();
      nodes().filter(visible).forEach((node) => {
        const endpoint = node.dataset.campaignEndpoint;
        if (!groups.has(endpoint)) groups.set(endpoint, new Map());
        const ids = groups.get(endpoint);
        const id = Number(node.dataset.campaignId);
        if (!ids.has(id)) ids.set(id, []);
        ids.get(id).push(node);
      });
      for (const [endpoint, ids] of groups) {
        const all = [...ids.keys()];
        for (let offset = 0; offset < all.length; offset += 50) {
          if (document.hidden) return;
          const batch = all.slice(offset, offset + 50);
          const url = new URL(endpoint, window.location.href);
          batch.forEach((id) => url.searchParams.append('ids[]', id));
          const response = await fetch(url, { cache: 'no-store', credentials: 'omit', signal: controller.signal });
          if (!response.ok) throw new Error('Campaign request failed');
          const body = await response.json();
          if (document.hidden) return;
          if (!Array.isArray(body.campaigns)) throw new Error('Invalid campaign response');
          for (const id of batch) {
            const item = body.campaigns.find((entry) => entry.id === id);
            if (!item) throw new Error('Missing campaign');
            ids.get(id).forEach((node) => update(node, item));
          }
        }
      }
      failures = 0;
    } catch (error) {
      if (!document.hidden) {
        failures = Math.min(failures + 1, 2);
        nodes().filter(visible).forEach((node) => {
          node.querySelector('[data-campaign-refresh]').textContent = 'Обновление суммы временно недоступно; повторим автоматически.';
        });
      }
    } finally {
      clearTimeout(timeout);
      busy = false;
      if (!document.hidden && nodes().length) {
        timer = setTimeout(poll, failures ? failures * 30000 : 15000);
      }
    }
  };
  document.addEventListener('visibilitychange', () => {
    clearTimeout(timer);
    if (document.hidden) controller?.abort();
    else poll();
  });
  if (nodes().length) poll();
})();
