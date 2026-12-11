import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../wp-content/mu-plugins/linka-newyear/progress.js', import.meta.url), 'utf8');
const flush = async () => { for (let i = 0; i < 20; i++) await Promise.resolve(); };
const item = (extra = {}) => ({
  collected_kopeks: '9007199254740993123', goal_kopeks: '150000000',
  percent: 100, pending_income: true, checked_at: '2026-12-11 00:00:00', ...extra,
});
const reply = (data = item()) => ({ ok: true, json: async () => data });

function harness(fetcher = async () => reply(), offscreen = false) {
  const timers = new Map();
  const calls = [];
  const parts = new Map();
  const listeners = {};
  let next = 0;
  for (const key of ['collected', 'goal', 'goal-wrap', 'track', 'percent', 'pending', 'status']) {
    parts.set(key, {
      textContent: key === 'collected' ? '965,00 ₽' : '', hidden: key === 'pending', style: {},
      setAttribute(name, value) { this[name] = value; }, removeAttribute(name) { delete this[name]; },
    });
  }
  const node = {
    dataset: { newyearEndpoint: '/newyear-progress/' },
    querySelector: (selector) => parts.get(selector.slice('[data-newyear-'.length, -1)),
    getBoundingClientRect: () => ({ top: offscreen ? 200 : 0, bottom: 210, left: 0, right: 10 }),
  };
  const document = {
    hidden: false, querySelector: () => node,
    addEventListener: (name, callback) => { listeners[name] = callback; },
  };
  runInNewContext(source, {
    document, window: { innerWidth: 100, innerHeight: 100 }, AbortController,
    setTimeout: (callback, delay) => { timers.set(++next, { callback, delay }); return next; },
    clearTimeout: (id) => timers.delete(id),
    fetch: (url, options) => { calls.push({ url, options }); return fetcher(url, options); },
  });
  const tick = async (delay) => {
    const entry = [...timers.entries()].find(([, timer]) => timer.delay === delay);
    assert.ok(entry, `Expected ${delay}ms timer`);
    timers.delete(entry[0]); entry[1].callback(); await flush();
  };
  return { document, node, parts, listeners, timers, calls, tick };
}

test('exact kopeks, pending, aria and 15 seconds after completion', async () => {
  const h = harness();
  await flush();
  assert.equal(h.parts.get('collected').textContent, '90 071 992 547 409 931,23 ₽');
  assert.equal(h.parts.get('goal').textContent, '1 500 000,00 ₽');
  assert.equal(h.parts.get('pending').hidden, false);
  assert.equal(h.parts.get('track')['aria-valuenow'], '100');
  assert.equal(h.parts.get('percent').style.width, '100%');
  assert.equal(h.parts.get('percent').textContent, '100%');
  assert.equal(h.calls[0].url, '/newyear-progress/');
  assert.equal(h.calls[0].options.method, 'GET');
  assert.equal(h.calls[0].options.credentials, 'omit');
  assert.equal(h.calls[0].options.cache, 'no-store');
  await h.tick(15000);
  assert.equal(h.calls.length, 2);
});

test('zero NET is valid; missing goal hides only the goal and track', async () => {
  const h = harness(async () => reply(item({
    collected_kopeks: '0', goal_kopeks: null, percent: null, pending_income: false, checked_at: null,
  })));
  await flush();
  assert.equal(h.parts.get('collected').textContent, '0,00 ₽');
  assert.equal(h.parts.get('track').hidden, true);
  assert.equal(h.parts.get('goal-wrap').hidden, true);
  assert.equal(h.parts.get('pending').hidden, true);
  assert.equal(h.parts.get('track')['aria-valuenow'], undefined);
});

test('first valid response populates initially unavailable SSR without a fake zero', async () => {
  let resolve;
  const h = harness(() => new Promise(done => { resolve = done; }));
  h.parts.get('collected').textContent = 'Сумма временно недоступна';
  h.parts.get('status').textContent = 'Обновление суммы временно недоступно; повторим автоматически.';
  resolve(reply(item({ collected_kopeks: '96502', percent: 0 })));
  await flush();
  assert.equal(h.parts.get('collected').textContent, '965,02 ₽');
  assert.doesNotMatch(h.parts.get('status').textContent, /недоступно/);
});

test('bad response never partially changes a known financial figure', async () => {
  for (const bad of [
    { collected_kopeks: 0 }, { collected_kopeks: '-1' }, { collected_kopeks: '01' },
    { collected_kopeks: '9223372036854775808' }, { goal_kopeks: 100 }, { goal_kopeks: '0' },
    { percent: 101 }, { percent: 3.5 }, { goal_kopeks: null }, { pending_income: 'true' },
    { checked_at: 123 }, { checked_at: 'yesterday' },
  ]) {
    const h = harness(async () => reply(item(bad)));
    await flush();
    assert.equal(h.parts.get('collected').textContent, '965,00 ₽', JSON.stringify(bad));
    assert.match(h.parts.get('status').textContent, /временно недоступно/);
    assert.ok([...h.timers.values()].some(timer => timer.delay === 30000));
  }
});

test('503 and network failures preserve last sum, back off 30/60 and recover', async () => {
  let response = { ok: false };
  const h = harness(async () => {
    if (response === null) throw new Error('offline');
    return response;
  });
  await flush();
  assert.equal(h.parts.get('collected').textContent, '965,00 ₽');
  response = null;
  await h.tick(30000);
  assert.equal(h.calls.length, 2);
  response = reply(item({ collected_kopeks: '96601' }));
  await h.tick(60000);
  assert.equal(h.parts.get('collected').textContent, '966,01 ₽');
  await h.tick(15000);
  assert.equal(h.calls.length, 4);
});

test('one inflight, hidden abort, rapid resume and timeout', async () => {
  const h = harness((url, options) => new Promise((resolve, reject) => {
    options.signal.addEventListener('abort', () => reject(new Error('aborted')));
  }));
  h.listeners.visibilitychange();
  assert.equal(h.calls.length, 1);
  h.document.hidden = true;
  h.listeners.visibilitychange();
  assert.equal(h.calls[0].options.signal.aborted, true);
  h.document.hidden = false;
  h.listeners.visibilitychange();
  assert.equal(h.calls.length, 1);
  await flush();
  assert.equal(h.calls.length, 2);
  await h.tick(10000);
  assert.equal(h.calls[1].options.signal.aborted, true);
  assert.equal(h.parts.get('collected').textContent, '965,00 ₽');
  await h.tick(30000);
  assert.equal(h.calls.length, 3);
  h.document.hidden = true;
  h.listeners.visibilitychange();
  await flush();
  assert.equal(h.timers.size, 0);
});

test('offscreen is skipped, returning visible tab updates immediately', async () => {
  const h = harness(async () => reply(), true);
  await h.tick(15000);
  assert.equal(h.calls.length, 0);
  h.document.hidden = true;
  h.listeners.visibilitychange();
  assert.equal(h.timers.size, 0);
  h.node.getBoundingClientRect = () => ({ top: 0, bottom: 10, left: 0, right: 10 });
  h.document.hidden = false;
  h.listeners.visibilitychange();
  await flush();
  assert.equal(h.calls.length, 1);
});
