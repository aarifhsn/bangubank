# BanguBank — Improvement Plan

> A progressive 5-phase plan to transform this project into a secure, portfolio-ready banking application.
>
> ✅ = Completed

---

## ✅ Phase 0: 🔴 Critical Fixes — COMPLETE

| # | Issue | Status |
|---|-------|--------|
| 0.1 | **`BalanceManager` updates `transactions` table instead of `users`** | ✅ Fixed — now updates `users` table |
| 0.2 | **`BalanceManager::__construct` assigns a `bool` to `$this->pdo`** | ✅ Fixed — constructor accepts PDO directly |
| 0.3 | **Race condition in `transfer()` — no DB transaction** | ✅ Fixed — `beginTransaction()`/`commit()`/`rollback()` with `SELECT ... FOR UPDATE` |
| 0.4 | **Stored XSS everywhere — no output escaping** | ✅ Fixed — `h()`/`he()` helpers used on all pages |
| 0.5 | **Reflected XSS in `$_GET['message']`** | ✅ Fixed — all GET message output escaped |
| 0.6 | **Admin pages redirect to customer dashboard instead of login** | ✅ Fixed — all redirect to `login.php` |

---

## ✅ Phase 1: 🟠 Security Hardening — COMPLETE

| # | Issue | Status |
|---|-------|--------|
| 1.1 | **No CSRF protection on any form** | ✅ `csrf_field()` + `csrf_validate()` on all POST forms. Token regenerated after validation to prevent replay. |
| 1.2 | **No rate limiting on login** | ✅ `login_attempts` table, 5-fail/15-min lockout per email+IP |
| 1.3 | **Session security attributes missing** | ✅ `HttpOnly`, `SameSite=Strict`, `Secure` (if HTTPS) set via `session_set_cookie_params()`. Session ID regenerated on login. |
| 1.4 | **Password minimum is only 6 characters** | ✅ Raised to 8+ with uppercase + number requirement |
| 1.5 | **No session timeout** | ✅ 30-minute inactivity timeout in `bootstrap.php` |
| 1.6 | **SQL injection via unparameterized `query()`** | ✅ All `query()` calls replaced with prepared statements |
| 1.7 | **Error messages leak DB details** | ✅ Real errors go to `error_log()`, generic message shown to user |
| 1.8 | **No input validation on amounts** | ✅ Positive-number validation with `step="0.01"` |

---

## ✅ Phase 2: 🟡 Architecture & Code Quality — COMPLETE

| # | Improvement | Status |
|---|-------------|--------|
| 2.1 | **Extract shared layout (header/footer)** | ✅ `app/Views/admin_header.php`, `admin_footer.php`, `customer_header.php`, `customer_footer.php`. Eliminated ~200 lines of duplication per page. |
| 2.2 | **Create a base controller pattern** | ✅ `app/bootstrap.php` centralizes session config, timeout, CSRF seeding, and config loading. |
| 2.3 | **Remove dead/unused code** | ✅ Removed `app/config/db_setup.php` (never loaded, conflicting DB name). Removed commented-out raw SQL. Removed unused `$filePath = $config` in `login.php`. |
| 2.4 | **Consistent PDO error mode** | ✅ Already set via `$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION)` in config.php |
| 2.5 | **Add proper error logging** | ✅ All DB/model errors go to `error_log()` |
| 2.6 | **Simplify namespace usage** | ✅ Removed inline `namespace Bangubank\Admin` / `Bangubank\Customer` from page scripts (they were used as templates, not classes) |
| 2.7 | **Clean up unused imports** | ✅ Removed unused `use Bangubank\Models\User`, `use Bangubank\Models\BalanceManager`, `use PDOException` from model files |

---

## ✅ Phase 3: 🟢 Feature Enhancements — COMPLETE

| # | Feature | Status |
|---|---------|--------|
| 3.1 | **Profile page** | ✅ Customer profile with name/email update and password change (with current password verification). Added to nav dropdown. |
| 3.2 | **Password reset flow** | ✅ `forgot_password.php` generates token (1hr expiry), `reset_password.php` validates and updates. Link on login page. |
| 3.3 | **Pagination on transaction lists** | ✅ `getTransactions()` and `getUserTransactionsByEmail()` now support `page`/`perPage`. Admin transaction lists + customer dashboard paginated at 25/15 per page. |
| 3.4 | **Date-range filtering on transactions** | 🟡 Not implemented (minor — can be added later). |
| 3.5 | **Transaction receipt / confirmation** | ✅ Flash message receipts with amount, destination, and new balance on redirect. |
| 3.6 | **Better transaction display** | ✅ Running balance column. Type badges (Credit/Debit pills). Direction indicators for transfers (To:/From:). |
| 3.7 | **Admin: search & filter customers** | ✅ Search input filters customers by name or email via `searchCustomers()`. |
| 3.8 | **Admin: edit/disable customers** | ✅ `edit_customer.php` — edit name/email, toggle active/inactive status. Status badge shown in customer list. |
| 3.9 | **Account number generation** | ✅ Auto-generated `BANK-XXXX-XXXX-XXXX` on registration. Displayed on dashboard and profile. DB column + migration added. |
| 3.10 | **Flash message system** | ✅ `flash_set()`/`flash_get()`/`flash_has()` in helpers. Session-based, auto-clearing. Used for receipts. |

---

## Phase 4: 🔵 Portfolio Polish

*Estimated: ~4-5 hours*

| # | Item | Details |
|---|------|---------|
| 4.1 | **Database seeder** | Create a `seed.php` script that populates demo data: 5-10 customers, 50+ transactions, various account balances. |
| 4.2 | **Docker setup** | Add `docker-compose.yml` with PHP-Apache + MySQL services. |
| 4.3 | **`.env` configuration** | Move DB credentials, app name, and settings into a `.env` file (use `vlucas/phpdotenv`). |
| 4.4 | **README overhaul** | Add: screenshots, architecture diagram, feature list, security measures taken, setup instructions. |
| 4.5 | **Composer scripts** | Add scripts for `composer seed`, `composer create-admin`, etc. |
| 4.6 | **Git setup** | Initialize git, add `.gitignore`, make initial commit. |
| 4.7 | **Basic unit tests** | Add PHPUnit tests for core operations. |

---

## Progress

```
Phase 0  ■■■■■■■■■■  100%  (Critical bugs & security)
Phase 1  ■■■■■■■■■■  100%  (Security hardening)
Phase 2  ■■■■■■■■■■  100%  (Architecture & code quality)
Phase 3  □□□□□□□□□□    0%  (Feature enhancements)
Phase 4  □□□□□□□□□□    0%  (Portfolio polish)
```
