# Legal Notes

This is not legal advice. It records implementation assumptions for the website.

## Public Entity Data

- Full name: Автономная некоммерческая организация в сфере развития доступной среды и повышения коммуникативных навыков людей с ОВЗ "Линка".
- Short name: АНО "Линка".
- OGRN: `1267800046975`.
- INN: `7840128432`.
- KPP: `784001001`.
- Registration date: `26.06.2026`.
- Location: Санкт-Петербург.
- Email: `feedback@linka.su`.
- Chairperson: Иван Александрович Бакаидов.

## Legal Address Publication

The full legal address is present in public EGRUL documents. For v1:

- Show the full address on the "Реквизиты" page.
- Show the full address in the personal data policy if the site processes personal data.
- Do not duplicate the full address in every footer block.

## Required Public Sections For Trust

- Documents.
- Reports.
- Requisites.
- Contacts.
- Personal data policy.
- Donation offer, if the site shows voluntary donations.

The organization website publishes the charter and the tax-register extract containing entity details. EGRUL files that include the chairperson's personal tax identifier are not published; current EGRUL information is linked through the official FNS service instead. Annual statutory reports are submitted to and published by the authorized government resource; the website reports section may duplicate public reports after the first reporting period.

## Donations

Для персональных сборов до публикации проверить согласия на изображение, историю и их распространение; при отзыве снять материалы, включая доступ по прямым URL в медиахранилище и кешах, без уничтожения платёжного учёта.

04.12.2026 владелец сайта утвердил редакцию оферты `2026-12-04`. Она предусматривает отдельный запрос жертвователю по email с суммой остатка и новым назначением; молчание не считается согласием. Эти условия сохраняются для принятых по ней пожертвований.

10.12.2026 владелец отдельно согласовал [редакцию `2026-12-10`](https://github.com/linkasu/nko-linka.ru/blob/83dd22882fc9528b0c49ea34cadf042f362e42c1/content/pages/donation-offer.md) и [план публикации](superpowers/plans/2026-12-10-donation-offer.md): физлица и юрлица, только способы сайта без банковских реквизитов; для новых целевых пожертвований заранее определяются последовательные назначения — первоначальная цель и использование остатка после её полного исполнения на социальные программы и уставную деятельность, с приоритетом аналогичной помощи другим людям для персональных сборов. Закрытие сбора не заменяет исполнения цели. При невозможности первоначальной цели вне согласованного назначения требуется предусмотренное законом согласие/порядок изменения назначения. Условие не применяется задним числом. Юридическое заключение о допустимости предварительного определения назначения остатка не получено; владелец уведомлён и согласовал публикацию. Редакция опубликована 10.12.2026 в 13:09:39 UTC на прежней странице; [проверки и бэкапы](campaigns-deployment.md#публикация-оферты-10122026).

11.12.2026 после предупреждения о противоречии гражданства/юрлиц, отсутствующих банковских реквизитах и отсутствии условий автоплатежей/возвратов владелец явно выбрал «Текст Нины дословно». Исходник — `Оферта (1).docx`, SHA-256 `c1fc9ccdfe6439056fa95b713e3e2637063bbb8a5eade447b3447449c185f1d5`, переданный Ниной (сообщение 1131885) и затем владельцем напрямую. [Канонический текст](../content/pages/donation-offer.md) опубликован **11.12.2026 в 08:58:10 UTC** без исправлений, включая дату документа 01.12, пункт 9.3 и неверную ссылку в 3.2. Фактическая дата публикации и новая версия акцепта `2026-12-11` указаны отдельно от дословного текста. Все 52 непустых абзаца публичной страницы сверены с DOCX, включая нумерацию, пунктуацию, двойные пробелы и разрывы строк. Платёжная механика и прежние договоры не меняются; отдельное согласие на ПДн и явные условия ежемесячных списаний в форме сохраняются. Юридическое заключение не получено.

Идентификаторы общей формы (`LINKA_NKO_DONATION_OFFER_VERSION`) и целевой формы (`LINKA_CAMPAIGNS_OFFER_VERSION`) должны совпадать с опубликованной редакцией. Очередные списания наследуют свидетельства первоначального акцепта подписки, не создавая нового согласия на текущую редакцию. Публикация оферты не изменяет суммы, поручения и переключатели приёма платежей; запуск целевых платежей описан в [руководстве по выкладке](campaigns-deployment.md).

- Only voluntary donations for statutory nonprofit activity are allowed on the site.
- Donation text must not look like payment for goods, services, courses, consultations, software or digital products.
- Before enabling real payments, publish a donation offer and update the personal data policy.
- Active payment form is enabled after YooKassa approval through runtime secrets; donations must remain voluntary and not be presented as payment for goods or services.
- Do not issue receipts that describe voluntary donations as goods, works, services, courses, consultations, software or digital products.
- Monthly voluntary donations require explicit donor consent for the amount, frequency, saved payment method, and cancellation process. They must be enabled only after YooKassa enables production autopayments for the shop.
- Monthly donation cancellation must be self-service through a protected management link sent to the donor after the first successful payment. Cancellation by email can remain a fallback support channel, but it must not be the only way to unlink the saved payment method.
- The site must not store bank card details. It may store YooKassa payment identifiers and saved payment method identifiers only while needed for recurring donations; the saved payment method identifier must be removed from the site database when the donor cancels the monthly donation.

## Nonprofit Transparency

Federal Law 7-FZ requires nonprofit reporting to state bodies and includes public reporting through authorized resources. The site should provide documents and reports for transparency, but final statutory report publication procedure should be checked before first annual report publication.
