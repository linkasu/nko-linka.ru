import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../wp-content/mu-plugins/linka-nko-campaigns/public.js', import.meta.url), 'utf8');
const flush = async () => { for (let i = 0; i < 20; i++) await Promise.resolve(); };
const item = (id, state = 'active') => ({
  id, state, collected_kopeks: '9007199254740993123', goal_kopeks: '10000',
  pending_income: true, payments_enabled: state === 'active', percent: 100,
});

function harness(count = 1, fetcher = async (url) => ({
  ok: true, json: async () => ({ campaigns: url.searchParams.getAll('ids[]').map((id) => item(Number(id))) }),
})) {
  const timers = new Map();
  const calls = [];
  let next = 0;
  const makeNode = (id) => {
    const parts = new Map();
    for (const key of ['state', 'collected', 'goal', 'pending', 'refresh', 'counts', 'progress-wrap', 'progress', 'percent']) {
      parts.set(`[data-campaign-${key}]`, { textContent: key === 'state' ? 'Сбор открыт' : '', hidden: false });
    }
    const form = {
      removed: false, contains: () => false, querySelectorAll: () => [],
      remove() { this.removed = true; parts.delete('[data-campaign-form]'); },
    };
    parts.set('[data-campaign-form]', form);
    return {
      dataset: { campaignId: String(id), campaignEndpoint: 'https://site.test/wp-json/linka/v1/campaigns/progress' },
      getBoundingClientRect: () => ({ top: 0, bottom: 10, left: 0, right: 10 }),
      querySelector: (key) => parts.get(key), contains: () => false,
      classList: { contains: () => true },
      replaceChildren() { this.cleared = true; parts.clear(); },
      append(message) { this.message = message; }, form, parts,
    };
  };
  const nodes = Array.from({ length: count }, (_, i) => makeNode(i + 1));
  const listeners = {};
  const document = {
    hidden: false, title: 'Personal title',
    querySelectorAll: (selector) => selector === '[data-campaign-id]' ? nodes.filter((node) => node.dataset.campaignId) : [],
    addEventListener: (name, callback) => { listeners[name] = callback; },
    createElement: () => ({ setAttribute() {} }),
  };
  runInNewContext(source, {
    document, window: { innerWidth: 100, innerHeight: 100, location: { href: 'https://site.test/' } },
    URL, AbortController,
    setTimeout: (callback, delay) => { timers.set(++next, { callback, delay }); return next; },
    clearTimeout: (id) => timers.delete(id),
    fetch: async (url, options) => { calls.push({ url, options }); return fetcher(url, options); },
  });
  const tick = async (delay) => {
    const entry = [...timers.entries()].find(([, timer]) => timer.delay === delay);
    assert.ok(entry, `Expected ${delay}ms timer`);
    timers.delete(entry[0]); entry[1].callback(); await flush();
  };
  return { document, nodes, timers, calls, tick, listeners };
}

test('exact kopeks, pending, no-store and 15 second grouped polling', async () => {
  const h = harness(51);
  await flush();
  assert.equal(h.calls.length, 2);
  assert.equal(h.calls[0].url.searchParams.getAll('ids[]').length, 50);
  assert.equal(h.calls[0].options.cache, 'no-store');
  assert.equal(h.calls[0].url.pathname, '/wp-json/linka/v1/campaigns/progress');
  assert.equal(h.nodes[0].parts.get('[data-campaign-collected]').textContent, '90 071 992 547 409 931,23 ₽');
  assert.equal(h.nodes[0].parts.get('[data-campaign-pending]').hidden, false);
  assert.equal(h.nodes[0].parts.get('[data-campaign-progress]').value, 100);
  assert.equal(h.nodes[0].parts.get('[data-campaign-percent]').textContent, '100%');
  await h.tick(15000);
  assert.equal(h.calls.length, 4);
});

test('close removes form; withdrawal removes content and document title', async () => {
  let state = 'closed';
  const h = harness(1, async () => ({ ok: true, json: async () => ({ campaigns: [item(1, state)] }) }));
  await flush();
  assert.equal(h.nodes[0].form.removed, true);
  assert.equal(h.nodes[0].parts.get('[data-campaign-state]').textContent, 'Сбор закрыт');
  state = 'unavailable';
  await h.tick(15000);
  assert.equal(h.nodes[0].cleared, true);
  assert.equal(h.nodes[0].dataset.campaignId, undefined);
  assert.equal(h.document.title, 'Сбор недоступен — АНО «Линка»');
});

test('failures back off 30/60 seconds, hidden tab pauses and resumes', async () => {
  const h = harness(1, async () => { throw new Error('offline'); });
  await flush();
  await h.tick(30000);
  assert.equal(h.calls.length, 2);
  h.document.hidden = true;
  h.listeners.visibilitychange();
  assert.equal(h.timers.size, 0);
  h.document.hidden = false;
  h.listeners.visibilitychange();
  await flush();
  assert.equal(h.calls.length, 3);
  await h.tick(60000);
  assert.equal(h.calls.length, 4);
});

test('in-flight requests never overlap and offscreen IDs are skipped', async () => {
  let resolve;
  const h = harness(2, () => new Promise((done) => { resolve = done; }));
  h.listeners.visibilitychange();
  assert.equal(h.calls.length, 1);
  h.nodes[1].getBoundingClientRect = () => ({ top: 200, bottom: 210, left: 0, right: 10 });
  resolve({ ok: true, json: async () => ({ campaigns: [item(1), item(2)] }) });
  await flush();
  // The next response remains pending while visibility events attempt to poll.
  await h.tick(15000);
  assert.deepEqual(h.calls[1].url.searchParams.getAll('ids[]'), ['1']);
  h.listeners.visibilitychange();
  assert.equal(h.calls.length, 2);
  resolve({ ok: true, json: async () => ({ campaigns: [item(1)] }) });
  await flush();
});
