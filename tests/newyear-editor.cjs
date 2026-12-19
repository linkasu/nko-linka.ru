const assert = require('node:assert/strict');
const path = require('node:path');
const { createHash } = require('node:crypto');
const { chromium } = require(path.join(process.env.NEWYEAR_BROWSER_TOOLS, 'node_modules/playwright'));

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } });
        const errors = [];
        const external = [];
        const actions = [];
        let failCrop = true;
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (['http:', 'https:'].includes(url.protocol) && url.origin !== 'http://127.0.0.1:8080') {
                external.push(url.href);
                return route.abort();
            }
            if (url.pathname === '/newyear-event/' || route.request().postData()?.includes('linka_nko_create_donation')) {
                actions.push(url.href);
                return route.abort();
            }
            if (url.pathname === '/wp-admin/admin-ajax.php' && route.request().postData()?.includes('action=crop-image') && failCrop) {
                failCrop = false;
                return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: false, data: { message: 'CI crop failure' } }) });
            }
            return route.continue();
        });
        await page.goto('http://127.0.0.1:8080/wp-login.php');
        await page.locator('#user_login').fill('campaign_admin');
        await page.locator('#user_pass').fill('newyear-editor-ci-only-password');
        await Promise.all([page.waitForURL('**/wp-admin/**'), page.locator('#wp-submit').click()]);
        await page.goto('http://127.0.0.1:8080/wp-admin/options-general.php?page=linka-newyear');
        const preview = page.frameLocator('#ny-photo-preview');
        await preview.locator('img[data-photo="hero"]').waitFor();
        await page.emulateMedia({ reducedMotion: 'reduce' });
        assert.equal(await preview.locator('.hero-star').evaluate(el => getComputedStyle(el).animationName), 'none');
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        assert.equal(await preview.locator('.hero-star').evaluate(el => getComputedStyle(el).animationName), 'linka-star-glow');
        assert.equal(await preview.locator('.wish-stars > span').evaluateAll(stars => new Set(stars.map(el => getComputedStyle(el).animationDelay)).size), 4);
        const decor = () => preview.locator('.photo-mat,.hero-sprig,.hero-star,.technology-photos figure').evaluateAll(elements => elements.map(el => {
            const r = el.getBoundingClientRect(); return [r.x + scrollX, r.y + scrollY, r.width, r.height];
        }));
        await page.locator('[data-preview-width="390"]').click();
        await page.waitForFunction(() => document.getElementById('ny-photo-preview').contentWindow.innerWidth === 390);
        const originalDecor = await decor();
        assert.equal(await preview.locator('iframe, script').count(), 0);
        await preview.locator('a.wordmark').first().click();
        assert.equal(await page.locator('#ny-photo-preview').getAttribute('src'), null);
        await page.locator('#ny-hero-scale').evaluate(input => { input.value = '1.5'; input.dispatchEvent(new Event('input', { bubbles: true })); });
        assert.equal(await preview.locator('img[data-photo="hero"]').evaluate(img => img.style.transform), 'scale(1.5)');
        const peopleBefore = await page.locator('#ny-people-id').inputValue();
        await page.locator('[data-photo="people"] [data-photo-action="select"]').click();
        await page.locator('.media-modal:visible .media-modal-close').click();
        assert.equal(await page.locator('#ny-people-id').inputValue(), peopleBefore);
        await page.locator('[data-photo="people"] [data-photo-action="select"]').click();
        await page.locator('.media-modal:visible .media-router .media-menu-item').filter({ hasText: /Upload files|Загрузить файлы/ }).click();
        await page.locator('input[type="file"]').last().setInputFiles('wp-content/mu-plugins/linka-newyear/assets/original-people.jpg');
        const select = page.locator('.media-modal:visible .media-button-select');
        await select.waitFor();
        await select.click();
        await page.waitForFunction(() => Number(document.getElementById('ny-people-id').value) > 0);
        const uploaded = await page.locator('#ny-people').inputValue();
        assert.deepEqual(await decor(), originalDecor);
        assert.equal((await (await page.request.get('http://127.0.0.1:8080/newyear/')).text()).includes(uploaded), false);
        const source = await page.locator('#ny-hero-original-id').inputValue();
        const originalBefore = await page.locator('#ny-hero-id').inputValue();
        await page.locator('[data-photo="hero"] [data-photo-action="crop"]').click();
        await page.locator('.media-modal:visible .media-button-insert').waitFor();
        await page.locator('.media-modal:visible .media-modal-close').click();
        assert.equal(await page.locator('#ny-hero-id').inputValue(), originalBefore);
        await page.locator('[data-photo="hero"] [data-photo-action="crop"]').click();
        const crop = page.locator('.media-modal:visible .media-button-insert');
        await crop.waitFor();
        const handle = page.locator('.media-modal:visible .imgareaselect-handle').last();
        await handle.waitFor();
        const box = await handle.boundingBox();
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(box.x - 60, box.y - 60, { steps: 8 });
        await page.mouse.up();
        await crop.click();
        await page.getByText('Не удалось обрезать фотографию.', { exact: false }).first().waitFor();
        assert.equal(await page.locator('#ny-hero-id').inputValue(), originalBefore);
        await crop.click();
        await page.waitForFunction(old => document.getElementById('ny-hero-id').value !== old, originalBefore);
        const cropped = await page.locator('#ny-hero-id').inputValue();
        assert.notEqual(cropped, source);
        assert.equal(await page.locator('#ny-hero-original-id').inputValue(), source);
        await page.locator('[name="total"]').evaluate(input => { input.value = '999'; });
        await Promise.all([page.waitForNavigation(), page.locator('#ny-save-photos').click()]);
        assert.equal(await page.locator('#ny-hero-id').inputValue(), cropped);
        assert.equal((await (await page.request.get('http://127.0.0.1:8080/newyear/')).text()).includes(uploaded), true);
        assert.notEqual(await page.locator('[name="total"]').inputValue(), '999');
        await page.locator('[data-preview-width="1440"]').click();
        await page.waitForFunction(() => document.getElementById('ny-photo-preview').contentWindow.innerWidth === 1440);
        await page.locator('[data-photo="hero"] [data-photo-action="restore"]').click();
        await page.waitForFunction(id => document.getElementById('ny-hero-id').value === id, source);
        assert.equal(await page.locator('#ny-hero-scale').inputValue(), '1');
        await Promise.all([page.waitForNavigation(), page.locator('#ny-save-photos').click()]);
        await page.reload();
        assert.equal(await page.locator('#ny-hero-id').inputValue(), source);
        const founderField = page.locator('fieldset[data-photo="founder"]');
        const founderOriginal = await page.locator('#ny-founder-original-id').inputValue();
        const founderOriginalUrl = await page.locator('#ny-founder').inputValue();
        const founderName = await page.locator('#ny-founder-name').inputValue();
        const founderParagraph = await page.locator('#ny-founder-paragraph-0').inputValue();
        const originalPortraitHash = createHash('sha256').update(await (await page.request.get(founderOriginalUrl)).body()).digest('hex');
        assert.equal(originalPortraitHash, '74eaad72461c4acd1189c75b65b70925ee20edb6abaaad1425f178a017b786f5');
        const proof = await browser.newPage({ viewport: { width: 1440, height: 1000 }, javaScriptEnabled: false });
        await proof.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin === 'https://newyear.nkolinka.ru' && url.pathname.startsWith('/wp-content/mu-plugins/linka-newyear/')) {
                const response = await route.fetch({ url: 'http://127.0.0.1:8080' + url.pathname + url.search });
                return route.fulfill({ response, headers: { ...response.headers(), 'access-control-allow-origin': '*' } });
            }
            if (['http:', 'https:'].includes(url.protocol) && url.origin !== 'http://127.0.0.1:8080') {
                external.push(url.href);
                return route.abort();
            }
            return route.continue();
        });
        async function founderProof(variant) {
            await proof.goto('http://127.0.0.1:8080/newyear/');
            await proof.evaluate(() => document.fonts.ready);
            for (const width of [1440, 390, 360, 768]) {
                await proof.setViewportSize({ width, height: 1000 });
                const appeal = proof.locator('#founder-appeal');
                await appeal.scrollIntoViewIfNeeded();
                if (variant === 'with-photo') await appeal.locator('img').evaluate(image => image.decode());
                assert.equal(await appeal.locator('img').count(), variant === 'with-photo' ? 1 : 0);
                assert.equal(await appeal.locator('figcaption').count(), 0);
                assert.equal(await proof.locator('footer #founder-photo-credit').isVisible(), variant === 'with-photo');
                assert.equal(await appeal.locator('.founder-paragraphs p').count(), 4);
                assert.ok(await proof.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                if (width === 1440 || width === 390) await appeal.screenshot({ path: '/tmp/newyear-editor-founder-' + variant + '-' + width + '.png' });
            }
        }
        await founderProof('with-photo');
        await founderField.locator('[data-photo-action="crop"]').click();
        const founderCrop = page.locator('.media-modal:visible .media-button-insert');
        await founderCrop.waitFor();
        const founderHandle = page.locator('.media-modal:visible .imgareaselect-handle').last();
        await founderHandle.waitFor();
        const founderBox = await founderHandle.boundingBox();
        await page.mouse.move(founderBox.x + founderBox.width / 2, founderBox.y + founderBox.height / 2);
        await page.mouse.down();
        await page.mouse.move(founderBox.x - 30, founderBox.y - 30, { steps: 5 });
        await page.mouse.up();
        await founderCrop.click();
        await page.waitForFunction(id => document.getElementById('ny-founder-id').value !== id, founderOriginal);
        assert.equal(await page.locator('#ny-founder-original-id').inputValue(), founderOriginal);
        const previewCredit = preview.locator('footer #founder-photo-credit');
        assert.ok((await previewCredit.textContent()).includes('CC BY-SA 4.0'));
        assert.equal(await preview.locator('#founder-appeal figcaption').count(), 0);
        assert.equal(await previewCredit.locator('a').count(), 0);
        await page.locator('#ny-founder-name').fill('Несохранённое имя');
        await founderField.locator('[data-photo-action="remove"]').click();
        assert.equal(await preview.locator('#founder-appeal figure').count(), 0);
        assert.equal(await previewCredit.isVisible(), false);
        assert.equal(await previewCredit.textContent(), '');
        await Promise.all([page.waitForNavigation(), page.locator('#ny-save-photos').click()]);
        assert.equal(await page.locator('#ny-founder-name').inputValue(), founderName);
        assert.equal(await page.locator('#ny-founder-id').inputValue(), '0');
        await founderProof('without-photo');
        await proof.close();
        await founderField.locator('[data-photo-action="restore"]').click();
        await page.waitForFunction(id => document.getElementById('ny-founder-id').value === id, founderOriginal);
        assert.equal(await previewCredit.isVisible(), true);
        assert.ok((await previewCredit.textContent()).includes('CC BY-SA 4.0'));
        await page.locator('#ny-founder-name').fill('Иван CI');
        await page.locator('#ny-founder-paragraph-0').fill('Тестовый абзац <script>alert(1)</script>');
        assert.equal(await preview.locator('#founder-appeal script').count(), 0);
        await page.locator('#ny-founder-visible').uncheck();
        assert.equal(await preview.locator('#founder-appeal').count(), 0);
        assert.equal(await previewCredit.isVisible(), false);
        assert.equal(await previewCredit.textContent(), '');
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        assert.equal(await page.locator('#ny-founder-name').inputValue(), 'Иван CI');
        assert.equal(await preview.locator('#founder-appeal').count(), 0);
        assert.equal(await previewCredit.isVisible(), false);
        assert.ok(!(await page.locator('#ny-founder-paragraph-0').inputValue()).includes('<script>'));
        await page.locator('#ny-founder-name').fill(founderName);
        await page.locator('#ny-founder-paragraph-0').fill(founderParagraph);
        await page.locator('#ny-founder-visible').check();
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        assert.equal(await preview.locator('#founder-appeal img[data-photo="founder"]').count(), 1);
        assert.equal(await previewCredit.isVisible(), true);
        assert.ok((await previewCredit.textContent()).includes('CC BY-SA 4.0'));
        assert.equal(createHash('sha256').update(await (await page.request.get(founderOriginalUrl)).body()).digest('hex'), originalPortraitHash);
        await page.locator('#ny-photo-editor').screenshot({ path: '/tmp/newyear-editor-desktop.png' });
        await page.setViewportSize({ width: 390, height: 844 });
        await page.locator('#ny-photo-editor').screenshot({ path: '/tmp/newyear-editor-mobile.png' });
        const overflow = await page.evaluate(() => ({
            viewport: innerWidth, width: document.documentElement.scrollWidth,
            elements: [...document.querySelectorAll('#wpbody-content *')].filter(el => {
                const r = el.getBoundingClientRect();
                return r.right > innerWidth && r.width > 0 && !el.closest('.ny-preview-shell');
            }).slice(0, 15).map(el => ({ tag: el.tagName, id: el.id, class: el.className,
                width: el.getBoundingClientRect().width, text: el.textContent.trim().slice(0, 80) }))
        }));
        assert.ok(overflow.width <= overflow.viewport, JSON.stringify(overflow));
        const partnerGroup = page.locator('.ny-link-group[data-kind="partners"]');
        const socialGroup = page.locator('.ny-link-group[data-kind="socials"]');
        assert.ok((await preview.locator('#supporters').textContent()).includes('CI legacy partner'));
        await partnerGroup.locator('[data-link-action="add"]').click();
        let partnerRows = partnerGroup.locator('.ny-link-rows .ny-link-row');
        await partnerRows.nth(0).locator('[data-field="name"]').fill('CI Б');
        await partnerRows.nth(0).locator('[data-field="visible"]').check();
        await partnerRows.nth(0).locator('[data-link-action="logo"]').click();
        await page.locator('.media-modal:visible .media-router .media-menu-item').filter({ hasText: /Media Library|Библиотека файлов/ }).click();
        await page.locator('.media-modal:visible .attachment[data-id="' + source + '"]').click();
        await page.locator('.media-modal:visible .media-button-select').click();
        assert.equal(await partnerRows.nth(0).locator('[data-field="logo_id"]').inputValue(), source);
        await partnerGroup.locator('[data-link-action="add"]').click();
        await partnerRows.nth(1).locator('[data-field="name"]').fill('CI А');
        await partnerRows.nth(1).locator('[data-field="url"]').fill('http://127.0.0.1:8080/company');
        await partnerRows.nth(1).locator('[data-field="visible"]').check();
        await partnerRows.nth(1).locator('[data-link-action="up"]').click();
        assert.equal(await partnerRows.nth(0).locator('[data-field="name"]').inputValue(), 'CI А');
        await socialGroup.locator('[data-link-action="add"]').click();
        const socialRow = socialGroup.locator('.ny-link-row');
        await socialRow.locator('[data-field="name"]').fill('CI новости');
        await socialRow.locator('[data-field="url"]').fill('http://127.0.0.1:8080/social');
        await socialRow.locator('[data-field="icon"]').selectOption('telegram');
        await socialRow.locator('[data-field="visible"]').check();
        assert.equal(await preview.locator('#supporters .partner-link').count(), 2);
        assert.equal(await preview.locator('#socials .social-link').count(), 1);
        await socialGroup.locator('[data-link-action="preview"]').click();
        await preview.locator('#socials a').click();
        await preview.locator('#socials').waitFor();
        await page.locator('[name="total"]').evaluate(input => { input.value = '0'; });
        await page.locator('[name="goal"]').fill('1500000');
        await page.locator('[name="total_date"]').evaluate(input => { input.value = '2026-12-09'; });
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        let publicHtml = await (await page.request.get('http://127.0.0.1:8080/newyear/')).text();
        const published = await page.evaluate(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            return { names: [...doc.querySelectorAll('#supporters .partner-link')].map(e => e.getAttribute('aria-label') || e.querySelector('img')?.alt || e.textContent.trim()),
                social: doc.querySelector('#socials .social-link')?.textContent.trim() };
        }, publicHtml);
        assert.deepEqual(published, { names: ['CI А', 'CI Б'], social: 'CI новости' });
        assert.ok(publicHtml.includes('aria-valuenow="0"'));
        assert.equal(await partnerRows.nth(0).locator('[data-field="name"]').inputValue(), 'CI А');
        for (const checkbox of await page.locator('#ny-links-editor [data-field="visible"]').all()) await checkbox.uncheck();
        assert.equal(await preview.locator('#supporters, #socials').count(), 0);
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        publicHtml = await (await page.request.get('http://127.0.0.1:8080/newyear/')).text();
        assert.ok(!publicHtml.includes('id="supporters"') && !publicHtml.includes('id="socials"'));
        assert.equal(await partnerRows.count(), 2);
        const deleteButtons = page.locator('#ny-links-editor .ny-link-rows [data-link-action="delete"]');
        while (await deleteButtons.count()) await deleteButtons.first().click();
        assert.ok((await preview.locator('#supporters').textContent()).includes('CI legacy partner'));
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        assert.equal(await page.locator('#ny-links-editor .ny-link-row').count(), 0);
        assert.ok((await preview.locator('#supporters').textContent()).includes('CI legacy partner'));
        await page.locator('#ny_supporters-html').click();
        await page.locator('#ny_supporters').fill('');
        await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
        assert.equal(await preview.locator('#supporters, #socials').count(), 0);
        const progressResponse = await page.request.get('http://127.0.0.1:8080/newyear-progress/');
        assert.equal(progressResponse.status(), 200);
        assert.equal(progressResponse.headers()['cache-control'], 'no-store');
        const progressJson = await progressResponse.json();
        assert.deepEqual(Object.keys(progressJson).sort(), ['checked_at', 'collected_kopeks', 'goal_kopeks', 'pending_income', 'percent'].sort());
        assert.equal(progressJson.collected_kopeks, '0');
        assert.equal((await page.request.post('http://127.0.0.1:8080/newyear-progress/')).status(), 405);
        assert.equal((await page.request.head('http://127.0.0.1:8080/newyear-progress/')).status(), 405);
        // A separate real public template runs both scripts, with no external/payment writes.
        const live = await browser.newPage({ viewport: { width: 390, height: 1000 }, javaScriptEnabled: true });
        live.on('pageerror', error => errors.push(error.message));
        let liveValue = { collected_kopeks: '96501', goal_kopeks: '150000000', percent: 0,
            pending_income: true, checked_at: '2026-12-11 00:00:00' };
        let liveError = false;
        let liveRequests = 0;
        await live.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.pathname === '/newyear-progress/' && url.origin === 'http://127.0.0.1:8080') {
                assert.equal(request.method(), 'GET');
                liveRequests++;
                return route.fulfill({ status: liveError ? 503 : 200, contentType: 'application/json',
                    headers: { 'cache-control': 'no-store' },
                    body: JSON.stringify(liveError ? { error: 'progress_unavailable' } : liveValue) });
            }
            if (url.origin === 'https://newyear.nkolinka.ru' && url.pathname.startsWith('/wp-content/mu-plugins/linka-newyear/')) {
                const response = await route.fetch({ url: 'http://127.0.0.1:8080' + url.pathname + url.search });
                // site.js' existing visit beacon is also kept inside the fixture.
                if (url.pathname.endsWith('/site.js')) return route.fulfill({ response,
                    body: (await response.text()).replaceAll('https://nkolinka.ru', 'http://127.0.0.1:8080') });
                return route.fulfill({ response, headers: { ...response.headers(), 'access-control-allow-origin': '*' } });
            }
            if (url.pathname === '/newyear-event/') return route.fulfill({ status: 204 });
            if (request.method() !== 'GET' || (['http:', 'https:'].includes(url.protocol) && url.origin !== 'http://127.0.0.1:8080')) {
                actions.push(url.href);
                return route.abort();
            }
            return route.continue();
        });
        await live.clock.install();
        await live.goto('http://127.0.0.1:8080/newyear/');
        const accents = await live.locator('.wishes .serif-lead, .technology-closing').evaluateAll(nodes =>
            nodes.map(node => {
                const style = getComputedStyle(node);
                return [style.fontStyle, style.fontFamily, style.color, Number(style.fontWeight) >= 600];
            }));
        assert.deepEqual(accents, Array(2).fill(['normal', 'Manrope, Arial, sans-serif', 'rgb(35, 72, 57)', true]));
        assert.equal(await live.locator('.wish-note p').first().evaluate(node => getComputedStyle(node).fontStyle), 'italic');
        const intro = await live.locator('.hero-copy').innerHTML();
        await live.locator('.hero-copy p:not(.eyebrow)').first().evaluate(node => {
            node.textContent = 'Мы создаём технологии общения, обучаем пользователей и их близких, чтобы каждый мог быть услышан. '.repeat(8);
        });
        for (const width of [390, 768, 820, 1024, 1440]) {
            await live.setViewportSize({ width, height: 1000 });
            const frame = await live.locator('.photo-mat').boundingBox();
            const ratio = width <= 760 ? 1.6 : 860 / 720;
            assert.ok(frame && Math.abs(frame.width / frame.height - ratio) < 0.01,
                `Hero must keep its aspect ratio with long copy at ${width}px`);
            assert.ok(await live.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        await live.locator('.hero-copy').evaluate((node, html) => { node.innerHTML = html; }, intro);
        await live.locator('[data-newyear-progress]').scrollIntoViewIfNeeded();
        await live.clock.runFor(15000);
        await live.waitForFunction(() => document.querySelector('[data-newyear-collected]').textContent === '965,01 ₽');
        assert.equal(await live.locator('[data-newyear-pending]').isVisible(), true);
        for (const width of [360, 390, 768, 1440]) {
            await live.setViewportSize({ width, height: 1000 });
            await live.locator('[data-newyear-progress]').scrollIntoViewIfNeeded();
            assert.ok(await live.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        liveValue = { ...liveValue, collected_kopeks: '32000001', percent: 21, pending_income: false };
        await live.clock.runFor(15000);
        await live.waitForFunction(() => document.querySelector('[data-newyear-collected]').textContent === '320 000,01 ₽');
        assert.equal(await live.locator('[data-newyear-track]').getAttribute('aria-valuenow'), '21');
        assert.equal(await live.locator('[data-newyear-percent]').evaluate(el => el.style.width), '21%');
        assert.equal(await live.locator('[data-newyear-pending]').isVisible(), false);
        liveError = true;
        await live.clock.runFor(15000);
        await live.waitForFunction(() => document.querySelector('[data-newyear-status]').textContent.includes('временно недоступно'));
        assert.equal(await live.locator('[data-newyear-collected]').textContent(), '320 000,01 ₽');
        liveError = false;
        liveValue = { ...liveValue, collected_kopeks: '32000002', goal_kopeks: null, percent: null };
        await live.clock.runFor(30000);
        await live.waitForFunction(() => document.querySelector('[data-newyear-collected]').textContent === '320 000,02 ₽');
        assert.equal(await live.locator('[data-newyear-goal-wrap]').isVisible(), false);
        assert.equal(await live.locator('[data-newyear-track]').isVisible(), false);
        assert.ok(liveRequests >= 4);
        await live.close();
        await page.goto('http://127.0.0.1:8080/newyear-form/');
        const donationForm = page.locator('.donation-form__form');
        assert.ok(await donationForm.locator('[name="donation_amount"][value="2000"]').isChecked());
        assert.ok(await donationForm.locator('[name="donation_frequency"][value="monthly"]').isChecked());
        assert.ok((await donationForm.locator('[type="submit"]').textContent()).includes('ежемесячно'));
        assert.equal(await donationForm.locator('input[type="checkbox"]:checked').count(), 0);
        await donationForm.locator('[name="donation_amount"][value="1000"]').check();
        await donationForm.locator('[name="donation_frequency"][value="one_time"]').check();
        await donationForm.evaluate(form => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })));
        await donationForm.locator('.donation-form__back').click();
        assert.ok(await donationForm.locator('[name="donation_amount"][value="1000"]').isChecked());
        assert.ok(await donationForm.locator('[name="donation_frequency"][value="one_time"]').isChecked());
        await page.reload();
        assert.ok(await donationForm.locator('[name="donation_amount"][value="2000"]').isChecked());
        assert.ok(await donationForm.locator('[name="donation_frequency"][value="monthly"]').isChecked());
        await donationForm.screenshot({ path: '/tmp/newyear-editor-form-default.png' });
        assert.deepEqual(errors, []);
        assert.deepEqual(actions, []);
        assert.deepEqual(external, []);
        console.log('Photo editor browser checks passed: native crop, restore, both viewports, photo-only save, partner logo/order, social icon, live preview, hide/delete/save/reload, zero total, no payment actions');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
