const assert = require('node:assert/strict');
const path = require('node:path');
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
        await page.locator('[name="total"]').fill('999');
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
        await page.locator('[name="total"]').fill('0');
        await page.locator('[name="goal"]').fill('1500000');
        await page.locator('[name="total_date"]').fill('2026-12-09');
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
