# YooKassa Registries

## Purpose

Daily YooKassa payment and refund registries are accounting documents. They may contain payer personal data and must not be publicly accessible.

## Delivery

- YooKassa sends CSV registries to `reestry@nkolinka.ru`.
- The mailbox is hosted by Yandex 360 and read over TLS POP3.
- Runtime mailbox credentials are stored in Lockbox secret `nko-linka-registries`, id `e6qvu8m0hngdansabasu`.
- Timer `nko-linka-yookassa-registry-import`, id `a1sre1nrhlth26uo9fv9`, invokes `/internal/import-registries` daily at `02:30 UTC` (`05:30 MSK`) with three retries.
- The direct Serverless Container endpoint requires IAM; API Gateway blocks public `/internal/*` requests.

The importer accepts only messages from `reports@yoomoney.ru` whose first Yandex `Authentication-Results` trace reports successful SPF and DKIM for `yoomoney.ru`. Processed POP3 UIDLs are retained in a WordPress option so messages are not repeatedly downloaded.

## Storage

- Private versioned Object Storage bucket: `nko-linka-ru-registries`, resource id `e3es183fhvt77tearfm5`.
- Object prefix: `yookassa/YYYY/MM/{payments|refunds}/`.
- Public read and public list access are disabled.
- S3 access credentials are stored in Lockbox secret `nko-linka-registries` and bound to the Serverless Container revision.
- WordPress table `wp_linka_yookassa_registries` stores dates, types, totals, object keys, SHA-256 hashes, and storage state.
- Downloads verify the object SHA-256 before returning data.
- Only one registry per date and type is accepted. A different file for the same date requires manual accounting review rather than automatic replacement.

## WordPress Admin

Administrators and users with the `Бухгалтер` role can use `Реестры` in WordPress admin to:

- review stored daily payment and refund registries;
- download an original YooKassa CSV;
- download one consolidated transaction-level CSV for a selected month.

Only administrators can upload a missing original CSV manually or trigger a mailbox check. The accountant role has only `read` and `view_linka_registries`; it cannot manage WordPress, users, content, plugins, settings, storage, or mail import. The page and download handlers require the dedicated capability and WordPress nonces. There are no public registry URLs or presigned links.

### Accountant access — 2026-12-15

- Created a separate WordPress user `garbuzova` (id `8`), email `garbuzova@nkolinka.ru`, with only the `linka_accountant` role. The existing editor `darya.garbuzova` (id `2`) is unchanged.
- WordPress accepted the password-setup email for sending; mailbox delivery was not verified. No password is stored in this repository.
- Verified the accountant page renders, monthly CSV and original download controls are present, and manual upload/mail import controls are hidden.
- The VM registry import timer remains disabled. The archive currently contains only the payment registry dated `2026-07-12`; it is not a current or complete financial report.

## Donation CSV with email

`Реестры → Выгрузка с email` (`admin.php?page=linka-nko-donations-export`) is a separate export of local donation payments, not a YooKassa registry. It requires `manage_options` or the explicit per-user capability `export_linka_donations`; the accountant role alone does not grant access.

- Select both dates (inclusive, WordPress timezone, at most 366 days) and use `Скачать CSV с email`.
- CSV uses UTF-8 BOM and `;`: date, amount in RUB, raw payment status, donor name and email. All statuses are included; one row per payment, without deduplication. Anonymized names/emails remain empty.
- Only `succeeded` indicates a successful payment. Values are gross amounts, not net after refunds or fees. Check YooKassa and bank statements separately; donor email does not imply marketing consent.
- Downloads require authenticated POST and a nonce, are not cached or saved publicly, and reject more than 10 000 payments rather than silently truncating. Narrow the date range if needed.
- Deploy only the independent export plugin via `infra/wordpress/apply-donations-export.sh`; it does not change donation processing, data retention or mailbox import.

On 2026-12-17 the personal capability was granted only to `garbuzova` (id `8`, `garbuzova@nkolinka.ru`) and `evgenia.li` (id `9`, `li@nkolinka.ru`), in one transaction after identity/capability checks. The accountant role and other users were unchanged. Both received usage instructions in their confirmed Telegram chats; no donor CSV was sent.

## Registry verification

1. Confirm the public bucket URL returns `403` without credentials.
2. Confirm public `POST /internal/import-registries` returns API Gateway `404`.
3. Invoke the direct container path with IAM and confirm HTTP `200`.
4. Confirm a new YooKassa registry is listed in WordPress admin and stored in Object Storage.
5. Download the original CSV and compare its SHA-256 with the attachment.
6. Download the monthly CSV and verify the operation count and totals.
7. Check Cloud Logging for importer, S3, PHP, or database errors.

Do not print mailbox, S3, or YooKassa secrets. Do not place registry CSV files in the repository or the public WordPress uploads bucket.
