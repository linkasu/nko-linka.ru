import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../wp-content/mu-plugins/linka-newyear/media.js', import.meta.url), 'utf8');
const flush = async () => { for (let i = 0; i < 10; i++) await Promise.resolve(); };
function harness({ reduced = false, saveData = false, hidden = false, reject = false, supported = true, missing = false } = {}) {
    const listeners = {};
    const events = {};
    const button = { hidden: true, textContent: '', attrs: {}, addEventListener: (n, cb) => { events[n] = cb; },
        setAttribute(n, v) { this.attrs[n] = v; } };
    const status = { textContent: '' };
    const captions = { readyState: 0, addEventListener: (n, cb) => { events['track.' + n] = cb; } };
    const video = { muted: false, hidden: false, paused: true, plays: 0, pauses: 0, currentTime: 9,
        canPlayType: () => supported ? 'probably' : '',
        querySelector: () => captions,
        addEventListener: (n, cb) => { events['video.' + n] = cb; },
        play() { this.plays++; if (reject) return Promise.reject(new Error('blocked')); this.paused = false; return Promise.resolve(); },
        pause() { this.pauses++; this.paused = true; } };
    const root = { querySelector: s => ({ '[data-newyear-video]': missing ? null : video,
        '[data-newyear-sound]': button, '[data-newyear-media-status]': status })[s] };
    const document = { hidden, querySelector: () => root, addEventListener: (n, cb) => { listeners[n] = cb; } };
    const motion = { matches: reduced, addEventListener: (n, cb) => { listeners.motion = cb; } };
    runInNewContext(source, { document, window: { matchMedia: () => motion }, navigator: { connection: { saveData } } });
    return { video, button, status, document, motion, listeners, events };
}
test('ordinary autoplay is muted; sound requires a user action and native volume stays in sync', async () => {
    const h = harness();
    assert.equal(h.video.plays, 1);
    assert.equal(h.video.muted, true);
    assert.equal(h.button.textContent, 'Послушать');
    assert.equal(h.button.attrs['aria-pressed'], 'false');
    h.events.click();
    assert.equal(h.video.muted, false);
    assert.equal(h.video.currentTime, 0);
    assert.equal(h.video.plays, 2);
    assert.equal(h.button.attrs['aria-pressed'], 'true');
    h.events.click();
    assert.equal(h.video.muted, true);
    h.video.muted = false;
    h.events['video.volumechange']();
    assert.equal(h.button.textContent, 'Выключить звук');
    await flush();
});
test('reduced motion, save-data and a hidden tab do not autoplay, but manual play remains available', () => {
    for (const options of [{ reduced: true }, { saveData: true }, { hidden: true }]) {
        const h = harness(options);
        assert.equal(h.video.plays, 0);
        h.events.click();
        assert.equal(h.video.plays, 1);
    }
});
test('hidden and reduced-motion transitions pause without automatic resume', () => {
    const h = harness();
    h.document.hidden = true;
    h.listeners.visibilitychange();
    assert.equal(h.video.paused, true);
    h.document.hidden = false;
    h.listeners.visibilitychange();
    assert.equal(h.video.plays, 1);
    h.motion.matches = true;
    h.listeners.motion();
    assert.equal(h.video.pauses, 2);
});
test('autoplay rejection preserves the poster and controls; manual rejection returns to muted', async () => {
    const h = harness({ reject: true });
    await flush();
    assert.equal(h.video.hidden, false);
    assert.match(h.status.textContent, /запустить/);
    h.events.click();
    await flush();
    assert.equal(h.video.muted, true);
    assert.equal(h.button.attrs['aria-pressed'], 'false');
    assert.match(h.status.textContent, /панели/);
});
test('media and captions failures pause, hide the player and keep poster/transcript accessible', () => {
    for (const event of ['video.error', 'track.error']) {
        const h = harness();
        h.events[event]();
        assert.equal(h.video.hidden, true);
        assert.equal(h.video.paused, true);
        assert.equal(h.video.muted, true);
        assert.equal(h.button.hidden, true);
        assert.match(h.status.textContent, /Постер и текст записи сохранены/);
        const plays = h.video.plays;
        h.events.click();
        assert.equal(h.video.plays, plays);
    }
});
test('unsupported codec and image-only rendering never produce a broken sound action', () => {
    const h = harness({ supported: false });
    assert.equal(h.button.hidden, true);
    assert.equal(h.video.hidden, true);
    assert.equal(h.video.plays, 0);
    assert.equal(harness({ missing: true }).video.plays, 0);
});
