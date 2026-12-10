# Передача лендинга Нине — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Передать Нине доступ, внести согласованные уточнения и отправить материалы в Telegram.

**Architecture:** Штатный администратор WordPress и email-приглашение для установки пароля. Один HTML-параметр `supporters` в существующей настройке, штатный `wp_editor`, фильтрация `wp_kses_post`; пустое содержимое не выводится. Публичный ручной итог меняется отдельно от реестра платежей.

**Tech Stack:** WordPress/PHP, существующий Container CI, Telegram MCP, локальный QR encoder.

**Spec:** Подтверждения владельца в этой сессии 09.12.2026; сообщения Нины 1131294 и 1131296 в диалоге 699790312.

## Global Constraints

- Полный администратор `nb@nkolinka.ru`; не менять существующих пользователей и не выводить пароль/reset token.
- Публичный итог `0`, цель `1500000`; настоящие платежи, подписки, фото и юридические тексты неизменны.
- Партнёры не публикуются до заполнения; вымышленных компаний и логотипов не добавлять.
- QR: `https://newyear.nkolinka.ru/?utm_source=corporate_partner&utm_medium=print&utm_campaign=newyear_2026&utm_content=postcard`.
- Бэкап, успешный CI, точный digest и dry-run перед production; никаких настоящих тестовых платежей.

## Review Focus

- Пустые абзацы/пробелы rich editor не должны показывать пустой блок.
- Сохранение только фото не должно менять партнёров.
- Заполнение партнёров не должно менять DOM-ключи существующих текстов.
- Небезопасный HTML не должен попасть в public/srcdoc.
- Повтор операции не должен дублировать пользователя или повторно рассылать приглашение.

### Task 1: Партнёры

**Files:** `wp-content/mu-plugins/linka-newyear/{core.php,admin.php,landing.php,style.css}`, `tests/newyear-integration.php`, `tests/newyear-photos-integration.php`, `tests/newyear-editor.cjs`.

**Interfaces:** `linka_newyear_supporters_html(string $content): string` нормализует пустой HTML и фильтрует содержимое; настройка `supporters` по умолчанию `''`.

- [ ] Добавить assertions: пустой блок отсутствует; название/логотип выводятся; script/onerror удалены; старые copy-ключи не меняются; фото-only POST сохраняет supporters.
- [ ] Реализовать rich editor `ny-supporters`, обычное сохранение с существующим nonce/manage_options и ограничением размера 20 KB; фото-only ветку не менять.
- [ ] Вывести `<aside>` после результатов, не меняя индексы существующих section/div; стили в прежней палитре, адаптивные логотипы.
- [ ] Проверить реальный save/clear в browser acceptance; correctness review; один полный hosted Container CI после исправлений.

### Task 2: Доступ и выпуск

**Files:** Production WordPress options/users через одноразовый CLI, документация `docs/newyear-nina-handoff.md`.

**Interfaces:** `wp_insert_user` с ролью `administrator`, случайным непубликуемым паролем; `wp_new_user_notification(..., 'user')` отправляет ссылку установки пароля.

- [ ] Обновить read-only инвентарь и бэкап, проверить отсутствие email/login и готовность SMTP без раскрытия значений.
- [ ] Установить только проверенный newyear overlay после manifest comparison и `--check`.
- [ ] Изменить только `total='0'`, `total_date='2026-12-09'`; проверить остальные настройки и неизменность платёжного overlay.
- [ ] Создать пользователя только при отсутствии email/login; проверить роль и единственную успешную SMTP-отправку, не пересоздавать/не переотправлять автоматически после ошибки.
- [ ] Проверить HTTPS, итог 0%, отсутствие пустого блока, три фото, штатную форму и административный render без публикации секретов.

### Task 3: Материалы и отправка

**Files:** `docs/handouts/newyear-postcard-20261209/` — SVG/PNG QR и инструкция без секретов.

**Interfaces:** Получатель Telegram 699790312, Нина `@Iznanka_ni`; письмо только `nb@nkolinka.ru`.

- [ ] Сгенерировать QR установленным encoder, сохранить тихую зону и декодированием проверить точный URL/UTM.
- [ ] Подготовить короткую инструкцию по входу, фото, партнёрам и ручному счётчику; приложить desktop/mobile screenshot.
- [ ] Отправить Нине сообщение и файлы через Telegram MCP; проверить возвращённые message IDs, не повторять отправку вслепую.
- [ ] Зафиксировать CI, digest, бэкап, проверки и успешную отправку; секреты не сохранять.

### Task 4: Новый финальный архив (подтверждено «Доработать и опубликовать»)

**Spec:** `/Users/aacidov/Downloads/Linka_OpenCode_final_09-12.zip`, COPY/DIFF/ADDENDUM.
**Files:** существующие core/admin/landing/style, новый `links.js`, enqueue, существующие integration/browser tests.

- [ ] Добавить отдельные массивы `partners` и `socials` (до 20 записей), не менять тип прежнего `supporters`.
- [ ] Партнёр: название, media logo ID, alt, необязательный http(s) URL, видимость. Соцсеть: название, http(s) URL, встроенная иконка telegram/vk/link, видимость.
- [ ] Новые записи скрыты. Пустой скрытый черновик пропускается; неполный скрытый черновик сохраняется. Видимые записи требуют названия, соцсети также URL. Неверные типы/URL/ID отклоняют обычное сохранение целиком; фото-only игнорирует эти изменения.
- [ ] Нативный media picker логотипов, кнопки добавить/удалить/выше/ниже, живой безопасный srcdoc preview. Удаление последней записи сохраняет пустой список, все скрытые записи не создают секцию.
- [ ] Партнёры после результатов, соцсети после поздравления перед footer. Только компактные адаптивные ссылки/логотипы; без макетного public-контента, с alt, фокусом и rel=noopener noreferrer.
- [ ] Сохранить прежние DOM copy-paths. Старые бинарники игнорируют новые массивы, новый читает старые пустые данные; непустой прежний HTML партнёров сохраняется как fallback и остаётся редактируемым.
- [ ] Проверить порядок, видимость, очистку, preview, URL/MIME/права, неизменность фото-only, затем review/CI/бэкап/dry-run/apply. Нулевой итог и дата 09.12.2026 не меняются.
- [ ] Обновить инструкцию и архив Нине; отправить через восстановленный Telegram MCP и проверить историю.
