# Выкладка административной аналитики пожертвований

## Границы

Решение владельца от 27.11.2026: выкладывать только административный модуль из
проверенного GitHub CI/GHCR образа. Полная замена контейнера **не разрешена этой
процедурой**: работающий WordPress обновлён до 7.1.5, а Dockerfile использует
6.8.3; тема также имеет отдельную историю серверных изменений.

Runtime: VM `linka-crm-vm-direct`, WordPress service `linka-wordpress.service`,
контейнер `linka-wordpress-vm`, локальный HTTP `127.0.0.1:8090`.
MariaDB остаётся на отдельном VPS. DNS, firewall, uploads, настройки и расписание
регулярных списаний не меняются. Второй экземпляр WordPress с production БД не
запускается.

Образ-источник служит проверенным артефактом; digest работающего контейнера при
такой выкладке не меняется. Версия overlay фиксируется отдельно.

## Перед apply

1. Проверить текущие DNS, runtime, права и timers read-only инвентарём.
2. Сделать transaction-consistent dump MariaDB с `pipefail`; проверить `gzip -t`,
   размер и SHA-256. Хранить с mode 600 вне репозитория.
3. На VM сохранить с mode 600 архив WordPress без uploads и архив runtime
   конфигурации. В архиве могут быть секреты: не скачивать в репозиторий и не
   выводить содержимое в логи. Отдельно сохранить image ref.
4. Получить успешный Container workflow для точного release commit, затем
   скачать образ по digest из GHCR. Не собирать образ на VM или локально.
5. Извлечь только перечисленные ниже файлы командой `docker run --rm --network
   none --entrypoint tar ...`. Не передавать ей production env, сеть или mounts.
6. Поместить файлы в root-owned release directory:
   `/srv/linka/donation-analytics/releases/<commit>/mu-plugins/`.
7. В release directory создать `SOURCE_IMAGE`, `BASE_DONATIONS_SHA256` (проверенный
   hash прежнего payment plugin) и `SHA256SUMS` для файлов overlay.
   Сверить manifest с локальным release checkout, а не только с самим архивом.

Allowlist:

```text
linka-nko-donations-admin/chart.umd.min.js
linka-nko-donations-admin/LICENSE.chartjs
linka-nko-donations-admin/admin.css
linka-nko-donations-admin/admin.js
linka-nko-donations-admin.php
linka-nko-donations.php
```

Последний файл отличается от прежнего только подключением административного
экрана; payment writers, consent, retention и recurring state не меняются.

## Dry-run и apply

Установить проверенный `infra/wordpress/apply-donation-admin.sh` в
`/usr/local/sbin/linka-wordpress-donation-admin` с owner root, mode 755.
Проверить его checksum относительно release checkout.

```bash
sudo -n /usr/local/sbin/linka-wordpress-donation-admin --check \
  /srv/linka/donation-analytics/releases/<commit>
sudo -n /usr/local/sbin/linka-wordpress-donation-admin \
  /srv/linka/donation-analytics/releases/<commit>
```

Скрипт проверяет manifest, ожидаемый старый hash payment plugin, готовность
контейнера и синтаксис PHP. Каждый файл заменяется rename в той же файловой
системе; ресурсы и новый модуль устанавливаются перед изменением callback.
Concurrent apply запрещён локальной flock-блокировкой. После записи проверяются
все шесть checksum. Новые файлы доступны PHP-процессу, но не содержат секретов.

После успешного apply переключить root-owned symlink
`/srv/linka/donation-analytics/current` на release directory и добавить
`/etc/systemd/system/linka-wordpress.service.d/donation-admin.conf`:

```ini
[Service]
ExecStartPost=-/usr/local/sbin/linka-wordpress-donation-admin
```

Выполнить `systemctl daemon-reload`, **без restart**. При последующем штатном
старте overlay повторно применяется после HTTP healthcheck. Префикс `-`
сохраняет работоспособность публичного сайта, если применение overlay не
удалось; такую ошибку необходимо проверять в журнале сервиса.
Скрипт не перезаписывает неожиданные изменения основного payment plugin.
Если будущий базовый образ изменит его, overlay нужно пересобрать и проверить,
а не обходить проверку hash.

Это точечный механизм доставки, не решение сохранности всех серверных
обновлений WordPress и темы при пересоздании контейнера. Их перенос в
воспроизводимый актуальный образ — отдельная задача.

## Приёмка

- Проверить readiness, главную, вход в WordPress и страницу пожертвований.
- Проверить администраторский экран и отказ доступа другим ролям.
- Сверить закрытый календарный день с read-only SQL: только `succeeded`,
  `COALESCE(paid_at, created_at)`, UTC-границы из timezone WordPress.
- Проверить фильтры, графики, поиск, пагинацию, пустое состояние и узкий экран.
- Проверить отсутствие email в chart JSON и новых внешних analytics/CDN запросов.
- Проверить ошибки PHP, JS и SQL, неизменность файлов темы и payment state code.
- Подтвердить активность существующих timers и результат ближайших штатных
  запусков. Не запускать списание или рассылку вручную ради проверки.
- Отдельно записать, если реальный вход администратора в браузере не проверен.

## Откат

### Независимая выгрузка с email

Плагин `linka-nko-donations-export.php` выкладывается отдельно через
`infra/wordpress/apply-donations-export.sh`. Он не входит в шесть файлов
аналитического overlay: его добавление не должно перезаписывать независимо
обновлённые payment/campaign/admin файлы.

Release directory: `/srv/linka/donation-email-export/releases/<commit>/`;
содержит только `mu-plugins/linka-nko-donations-export.php`, `SOURCE_IMAGE`,
`SHA256SUMS` и `BASE_EXPORT_SHA256` (прежний checksum либо `absent`).
Installer проверяет manifest, допустимый старый файл и lock; `--check` не пишет
плагин, apply заменяет только один файл атомарным rename.

После backup БД и runtime/config, успешного CI и dry-run установить root-owned
installer как `/usr/local/sbin/linka-wordpress-donation-export`, переключить
`/srv/linka/donation-email-export/current` и добавить отдельный service drop-in
с `ExecStartPost=-/usr/local/sbin/linka-wordpress-donation-export`. Выполнить
`daemon-reload`, без restart. Проверять journal после следующих стартов.

Право `export_linka_donations` выдавать только персонально утверждённым
аккаунтам после сверки login/email/id; роль `linka_accountant` не расширять.
Перед выдачей записать прежние capabilities в защищённый backup.

Откат выгрузки: отозвать только добавленные права, переместить её drop-in в
backup, выполнить `daemon-reload`, восстановить прежний export-файл либо
переместить новый в backup, если его раньше не было. Остальные overlay,
контейнер, платежи, БД и таймеры не откатывать.

### Откат аналитического overlay

1. Сначала убрать только добавленный `donation-admin.conf` из systemd directory
   в защищённый backup directory и выполнить `systemctl daemon-reload`.
2. Из сохранённого runtime archive извлечь **только**
   `wp-content/mu-plugins/linka-nko-donations.php` во временный root-only каталог.
   Восстановить его атомарным rename и проверить прежний checksum.
3. Переместить созданный этой выкладкой `linka-nko-donations-admin.php` из
   mu-plugins в backup directory, чтобы WordPress перестал его загружать.
   Не удалять посторонние файлы и не восстанавливать весь wp-content.
4. Проверить readiness, публичные страницы, админку и ошибки.

БД не восстанавливать: overlay не выполняет миграции и не меняет donation data.
Образ, контейнер, DNS, firewall и recurring timers при откате не переключать.

## Выполненный релиз — 27.11.2026

- Release commit: `1fdf799d70f426900f67b5c5e87272ef3cf815ce`.
- CI: https://github.com/linkasu/nko-linka.ru/actions/runs/45983756692 — success.
- Образ-источник:
  `ghcr.io/linkasu/nko-linka-wordpress@sha256:7218f54e09d378bd6e2a3a9c6234edafca3eef59604f80024d034b89c6f80ba9`.
- Все шесть извлечённых файлов сверены с release checkout и после apply —
  с активными файлами контейнера. HTTP-содержимое трёх JS/CSS assets также совпало.
- Overlay directory:
  `/srv/linka/donation-analytics/releases/1fdf799d70f426900f67b5c5e87272ef3cf815ce`.
- На VPS создан dump
  `/home/aacidov/nko-linka-db/backups/nko-linka-wordpress-donation-analytics-20261127T102820Z.sql.gz`,
  mode 600, `gzip -t` успешен; SHA-256
  `00250460f366da1d7ca4b494a3fe42f22fa6fae1d1024ac84ad310942e9b2149`.
- Runtime/config backup на VM:
  `/srv/linka/backups/donation-analytics-20261127T102831Z/`.
  Архивы проверены; старый payment plugin пробно извлечён в stdout без записи
  в активный WordPress и совпал с исходным checksum.
- Dry-run и apply успешны. Добавлен описанный выше ExecStartPost; выполнен только
  daemon-reload, без restart. Запущенный с 13.11.2026 контейнер и его digest
  `62a05bda3d845023136c9e306063db83b28b9bfe73d2a0e3b6e7378a7f515ad5` не изменились.
- Checksum всех семи файлов активной темы остались прежними.
- Локальный `sh scripts/check-local.sh` прошёл; CI повторил donation/security,
  retention и остальные smoke checks.
- Браузерная проверка на синтетических данных: два графика, ширины 390/1440 px,
  отсутствие общего горизонтального overflow, прокрутка таблицы, переключение
  периодов, fallback без JavaScript, скрытое кольцо при нулевых суммах.
  В обычном режиме ошибок JavaScript и внешних resource requests не было.
- Authenticated production HTTP-проверка через выделенную OpenCode admin account:
  периоды 7/30/90 дней, произвольный период, статус, буквальный поиск по email,
  25 строк на второй странице, неверные параметры и изоляция assets — passed.
  Анонимный запрос направляется на login. Секреты и строки доноров в отчёт не
  выводились. Проверочная сессия завершена через WordPress logout.
- Сверка 26.11.2026 в timezone WordPress `+03:00`: 14 успешных платежей,
  `7 950,00 ₽`, средний `567,86 ₽`; SQL, карточки и графики совпали.
- Readiness возвращает `{"status":"ready"}`, публичные страницы работают;
  PHP/SQL ошибок в проверенном послерелизном интервале не обнаружено.
- Оба штатных payment timers остались active. Ручные списания, письма,
  импорт реестров и retention apply не запускались.
- Ближайший штатный recurring run после выкладки завершился успешно
  в `10:45:16 UTC` (наблюдение journal, без ручного запуска).
  Послерелизный часовой donation-sync run в этом окне ещё не наблюдался;
  timer active, последний предрелизный запуск был успешным.

Ограничения: сумма до возвратов; произвольный период до 366 календарных дней.
Полное пересоздание контейнера, восстановление БД и сохранность серверных
обновлений всего WordPress при restart этой задачей не проверялись.

## Выполненный релиз выгрузки с email — 17.12.2026

- Финальный release: `07b1b8ea7e2e512629b120329834312dd234f046`;
  [Container CI](https://github.com/linkasu/nko-linka.ru/actions/runs/50029607089) —
  success, включая настоящий WordPress menu lifecycle.
- Образ-источник:
  `ghcr.io/linkasu/nko-linka-wordpress@sha256:bf4869c83c44aa6b6be45fd114ff8062a1bc7a57286faf6ee5b1ec55225a9531`.
- Единственный установленный plugin:
  `linka-nko-donations-export.php`, SHA-256
  `edfa18876b1a9c0c159e69198010ee69906117c3975b6a3aacc66414d6459522`.
  Активный release — `/srv/linka/donation-email-export/releases/07b1b8ea7e2e512629b120329834312dd234f046/`.
- Первичная HTTP-приёмка выявила 404: подраздел был зарегистрирован до
  родительского меню, и WordPress создал неверный hook. Исправлено приоритетом
  `admin_menu=20`; добавлена регрессия на настоящем core. До исправления
  инструкции пользователям не отправлялись.
- Дамп перед изменениями:
  `/home/aacidov/nko-linka-db/backups/nko-linka-wordpress-before-email-export-20261217T100632Z.sql.gz`,
  mode 600, `gzip -t` и наличие user tables проверены; SHA-256
  `afdd82c49cee97c7fd74b3721f879274d67af60c755fdc5fba0e84282a391543`.
- Критичные файлы, runtime и исходные capabilities:
  `/srv/linka/backups/donation-email-export-20261217T100632Z/`, directory mode 700,
  архивы mode 600; `gzip -t` пройден.
- Dry-run и apply успешны. Установлены независимый installer и drop-in
  `donation-email-export.conf`; `daemon-reload` выполнен без restart.
  Все прежние MU-plugin/theme checksums и runtime image остались неизменными.
- Право выдано только user ids `8` и `9` в одной транзакции с блокировкой
  capability rows в порядке id; роль бухгалтера не расширялась.
- Реальный HTTP от обоих пользователей: страница и CSV `200`, 26 строк за
  16.12.2026 совпали с SQL по статусам, UTF-8 BOM и `no-store` присутствуют.
  Неверный nonce — `403`, GET download — `405`; обычному бухгалтеру страница
  `404` и download `403`, аноним перенаправлен на login.
- Все созданные проверочные сессии завершены отдельно; донорские строки,
  nonce и cookies в отчёт не выводились, CSV не сохранялся и не пересылался.
- Readiness и главная — `200`, оба платёжных timer active; PHP
  fatal/parse/warning в проверенном послерелизном интервале отсутствуют.
- Telegram MCP подтвердил отправку инструкции Дарье и Евгении. Чтение ими
  сообщений, открытие CSV в настольном Excel, реальный restart и production
  rollback не проверялись.
