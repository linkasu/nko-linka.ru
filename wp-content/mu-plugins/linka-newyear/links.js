(function () {
    'use strict';
    function init() {
        const root = document.getElementById('ny-links-editor');
        if (!root) return;
        const frame = document.getElementById('ny-photo-preview');
        const form = root.closest('form');
        const status = document.getElementById('ny-links-status');
        const groups = Array.from(root.querySelectorAll('.ny-link-group'));
        let dirty = false;
        const field = (row, key) => row.querySelector('[data-field="' + key + '"]');
        const rows = group => Array.from(group.querySelector('.ny-link-rows').children);
        const announce = text => { status.textContent = text; };

        function render(group) {
            const doc = frame && frame.contentDocument;
            if (!doc) return;
            const partners = group.dataset.kind === 'partners';
            const id = partners ? 'supporters' : 'socials';
            const old = doc.getElementById(id);
            const legacy = partners && group.dataset.legacy === '1' && rows(group).length === 0;
            if (old) old.remove();
            const visible = rows(group).filter(row => field(row, 'visible').checked
                && field(row, 'name').value.trim() && (partners || field(row, 'url').value.trim()));
            if (!visible.length && !legacy) return;
            const section = doc.createElement('aside');
            section.id = id;
            section.className = id + ' section wrap';
            section.setAttribute('aria-labelledby', id + '-title');
            const heading = doc.createElement('h2');
            heading.id = id + '-title';
            heading.textContent = partners ? 'Нас поддерживают' : 'Будем на связи!';
            section.append(heading);
            if (!partners) {
                const subtitle = doc.createElement('p');
                subtitle.textContent = 'Следите за нашими новостями.';
                section.append(subtitle);
            }
            const list = doc.createElement(partners ? 'div' : 'nav');
            list.className = partners ? 'supporters-content' : 'socials-links';
            if (!partners) list.setAttribute('aria-label', 'Социальные сети Линки');
            if (legacy) list.append(document.getElementById('ny-legacy-supporters').content.cloneNode(true));
            visible.forEach(row => {
                const url = field(row, 'url').value.trim();
                const link = doc.createElement(/^https?:\/\//i.test(url) ? 'a' : 'span');
                link.className = partners ? 'partner-link' : 'social-link';
                link.setAttribute('aria-label', field(row, 'name').value.trim());
                if (link.tagName === 'A') {
                    link.href = url;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                }
                const thumb = row.querySelector('.ny-link-logo');
                if (partners && Number(field(row, 'logo_id').value) && thumb && thumb.getAttribute('src')) {
                    const image = doc.createElement('img');
                    image.src = thumb.getAttribute('src');
                    image.alt = field(row, 'alt').value.trim() || field(row, 'name').value.trim();
                    link.append(image);
                } else {
                    if (!partners) {
                        const icon = document.getElementById('ny-social-icons').content
                            .querySelector('[data-social-icon="' + field(row, 'icon').value + '"]');
                        if (icon) link.append(icon.cloneNode(true));
                    }
                    const name = doc.createElement('span');
                    name.textContent = field(row, 'name').value.trim();
                    link.append(name);
                }
                list.append(link);
            });
            section.append(list);
            if (partners) doc.querySelector('.support-layout').before(section);
            else doc.querySelector('main').append(section);
        }

        function update(group) {
            const items = rows(group);
            group.querySelector('[data-link-action="add"]').disabled = items.length >= 20;
            items.forEach((row, i) => {
                row.querySelector('[data-link-action="up"]').disabled = i === 0;
                row.querySelector('[data-link-action="down"]').disabled = i === items.length - 1;
            });
            render(group);
        }

        function changed(group) {
            dirty = true;
            update(group);
            announce('Предпросмотр обновлён. Для публикации нажмите «Сохранить страницу».');
        }

        groups.forEach(group => {
            let nextIndex = Math.max(-1, ...rows(group).map(row => Number(row.dataset.index))) + 1;
            group.addEventListener('input', () => changed(group));
            group.addEventListener('change', () => changed(group));
            group.addEventListener('click', event => {
                const button = event.target.closest('[data-link-action]');
                if (!button || button.disabled) return;
                const action = button.dataset.linkAction;
                const row = button.closest('.ny-link-row');
                if (action === 'add') {
                    if (rows(group).length >= 20) return;
                    const fragment = group.querySelector('template').content.cloneNode(true);
                    fragment.querySelector('.ny-link-row').dataset.index = String(nextIndex);
                    fragment.querySelectorAll('[name]').forEach(input => {
                        input.name = input.name.replace('__index__', String(nextIndex));
                    });
                    nextIndex++;
                    group.querySelector('.ny-link-rows').append(fragment);
                    changed(group);
                    rows(group).at(-1).querySelector('input').focus();
                } else if (action === 'preview') {
                    update(group);
                    frame.scrollIntoView({ block: 'center' });
                    const section = frame.contentDocument.getElementById(group.dataset.kind === 'partners' ? 'supporters' : 'socials');
                    if (section) frame.contentWindow.scrollTo({ top: section.getBoundingClientRect().top + frame.contentWindow.scrollY - 30, behavior: 'instant' });
                    else announce('Нет видимых заполненных записей: секция скрыта в предпросмотре и на сайте.');
                } else if (action === 'delete') {
                    row.remove();
                    changed(group);
                } else if (action === 'up' || action === 'down') {
                    if (action === 'up' && row.previousElementSibling) row.previousElementSibling.before(row);
                    if (action === 'down' && row.nextElementSibling) row.nextElementSibling.after(row);
                    changed(group);
                } else if (action === 'clear-logo') {
                    field(row, 'logo_id').value = '0';
                    row.querySelector('.ny-link-logo').removeAttribute('src');
                    row.querySelector('.ny-link-logo').hidden = true;
                    changed(group);
                } else if (action === 'logo') {
                    const picker = wp.media({
                        title: 'Выбрать логотип партнёра',
                        button: { text: 'Использовать логотип' },
                        library: { type: ['image/jpeg', 'image/png', 'image/webp'] },
                        multiple: false
                    });
                    picker.on('select', () => {
                        const item = picker.state().get('selection').first()?.toJSON();
                        if (!item || !['image/jpeg', 'image/png', 'image/webp'].includes(item.mime)) {
                            announce('Выберите логотип JPEG, PNG или WebP.');
                            return;
                        }
                        field(row, 'logo_id').value = String(item.id);
                        const image = row.querySelector('.ny-link-logo');
                        image.src = item.url;
                        image.hidden = false;
                        changed(group);
                    });
                    picker.open();
                }
            });
            update(group);
        });
        if (frame) frame.addEventListener('load', () => groups.forEach(update));
        window.addEventListener('beforeunload', event => {
            if (!dirty) return;
            event.preventDefault();
            event.returnValue = '';
        });
        form.addEventListener('submit', event => {
            queueMicrotask(() => { if (!event.defaultPrevented) dirty = false; });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
}());
