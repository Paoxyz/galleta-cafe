# Galleta Café – Ordering & Management System (PHP + MySQL + Tailwind)

## Install (XAMPP)
1. Copy the `galleta-cafe` folder to `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in XAMPP.
3. Open http://localhost/phpmyadmin → **Import** → choose `database/pink_cafe_db.sql` → Go.
   - If you already have an existing database and want to preserve data, import `database/migrate.sql` instead.
4. Visit http://localhost/galleta-cafe/
5. Optional: copy `config/env.example.php` to `config/env.php` to customize DB credentials, base path, or set `env => 'production'`.
6. To enable SMTP password reset email, install PHP dependencies with `composer install` and fill in the SMTP values in the ignored `config/env.php`.

## Default logins (password for all: `password`)
| Role | Email |
|---|---|
| Admin | admin@galleta.cafe |
| Server | server@galleta.cafe |
| Customer | customer@galleta.cafe |

Change these passwords before going live (from **My Profile** or **Admin → Employees**).

## Production and integrations
- Never commit `config/env.php`; set a non-root MySQL account, strong DB password, `env => 'production'`, HTTPS, and `app_url` to the public site URL including its base path.
- Configure SMTP in `config/env.php` (`smtp_host`, `smtp_port`, `smtp_user`, `smtp_pass`, `smtp_encryption`, and sender values). Password reset links are sent only outside local mode; mail transport errors are written to the PHP error log.
- PayMongo Hosted Checkout is optional. Set `paymongo_secret_key`, `paymongo_webhook_secret`, and `app_url`, then register `https://your-domain/galleta-cafe/paymongo-webhook.php` for `checkout_session.payment.paid`. The webhook—not the browser return page—confirms payment. Without a secret key, the existing manual reference flow remains available.
- The app uses locally bundled Tailwind, Chart.js, and QR libraries. Product photos fall back to a bundled local image; Google Fonts are not required.
- Ingredient recipe option adjustments are edited under **Admin → Ingredients & Recipes**. The clean seed supplies sample Large-size and Oat Milk substitutions; validate these quantities against your café's actual recipes before use.

## Key features
- **Menu & Customization**: Search, category filter, drink options (Hot/Iced, Regular/Large, sugar level, add-ons), and live stock validation.
- **Checkout & Promos**: Dine-in table numbers (supports QR links like `menu.php?table=Table+5`), promo codes (`WELCOME10`, `SWEET20`, `SENIOR20`), GCash/Card reference numbers, guest orders without polluting customer accounts, and downloadable order tickets.
- **Order Tracking & Self-Service**: Token/nickname-protected order lookup, pending order cancellation (with stock restore), profile editing, and password reset.
- **Server Order Board**: Smart background polling (won't wipe typed input), Web Audio new-order chime, upfront "Mark paid" action, atomic status transitions, and printable 80mm receipts.
- **Admin Suite**: Paid-sales dashboard with low-stock alerts, paginated order management with detail/override/refund controls, product & inventory management, promo code manager, staff/customer CRUD, CSV sales reports, settings, and activity log.

## Structure
`config/app.php` (DB, helpers, CSRF, cart, promos, roles) · `includes/layout.php` (shared UI) · root = customer/auth pages · `server/board.php` · `admin/*`.
