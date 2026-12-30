# PGCO Proforma

A standalone, lightweight WordPress plugin for **PGCO (Petrogerayesh)** that converts price table rows from **PGCO Tables** into customer proforma invoices — with passwordless SMS OTP login, an optimistic slide-out cart drawer, a standalone printable/PDF invoice document, a customer account area, and a modern RTL admin dashboard. No WooCommerce required.

## Key Features

- **Soft integration with PGCO Tables** — Injects a compact «خرید» (Buy) action column via action hooks (`pgco_tables_render_*_cells`). Numeric prices show an **Add to proforma** button carrying VAT-excluded unit prices; missing, zero, or non-numeric prices («تماس بگیرید») show a **Call us** button.
- **Automatic column & unit detection** — Detects price, description, size, thickness, brand, and unit columns from Persian headers and `price_cols`, supporting `kg`, `shakhe`, `adad`, `meter`, `sheet`, `pack`, and `ton` (with decimal quantities for `kg`, `meter`, and `ton`).
- **Optimistic proforma cart & slide-out drawer** — Instant (0 ms) UI feedback for add, quantity updates (debounced 300 ms), remove, and clear. Guest carts use an `HttpOnly` cookie + `wp_options` and automatically merge into the user's cart on `wp_login`. Currency is always **Toman**.
- **Passwordless SMS OTP authentication** — Login and sign-up using an Iranian mobile number and a 5-digit OTP code via **Farapayamak REST API** (`SendOTP` / `SendSMS`), with automatic fallback to the PGCO theme's SMS settings (`pgco_sms_send_otp()` / `pgco_forms_sms()`). New users provide a single combined name field (`نام و نام خانوادگی / نام شرکت`).
- **Atomic invoice issuance & printable A4 output** — Uses an atomic sequence counter (`{JalaliYear}/P/{0001}`) and atomic cart claim to prevent duplicate invoices on double-click or concurrent tabs. Generates a standalone RTL HTML/PDF document (`?pgco_proforma=<access_token>`) with the local `IRANSansXV` font, logo, optional stamp/signature, notice banner, VAT breakdown, full-sheet diagonal status watermark, print button, and copy-link button.
- **Customer account page** — Conditional assets loaded only where `[pgco_proforma_account]` renders. Includes past invoices list with view/print links, one-click **Reorder**, combined name editing, and OTP-verified mobile number change.
- **Modern RTL admin dashboard** — KPI summary cards, status filter pills, search (invoice number, buyer name, mobile), **Jalali date range filter** (with pure-PHP Jalali ↔ Gregorian conversion), inline status updates (optional customer SMS notification), internal notes, editable line items with automatic totals recalculation, permanent invoice deletion, UTF-8 BOM **CSV/Excel export**, tabbed settings, and a 1-click SMS test button.
- **Soft integration with PGCO Weight Calculator** — Exposes `window.PGCO_PF_CartAPI.addMany()` so calculated estimate lists can be batch-added to the proforma cart.
- **Live PGCO theme token support** — Reads `--pgco-*` CSS custom properties directly so Light, `pgco-dark`, `pgco-winter` (Arctic Night), and `pgco-bf` modes cascade automatically. Zero jQuery and zero external CDN requests.

## Architecture & Soft Dependencies

All external integrations are soft and guarded by hooks or `function_exists()` checks:

| Integration | Mechanism |
|---|---|
| `pgco-tables` | Hooks: `pgco_tables_render_head_cells`, `pgco_tables_render_body_cells`, `pgco_tables_render_foot_cells` |
| `pgco-weight-calculator` | Global JS API: `window.PGCO_PF_CartAPI.addMany()` |
| PGCO theme SMS | Falls back to `pgco_sms_send_otp()` / `pgco_forms_sms()` if plugin SMS options are empty |
| PGCO theme Inbox role | Bi-directionally bridges `pgco_manage_leads` and `pgco_pf_manage_invoices` in memory |

### Database Tables

| Table | Purpose |
|---|---|
| `{$prefix}pgco_pf_invoices` | Invoice headers (number, sequence, Jalali year, buyer snapshot, subtotal, stored `vat_rate`/`vat_amount`, total, status, `access_token`, `valid_until`, `admin_note`) |
| `{$prefix}pgco_pf_invoice_items` | Full line-item snapshots (independent of future price-table edits) |
| `{$prefix}pgco_pf_otp_requests` | Hashed 5-digit OTP codes, expiry, attempts, and rate-limit records |

All SQL time comparisons use `DateTime` + `wp_timezone()` (Gregorian) so Persian-calendar plugins such as `jdate` can never break OTP expiry or rate limits.

### Roles & Capabilities

- **`pgco_customer`** — Front-end customer role with `pgco_pf_view_own_invoices` only (no `wp-admin` access; logout redirects to home page for compatibility with custom login URLs).
- **`pgco_invoice_manager`** — Restricted manager role with `read` and `pgco_pf_manage_invoices`. Automatically merged with the theme's `pgco_inbox` (`pgco_manage_leads`) role in memory. Settings (SMS API credentials, destructive uninstall toggle) remain restricted to `manage_options`.

## Shortcodes & Theme Helpers

| Shortcode / Helper | Purpose |
|---|---|
| `[pgco_proforma_cart]` | Full proforma cart page (recommended slug: `/proforma-cart/`) |
| `[pgco_proforma_cart_icon]` / `pgco_proforma_cart_icon()` | Cart icon button with live counter badge opening the slide-out drawer |
| `[pgco_proforma_cart_count]` | Inline live item count |
| `[pgco_proforma_login]` | Standalone 2-step OTP login/sign-up form |
| `[pgco_proforma_auth_icon]` / `pgco_proforma_auth_icon()` | Login/account icon button with dropdown menu |
| `[pgco_proforma_account]` | Customer account page (recommended slug: `/account/`) |

## Key Hooks & Filters

| Hook | Purpose |
|---|---|
| `pgco_pf_table_enabled` | Enable/disable the «خرید» column per table |
| `pgco_pf_invoice_number_prefix` | Customize the invoice number middle segment (default: `P`) |
| `pgco_pf_allowed_units` | Customize allowed measurement units |
| `pgco_pf_store_phone` | Override phone number used by the «تماس بگیرید» button |
| `pgco_pf_vat_rate` | Override default VAT rate decimal (default: `0.10`) |
| `pgco_pf_otp_ip_limit` | Per-IP OTP limit as `[ max_requests, window_seconds ]` (default: `[ 10, 600 ]`) |
| `pgco_pf_sms_settings` | Programmatically override Farapayamak credentials |
| `pgco_pf_sms_send_otp` / `pgco_pf_sms_send_text` | Replace SMS provider |
| `pgco_pf_cart_page_url` / `pgco_pf_account_page_url` / `pgco_pf_account_edit_url` | Override page URLs |
| `pgco_pf_customer_admin_redirect_url` | Override redirect target when a customer accesses `wp-admin` or logs out |
| `pgco_pf_invoice_output_head` | Inject custom CSS/meta into `<head>` of the standalone invoice document |

## Requirements

- WordPress **6.0+**
- PHP **8.1+**
- Optional: `pgco-tables` (for injecting the action column on price tables) and `pgco-weight-calculator`
- Farapayamak SMS account (configured either in **پیش‌فاکتورها ← تنظیمات** or in the PGCO theme SMS settings)

## Version History

- **1.2.0** — Complete responsive/mobile optimization (stacked cards for cart and account tables, touch-friendly tooltips, iOS input zoom prevention, `100dvh` auth modal, safe-area drawer footer) and updated plugin author metadata.
- **1.1.2** — Bi-directionally merged `pgco_inbox` (`pgco_manage_leads`) and `pgco_invoice_manager` (`pgco_pf_manage_invoices`) capabilities; restricted plugin settings to `manage_options`.
- **1.1.1** — Fixed `[hidden]` display conflict on guest/logged-in header auth icon buttons.
- **1.1.0** — Redesigned RTL admin dashboard (KPI cards, status pills, tabbed settings) and added Jalali date range filtering.
- **1.0.9** — Added restricted admin panel, line-item editing, CSV export, settings screen, and 1-click SMS test.
- **1.0.8** — Refined customer account UI, `.pgco-prose` overrides, and equal-height edit cards.
- **1.0.7** — Added full-sheet diagonal status watermark on invoices and customer account page (`[pgco_proforma_account]`).
- **1.0.6** — Improved A4 print layout alignment and opened cart/issued invoices in a new tab.
- **1.0.5** — Added atomic invoice issuance and standalone printable/PDF invoice output.
- **1.0.4** — Added passwordless OTP authentication, Farapayamak gateway with theme fallback, and live `pgco-winter`/`pgco-dark` token alignment.
- **1.0.3** — Added optimistic UI (0 ms), debounced quantity sync, drawer alignment fixes, and disabled theme price-in-words inside cart UI.
- **1.0.2** — Added proforma cart, slide-out drawer, AJAX endpoints, guest merge, and shortcodes.
- **1.0.1** — Fixed RTL tooltip horizontal overflow and inherited site font.
- **1.0.0** — Initial plugin skeleton, database schema, roles, helpers, and soft `pgco-tables` integration.
