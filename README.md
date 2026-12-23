# School Fee Receipt

A free, self-hosted **school fee receipt book** in plain PHP. Record a fee
payment, print a clean receipt (A5/A4), and — if a balance remains — print a
UPI QR for the balance amount and send a WhatsApp reminder link you tap
yourself.

It is a receipt book, **not a school ERP**: no admissions, attendance, exams,
timetable, payroll, transport, library, fee-structure engine, or dues ledger.
Balance is an operator-entered note on each receipt, by design.

> Screenshots: placeholders only for now — see [`docs/`](docs/). No fake
> screenshots are published; real ones will use the fictional demo data.

## Features (v0.1.0)

- Web installer: database details + admin account + school name, optional
  fictional demo data.
- School profile: name, address, phone, UPI VPA, receipt prefix.
  (Logo upload is intentionally not in v0.1.0.)
- Students: minimal record — name, class/section (free text),
  roll/admission no. (free text), guardian phone. Add/edit/delete/search.
- Fee heads: operator-defined labels with default amounts.
- Record payment: student, multiple fee-head lines, discount, mode
  (Cash/UPI/Cheque/Other — label only), date, received-by, balance note and
  optional balance amount. Money is integer paise internally.
- Auto receipt number with Indian financial year (April–March):
  `SFR/26-27/0001`.
- Printable receipt: school header, receipt no./date, student, fee-head
  table, total, amount in words (Indian lakh/crore system), mode, balance
  note, UPI QR for the balance amount when entered, signature line,
  VOID watermark on voided receipts.
- Receipt list/search (student, date range, receipt number), reprint,
  void with reason (kept in records, marked VOID — no delete).
- Day collection summary: totals by mode for a date, void excluded.
- CSV export of receipts (respecting the current search filters).
- WhatsApp reminder: a `wa.me` click-to-chat link with an operator-entered
  due amount. You tap it and send manually.
- Single admin login (hashed password), CSRF protection on every form,
  prepared statements, escaped output.

## Requirements

- PHP 8.1 or newer with `pdo_mysql` (and `mbstring`)
- MySQL 5.7+ or MariaDB 10.2+
- Any shared hosting / VPS that runs PHP + MySQL. No framework, no Composer,
  no Node build step.

## Install

1. Create a MySQL/MariaDB database and user in your hosting panel.
2. Upload `school-fee-receipt.zip`, unzip it on your hosting
   (it contains a top-level `school-fee-receipt/` folder), or upload this
   repository's files.
3. Open the site in a browser — you are redirected to `install/`.
4. Enter database details, school name, and an admin username/password
   (minimum 10 characters, strong and unique). Optionally tick the
   fictional demo data to explore first.
5. After installing, **delete or protect the `install/` folder**.
6. Log in, then set your real school name, address, phone, UPI VPA and
   receipt prefix under **Settings**.

Use HTTPS. This app holds student and guardian phone numbers — back up the
database regularly and treat the admin password like a school record.

The database credentials are written to `config/config.local.php`, which is
gitignored. Never commit it.

## Demo data

The optional seed is entirely fictional: "Sunrise Public School, Malegaon",
12 invented students, 4 fee heads, 8 sample receipts, and the fictional demo
VPA `sunriseschool@okhdfcbank`. Replace all of it in Settings before real use.

## Scope

**In:** one school profile, minimal students, fee heads, payment recording,
printable receipts with balance UPI QR, search/reprint/void, day summary,
CSV export, WhatsApp reminder link, single admin.

**Out (by design):** admissions, attendance, exams/results, timetable,
staff/payroll, transport, library, hostel, class-wise fee plans, instalment
schedules, late-fee rules, a per-student dues ledger, multi-school/branch,
parent/student portals, online payment collection or gateways, SMS/email
sending, accounting beyond the day summary + CSV export, mobile app.
CSV student import is planned for v0.2, not v0.1.0.

## Disclaimers

- **No payment confirmation.** The UPI QR is generation only. The app records
  what the operator says was paid; it does not verify money movement, talk to
  banks/PSPs, or reconcile payments.
- **No WhatsApp automation.** Reminders are `wa.me` links the operator taps.
  No bulk sending, no API, no spam tooling.
- **No tax advice.** Receipts show amounts as entered. There is no GSTR,
  e-invoicing/IRN, or tax calculation.
- **Not an ERP.** If you need admissions-to-results school management, that
  is a different product category.

## Development

```bash
php tests/run.php   # zero-dependency service tests
```

Tests cover receipt numbering across the FY boundary (31 Mar / 1 Apr),
amount-in-words (lakh/crore), the exact UPI payload string and invalid
VPA/amount rejection, WhatsApp link encoding and Indian phone normalisation,
money parsing to paise, and validation. Database-backed flows require MySQL
and are not covered by the test runner.

## Third-party code

QR rendering uses [kazuhikoarase/qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator)
(MIT), vendored at `public/assets/vendor/qrcode-generator.js` with its licence
in `public/assets/vendor/LICENSE-qrcode-generator`.

## Licence

MIT — see [LICENSE](LICENSE).

Built by [Noor Infotech](https://noorinfotech.co.in), makers of
[Wigital Campus](https://wigitalcampus.com).
