# Contributing

Thanks for helping improve school-fee-receipt.

- This is a **receipt book, not an ERP**. Features that need admissions,
  attendance, exams, timetable, payroll, transport, library, fee plans,
  instalments, or a dues ledger are out of scope by design and will be
  closed with that explanation.
- Keep it plain PHP 8.1+, zero framework, zero Composer runtime dependencies,
  shared-hosting friendly.
- Money is integer paise. Never float.
- Prepared statements only; escape output with `e()`; CSRF on every POST.
- No real student/school data in code, tests, screenshots, or issues —
  fictional demo data only.
- Run `php tests/run.php` and lint changed PHP files before opening a PR.
- One focused change per PR, with a short description of what and why.
