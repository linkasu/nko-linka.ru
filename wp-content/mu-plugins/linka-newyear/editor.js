(function () {
    'use strict';

    function init() {
        const root = document.getElementById('ny-photo-editor');
        if (!root) return;
        const form = root.closest('form');
        const preview = document.getElementById('ny-photo-preview');
        const shell = root.querySelector('.ny-preview-shell');
        const status = document.getElementById('ny-photo-status');
        const save = document.getElementById('ny-save-photos');
        const fields = Array.from(root.querySelectorAll('fieldset[data-photo]'));
        const mimeTypes = ['image/jpeg', 'image/png', 'image/webp'];
        let dirty = false;
        let busy = false;
        let activePhoto = '';
        let previewWidth = 1440;

        function announce(message) {
            if (status) status.textContent = message;
        }

        function input(field, suffix = '') {
            return document.getElementById('ny-' + field.dataset.photo + suffix);
        }

        function controls() {
            if (save) save.disabled = busy;
            root.setAttribute('aria-busy', String(busy));
            fields.forEach(function (field) {
                field.querySelectorAll('[data-photo-action], [data-video-action]').forEach(function (button) {
                    const needsSource = ['crop', 'restore'].includes(button.dataset.photoAction);
                    button.disabled = busy || (needsSource && !Number(input(field, '-original-id').value));
                });
            });
        }

        function setBusy(value) {
            busy = value;
            controls();
        }

        function framing(field) {
            const values = {};
            field.querySelectorAll('[data-setting]').forEach(function (range) {
                const key = range.dataset.setting;
                const fallback = key === 'scale' ? 1 : 50;
                const number = Number(range.value);
                values[key] = Math.max(key === 'scale' ? 1 : 0,
                    Math.min(key === 'scale' ? 2 : 100, Number.isFinite(number) ? number : fallback));
                if (key !== 'scale') values[key] = Math.trunc(values[key]);
                range.value = String(values[key]);
                const output = range.parentElement.querySelector('output');
                if (output) {
                    output.value = key === 'scale'
                        ? Math.round(values[key] * 100) + ' %'
                        : values[key] + ' %';
                }
            });
            return values;
        }

        function renderFounder(field) {
            const doc = preview && preview.contentDocument;
            if (!doc) return;
            const slot = doc.querySelector('[data-founder-slot]');
            if (!slot) return;
            const previous = doc.getElementById('founder-appeal');
            if (previous) previous.remove();
            const visible = document.getElementById('ny-founder-visible').checked;
            slot.hidden = !visible;
            const url = input(field).value;
            const credit = doc.getElementById('founder-photo-credit');
            if (credit) {
                credit.textContent = visible && url ? field.dataset.credit : '';
                credit.hidden = !credit.textContent;
            }
            if (!visible) return;
            const block = doc.createElement('aside');
            block.id = 'founder-appeal';
            block.className = 'founder-appeal' + (url ? ' has-photo' : '');
            block.setAttribute('aria-label', 'Обращение основателя');
            const name = document.getElementById('ny-founder-name').value;
            if (url) {
                const figure = doc.createElement('figure');
                const frame = doc.createElement('div');
                frame.className = 'founder-portrait';
                const image = doc.createElement('img');
                image.dataset.photo = 'founder';
                image.src = url;
                image.alt = document.getElementById('ny-founder-alt').value || name;
                image.width = 1000;
                image.height = 1500;
                image.loading = 'eager';
                frame.append(image);
                figure.append(frame);
                block.append(figure);
            }
            const copy = doc.createElement('div');
            copy.className = 'founder-copy';
            const paragraphs = doc.createElement('div');
            paragraphs.className = 'founder-paragraphs';
            field.querySelectorAll('[data-founder-paragraph]').forEach(control => {
                const p = doc.createElement('p');
                p.textContent = control.value;
                paragraphs.append(p);
            });
            copy.append(paragraphs);
            const signature = doc.createElement('p');
            signature.className = 'founder-signature';
            const strong = doc.createElement('strong');
            strong.textContent = name;
            const role = doc.createElement('span');
            role.textContent = document.getElementById('ny-founder-role').value;
            signature.append(strong, role);
            copy.append(signature);
            block.append(copy);
            slot.append(block);
        }

        function render(field) {
            const values = framing(field);
            const url = input(field).value || field.dataset.defaultUrl;
            const position = values.x + '% ' + values.y + '%';
            const thumb = field.querySelector('.ny-editor-thumb');
            if (thumb) {
                if (url && thumb.getAttribute('src') !== url) thumb.src = url;
                if (!url) thumb.removeAttribute('src');
                thumb.hidden = !url;
                thumb.style.objectPosition = position;
            }
            if (!preview || !preview.contentDocument) return;
            if (field.dataset.photo === 'founder') renderFounder(field);
            preview.contentDocument.querySelectorAll('img[data-photo="' + field.dataset.photo + '"]')
                .forEach(function (image) {
                    if (image.getAttribute('src') !== url) {
                        image.removeAttribute('srcset');
                        image.removeAttribute('sizes');
                        image.src = url;
                    }
                    image.style.objectPosition = position;
                    image.style.transform = 'scale(' + values.scale + ')';
                    image.style.transformOrigin = position;
                });
        }

        function focusPhoto(field) {
            if (activePhoto === field.dataset.photo) return;
            activePhoto = field.dataset.photo;
            fields.forEach(function (item) {
                item.classList.toggle('is-active', item === field);
            });
            if (!preview || !preview.contentDocument) return;
            const image = preview.contentDocument.querySelector('img[data-photo="' + activePhoto + '"]')
                || (activePhoto === 'founder' && preview.contentDocument.getElementById('founder-appeal'));
            if (image) {
                preview.contentWindow.scrollTo({
                    top: Math.max(0, image.getBoundingClientRect().top + preview.contentWindow.scrollY - 80),
                    behavior: 'instant'
                });
            }
        }

        function resetFraming(field) {
            field.querySelectorAll('[data-setting]').forEach(function (range) {
                range.value = range.dataset.setting === 'scale' ? '1' : '50';
            });
        }

        function setCredit(field, attachment) {
            if (field.dataset.photo !== 'founder') return;
            const template = document.createElement('template');
            template.innerHTML = typeof attachment.caption === 'string' ? attachment.caption : '';
            field.dataset.credit = template.content.textContent.trim();
        }

        function useAttachment(field, attachment, original, reset) {
            input(field).value = attachment.url;
            input(field, '-id').value = attachment.id;
            if (original) {
                input(field, '-original-id').value = attachment.id;
                setCredit(field, attachment);
            }
            if (reset) resetFraming(field);
            dirty = true;
            render(field);
            controls();
        }

        function validAttachment(attachment) {
            return attachment && Number(attachment.id) > 0 && typeof attachment.url === 'string'
                && attachment.url.length > 0;
        }

        function selectPhoto(field) {
            const picker = wp.media({
                title: 'Выбрать фотографию',
                button: { text: 'Использовать фотографию' },
                library: { type: mimeTypes },
                multiple: false
            });
            picker.on('select', function () {
                const model = picker.state().get('selection').first();
                const attachment = model && model.toJSON();
                if (!validAttachment(attachment) || !mimeTypes.includes(attachment.mime)) {
                    announce('Выберите изображение JPEG, PNG или WebP.');
                    return;
                }
                useAttachment(field, attachment, true, false);
                announce('Фотография выбрана. Изменения ещё не сохранены.');
            });
            picker.open();
        }

        async function sourcePhoto(field, action) {
            const id = Number(input(field, '-original-id').value);
            if (!id || busy) return;
            setBusy(true);
            announce('Загрузка исходной фотографии…');
            try {
                const attachment = wp.media.attachment(id);
                await attachment.fetch();
                if (!validAttachment(attachment.toJSON()) || !mimeTypes.includes(attachment.get('mime'))) throw new Error('Invalid attachment');
                setCredit(field, attachment.toJSON());
                if (action === 'restore') {
                    useAttachment(field, attachment.toJSON(), false, true);
                    announce('Исходная фотография восстановлена. Сохраните изменения.');
                } else {
                    openCropper(field, attachment);
                    announce('Выберите область и нажмите «Обрезать изображение».');
                }
            } catch (error) {
                announce('Не удалось открыть исходную фотографию. Текущие настройки сохранены; попробуйте ещё раз.');
            } finally {
                setBusy(false);
            }
        }

        function openCropper(field, attachment) {
            const nonces = attachment.get('nonces');
            if (!nonces || !nonces.edit || !(Number(attachment.get('width')) > 0)
                || !(Number(attachment.get('height')) > 0)) {
                throw new Error('Attachment cannot be cropped');
            }
            const BaseCropper = wp.media.controller.Cropper;
            const Cropper = BaseCropper.extend({
                activate: function () {
                    // The native controller reads this before constructing its selection.
                    this.frame._selection = { single: attachment };
                    BaseCropper.prototype.activate.apply(this, arguments);
                },
                removeCropper: function () {
                    if (this.imgSelect) {
                        this.imgSelect.cancelSelection();
                        this.imgSelect.setOptions({ remove: true });
                        this.imgSelect.update();
                        this.imgSelect = null;
                    }
                    if (this.cropperView) {
                        this.cropperView.remove();
                        this.cropperView = null;
                    }
                },
                doCrop: function (model) {
                    const selection = model.get('cropDetails');
                    setBusy(true);
                    announce('Обрезка фотографии… Дождитесь завершения перед сохранением.');
                    return wp.ajax.post('crop-image', {
                        nonce: model.get('nonces').edit,
                        id: model.id,
                        context: 'linka-newyear',
                        cropDetails: {
                            x1: selection.x1,
                            y1: selection.y1,
                            width: selection.width,
                            height: selection.height,
                            dst_width: selection.width,
                            dst_height: selection.height
                        }
                    }).fail(function () {
                        announce('Не удалось обрезать фотографию. Исходник и настройки не изменены; повторите попытку.');
                    }).always(function () {
                        setBusy(false);
                    });
                }
            });
            const state = new Cropper({
                imgSelectOptions: function (model) {
                    const width = Number(model.get('width'));
                    const height = Number(model.get('height'));
                    return {
                        imageWidth: width,
                        imageHeight: height,
                        x1: 0,
                        y1: 0,
                        x2: width,
                        y2: height,
                        minWidth: 1,
                        minHeight: 1,
                        handles: true,
                        keys: true,
                        instance: true,
                        persistent: true
                    };
                }
            });
            const frame = wp.media({
                title: 'Обрезать исходную фотографию',
                state: 'cropper',
                states: [state],
                multiple: false
            });
            frame.on('cropped', function (result) {
                if (!validAttachment(result)) {
                    announce('WordPress не вернул новую фотографию. Текущие настройки не изменены.');
                    return;
                }
                useAttachment(field, result, false, true);
                announce('Создана отдельная обрезанная фотография; исходник не изменён. Сохраните изменения.');
            });
            frame.on('content:error:crop', function () {
                if (state.imgSelect && state.cropperView) state.createCropToolbar();
            });
            frame.on('close', function () {
                if (!busy) announce('Окно обрезки закрыто. Сохраняются только применённые изменения.');
            });
            frame.open();
        }

        function resizePreview() {
            if (!preview || !shell) return;
            const height = previewWidth === 1440 ? 900 : 780;
            const scale = Math.min(1, shell.clientWidth / previewWidth);
            preview.style.width = previewWidth + 'px';
            preview.style.height = height + 'px';
            preview.style.transform = 'scale(' + scale + ')';
            shell.style.height = Math.ceil(height * scale) + 'px';
        }

        fields.forEach(function (field) {
            field.addEventListener('focusin', function () { focusPhoto(field); });
            field.addEventListener('pointerdown', function () { focusPhoto(field); });
            field.querySelectorAll('[data-founder-field]').forEach(function (control) {
                control.addEventListener('input', function () {
                    dirty = true;
                    render(field);
                });
            });
            field.querySelectorAll('[data-setting]').forEach(function (range) {
                if (!range.labels.length && !range.hasAttribute('aria-label')) {
                    const labels = { scale: 'Масштаб', x: 'Положение по горизонтали', y: 'Положение по вертикали' };
                    range.setAttribute('aria-label', labels[range.dataset.setting]);
                }
                range.addEventListener('input', function () {
                    focusPhoto(field);
                    dirty = true;
                    render(field);
                });
            });
            field.querySelectorAll('[data-photo-action]').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (busy) return;
                    focusPhoto(field);
                    const action = button.dataset.photoAction;
                    if (action === 'reset') {
                        resetFraming(field);
                        dirty = true;
                        render(field);
                        announce('Положение и масштаб сброшены. Сохраните изменения.');
                    } else if (action === 'remove') {
                        input(field).value = '';
                        input(field, '-id').value = '0';
                        dirty = true;
                        render(field);
                        announce('Фото убрано из блока, исходник сохранён в медиатеке. Сохраните изменения.');
                    } else if (action === 'preview') {
                        render(field);
                        activePhoto = '';
                        focusPhoto(field);
                        preview.scrollIntoView({ block: 'center' });
                    } else if (!window.wp || !wp.media) {
                        announce('Медиатека WordPress недоступна. Обновите страницу после сохранения изменений.');
                    } else if (action === 'select') {
                        selectPhoto(field);
                    } else {
                        sourcePhoto(field, action);
                    }
                });
            });
            render(field);
        });
        root.querySelectorAll('[data-video-action]').forEach(button => {
            button.addEventListener('click', () => {
                if (busy) return;
                const id = document.getElementById('ny-hero-video-id');
                const note = document.getElementById('ny-video-status');
                const selected = value => {
                    id.value = String(value);
                    dirty = true;
                    note.textContent = value ? `Видео: ${value}. Сохраните изменения.` : 'Видео отключено. Сохраните изменения.';
                };
                if (button.dataset.videoAction === 'clear') return selected(0);
                if (!window.wp || !wp.media) return announce('Медиатека WordPress недоступна.');
                const picker = wp.media({ title: 'Согласованный ролик с субтитрами', library: { type: 'video/mp4' }, multiple: false });
                picker.on('select', () => {
                    const item = picker.state().get('selection').first()?.toJSON();
                    if (!validAttachment(item) || item.mime !== 'video/mp4') return announce('Выберите MP4.');
                    selected(item.id);
                });
                picker.open();
            });
        });
        root.querySelectorAll('[data-preview-width]').forEach(function (button) {
            button.addEventListener('click', function () {
                previewWidth = Number(button.dataset.previewWidth) === 390 ? 390 : 1440;
                root.querySelectorAll('[data-preview-width]').forEach(function (item) {
                    item.setAttribute('aria-pressed', String(Number(item.dataset.previewWidth) === previewWidth));
                });
                resizePreview();
            });
        });
        function preparePreview() {
            const doc = preview && preview.contentDocument;
            if (!doc) return;
            doc.addEventListener('click', function (event) {
                if (event.target.closest('a, button, input, select, textarea')) event.preventDefault();
            });
            doc.querySelectorAll('img').forEach(function (image) { image.loading = 'eager'; });
            fields.forEach(render);
            resizePreview();
        }
        if (preview) {
            preview.addEventListener('load', preparePreview);
            preparePreview();
        }
        if (shell && window.ResizeObserver) new ResizeObserver(resizePreview).observe(shell);
        window.addEventListener('resize', resizePreview);
        window.addEventListener('beforeunload', function (event) {
            if (!dirty && !busy) return;
            event.preventDefault();
            event.returnValue = '';
        });
        if (form) form.addEventListener('submit', function (event) {
            if (busy) {
                event.preventDefault();
                announce('Дождитесь завершения обработки фотографии перед сохранением.');
                return;
            }
            // A later validation listener can still cancel submission.
            queueMicrotask(function () {
                if (!event.defaultPrevented) dirty = false;
            });
        });
        controls();
        resizePreview();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
}());
