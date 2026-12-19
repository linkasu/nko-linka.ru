import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = readFileSync(new URL('../wp-content/mu-plugins/linka-nko-cookie-notice.php', import.meta.url), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];

function browser({ cookie = '', url = 'https://nkolinka.ru/about/', frame = false, form = false, blockCookies = false } = {}) {
  const nodes = [];
  const calls = [];
  const location = new URL(url);
  let reloads = 0;
  location.reload = () => { reloads++; };
  const node = (extra = {}) => ({
    hidden: true, attrs: {}, events: {}, focused: false,
    setAttribute(name, value) { this.attrs[name] = value; },
    addEventListener(name, callback) { this.events[name] = callback; },
    focus() { this.focused = true; },
    ...extra
  });
  const buttons = ['allow', 'decline'].map(consent => node({ dataset: { consent } }));
  const notice = node({ querySelectorAll: () => buttons });
  const settings = node();
  let cookies = cookie;
  const document = {
    referrer: 'https://nkolinka.ru/donation-subscription/?token=PRIVATE',
    get cookie() { return cookies; },
    set cookie(value) {
      if (blockCookies) return;
      const pair = value.split(';')[0];
      cookies = cookies.split('; ').filter(item => item && !item.startsWith(pair.split('=')[0] + '=')).concat(pair).join('; ');
    },
    getElementById: () => notice,
    querySelector: selector => selector === 'form' ? (form ? {} : null) : settings,
    createElement: tag => ({ tag }),
    head: { appendChild(element) { nodes.push(element); } }
  };
  const window = {};
  window.top = frame ? {} : window;
  vm.runInNewContext(script, { window, document, location, URL, URLSearchParams });
  return {
    nodes, calls, notice, settings, buttons, get reloads() { return reloads; },
    get cookie() { return cookies; },
    click(consent) { buttons.find(button => button.dataset.consent === consent).events.click(); },
    load() {
      window.ym = (...args) => calls.push(JSON.parse(JSON.stringify(args)));
      nodes.find(element => element.tag === 'script')?.onload();
    }
  };
}

test('no requests before explicit allow; legacy dismissal is not consent', () => {
  for (const cookie of ['', 'linka_technical_cookies_notice=1', 'linka_analytics_consent_v1=invalid']) {
    const b = browser({ cookie });
    assert.equal(b.nodes.length, 0);
    assert.equal(b.notice.hidden, false);
    assert.equal(b.buttons[0].focused, false, 'Initial notice must not scroll the page to the footer.');
    b.click('decline');
    assert.equal(b.nodes.length, 0);
    assert.match(b.cookie, /linka_analytics_consent_v1=decline/);
    assert.equal(b.settings.hidden, false);
  }
});

test('allow sends one clean, attributed hit; collection features stay disabled', () => {
  const b = browser({ url: 'https://newyear.nkolinka.ru/?utm_source=corporate_partner&utm_medium=print&utm_campaign=newyear_2026&utm_content=postcard#donate' });
  b.click('allow');
  assert.equal(b.nodes.filter(node => node.tag === 'script').length, 1);
  assert.equal(b.nodes.find(node => node.tag === 'script').referrerPolicy, 'no-referrer');
  b.load();
  assert.deepEqual(b.calls, [
    [115214375, 'init', {
      defer: true, webvisor: false, clickmap: false, trackLinks: false,
      trackHash: false, accurateTrackBounce: false, ecommerce: false,
      childIframe: false, sendTitle: false, disableYtm: true
    }],
    [115214375, 'hit', 'https://newyear.nkolinka.ru/?utm_source=corporate_partner&utm_medium=print&utm_campaign=newyear_2026&utm_content=postcard',
      { referer: 'https://newyear.nkolinka.ru/', title: 'Линка' }]
  ]);
  assert.doesNotMatch(JSON.stringify(b.calls), /PRIVATE|#donate/);
  b.settings.events.click();
  assert.equal(b.notice.hidden, false);
  assert.equal(b.settings.attrs['aria-expanded'], 'true');
  assert.equal(b.buttons[0].focused, true);
  b.click('allow');
  assert.equal(b.nodes.filter(node => node.tag === 'script').length, 1);
  b.click('decline');
  assert.deepEqual(b.calls.at(-1), [115214375, 'destruct']);
  assert.equal(b.reloads, 1);
});

test('remembered decisions, rejection during loading, and re-enabling', () => {
  const denied = browser({ cookie: 'linka_analytics_consent_v1=decline' });
  assert.equal(denied.notice.hidden, true);
  assert.equal(denied.nodes.length, 0);
  denied.settings.events.click();
  denied.click('allow');
  assert.equal(denied.nodes.filter(node => node.tag === 'script').length, 1);
  const allowed = browser({ cookie: 'linka_analytics_consent_v1=allow' });
  allowed.click('decline');
  allowed.load();
  assert.equal(allowed.calls.length, 0, 'Late script onload must not initialize a revoked counter.');
  assert.equal(allowed.reloads, 1);
  const blocked = browser({ blockCookies: true });
  blocked.click('allow');
  assert.equal(blocked.nodes.length, 0, 'No vendor script request when consent cannot be saved.');
  blocked.load();
  assert.equal(blocked.calls.length, 0, 'No persisted consent must fail closed.');
});

test('all existing landing share links retain attribution', () => {
  for (const medium of ['telegram', 'vk', 'copy', 'native']) {
    const url = `https://newyear.nkolinka.ru/?utm_source=share&utm_medium=${medium}&utm_campaign=newyear-2026`;
    const b = browser({ cookie: 'linka_analytics_consent_v1=allow', url });
    b.load();
    assert.equal(b.calls[1][2], url);
  }
});

test('sensitive URLs, unknown attribution, foreign hosts and iframes never load the vendor', () => {
  for (const path of [
    '/wp-admin/', '/wp-login.php', '/donate/', '/donation-subscription/?token=SECRET',
    '/donation-thanks/?payment=42', '/newyear-form/', '/newyear-result/?p=42&key=SECRET',
    '/?token=SECRET', '/?utm_source=private@example.test', '/?utm_term=SECRET',
    '/?utm_source=share&utm_source=share', '/#token=SECRET', '/unknown/SECRET/'
  ]) {
    const b = browser({ cookie: 'linka_analytics_consent_v1=allow', url: 'https://nkolinka.ru' + path });
    assert.equal(b.nodes.length, 0, path);
  }
  for (const options of [{ frame: true }, { form: true }, { url: 'https://evil.test/' }, { url: 'http://nkolinka.ru/' }]) {
    const b = browser({ cookie: 'linka_analytics_consent_v1=allow', ...options });
    assert.equal(b.nodes.length, 0);
  }
});
