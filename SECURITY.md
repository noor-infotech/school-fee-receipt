# Security

## Reporting

Please report security issues privately to the maintainers (see the GitHub
profile) instead of opening a public issue with exploit details. We will
acknowledge and fix before public disclosure where possible.

## Operator guidance

- Always run over **HTTPS**; the app holds student and guardian phone numbers.
- Use a **strong, unique admin password** (minimum 10 characters enforced).
- **Delete or protect `install/`** immediately after installing.
- Keep `config/config.local.php` out of version control (it is gitignored)
  and never share it.
- Back up the database regularly; test restores.
- Keep PHP and MySQL/MariaDB updated on your hosting.

## Built-in protections

- Single admin login with `password_hash`/`password_verify`, session cookie
  `HttpOnly` + `SameSite=Lax` (+ `Secure` on HTTPS), session regeneration on
  login, 2-hour idle timeout, login attempt throttling.
- CSRF tokens on every POST form.
- PDO prepared statements (emulation disabled) and `e()` output escaping.
- `app/`, `config/`, and `database/` deny direct web access via `.htaccess`
  (Apache). On other servers, point the document root at `public/` or add
  equivalent deny rules.
- No analytics, tracking, or phone-home. No payment confirmation claims:
  the UPI QR is generation only.
