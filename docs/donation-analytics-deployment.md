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
