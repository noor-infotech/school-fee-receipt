# Changelog

## v0.1.0 — 2026-12-23

First release: a single-job, self-hosted school fee receipt book.

- Web installer (database + admin + school name, optional fictional demo data)
- School profile settings, minimal students CRUD/search, fee heads CRUD
- Record payment with multiple fee lines, discount, mode label, balance note
  and optional balance amount; integer-paise money handling
- Auto receipt numbers with Indian FY segment (`SFR/26-27/0001`)
- Printable A5/A4 receipt with amount in words (lakh/crore), balance UPI QR
  (generation only), signature line, VOID watermark
- Receipt search/reprint/void-with-reason (no delete), day collection
  summary by mode (void excluded), CSV export
- WhatsApp `wa.me` reminder link with operator-entered due amount
- Single admin login, CSRF, prepared statements, escaped output
- Zero-dependency tests for numbering, words, UPI payload, WhatsApp, money,
  validation

Not included, by design: dues ledger (balance is note-only), CSV student
import (planned v0.2), logo upload, and everything ERP-shaped.
