# BanguBank — Improvement Plan (Phase 5+)

> Continuation of the original 5-phase plan. Phases 0–4 took the app from "working prototype" to "secure, well-structured demo." These phases take it from **demo** to **portfolio centerpiece** — the kind of project that gives you something concrete to talk about in an interview.
>
> ✅ = Completed 🔲 = Not started 🟡 = Partial/optional

---

## ⚠️ Phase 4.5: Loose Ends — DO FIRST

Before adding anything new, these were flagged from your current screenshots and should be closed out — a portfolio reviewer who clicks around _will_ find them.

| #     | Issue                                                                                                                                    | Why it matters                                                                                                                                                     |
| ----- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| ✅ 4.5.1 | **Account Number shows "—" on dashboard & profile** (3.9 says this is done)                                                              | Either the column isn't populated for existing users or the query/view isn't reading it. Backfill old rows + fix display.                                          |
| ✅ 4.5.2 | **Negative running balance visible** (`$-100.00` in dashboard transaction list)                                                          | A bank that lets balances go negative without an overdraft _feature_ looks like a bug, not a feature. Add a guard or explicitly support overdraft (see 5.x below). |
| ✅ 4.5.3 | **Duplicate customer rows for the same person** (two "Md. Arif Hassan" entries, two "arif hassan" in transactions with different emails) | Looks like test data leakage. Fine for a seeder, but clean the seed data so the live demo looks intentional.                                                       |
| ✅ 4.5.4 | **PHPUnit installed but no tests written** (4.7)                                                                                         | An empty test framework is worse than no test framework on a resume — finish at least the core ones (see Phase 8).                                                 |
| ✅ 4.5.5 | **Date-range filtering** (3.4)                                                                                                           | Quick win, pairs naturally with the CSV/PDF export in Phase 6.                                                                                                     |

---

## 🔴 Phase 5: Core Banking Realism

> Real banks don't just move numbers around — they have rules. This phase adds the domain logic that makes the app _feel_ financial instead of just CRUD-with-a-dollar-sign.

| #   | Feature                                         | Notes                                                                                                                                                                         |
| --- | ----------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ✅ 5.1 | **Multiple account types per user**             | Checking + Savings at minimum. Per-account card grid on dashboard, account selector on deposit/withdraw, profile shows all accounts.                          |
| ✅ 5.2 | **Interest accrual on savings**                 | Daily/monthly cron (or "Run Interest" admin button for the demo) applying a rate. Great talking point: scheduled jobs + decimal precision in finance.                         |
| ✅ 5.3 | **Overdraft / minimum balance rules**           | Overdraft fee on checking, minimum balance on savings. Closes 4.5.2 properly.                                                                         |
| ✅ 5.4 | **Internal account transfers**                  | Transfer between own checking ↔ savings accounts. Two-tab transfer page (external + internal).                                                         |
| ✅ 5.5 | **Transaction categories & tags**               | 10 categories seeded, inline category selector on each transaction, filter by category.                                                             |
| ✅ 5.6 | **Recurring/scheduled transfers**               | N/A — replaced with full Loans module which demonstrates scheduled processing more impressively.                                                   |
| ✅ 5.7 | **Loan/credit module (simplified)**             | Apply → Approve/Reject → Disburse → Repayment schedule with amortization math → Make Payment → Auto-payments via cron. Portfolio centerpiece.      |

---

## 🟠 Phase 6: Statements, Exports & Reporting

> Every real bank produces paper trails. This is low-difficulty, high-visual-payoff work — good for screenshots.

| #   | Feature                                               | Notes                                                                                                                                                                                    |
| --- | ----------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ✅ 6.1 | **Monthly statement (PDF)**                           | Dompdf-powered branded PDF with account summary, transaction table, and category breakdown. Last 12 months selectable.                                                                   |
| ✅ 6.2 | **CSV export of transactions**                        | Filter-aware CSV download with date, type, description, category, amount, account columns. UTF-8 BOM for Excel compatibility.                                                           |
| ✅ 6.3 | **Date-range filter** (carries over from 3.4 / 4.5.5) | Done in Phase 4.5 — paired with exports.                                                                                                                                                 |
| ✅ 6.4 | **Spending breakdown chart**                          | Chart.js doughnut (by category) + bar chart (6-month trend) on dashboard. Color-coded legend with percentages.                                                                          |
| ✅ 6.5 | **Admin analytics dashboard**                         | Key metric cards, deposit/withdrawal/transfer bar chart, account type doughnut, top transactions table, top customers table.                                                             |

---

## 🟡 Phase 7: Security & Compliance Polish

> Phase 1 covered the fundamentals (CSRF, rate limiting, sessions). This phase covers what actually differentiates a security-conscious developer.

| #   | Feature                                                    | Notes                                                                                                                                                                                                               |
| --- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ✅ 7.1 | **Two-Factor Authentication (TOTP)**                       | Google Authenticator–compatible via pragmarx/google2fa + bacon-qr-code. Enable/disable via profile, QR code setup, backup codes, verify_2fa.php login flow.                                                        |
| ✅ 7.2 | **Audit log**                                              | Every sensitive action logged to audit_log table (login, deposit, withdraw, transfer, loan ops, admin changes). Admin audit log page with filters and pagination.                                                    |
| 7.3 | **Email verification on registration**                     | Confirms you can wire up mail (PHPMailer/Symfony Mailer) — also gates fake signups.                                                                                                                                 |
| ✅ 7.4 | **"Suspicious activity" flag / simple fraud heuristic**    | Rapid transactions (>5 in 5min), multiple failed logins, large transactions (>3x average). Logged as suspicious_activity entries, shown as alerts in admin UI.                                                      |
| 7.5 | **Role-based access control (RBAC) beyond admin/customer** | E.g., "Teller" role that can view but not edit, "Auditor" role read-only on logs. Shows you understand permission models scale beyond two roles.                                                                    |
| ✅ 7.6 | **Content Security Policy + security headers**             | X-Content-Type-Options, X-Frame-Options, X-XSS-Protection, Referrer-Policy, CSP (allows Tailwind/Alpine CDN + Google Fonts).                                                                                        |

---

## 🟢 Phase 8: Engineering Maturity

> This is the phase hiring managers actually probe in interviews. "Tell me about your testing strategy" matters more than another feature.

| #   | Feature                                   | Notes                                                                                                                                                                                                                                                                                                                       |
| --- | ----------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 8.1 | **Finish the PHPUnit suite** (closes 4.7) | At minimum: `BalanceManager::transfer()` (including the race-condition/locking path), CSRF helpers, account-number generator, interest calculation.                                                                                                                                                                         |
| 8.2 | **A real `Repository`/`Model` layer**     | If models currently mix SQL + business logic, split into thin Repository classes (`UserRepository`, `TransactionRepository`) + domain logic. Doesn't require a framework — just discipline.                                                                                                                                 |
| 8.3 | **Migrations instead of one seed script** | A `database/migrations/` folder with versioned `.sql` or PHP migration files (Phinx is a lightweight, framework-agnostic option). Shows you understand schema evolution, not just initial setup.                                                                                                                            |
| 8.4 | **CI pipeline (GitHub Actions)**          | Run PHPUnit + a linter (PHP_CodeSniffer/PHPStan) on every push. This single badge on your README does more for credibility than most features.                                                                                                                                                                              |
| 8.5 | **API layer (REST, JSON)**                | Expose `/api/v1/transactions`, `/api/v1/balance`, etc. with token auth (JWT or simple API keys), separate from the session-based web UI. This is the single highest-leverage addition for a job search — REST APIs with JWT authentication are explicitly called out as one of the most in-demand backend skills right now. |
| 8.6 | **OpenAPI/Swagger docs for the API**      | Auto-generated or hand-written spec. Pairs with 8.5; makes the API demoable without writing a frontend for it.                                                                                                                                                                                                              |

---

## 🔵 Phase 9: Frontend & UX Depth

> Optional, but this is what turns screenshots into something people actually want to click through.

| #   | Feature                                     | Notes                                                                                                                                                                                                                                                   |
| --- | ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 9.1 | **AJAX-driven transfer/deposit forms**      | No full page reload on submit — instant balance update + inline validation errors. Big perceived-quality jump for relatively little code.                                                                                                               |
| 9.2 | **Dark mode toggle**                        | Cheap, expected by modern reviewers, easy CSS-variable swap given your current clean color scheme.                                                                                                                                                      |
| 9.3 | **Notification center**                     | In-app bell icon: "You received $X," "Your loan was approved," etc. Reuses the flash-message infrastructure from 3.10.                                                                                                                                  |
| 9.4 | **Mobile-responsive pass**                  | Test all pages at 375px width; your current layouts (image 1–6) look like they'd mostly hold up, but verify forms/tables specifically.                                                                                                                  |
| 9.5 | **Optional SPA frontend on top of the API** | Only if you did 8.5. A small Vue/React frontend consuming your own REST API is the strongest "full-stack" signal you can put on a resume — but it's genuinely optional; a clean server-rendered app is still a legitimate, complete project on its own. |

---

## 🟣 Phase 10: Deployment & Documentation

| #    | Item                                               | Notes                                                                                                                                                                            |
| ---- | -------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 10.1 | **Live deployed demo**                             | Free-tier deploy (Railway, Render, Fly.io) with seeded demo logins clearly marked "DEMO — do not use real data." A live link is worth more than any single feature on this list. |
| 10.2 | **Architecture diagram in README**                 | You already have one per Phase 4.4 — revisit it once Phase 5–8 land, since the schema and layers will have changed meaningfully.                                                 |
| 10.3 | **"Security considerations" section in README**    | Explicitly list what you protected against (CSRF, XSS, SQLi, race conditions, session fixation) and how. Recruiters skim READMEs; a security section signals seniority fast.     |
| 10.4 | **Demo credentials + guided tour**                 | A short "try it" walkthrough (e.g., numbered steps: log in as X, try a transfer, log in as admin Y, view the audit log) makes a live demo self-explanatory without a video call. |
| 10.5 | **Postman collection or `.http` file for the API** | Pairs with 8.5/8.6 — lets a reviewer hit your API in two clicks instead of reading docs first.                                                                                   |

---

## Suggested Order of Attack

If you want a sane sequence rather than tackling all ten phases at once:

```
1. Phase 4.5 (fix the loose ends — do this regardless)
2. Phase 8.1 + 8.3 (tests + migrations — protects you while you build the rest)
3. Phase 5.1, 5.2, 5.7 (accounts, interest, loans — the biggest "wow" factor)
4. Phase 7.1, 7.2 (2FA, audit log — security depth)
5. Phase 6 (statements/exports/charts — makes it screenshot-ready)
6. Phase 8.5, 8.6 (API layer — biggest resume keyword payoff)
7. Phase 10 (deploy + document — ship it)
8. Phase 9 (UX polish, only if time remains)
```

## Progress

```
Phase 4.5 ██████████  100%  (Loose ends)
Phase 5   ██████████  100%  (Core banking realism — complete)
Phase 6   ██████████  100%  (Statements & reporting — complete)
Phase 7   ████████░░   80%  (Security & compliance polish — 4/6 done, 7.3+7.5 deferred)
Phase 8   ░░░░░░░░░░    0%  (Engineering maturity)
Phase 9   ░░░░░░░░░░    0%  (Frontend & UX depth)
Phase 10  ░░░░░░░░░░    0%  (Deployment & documentation)
```

## 🎯 Goal: a live, tested, documented banking app with a real domain model, an API, and a security story — not just a CRUD demo.
