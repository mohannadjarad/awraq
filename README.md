# Awraq — أوراق

**Collect client documents without the chasing.** Awraq is a multi-tenant SaaS for small accounting and tax offices. Accountants send each client a secure, no-login portal link; clients upload files and answer checklist questions from any device, while Awraq handles automatic email reminders and one-click WhatsApp follow-ups.

Arabic-first (RTL, default) with full English support (LTR). Designed for Saudi Arabia and Egypt.

## Features

- **Office workspace** — dashboard, clients, request list with filters and progress, and a complete audit timeline.
- **Template library** — 12 ready-made bilingual templates (Saudi Arabia 5, Egypt 5, General 2) plus editable office-owned templates and a 7-type checklist item editor.
- **Requests** — create from a template or scratch with an item snapshot; send, reopen, archive, cancel, delete; preview/download files or download everything as ZIP.
- **No-login client portal** — token-scoped links (hashed at rest, expiring, revocable), mobile-first Livewire checklist, immediate auto-save answers, private-disk uploads with MIME/extension/size/count checks, no-index/no-referrer headers and rate limits.
- **Reminders** — queued email invitation, automatic reminders on days 3/7/14, manual reminder with 12-hour cooldown, reschedule/skip/add from the request page, WhatsApp `wa.me` click-to-chat links, trial-ending notice.
- **Plans & billing guardrails** — Starter / Pro / Firm limits in `config/plans.php`, 14-day Pro trial without a card, read-only mode when a trial or paid period ends (data and downloads stay available), billing page and `office:activate` for manual design-partner activation. Paddle (Merchant of Record) is the planned card rail and is deferred until the Paddle account is approved.
- **Public website** — landing page with pricing preview, `/pricing`, `/privacy`, `/terms` (including a refund & cancellation section) and `/contact`, all bilingual.

## Tech stack

Laravel 13 · PHP 8.4 · Blade + Livewire 4 + Alpine.js · Tailwind CSS 4 (Vite) · SQLite in development, PostgreSQL in production · database queue/cache/session · private `local` disk in development · PHPUnit 12 · Laravel Pint.

## Quick start (local)

Requirements: PHP 8.4 with the usual Laravel extensions (`pdo_sqlite`, `mbstring`, `xml`, `curl`, `zip`, `intl`, `fileinfo`, `openssl`), Composer, Node.js 22+ and npm.

```bash
composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
touch database/database.sqlite # Windows: type nul > database\database.sqlite
php artisan migrate:fresh --seed
npm install
npm run build
php artisan serve             # http://127.0.0.1:8000
```

Or run the whole dev stack (web server, queue listener, logs, Vite) with `composer dev` / `php artisan dev`.

### Demo accounts

`migrate:fresh --seed` seeds the bilingual template library and the demo office **Noor Accounting Office** (مكتب النور للمحاسبة) with 6 clients, 5 requests in every main state (draft, active with partial progress, active overdue, active English, completed), private demo PDFs, portal links, reminders and activity logs.

| Role | Email | Password |
|---|---|---|
| Owner | `owner@awraq.test` | `password` |
| Member | `member@awraq.test` | `password` |

All demo client email addresses use the reserved `demo.awraq.test` domain, and the seeder fakes the mailer so no real email is ever sent. **Never run the demo seeder in production** — production only needs `php artisan migrate --force`.

Handy commands:

```bash
php artisan test                         # full PHPUnit suite
php artisan reminders:send               # send due automatic reminders now
php artisan billing:notify-trial-ending  # trial-ending notices
php artisan office:activate owner@awraq.test --plan=pro --months=1
php artisan schedule:work                # run scheduled commands locally
php artisan queue:work                   # process queued mail
```

## Public pages

| URL | Route name | Purpose |
|---|---|---|
| `/` | `home` | Landing page with features, how it works, pricing preview and contact strip |
| `/pricing` | `pricing` | Three plans in USD with SAR/EGP equivalents, FAQ, payments and refunds |
| `/privacy` | `legal.privacy` | Privacy Policy |
| `/terms` | `legal.terms` | Terms of Service incl. cancellation & refunds (`/terms#refunds`) |
| `/contact` | `contact` | Support and privacy contact emails |

Contact addresses come from `BILLING_CONTACT_EMAIL` (default `hello@awraq.app`); the privacy address is derived automatically as `privacy@<same domain>`.

## Documentation

- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — free-stack launch guide: GitHub Student Pack domain, Cloudflare DNS/Email Routing, Oracle Cloud Always Free (or GCP), Nginx + PHP 8.4 + PostgreSQL, queue worker, scheduler, mail, backups, Paddle go-live checklist.
- [`docs/MILESTONES.md`](docs/MILESTONES.md) — build checklist M0–M7.
- [`AGENTS.md`](AGENTS.md) — engineering conventions, architecture and guardrails.
- [`docs/PRD.md`](docs/PRD.md) — product requirements (Arabic).
- [`docs/research-ideas-ar.md`](docs/research-ideas-ar.md) — market research (Arabic).

## Repository

`https://github.com/mohannadjarad/awraq` (private). To make it public: GitHub → repository **Settings** → **General** → **Danger Zone** → **Change visibility** → **Make public**.
