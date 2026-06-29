# 🏦 BanguBank

A **secure, feature-rich banking application** built as a portfolio project with PHP, MySQL, and Tailwind CSS.

> Originally a student project, now hardened, refactored, and expanded into a production-quality demo.

---

## ✨ Features

### Customer
- 🔐 Secure registration & login with CSRF protection & rate limiting
- 💰 Deposit, withdraw, and transfer money between accounts
- 📋 Transaction history with **running balance** and type badges
- 👤 Profile page — update name/email, change password
- 🔑 Password reset via email token
- 🆔 Unique account number (`BANK-XXXX-XXXX-XXXX`)

### Admin
- 📊 View all customers with **search** by name or email
- ✏️ **Edit customer** details (name, email)
- 🚫 **Disable/activate** customer accounts
- 📄 View all transactions — **paginated**

### Security
| Measure | Details |
|---------|---------|
| **CSRF Protection** | Token per session, validated on every POST, regenerated after use |
| **XSS Prevention** | All output escaped via `htmlspecialchars()` helper |
| **Rate Limiting** | 5 failed logins = 15 min lockout per email/IP |
| **Session Hardening** | HttpOnly, SameSite=Strict, 30min timeout, periodic ID regeneration |
| **SQL Injection** | 100% prepared statements |
| **Password Hashing** | bcrypt via `password_hash()` |
| **Password Policy** | 8+ chars, uppercase letter + number required |
| **Error Handling** | Real errors logged, generic messages shown |

---

## 🚀 Quick Start

### Using PHP Built-in Server (Local)

```bash
# 1. Clone and install dependencies
composer install

# 2. Configure environment
cp .env.example .env
# Edit .env with your MySQL credentials

# 3. Seed demo data (optional but recommended)
php seed.php

# 4. Start the server
php -S localhost:8000

# 5. Open http://localhost:8000
```

### Using Docker

```bash
docker compose up -d
# Visit http://localhost:8080
```

### Demo Credentials

After running `php seed.php`:

| Role | Email | Password |
|------|-------|----------|
| Admin | Created via `php create-admin.php` | You set it |
| Customer | alice@example.com | Password1 |
| Customer | bob@example.com | Password1 |
| Customer | carol@example.com | Password1 |
| Customer | eve@example.com | Password1 |

---

## 🏗 Architecture

```
bangubank/
├── index.php                 # Landing page
├── login.php                 # Authentication
├── register.php              # Self-registration
├── forgot_password.php       # Password reset request
├── reset_password.php        # Password reset confirmation
├── logout.php                # Session termination
├── create-admin.php          # CLI admin creation
├── seed.php                  # Demo data seeder
│
├── admin/                    # Admin panel
│   ├── customers.php         # Customer list + search
│   ├── edit_customer.php     # Edit/disable customers
│   ├── transactions.php      # All transactions (paginated)
│   ├── customer_transactions.php  # Per-customer transactions
│   └── add_customer.php      # Manual registration
│
├── customer/                 # Customer portal
│   ├── dashboard.php         # Balance + transactions
│   ├── deposit.php           # Deposit form
│   ├── withdraw.php          # Withdrawal form
│   ├── transfer.php          # Transfer form
│   └── profile.php           # Edit profile + password
│
├── app/                      # Core application
│   ├── bootstrap.php         # Session security + CSRF seed
│   ├── helpers.php           # h(), he(), CSRF, flash messages
│   ├── config/config.php     # DB connection, table creation
│   ├── Models/               # Business logic
│   │   ├── User.php
│   │   ├── AdminUser.php
│   │   ├── AccountManagement.php
│   │   └── BalanceManager.php
│   └── Views/                # Shared templates
│       ├── admin_header.php / admin_footer.php
│       ├── customer_header.php / customer_footer.php
│       └── pagination.php
│
├── docker-compose.yml        # Docker setup
└── composer.json             # Dependencies + scripts
```

### Data Flow

```
User → login.php → Session → customer/dashboard.php
                                  ├── deposit.php   → AccountManagement::deposit()
                                  ├── withdraw.php  → AccountManagement::withdraw()
                                  └── transfer.php  → AccountManagement::transfer()
                                                       └── BalanceManager::updateBalance()

Admin → login.php → Admin session → admin/customers.php
                                          ├── edit_customer.php
                                          ├── transactions.php
                                          └── customer_transactions.php
```

---

## 🧪 Running Tests

```bash
composer test
```

---

## 🐳 Docker

```bash
docker compose up -d
```

The app runs at `http://localhost:8080` with MySQL on port `3307`.

---

## 🛠 Tech Stack

| Technology | Purpose |
|------------|---------|
| PHP 8.2+ | Backend logic |
| MySQL 8.0 | Database |
| Tailwind CSS | Styling (CDN) |
| Alpine.js | UI interactivity (dropdowns) |
| Composer | Dependency management |
| Docker | Containerization |

---

## 📈 Status

```
Phase 0  ✅ Critical bugs & security fixes
Phase 1  ✅ Security hardening
Phase 2  ✅ Architecture & code quality
Phase 3  ✅ Feature enhancements
Phase 4  ✅ Portfolio polish
```

---

## 📄 License

MIT
# bangubank
