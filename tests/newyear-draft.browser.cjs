const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require(path.join(process.env.NEWYEAR_BROWSER_TOOLS, 'node_modules/playwright'));
const local = 'http://127.0.0.1:8080';
const publicSite = 'https://newyear.nkolinka.ru';
const formSite = 'https://nkolinka.ru';

async function checkHeader(page, brand, toggle) {
    const menu = page.locator(toggle);
    if (await menu.isVisible()) {
        await menu.click();
        assert.equal(await menu.getAttribute('aria-expanded'), 'true');
        await page.keyboard.press('Escape');
        assert.equal(await menu.getAttribute('aria-expanded'), 'false');
    }
    const link = page.locator(brand).first();
    await link.focus();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Shift+Tab');
    assert.ok(await link.evaluate(el => document.activeElement === el && parseFloat(getComputedStyle(el).outlineWidth) > 0),
        'The brand link must keep a visible keyboard focus.');
}
const partnerFields = edit => edit.locator('.ny-link-group[data-kind="partners"] .ny-link-row').evaluateAll(rows =>
    rows.map(row => Object.fromEntries([...row.querySelectorAll('[data-field]')].map(field =>
        [field.dataset.field, field.type === 'checkbox' ? field.checked : field.value]))));

(async () => {
    const browser = await chromium.launch();
    const errors = [];
    const forbidden = [];
    async function context(options = {}) {
        const ctx = await browser.newContext({ viewport: { width: 390, height: 1000 }, reducedMotion: 'reduce', ...options });
        ctx.on('page', page => {
            page.on('pageerror', error => errors.push(error.message));
            page.on('console', message => {
                if (message.type() === 'error') console.error('Browser fixture:', message.text());
            });
        });
        await ctx.route('**/*', async route => {
            const req = route.request();
            const url = new URL(req.url());
            if (url.pathname === '/newyear-event/') return route.fulfill({ status: 204 });
            if (req.postData()?.includes('linka_nko_create_donation')) {
                forbidden.push(req.url());
                return route.abort();
            }
            if ([publicSite, formSite].includes(url.origin)) {
                const target = url.origin === publicSite && url.pathname === '/' ? '/newyear/' : url.pathname;
                const response = await route.fetch({ url: local + target + url.search });
                if (response.headers()['content-type']?.includes('text/html')) {
                    return route.fulfill({ response, body: (await response.text()).replaceAll(local, formSite) });
                }
                return route.fulfill({ response });
            }
            if (url.origin === local) return route.continue();
            forbidden.push(req.url());
            return route.abort();
        });
        return ctx;
    }
    try {
        const ctx = await context();
        const page = await ctx.newPage();
        await page.goto(publicSite + '/');
        await page.locator('#linka-cookie-notice [data-consent="decline"]').click();
        const video = page.locator('[data-newyear-video]');
        assert.equal(await video.count(), 1);
        assert.equal(await video.evaluate(v => v.controls && v.muted && v.paused && !v.autoplay), true);
        assert.equal(await page.locator('.founder-paragraphs p').count(), 3);
        const brands = page.locator('a.wordmark img');
        assert.equal(await brands.count(), 2);
        await brands.evaluateAll(images => Promise.all(images.map(image => image.decode())));
        const partners = page.locator('#supporters .partner-link img');
        assert.deepEqual(await partners.evaluateAll(images => images.map(image => image.alt)),
            ['Совкомбанк', 'Типография «Фастпринт»', 'Мой повар']);
        await page.locator('#supporters').scrollIntoViewIfNeeded();
        await partners.evaluateAll(images => Promise.all(images.map(image => image.decode())));
        const pictures = page.locator('.technology-photos img');
        assert.equal(await pictures.count(), 2);
        for (const width of [320, 390, 768, 820, 1024, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            await checkHeader(page, 'a.wordmark', '.menu-toggle');
            await page.locator('.site-header').screenshot({ path: `/tmp/newyear-editor-newyear-header-${width}.png` });
            await page.locator('.photo-mat').scrollIntoViewIfNeeded();
            const frame = await page.locator('.photo-mat').boundingBox();
            assert.ok(Math.abs(frame.width / frame.height - 16 / 9) < 0.01);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.screenshot({ path: `/tmp/newyear-editor-draft-hero-${width}.png` });
            await page.locator('.technology-photos').scrollIntoViewIfNeeded();
            await pictures.evaluateAll(images => Promise.all(images.map(image => image.decode())));
            await page.screenshot({ path: `/tmp/newyear-editor-draft-drawings-${width}.png` });
            await page.locator('[data-founder-slot]').scrollIntoViewIfNeeded();
            await page.screenshot({ path: `/tmp/newyear-editor-draft-founder-${width}.png` });
            await page.locator('#donation-form').scrollIntoViewIfNeeded();
            const form = page.frameLocator('#donation-form').locator('.donation-form__form');
            await form.waitFor();
            assert.equal(await form.locator('[name="donation_amount"][value="2000"]').isChecked(), true);
            assert.equal(await form.locator('[name="donation_frequency"][value="monthly"]').isChecked(), true);
            assert.equal(await form.locator('input[type="checkbox"]:checked').count(), 0);
            await page.screenshot({ path: `/tmp/newyear-editor-draft-form-${width}.png` });
            await page.locator('#supporters').scrollIntoViewIfNeeded();
            await page.screenshot({ path: `/tmp/newyear-editor-partners-${width}.png` });
            await page.locator('.site-footer').screenshot({ path: `/tmp/newyear-editor-newyear-footer-${width}.png` });
        }
        await page.locator('[data-newyear-sound]').click();
        await page.waitForFunction(() => {
            const v = document.querySelector('video');
            return !v.paused && !v.muted && v.currentTime > 0 && v.textTracks[0]?.cues?.length === 4;
        });
        assert.equal(await page.locator('[data-newyear-sound]').getAttribute('aria-pressed'), 'true');
        await video.focus();
        await page.keyboard.press('Space');
        await page.waitForFunction(() => document.querySelector('video').paused);
        const noJs = await context({ javaScriptEnabled: false });
        const plain = await noJs.newPage();
        await plain.goto(publicSite + '/');
        assert.equal(await plain.locator('video[controls][muted]:not([autoplay])').count(), 1);
        assert.equal(await plain.locator('#donation-form').count(), 1);
        await noJs.close();
        await video.evaluate(v => { v.src = '/missing-approved-video.mp4'; v.load(); });
        await page.waitForFunction(() => document.querySelector('video').hidden);
        assert.equal(await page.locator('img[data-photo=hero]').isVisible(), true);
        assert.equal(await page.locator('[data-newyear-sound]').isVisible(), false);
        const main = await ctx.newPage();
        await main.goto(formSite + '/');
        const mainBrands = main.locator('a.brand img');
        assert.equal(await mainBrands.count(), 2);
        await mainBrands.evaluateAll(images => Promise.all(images.map(image => image.decode())));
        assert.deepEqual(await mainBrands.evaluateAll(images => images.map(image => image.alt)), Array(2).fill('АНО «Линка»'));
        for (const width of [320, 390, 768, 820, 1024, 1440]) {
            await main.setViewportSize({ width, height: 1000 });
            await checkHeader(main, 'a.brand', '.nav-toggle');
            assert.ok(await main.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `Main site overflow at ${width}`);
            await main.locator('.site-header').screenshot({ path: `/tmp/newyear-editor-brand-header-${width}.png` });
            await main.locator('.site-footer').screenshot({ path: `/tmp/newyear-editor-brand-footer-${width}.png` });
        }
        await ctx.close();

        const admin = await context();
        const edit = await admin.newPage();
        await edit.goto(local + '/wp-login.php');
        await edit.locator('#user_login').fill('campaign_admin');
        await edit.locator('#user_pass').fill('newyear-editor-ci-only-password');
        await Promise.all([edit.waitForURL('**/wp-admin/**'), edit.locator('#wp-submit').click()]);
        await edit.goto(local + '/wp-admin/options-general.php?page=linka-newyear');
        const savedPartners = await partnerFields(edit);
        assert.equal(savedPartners.length, 3);
        const paragraphs = edit.locator('[data-founder-paragraph]');
        assert.equal(await paragraphs.count(), 3);
        const first = await paragraphs.first().inputValue();
        await paragraphs.first().fill(first + ' CI');
        await Promise.all([edit.waitForNavigation(), edit.locator('#submit').click()]);
        assert.deepEqual(await partnerFields(edit), savedPartners);
        assert.equal(await paragraphs.count(), 3);
        assert.equal(await paragraphs.first().inputValue(), first + ' CI');
        const preview = edit.frameLocator('#ny-photo-preview');
        assert.equal(await preview.locator('[data-founder-slot] .founder-paragraphs p').count(), 3);
        assert.equal(await preview.locator('video, source, script, iframe').count(), 0);
        assert.equal(await preview.locator('#supporters .partner-link img').count(), 3);
        const id = await edit.locator('#ny-hero-video-id').inputValue();
        assert.ok(Number(id) > 0);
        await edit.locator('[data-video-action=clear]').click();
        await Promise.all([edit.waitForNavigation(), edit.locator('#ny-save-photos').click()]);
        assert.equal(await edit.locator('#ny-hero-video-id').inputValue(), '0');
        assert.equal(await paragraphs.first().inputValue(), first + ' CI');
        await edit.locator('[data-video-action=select]').click();
        await edit.locator(`.media-modal:visible .attachment[data-id="${id}"]`).click();
        await edit.locator('.media-modal:visible .media-button-select').click();
        await Promise.all([edit.waitForNavigation(), edit.locator('#ny-save-photos').click()]);
        assert.equal(await edit.locator('#ny-hero-video-id').inputValue(), id);
        await paragraphs.first().fill(first);
        await Promise.all([edit.waitForNavigation(), edit.locator('#submit').click()]);
        assert.deepEqual(await partnerFields(edit), savedPartners);
        await admin.close();
        assert.deepEqual(errors, []);
        assert.deepEqual(forbidden, []);
        console.log('Draft and branding browser proof passed: real MP4/captions, four brand images, three editable partners, six widths, safe preview, no payment writes.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
