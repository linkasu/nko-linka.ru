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

Целевые сборы: перед включением согласовать отдельные условия для целевого пожертвования, превышения суммы, использования остатка на другие уставные цели и досрочного закрытия. Это требование к будущей публикации, а не утверждённые условия действующей оферты. Для персональных сборов до публикации проверить согласия на изображение, историю и их распространение; при отзыве снять материалы, включая доступ по прямым URL в медиахранилище и кешах, без уничтожения платёжного учёта.

**Проект для согласования (не публикуется как оферта):** «При выборе целевого сбора жертвователь передаёт разовое пожертвование АНО „Линка“ на назначение, указанное на странице сбора. При изменении целевой суммы назначение пожертвования и благополучатель сохраняются. После закрытия сбора АНО не начинает новые платежи; ранее начатые платежи могут завершиться позднее. Если цель достигнута либо сбор прекращён досрочно, неиспользованный остаток может быть направлен на другие уставные цели АНО на согласованных с жертвователем условиях». До включения юрист проверяет порядок получения такого согласия и допустимость использования остатка для каждого вида сбора.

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
