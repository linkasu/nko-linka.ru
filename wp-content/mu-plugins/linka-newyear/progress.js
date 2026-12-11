(() => {
  'use strict';
  const node = document.querySelector('[data-newyear-progress]');
  if (!node) return;
  const part = (name) => node.querySelector(`[data-newyear-${name}]`);
  const money = (value) => {
    const digits = BigInt(value).toString().padStart(3, '0');
    return `${digits.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, ' ')},${digits.slice(-2)} ₽`;
  };
  const unsigned = (value) => typeof value === 'string' && value.length <= 19 && /^(0|[1-9]\d*)$/.test(value) &&
    BigInt(value) <= 9223372036854775807n;
  const update = (item) => {
    if (!item || !unsigned(item.collected_kopeks) ||
        !(item.goal_kopeks === null || (unsigned(item.goal_kopeks) && BigInt(item.goal_kopeks) > 0n)) ||
        typeof item.pending_income !== 'boolean' ||
        !(item.checked_at === null || (typeof item.checked_at === 'string' &&
          /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(item.checked_at))) ||
        (item.goal_kopeks === null ? item.percent !== null :
          (!Number.isInteger(item.percent) || item.percent < 0 || item.percent > 100))) {
      throw new Error('Invalid progress');
    }
    // Validate the complete response before changing any known financial figure.
    const collected = money(item.collected_kopeks);
    const goal = item.goal_kopeks === null ? '' : money(item.goal_kopeks);
    const changed = part('collected').textContent !== collected;
    part('collected').textContent = collected;
    part('goal').textContent = goal;
    part('goal-wrap').hidden = item.goal_kopeks === null;
    const track = part('track');
    track.hidden = item.percent === null;
    if (item.percent === null) track.removeAttribute('aria-valuenow');
    else track.setAttribute('aria-valuenow', String(item.percent));
    part('percent').style.width = `${item.percent ?? 0}%`;
    part('percent').textContent = item.percent === null ? '' : `${item.percent}%`;
    const pendingChanged = part('pending').hidden === item.pending_income;
    part('pending').hidden = !item.pending_income;
    part('status').textContent = changed || pendingChanged
      ? `Поступило на счёт: ${collected}.${item.pending_income ? ' Есть подтверждённые пожертвования, ожидающие расчёта комиссии' : ''}` : '';
  };
  let busy = false;
  let failures = 0;
  let timer;
  let controller;
  let resume = false;
  const visible = () => {
    const rect = node.getBoundingClientRect();
    return rect.bottom > 0 && rect.top < window.innerHeight && rect.right > 0 && rect.left < window.innerWidth;
  };
  const poll = async () => {
    if (busy || document.hidden) return;
    clearTimeout(timer);
    if (!visible()) {
      timer = setTimeout(poll, 15000);
      return;
    }
    busy = true;
    controller = new AbortController();
    const request = controller;
    const timeout = setTimeout(() => request.abort(), 10000);
    try {
      const response = await fetch(node.dataset.newyearEndpoint, {
        method: 'GET', cache: 'no-store', credentials: 'omit', signal: request.signal,
      });
      if (!response.ok) throw new Error('Progress unavailable');
      const body = await response.json();
      if (request.signal.aborted || document.hidden) return;
      update(body);
      failures = 0;
    } catch (error) {
      if (!document.hidden && request.signal.reason !== 'hidden') {
        failures = Math.min(failures + 1, 2);
        part('status').textContent = 'Обновление суммы временно недоступно; повторим автоматически.';
      }
    } finally {
      clearTimeout(timeout);
      busy = false;
      if (!document.hidden) {
        if (resume) {
          resume = false;
          poll();
        } else {
          timer = setTimeout(poll, failures ? failures * 30000 : 15000);
        }
      }
    }
  };
  document.addEventListener('visibilitychange', () => {
    clearTimeout(timer);
    if (document.hidden) {
      resume = false;
      controller?.abort('hidden');
    } else if (busy) {
      resume = true;
    } else {
      poll();
    }
  });
  poll();
})();
