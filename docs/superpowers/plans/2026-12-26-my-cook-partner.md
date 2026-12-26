# «Мой повар» — Implementation Plan

> **For agentic workers:** Native в текущей сессии, как в предыдущем выпуске. Основной агент проверяет production и CAS; независимый read-only review до полного CI. Superpowers execution skills недоступны, использовать штатные инструменты.

**Goal:** Добавить «Мой повар» третьим партнёром новогоднего лендинга.

**Architecture:** Дополнить существующий список источников `newyear-partners.php`, не создавать новый импортёр. Один PNG импортируется штатной медиатекой; только `partners` меняется одним CAS с ожидаемым hash.

**Tech Stack:** WordPress/PHP, существующие Container CI/GHCR, newyear overlay.

**Spec:** Поручение владельца в текущей беседе: файлы Нины в Telegram, подтверждение «Да, в партнёры», источник — Downloads, затем «do». Выбран `logo-7.png` с тёмной надписью для светлого фона.

## Global Constraints

- PNG 1492×518, SHA-256 `dc484d67d879e35a5159d6fe2d29127018fe04d4a300afcebab194812855f57f`; копировать без преобразования в `assets/partners/my-cook.png`.
- Имя/alt «Мой повар», visible=true, URL пустой. Старые партнёры, порядок, настройки, тексты и форма неизменны.
- Только newyear overlay и CLI вне webroot; без restart, смены ядра, платёжных файлов, схемы, списаний и отправки сообщений.

## Review Focus

- Убрать привязку количества источников импортёра к двум, сохранив preflight/replay.
- Проверить переход от двух опубликованных партнёров к трём без новых копий старых вложений.
- Сохранить отказ при stale hash/чужих правках, восстановление частичного импорта и финансовые проверки.
- Тёмная надпись читается на светлом фоне; PNG не обрезан на шести существующих ширинах.
- Перед production сверить live state; при неожиданном отличии остановиться.

### Task 1: Источник, импортёр и проверки

**Files:** `scripts/newyear-partners.php`, `tests/branding.php`, `tests/newyear-partners-integration.php`, `tests/newyear-draft.browser.cjs`, `THIRD_PARTY_NOTICES.md`, новый `wp-content/mu-plugins/linka-newyear/assets/partners/my-cook.png`.

**Interface:** Прежний CLI `--check|--apply --expected-settings-sha256=<hash>`.

- [x] Добавить проверку hash/размеров и третьего партнёра; исходная реализация её не проходит.
- [x] Добавить источник, заменить только два жёстких ограничения количества на `count($sources)`/нулевой массив нужной длины.
- [x] Обновить прежние assertions и проверить upgrade двух записей к трём с сохранением ID; сохранить failure/replay/CAS проверки.
- [x] Проверить coherent diff независимо; выполнить полный hosted Container один раз после review.

### Task 2: Публикация

**Files:** `docs/newyear.md` и закрытые server-side backups/receipts.

- [x] Свежие backup БД, критичных файлов/uploads/settings; сверить точный artifact с checkout и live.
- [x] Newyear installer: check → apply → current; только PNG отличается от прежнего overlay.
- [x] CLI check → apply → replay; только один новый attachment и одна новая запись partners.
- [x] HTTP/browser: три декодируемых PNG, форма 2000/monthly с двумя unchecked consent, NET no-store, readiness/logs.
- [x] Записать commit/CI/digest/backups и rollback: guarded CAS только partners, прежний newyear current; attachment сохранить, БД целиком не восстанавливать.
