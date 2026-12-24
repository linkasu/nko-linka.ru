# Публичный сайт — выпуск 13 декабря 2026

Тема `linka-nko`, 14 редакторских страниц и меню `primary` / `footer`.
У 11 страниц сохранились ID и URL. Добавлены «Линка. Столбик» и две статьи.
Снимок «Линка. напиши» получен из офлайн-режима приложения с демонстрационной фразой.

WordPress 7.2 работает в `linka-wordpress-vm`. Первый код релиза:
`5d630d58462e8bf1a85927ce050e66bc5e65a600`,
[GitHub CI](https://github.com/linkasu/nko-linka.ru/actions/runs/49028121242),
GHCR `sha256:2d02ea21ae9ab59bb41aa3ca2642ff4664ee6acfa28817aae6f597ca98d316a2`.
Финальная тема с контрастным клавиатурным фокусом: `5e66eaee4257bf9f88e993001bb69df66db95da8`,
[CI](https://github.com/linkasu/nko-linka.ru/actions/runs/49028854120),
GHCR `sha256:d07d3bb2b8d3dd3fbdc21062476dc904613b3efce2378ad17be54251830e14fb`.
Точный действующий commit — цель `/srv/linka/public-theme/current`; digest
образа-источника — в `SOURCE_IMAGE` этой директории. Контейнер сайта не заменялся.
Базовые `header.php`, `style.css` и шаблон целевого сбора принадлежат отдельному
релизу сборов. Навигация использует его мобильное меню. Новая таблица стилей
подключается после базовой.

## Артефакты и контроль

- На VPS: `backups/nko-linka-wordpress-redesign-20261212T212241Z.sql.gz`,
  SHA-256 `3ee0c3a1187430a5793b217a62571a594204b604823851da843ace0f8b60a71f`.
- На VM: `/srv/linka/backups/redesign-20261212T212240Z/` — архив WordPress
  без uploads, отдельный архив uploads, экспорт WXR, прежние checksum темы,
  исходный ID контейнера. `tools/` содержит проверенный редакторский пакет,
  исходное состояние и receipt после публикации. Хранить только в закрытом доступе.
- `scripts/prepare-redesign.py` собирает HTML из перечисленных Markdown через
  Pandoc. `scripts/publish-redesign.php` запускается командой PHP CLI **вне**
  webroot с `WP_ROOT=/var/www/html`. `export primary footer` снимает исходное
  состояние; `check baseline.json pages.json` не изменяет редакции. `apply`
  требует новый путь для receipt и повторно проверяет страницы, меню и блокировки.
  Платёжные таблицы и юридические страницы в публикацию не входят.
- Семь файлов темы извлекаются из прошедшего CI образа без сети и runtime-env.
  `infra/vm/apply-public-theme.sh --check RELEASE_DIR` сверяет manifest и прежние
  версии; `--apply` заменяет только эти файлы. На VM root-owned drop-in
  `zzzz-public-theme.conf` применяет `/srv/linka/public-theme/current` после
  других overlay при последующем старте. Обычная публикация темы не требует restart.
- Приёмка: `python3 -B tests/public-navigation.py https://nkolinka.ru` — 16
  страниц, 94 проверки. В Chromium при 390×800 нижняя граница основной кнопки —
  409 CSS px; при ширине 320, 360, 390 и 1280 горизонтального overflow не было.
  Проверены readiness, PDF, CRM, обычное пожертвование и новогодняя форма
  внутри iframe. Оплата или отправка заявки для этой проверки не требуется.
- После обнаружения недоступности старого `linka.su` с двух сетей заменены
  только четыре ссылки загрузки на страницах `looks` и `play`. Ссылки на
  официальные GitHub-артефакты проверены по release API и HTTP HEAD (200,
  двоичный файл, ненулевая длина). В `tools/downloads/` хранится отдельный
  receipt этого шага; назначения меню остались прежними.

## Выборочный откат

1. Если откатывается только исправление темы — проверить `SHA256SUMS` предыдущего
   релиза, ожидаемые текущие хеши и вернуть только изменившиеся файлы и ссылку
   `current`. БД при этом не менять.
2. Для отката всей перекомпоновки перенести **только** `zzzz-public-theme.conf`
   в закрытую папку бэкапа и выполнить `systemctl daemon-reload` без рестарта.
   Вернуть прежние `functions.php`, `front-page.php`, `page.php`, `index.php`,
   `footer.php` из `wordpress-no-uploads.tgz` через временные файлы и rename.
   Сверить с `old-theme.sha256`. Остальные overlay не отключать.
3. Сначала отменить корректировку ссылок из `tools/downloads/`: запустить в
   контейнере `WP_ROOT=/var/www/html php /var/tmp/ano-editorial-dec13/downloads/publish-redesign.php rollback /var/tmp/ano-editorial-dec13/downloads/receipt.json`.
   Затем запустить `WP_ROOT=/var/www/html php
   /var/tmp/ano-editorial-dec13/publish-redesign.php rollback
   /var/tmp/ano-editorial-dec13/receipt.json`. При пересоздании контейнера
   предварительно скопировать в недоступную из веба папку эти два файла из
   `tools/` бэкапа. Rollback вернёт прежние редакции и назначения меню, а три
   добавленные страницы переведёт в черновики. При последующей ручной правке
   откат прервётся для сверки. Команда проверена на изолированной копии.
4. Проверить реальные страницы, правила/прейскурант, CRM, пожертвования и
   `/readyz.php`. Не восстанавливать весь дамп поверх новых платежей.

## Логотип — 24 декабря 2026

В шапке и подвале установлен предоставленный владельцем `LINKa.svg`, без
изменения меню и прежних подписей. Брендовая ссылка сохраняет alt и видимый
клавиатурный фокус. Размеры проверены на 320/390/768/820/1024/1440 px.

Public-theme теперь владеет восемью файлами: прежние семь и
`assets/linka-logo.svg`; фиксированный allowlist installer обновлён.
`header.php` по-прежнему принадлежит campaigns, платёжные файлы совпали с live.
Оба `current` и newyear закреплены на
`ca4c8a53333c5ef63b6f16ad772ff6ea8e50cfdc`, без restart и замены WordPress
(актуальное ядро 6.8.3). Подробности CI, digest, бэкапов, сохранности и
выборочного rollback — [выпуск 24.12](newyear.md#логотип-линки-и-партнёры--24122026).
