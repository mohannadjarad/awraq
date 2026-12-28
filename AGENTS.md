# AGENTS.md — Awraq (أوراق)

> Read this file **and** `docs/PRD.md` before making any change.
> `docs/PRD.md` (Arabic) is the product source of truth (scope, requirements, pricing, GTM).
> This file is the engineering source of truth (stack, conventions, commands, guardrails).
> If they conflict, stop and ask the user before writing code.

---

## 1. Project

**Awraq (أوراق)** is a multi-tenant SaaS web app that helps small accounting & tax offices collect documents and information from their clients through a secure, no-login portal link, with automated email reminders and one-click WhatsApp reminders.

- **Working name:** Awraq / أوراق (repo folder `C:\Projects\Awraq`).
- **Primary markets:** Saudi Arabia + Egypt (Arabic-first, RTL default; English secondary, LTR).
- **First segment:** small accounting/tax offices (1–10 staff).
- **Business model:** subscription SaaS — Starter / Pro / Firm, 14-day trial without card.
- **Payments:** Paddle as Merchant of Record (Palestine seller support per research, *must be verified before relying on it*); manual invoice/manual activation for early design partners. Stripe, PayPal and Lemon Squeezy are **not** usable rails for a Gaza-based founder.
- **Docs:**
  - `docs/PRD.md` — product requirements (Arabic)
  - `docs/research-ideas-ar.md` — original market research (Arabic)
  - `AGENTS.md` — this file

---

## 2. Current Status (as of 2026-12-28)

- **M0 (Foundation), M1 (App shell + Auth), M2 (Clients & Templates), M3 (Requests — office side), M4 (Client Portal — no login), M5 (Reminders & Notifications), M6 (Plans, Trial & Billing) and M7 (Hardening & Launch prep) are done.** Laravel 13.49 on PHP 8.4.29; SQLite dev DB; `npm run build` works (fonts self-hosted via Vite).
- Auth: Fortify (register → Office + owner + 14-day trial, login, logout, forgot/reset password, email verification notice + resend + signed link; verification is **not** enforced on `/app` for MVP — unverified users see a banner). Localized verification/reset notifications via `Notification` facade.
- App shell: `<x-app-layout>` (sidebar + topbar + user menu + trial/read-only box), `<x-guest-layout>` (split auth panel), `<x-public-layout>` (public marketing/legal pages: header nav, mobile `<details>` menu, skip link, locale switch, footer with product/legal/contact columns and config-driven contact email), shared Blade components in `resources/views/components`, Arabic RTL default + English LTR, locale switch (`/locale/{ar|en}`).
- Clients (M2): `/app/clients` CRUD + search (name, company, email, phone) + request and open-request counts; client page lists their requests; delete is blocked with `app.clients.delete_blocked` while draft/active requests exist, otherwise removes the client with closed requests and stored files (`App\Actions\Clients\DeleteClient`).
- Templates (M2): `/app/templates` library with "My office templates" + system library filtered by market (`sa`/`eg`/`general`) and search; create/edit/delete/duplicate (`App\Actions\Templates\DuplicateTemplate`); system templates are read-only (403 on edit/delete/items) and must be duplicated to customise. Item editor on the template page (`?edit={item}`): all 7 `ItemType`s, required flag, options (select, one per line), accepted types (file, from `config('portal.accepted_mimes')`), max files (1..`portal.max_files_per_item`), move up/down (`App\Actions\Templates\MoveTemplateItem`). Item routes use scoped bindings; system templates are snapshotted into requests by `CreateRequest` so later edits never change existing requests.
- System template library: `TemplatePackSeeder` (called from `DatabaseSeeder`) seeds 12 bilingual system templates — Saudi 5 (vat, zakat, payroll, audit, setup), Egypt 5 (vat, income, audit, e_invoicing, setup), General 2 (onboarding, finance); idempotent.
- Requests (M3): `/app/requests` list with filters (status, client, due `overdue|soon|none`, text search) + progress bars; create from template or scratch (items snapshotted in request locale, optional `send_now`), edit details, add/remove items (removal blocked when the item has files or a filled answer); request page with details, items/responses/files, inline preview + download, ZIP of all files (`01 - Item/name.pdf`, sanitized + de-duplicated), timeline and reminders; Actions for send / complete / reopen / archive / cancel / delete (delete only Draft/Cancelled/Archived, removes stored files, keeps audit trail via `properties.request_id`); share card with portal link copy, email reminder (12h cooldown via `SendManualReminder`), WhatsApp `wa.me` click-to-chat (`App\Support\WhatsApp`), regenerate link (old link revoked). Plan limits via `App\Support\PlanLimits` (active requests enforced on send/reopen/create+`send_now`; expired trial = read-only for mutations, view/download still allowed). M3 mailables `RequestInvitationMail`, `ReminderMail`, `OfficeActivityMail` (queued) + `resources/views/emails/*`. Portal URL via `PortalLink::url(?locale)`.
- Client Portal (M4): no-login token-scoped portal — `ResolvePortalLink` middleware (`portal` alias) looks up the sha256 token hash, renders revoked (410) / expired (410) / unavailable request (410) / unknown token (404) pages (`portal.unavailable`), resolves the locale (`?lang` → per-link session → request locale → office default), and adds `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store, private` to every portal response (errors included). Rate limiters: `portal` 60 req/min per IP (HTML `rate_limited` page + JSON message) and `portal-uploads` 20 uploads/min per IP (attached to Livewire temp uploads in `config/livewire.php`). `PortalController@show` touches `last_accessed_at`, logs `RequestViewed` (actor `client`, never the token) and queues one `OfficeActivityMail('viewed')` per link per session. Livewire `App\Livewire\Portal\Checklist` + mobile-first `resources/views/livewire/portal/checklist.blade.php` inside standalone `components/portal-layout.blade.php` (office logo/brand color, progress bar, per-item status, privacy notice, ar/en switch): text/textarea/date/number/select/checkbox answers auto-save with validation (`ItemAnswered`, `OfficeActivityMail('answered')` on first answer), multi-file uploads via `UploadPortalFile` on the private disk (`offices/{office}/requests/{request}/items/{item}/{uuid}.{ext}`; extension allow-list + content-detected MIME, 25 MB, 10 files/item, office storage cap, `ItemFileUploaded`, `OfficeActivityMail('uploaded')`), remove-before-submit via `RemovePortalFile` (`ItemFileRemoved`), submit → `CompleteRequest` (actor `client`) → confirmation screen + `OfficeActivityMail('submitted')`. `portal.files.download` is token-scoped and logged as `FileDownloaded`; downloads remain available after submission but not through expired/revoked links. `config/livewire.php` is published (temp upload ceiling 2× `MAX_UPLOAD_KB`).
- Reminders & Notifications (M5): all mailables (`RequestInvitationMail`, `ReminderMail`, `OfficeActivityMail`, `TrialEndingMail` + `resources/views/emails/trial-ending.blade.php`) implement `ShouldQueueAfterCommit` with `#[Tries(3)]` and `#[Backoff(60, 300, 900)]`, so they are queued only after the enclosing DB transaction commits and are retried on failure. Automatic reminders: `ScheduleReminders` creates 3 pending email reminders at 09:00 office time on days 3/7/14 after send/reopen (idempotent while pending automatic reminders exist); `SendDueReminders` claims each due reminder with a conditional pending→sent update inside the transaction that queues the mail (never emails twice), reuses the active portal link or issues a new one, logs `ReminderSent` (actor `system`) and marks reminders `skipped` for non-active requests or clients without email; completing/archiving/cancelling skips pending reminders. Manual reminders: `SendManualReminder` + `POST /app/requests/{request}/remind` with a 12h cooldown counted from the last manual send only (independent of automatic reminders; read-only offices blocked). Reminder management (M5 follow-up): on the request page the reminders table has an Actions column — any `pending` reminder of an active request can be rescheduled (`PATCH /app/requests/{request}/reminders/{reminder}` → `RescheduleReminder`) or skipped (`POST /app/requests/{request}/reminders/{reminder}/skip` → `SkipReminder`) and extra reminders added (`POST /app/requests/{request}/reminders` → `AddReminder`, active requests only) via `ReminderController` + `ReminderRequest` (datetime-local entered in office timezone, validated strict format + future; scoped bindings; read-only blocked; conditional pending-only updates; activity events `reminder.scheduled|rescheduled|skipped`); sent/skipped reminders are locked. Commands + scheduler (`routes/console.php`): `reminders:send` every 15 min (`App\Console\Commands\SendRemindersCommand`) and `billing:notify-trial-ending` hourly (`NotifyTrialEndingCommand` → `App\Actions\Billing\NotifyTrialEnding`) emails the owner of each trialing office (`plan` null) whose trial ends within `config('plans.trial_reminder_days')` (3 days), once per `trial_ends_at` recorded in `office.settings` (`trial_reminder_for`, `trial_reminder_sent_at`), and notifies again if the trial is extended; both run `withoutOverlapping()`. WhatsApp: `App\Support\WhatsApp::reminderUrl` builds `https://wa.me/{international digits}?text=...` with the pre-filled message from `lang/{ar,en}/app.php` `whatsapp.message` (request locale unless overridden).
- Plans, Trial & Billing (M6): `offices.plan` (`starter|pro|firm`), `plan_ends_at` (nullable; null on a paid plan = no fixed end date) and `trial_ends_at`. `Office` resolves status via `activePaidPlanKey()` (known plan in `config('plans.plans')` and `plan_ends_at` null/future), `isOnPlan()`, `hasExpiredPlan()` (`plan` set but period over), `isOnTrial()` (only while `plan` is null and `trial_ends_at` is future), `currentPlanKey()` (active paid plan → trial plan → null) and `isReadOnly()` (`currentPlanKey() === null`). Expired trial and expired paid plan are both read-only: reading, downloads and ZIP export stay allowed; requests, reminders, clients, templates/items and office settings are blocked (`app.billing.read_only_action`), while profile, locale and preferences remain editable. `App\Support\PlanLimits` enforces active requests (send/reopen/create+send_now), portal storage (byte-level `withinStorage`) and exposes `canAddUser()` + `percent()` for UI/primitive use (no team-invite UI in MVP); `Office::limits()` returns zero limits when read-only. `config/plans.php` adds `contact_email` (`BILLING_CONTACT_EMAIL`, default `hello@awraq.app`), `min_months`/`max_months` (1..36) and `tagline_en` per plan. Billing page (`GET /app/billing` → `BillingController@index`, `app.billing.index`, all office members): status alert (read-only with trial-ended vs subscription-ended messaging, trial, active), current plan card, usage meters for users/active requests/storage, three-plan grid priced in the office market currency with current badge and localized names/taglines, and manual-subscription instructions with per-plan `mailto:` links. Global sidebar/dashboard/requests/settings views pick `plan_ended_*` vs `read_only_*` copy via `hasExpiredPlan()`; the sidebar shows the billing link (`app.billing.index`). Manual activation: `App\Actions\Billing\ActivatePlan` (validates plan, UTC end date, sets `plan`, `plan_ends_at`, `settings.plan_activated_at|plan_activation=manual|plan_activated_plan`, logs `plan.activated` with actor `system` and `plan_ends_at`) and `office:activate {office} {--plan=pro} {--months=1} {--until=YYYY-MM-DD}` (lookup by office ID, slug or owner email; `--until` = end of day in office timezone → UTC, must be a valid future date; `--months` 1..36 extends the same active plan from its current end date, otherwise starts from now; localized success/error output). Paddle via Cashier Paddle is deliberately deferred until the Paddle account is approved.
- Public pages & launch prep (M7): `pages/landing` (features, how it works, templates, pricing preview from `config('plans.plans')`, contact strip, final CTA), `pages/pricing` (three plans in USD with SAR/EGP equivalents, limits + included/not-included features, annual note, every-plan-includes card, payments via Paddle + manual invoice note, cancellation/refund card, 5-question FAQ, CTA), `pages/privacy`, `pages/terms` (adds an explicit **Cancellation and refunds** section with `#refunds`: cancel anytime, access until end of paid period, 14-day money-back on first paid charge, refunds via Paddle as MoR) and `pages/contact` (support + derived `privacy@` email, response time, quick links), all in `ar`/`en` with per-page title/meta description/OG tags. Contact addresses come from `config('plans.contact_email')` (`BILLING_CONTACT_EMAIL`, default `hello@awraq.app`); the privacy address is derived as `privacy@<contact domain>`. Legal/privacy/footer copy uses `:email` placeholders. Public pages need no JavaScript; mobile nav is a native `<details>` disclosure. `DemoOfficeSeeder` (called from `DatabaseSeeder` after `TemplatePackSeeder`) seeds the demo office `noor-accounting` — owner `owner@awraq.test` / `password`, member `member@awraq.test` / `password`, 6 clients (`@demo.awraq.test`), 1 office-owned template copy, and 5 requests driven through the real Actions (draft; active with 2 partial uploads + pending reminders; active overdue; active English; completed), 7 valid demo PDFs on the private disk (`portal.disk`), portal links, reminders and activity logs; idempotent (skips when the demo office or owner exists) and calls `Mail::fake()` so seeding never queues or sends real email. `docs/DEPLOYMENT.md` documents the free launch stack (GitHub Student Developer Pack domain, Cloudflare DNS/Email Routing/Origin Certificate, Oracle Cloud Always Free or GCP e2-micro, Ubuntu 24.04 + Nginx + PHP 8.4 FPM + PostgreSQL, systemd queue worker, scheduler cron, Brevo/Resend SMTP, backups, security/Paddle checklists) and `README.md` is the project overview/quick start.
- Routes: public `/`, `/pricing` (`pricing`), `/privacy` (`legal.privacy`), `/terms` (`legal.terms`), `/contact` (`contact`), `/locale/{locale}`, `/branding/{office:slug}/logo`; portal (no auth) `/p/{token}` (`portal.show`) and `/p/{token}/files/{file}` (`portal.files.download`) with `throttle:portal` + `portal` middleware; app group `/app` (`auth` + `office` middleware): dashboard, requests (`app.requests.*` incl. `items.*`, `files.download|preview`, `zip`, `send`, `complete`, `reopen`, `archive`, `cancel`, `regenerate`, `remind`, `reminders.store|update|skip`), clients (`app.clients.*`), templates (`app.templates.*`, `app.templates.items.*`), billing (`app.billing.index`), office settings, profile & preferences; Fortify auth routes.
- Tests: 237 tests / 8,909 assertions — `tests/Feature` (Auth, Locale, Landing, PublicPages, Dashboard, OfficeSettings, Profile, ClientManagement, TemplateManagement, TemplateItem, TemplateSnapshot, TemplatePackSeeder, DemoSeeder, RequestManagement, RequestLifecycle, RequestFiles, RequestShare, PortalAccess, PortalUpload, PortalResponses, ReminderScheduling, ReminderManagement, TrialReminder, QueuedMailables, WhatsApp, Billing, OfficeActivation) + `tests/Unit/TranslationParityTest` — all green.
- Demo seed: `DatabaseSeeder` → `TemplatePackSeeder` (12 system templates) + `DemoOfficeSeeder` (demo office `noor-accounting`; owner `owner@awraq.test` / `password`, member `member@awraq.test` / `password`; 6 clients, 1 office template copy, 5 requests, 7 demo PDFs, 4 portal links, 12 reminders, activity logs). Both seeders are idempotent. Never run the demo seeder in production.
- **Git repository initialized** on branch `main`, remote `origin` = `https://github.com/mohannadjarad/awraq.git` (private repo under `mohannadjarad`), local `user.name` `mohannadjarad` and `user.email` `318952585+mohannadjarad@users.noreply.github.com` (no global git config). Keep commits small and focused; `pint --dirty` works now, or pass explicit paths `& $php vendor/bin/pint app tests routes config database lang bootstrap/app.php bootstrap/providers.php` (never include `bootstrap/cache`).
- Next steps (not started, await user go-ahead): deploy to the free stack in `docs/DEPLOYMENT.md`, apply for Paddle once the real domain is live, then integrate Paddle via Cashier Paddle (post-approval milestone); optional Filament internal admin (phase 1.5). `docs/MILESTONES.md` M0–M7 checklist is fully ticked except the deliberately deferred Paddle item.

### Environment notes added in M6

- `BILLING_CONTACT_EMAIL` (optional, default `hello@awraq.app`) — address used for manual subscription requests on the billing page. Added to `.env.example` only; `.env` untouched.
- **Not installed yet (planned):**

| Package | Version (checked 2026-12-26, supports Laravel 13) | When |
|---|---|---|
| `laravel/cashier-paddle` | ^2.8 | Billing milestone (after Paddle approval / trial gating) |
| `filament/filament` | ^5.12 | Optional internal admin, phase 1.5 |

---

## 3. Decided Tech Stack

| Layer | Choice | Notes |
|---|---|---|
| Backend | **Laravel 13**, PHP 8.4 | Follow Laravel 13 conventions (attributes like `#[Fillable]`, `casts()` method, etc.) |
| Frontend | **Blade + Livewire 4 + Alpine.js + Tailwind CSS 4** | No SPA, no Inertia, no React/Vue for the MVP. Alpine ships with Livewire. |
| Build | Vite via `vite-plus` (already configured in `vite.config.ts`) | Keep `npm.cmd run dev` / `npm.cmd run build`; don't switch bundlers |
| Database | SQLite (local + tests), **PostgreSQL** (production) | Don't use SQLite-only SQL; test on SQLite, keep queries portable |
| Queue / Cache / Session | `database` driver (MVP) | Redis only if a real need appears |
| Files | Laravel Filesystem — **private** disk | `local` private disk in dev; S3-compatible (Cloudflare R2 / AWS S3) in prod. **Never** `public` disk for client documents |
| Auth | **Laravel Fortify** (session-based) + custom Blade views | Email/password, email verification, password reset |
| Billing | **Laravel Cashier Paddle** (Paddle Billing) | `Office` is the billable model; manual activation for design partners until Paddle is live |
| Admin | Filament 5 — internal only, optional | Not customer-facing |
| Email | `log` / Mailpit (dev), Resend or Postmark (prod) | All mail queued (`ShouldQueue`) |
| Tests | **PHPUnit 12** (already installed) | Do not switch to Pest unless the user asks |
| Code style | Laravel Pint (already installed) | Run before finishing every task |

**Install commands (no proxy):**

```powershell
$php = 'C:\Users\Mohanand\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
$composer = 'C:\Users\Mohanand\AppData\Local\Temp\opencode\composer.phar'

& $php $composer require livewire/livewire laravel/fortify
# later, billing milestone:
& $php $composer require laravel/cashier-paddle
# optional internal admin:
& $php $composer require filament/filament:"^5.0" -W
```

Always re-check the latest compatible versions before installing. Never install a package that doesn't support Laravel 13.

---

## 4. Local Environment (Windows / PowerShell)

- **PHP is not on PATH.** Use the absolute path above (PHP 8.4.29).
- **Composer is not on PATH.** Use the phar: `& $php C:\Users\Mohanand\AppData\Local\Temp\opencode\composer.phar <args>`. If the phar is missing, re-download it with `curl.exe -L -o C:\Users\Mohanand\AppData\Local\Temp\opencode\composer.phar https://getcomposer.org/download/latest-stable/composer.phar`.
- **Node:** use `npm.cmd` / `npx.cmd` in PowerShell. Write temporary Node scripts as `.mjs` files (e.g., under `C:\Users\Mohanand\AppData\Local\Temp\opencode`) instead of complex inline PowerShell quoting.
- **No proxy is used in this environment.** Never set or require `HTTP_PROXY` / `HTTPS_PROXY`; use plain `npm.cmd run build`, `curl.exe`, Composer and `Invoke-WebRequest` directly.
- **Never overwrite the user's `.env`.** Add any new keys to `.env.example` and mention them in your report.

### Commands

| Task | Command |
|---|---|
| Dev (server + queue + logs + Vite) | `& $php artisan dev` |
| Web server only | `& $php artisan serve` → http://localhost:8000 |
| Vite dev / build | `npm.cmd run dev` / `npm.cmd run build` |
| Run all tests | `& $php artisan test` |
| Run one test / suite | `& $php artisan test --filter=RequestPortalTest` |
| Migrate | `& $php artisan migrate` |
| Fresh DB + seed (local only!) | `& $php artisan migrate:fresh --seed` |
| Make model + migration + factory | `& $php artisan make:model Client -mf` |
| Make Livewire component | `& $php artisan make:livewire Requests/Index` |
| Queue worker | `& $php artisan queue:work` |
| Scheduler (local) | `& $php artisan schedule:work` |
| Send due automatic reminders now | `& $php artisan reminders:send` |
| Notify owners before trial ends | `& $php artisan billing:notify-trial-ending` |
| Manually activate a plan (design partners) | `& $php artisan office:activate {office} --plan=pro --months=1` (or `--until=YYYY-MM-DD`) |
| Format changed files | `& $php vendor/bin/pint --dirty` |
| Tinker | `& $php artisan tinker` |
| Publish framework lang files (once) | `& $php artisan lang:publish` |

> `php artisan dev` exists in Laravel 13 (`composer dev` script runs it). Use it for day-to-day development.

---

## 5. Architecture & Conventions

### 5.1 Tenancy & authorization

- **Single database, shared schema.** Every tenant-owned table carries `office_id`: `clients`, `templates`, `template_items`, `requests`, `request_items`, `uploaded_files`, `portal_links` (via request), `reminders` (via request), `activity_logs`, `office_invitations`, `subscriptions` (billable = `Office`).
- `User` belongs to one `Office` (`users.office_id`) in the MVP; role via `users.role` enum (`owner`, `member`). Multi-office membership is out of scope for MVP.
- Resolve the current office from the authenticated user (`$user->office`). **Never** take `office_id` from request input for writes.
- Add a `BelongsToOffice` trait (global scope on `office_id` + auto-fill on create) and use **Policies** for every model. In portal/queued/console contexts, always derive the tenant from the `Request` / `PortalLink` chain — never trust IDs supplied by the client.
- Route-model binding must be scoped so cross-office access returns **404** (or 403). Cross-office isolation is a **required test** for every tenant model.

### 5.2 Target directory layout

```
app/
  Actions/            # single-purpose business actions (CreateRequest, SendRequest, CompleteRequest, ReopenRequest, GeneratePortalLink, BuildRequestZip, ...)
  Enums/              # RequestStatus, ItemType, ReminderStatus, ReminderType, UserRole, Market, ActivityEvent
  Http/
    Controllers/      # thin controllers; Portal/ subfolder for the no-login portal
    Middleware/       # SetLocale, EnsureOfficeMember, EnsurePortalLinkActive
    Requests/         # FormRequest validation
  Jobs/               # queued work (SendRequestEmail, SendReminderEmail, NotifyOffice, BuildRequestZip)
  Livewire/           # Livewire components (Requests/, Clients/, Templates/, Settings/, Onboarding/)
  Mail/               # Mailables
  Models/             # Eloquent models
  Policies/           # authorization
  Services/           # external integrations (Paddle, storage helpers, file scanner)
  Support/            # helpers (e.g., PlanLimits)
config/
  plans.php           # Starter/Pro/Firm definitions, limits, prices (single source of truth)
  portal.php          # token TTL, upload limits, reminder schedule
database/
  seeders/TemplatePackSeeder.php   # KSA + Egypt + general system templates
lang/
  ar/  en/            # translations (publish framework strings once)
resources/views/
  layouts/ components/ livewire/ portal/ emails/ pages/ (landing, pricing, legal)
routes/
  web.php             # app + portal routes (auth routes via Fortify)
tests/
  Feature/  Unit/
```

### 5.3 Domain model (key rules)

| Table | Key points |
|---|---|
| `offices` | Tenant + billable entity. `name`, `country` (`sa`/`eg`/`other`), `default_locale`, `timezone`, `logo_path`, `brand_color`, `trial_ends_at`, `plan` (`starter`/`pro`/`firm`, nullable), `plan_ends_at` (nullable; end of paid period in UTC), `settings` (json; includes `plan_activated_at`, `plan_activation`, `plan_activated_plan`, trial reminder keys). Uses Cashier `Billable` (planned). |
| `users` | `office_id`, `name`, `email`, `password`, `locale`, `role` (`owner`/`member`). |
| `office_invitations` | `office_id`, `email`, `role`, `token`, `expires_at` (Should / post-MVP). |
| `clients` | `office_id`, `name`, `email` (nullable), `phone` (nullable), `company`, `notes`, `locale`. At least one of email/phone required. |
| `templates` | `office_id` nullable (null = system template), `market` (`sa`/`eg`/`general`), `category`, `is_system`. Translatable fields: `name_ar`, `name_en`, `description_ar`, `description_en`. |
| `template_items` | `template_id`, `title_ar`, `title_en`, `description_ar`, `description_en`, `type` (`file`, `text`, `textarea`, `date`, `select`, `number`, `checkbox`), `required`, `options` (json), `accepted_types` (json), `max_files`, `sort_order`. |
| `requests` | `office_id`, `client_id`, `template_id` (nullable), `title`, `message`, `due_date`, `status` (`draft`, `active`, `completed`, `archived`, `cancelled`), `locale`, `completed_at`. |
| `request_items` | Snapshot of template items at request creation: `request_id`, `source_template_item_id` (nullable), plain `title`, `description`, `type`, `required`, `options`, `sort_order`, `response_value` (nullable), `answered_at`, `approved_at`. Editing a template later must **not** change existing requests. |
| `uploaded_files` | `office_id`, `request_id`, `request_item_id`, `original_name`, `path`, `disk`, `mime`, `size`, `checksum`, `scan_status` (optional), `uploaded_at`. |
| `portal_links` | `request_id`, `token_hash` (sha256, unique, used for lookup), `token_encrypted` (Laravel encrypted cast, used to re-display the link to authorized office members), `expires_at`, `revoked_at`, `last_accessed_at`. Plain token is never logged or stored in clear. |
| `reminders` | `request_id`, `channel` (`email`), `type` (`automatic`/`manual`), `scheduled_at`, `sent_at`, `status` (`pending`, `sent`, `skipped`, `failed`). |
| `activity_logs` | Append-only audit trail: `office_id`, `request_id` (nullable), `actor_type` (`user`/`client`/`system`), `actor_id` (nullable), `event`, `properties` (json), `ip`, `user_agent`, `created_at`. No updates/deletes from the app. |
| Cashier tables | Paddle customers/subscriptions/transactions — billable is `Office` (adapt Cashier migrations accordingly). |

Additional rules:

- Store all timestamps in **UTC**; render and schedule in the office's timezone (`Asia/Riyadh`, `Africa/Cairo`).
- Status transitions go through Actions (with `DB::transaction`) and write an `ActivityLog` entry.
- `RequestStatus::completed` when the client submits and all required items are answered (or when the accountant marks complete). Reopen keeps all responses/files.
- Plan limits live in `config/plans.php` and are enforced via a `PlanLimits` helper (active requests, users, storage).

### 5.4 Routes

- Public: `/` (landing), `/pricing`, legal pages, auth routes (Fortify).
- App (auth + office): `/app` (dashboard), `/app/requests`, `/app/requests/create`, `/app/requests/{request}`, `/app/clients`, `/app/templates`, `/app/settings/...`.
- Portal (no auth, rate-limited, `noindex`): `/p/{token}`. Also confirmation and expired/revoked views.
- Route names: `app.*`, `portal.*`. Use implicit binding scoped to office for app routes.

### 5.5 Localization & RTL (mandatory)

- Default locale: **Arabic (`ar`, RTL)**; fallback and secondary: **English (`en`, LTR)**.
- Set `APP_LOCALE=ar`, `APP_FALLBACK_LOCALE=en` when implementation starts; add a `SetLocale` middleware (user locale for app, `requests.locale` for portal).
- **All UI strings** go through `__('...')` with keys in `lang/ar/*.php` and `lang/en/*.php`. Add both languages in the same change. No hard-coded Arabic/English text in Blade, Livewire, controllers, or mailables.
- `<html lang="{{ str_replace('_','-',app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">`.
- Use **Tailwind logical utilities only**: `ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`, `text-end`, `border-s*`, `border-e*`, `rounded-s*`, `rounded-e*`. Never use `ml-*`, `mr-*`, `pl-*`, `pr-*`, `left-*`, `right-*` for directional layout.
- Fonts: Arabic — **Cairo** (switched from IBM Plex Sans Arabic at the user's request for a more comfortable reading font); Latin — Instrument Sans. Configure via Vite fonts (`laravel-vite-plugin/fonts`, downloaded from bunny.net at build time — no proxy) or self-host; keep both in the Tailwind font stack.
- Dates/numbers: format with the current locale (`translatedFormat`, `Number::format`); validation messages and email subjects localized.
- System template/item fields use `*_ar` / `*_en` columns; when snapshotting into `request_items`, copy the text matching the request locale.

### 5.6 Files, portal links & security

- Client documents live on a **private** disk only (`config/filesystems.php` — e.g., `private` disk, `visibility: private`). Never serve from `public/` or `storage:link`.
- Path convention: `offices/{office_id}/requests/{request_id}/items/{request_item_id}/{uuid}.{ext}`.
- Upload validation: allow-list MIME + extension (`pdf, jpg, jpeg, png, webp, heic, doc, docx, xls, xlsx, csv, zip` — narrowed by `accepted_types`), default max **25 MB** per file and **10 files** per item (configurable in `config/portal.php`), server-side size check. Never trust the client-provided name or MIME.
- Downloads: only authorized office members (policy) or the portal token holder for their own files; stream via controller or 5-minute temporary URLs on S3; log every download in `activity_logs`.
- Portal tokens: 64-char cryptographically random (`Str::random(64)` / `random_bytes`), lookup by `sha256` hash, default expiry = 30 days after due date (or 30 days from sending if no due date), revocable/regenerable. Rate-limit portal routes and uploads (e.g., 60 req/min per IP; 20 uploads/min).
- Portal responses: `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`; no client documents in logs, error trackers, or URLs beyond the opaque token.
- Manual reminder: minimum 12 hours between manual email reminders. Automatic reminders: day 3, 7, 14 after activation, stop on completion; jobs must be **idempotent** (re-check request status and existing reminders).
- ZIP download: unique, sanitized filenames; queue for large requests (> 20 files) and notify when ready.
- Optional file scanning (`scan_status`: pending/clean/failed) before files become downloadable — keep it toggleable via config.
- Never log secrets, document contents, or tokens. Secrets only via `.env` / `config`.

### 5.7 Actions, validation, jobs

- Validation in **FormRequests** (or Livewire component rules) — never inline in Blade.
- Multi-step writes in **Actions** inside `DB::transaction` (e.g., activate request → snapshot items → create portal link → schedule reminders → log activity).
- Mailables implement `ShouldQueue`; jobs define `$tries` / `$backoff`; use `afterCommit()` for jobs dispatched inside transactions.
- Enums for all status/type fields (`app/Enums`), cast on models.
- Controllers and Livewire components stay thin: authorize → validate → call Action → return view/redirect/event.
- Use `Gate::authorize()` / `$this->authorize()` in every write and sensitive read.

### 5.8 Testing (required)

- **Every Must requirement / user story gets feature tests.** Unit tests for Actions, Enums, PlanLimits. Livewire components tested with `Livewire::test(...)`.
- Use `RefreshDatabase`, `Storage::fake('private')`, `Mail::fake()`, `Queue::fake()`, `Event::fake()` as appropriate. Factories for every model.
- Non-negotiable tests:
  - Tenant isolation: office A cannot view/edit/download office B's clients, templates, requests, files (404/403).
  - Portal token: valid access, expired link rejected, revoked link rejected, regenerated link invalidates old one, no login required.
  - Uploads: type/size/count validation, private disk path, progress state persists per item.
  - Reminders: scheduled days, stop on completion, manual 12h throttle, idempotent jobs.
  - Request snapshot: editing template does not alter active request.
  - Plan limits: active requests, users, storage; trial expiry → read-only, data retained.
  - ZIP download authorization + activity log entry.
  - Locale switch: Arabic/English strings exist and `dir` is correct.
- Run `& $php artisan test` before reporting completion. All tests must pass.

### 5.9 Code style

- Laravel Pint (`& $php vendor/bin/pint --dirty`) before finishing; PSR-12; 4 spaces; LF.
- Type hints and return types everywhere practical; follow the existing Laravel 13 model style (`#[Fillable]`, `casts()`).
- No `dd()`, `dump()`, `ray()`, or debug output left behind.
- Prefer Eloquent relationships/scopes; raw SQL only with a measured reason.
- Don't add npm/composer packages, JS frameworks, or new infrastructure without telling the user why.

### 5.10 Frontend rules

- Tailwind CSS 4 utilities + shared Blade components (`resources/views/components`: button, input, select, badge, modal, empty-state, progress-bar, alert).
- Livewire for server state; Alpine only for small client interactions (menus, toggles, copy-to-clipboard).
- **Portal is mobile-first:** verify at 360px width; touch targets ≥ 44px; allow camera/file picking on mobile; upload progress + retry on failure; each item saves immediately.
- Accessibility: labels on all inputs, `aria-invalid` + error text, visible focus, sufficient contrast, semantic headings, keyboard navigation.
- No custom CSS frameworks or UI kits; keep bundle small.

---

## 6. MVP Scope Guardrails

Build the **Must** requirements of `docs/PRD.md` §8 in priority order. **Do not build** (out of scope until the PRD is explicitly updated):

- WhatsApp Business API / approved WhatsApp templates (use `wa.me` click-to-chat only).
- E-signatures, AI/OCR/document extraction, AI template builder.
- Native mobile apps (portal is mobile-first web; PWA later).
- Client accounts/login (portal link only).
- E-invoicing (ZATCA/ETA), accounting features, tax filing.
- Collecting payments from the office's clients on the office's behalf.
- Local payment gateways (Mada, STC Pay, InstaPay, Fawry, Paymob) — no local entity yet.
- Custom domains / full white-label, public API, Zapier, accounting-software integrations.
- Multi-office membership per user.

Payment rails: **Paddle only** for card subscriptions (once the account is approved); manual invoice/activation for design partners; never assume Stripe/PayPal/Lemon Squeezy.

---

## 7. Build Order — Milestones (build one at a time)

> Full checklist with status: `docs/MILESTONES.md`. Product roadmap (Arabic): `docs/PRD.md` §20.
>
> **Working agreement with the user:** implement **one milestone at a time**. When a milestone is finished: run `& $php artisan test` and `& $php vendor/bin/pint --dirty`, tick its checkboxes in `docs/MILESTONES.md`, update its **Status** in the table below to `✅ Done` (with the completion date), report what changed, and **ask the user whether to continue to the next milestone**. Do not start the next milestone until the user confirms.

**Milestone status legend:** `✅ Done` · `🚧 In progress` · `⬜ Not started`

| # | Milestone | Status | Completed | Deliverables | Done when |
|---|---|---|---|---|---|
| **M0** | Foundation (backend core) | ✅ Done | 2026-12-26 | Docs, packages, config (`plans.php`, `portal.php`), migrations, models, factories, enums, actions, policies, FormRequests, ar/en translation files | Migrations run; foundation committed to disk |
| **M1** | App shell + Auth | ✅ Done | 2026-12-26 | Middleware registration; Tailwind theme + Arabic font; layouts + shared Blade components; Fortify auth views (login, register, reset, verify); registration → Office + owner + 14-day trial; locale switch RTL/LTR; dashboard shell with stats + onboarding checklist; office settings + logo; profile & password | Register/login/logout work; Arabic RTL & English LTR; M1 feature tests pass |
| **M2** | Clients & Templates | ✅ Done | 2026-12-26 | Client CRUD + search + counts; delete blocked with open requests; template library + create/edit/duplicate/delete; item editor (7 types, required, options, accepted types, max files, reorder); `TemplatePackSeeder` (Saudi 5, Egypt 5, General 2, bilingual) | Client/template CRUD, tenant isolation, snapshot tests pass |
| **M3** | Requests (office side) | ✅ Done | 2026-12-26 | Requests list + filters + progress; create from template/scratch with item snapshot; request page (items, responses, files, preview/download, ZIP, timeline, reminders); status transitions (send, complete, reopen, archive, cancel, delete) with audit log; share link / copy / WhatsApp `wa.me`; regenerate link | Lifecycle, snapshot, plan limit, ZIP/file auth + logging, cross-office tests pass |
| **M4** | Client Portal (no login) | ✅ Done | 2026-12-27 | Portal middleware (token hash lookup, expired/revoked/unavailable, locale, noindex/no-referrer, rate limits); Livewire mobile-first checklist; private-disk uploads (type/size/count/storage checks, immediate save, remove before submit); text/date/select/number/checkbox answers; submit → confirmation + office notification; portal file download | Token lifecycle, uploads, responses, submit, security header, isolation tests pass |
| **M5** | Reminders & Notifications | ✅ Done | 2026-12-28 | Queued mailables (invitation, reminder, office activity, trial ending); automatic reminders day 3/7/14 stop on completion; manual email reminder with 12h cooldown; `reminders:send` + `billing:notify-trial-ending` commands + scheduler; WhatsApp link builder | Reminder schedule/send/idempotency/throttle tests pass |
| **M6** | Plans, Trial & Billing | ✅ Done | 2026-12-28 | `PlanLimits` helper + enforcement (users, active requests, storage) + upgrade prompts; trial/plan expiry → read-only; billing page (plan, status, usage, plans, manual activation instructions); `office:activate` command. Paddle via Cashier Paddle deferred until account approval | Plan limit, read-only, manual activation tests pass |
| **M7** | Hardening & Launch prep | ✅ Done | 2026-12-28 | Demo seeder (owner + member, 6 clients, 5 requests in all main states, private demo PDFs, portal links, reminders, logs); landing pricing preview + `/pricing`, `/privacy`, `/terms` (refund/cancellation section), `/contact` in ar/en; shared public layout with mobile `<details>` nav, skip link, meta descriptions, footer contact email; full ar/en parity + RTL/accessibility pass; Vite production build; `docs/DEPLOYMENT.md` free-stack launch guide + new `README.md`; GitHub repo pushed | Full suite green (237 tests / 8,909 assertions), Pint clean, `npm run build` exit 0 |

**Progress log (update after every milestone):**

- 2026-12-26 — M0 Foundation: ✅ Done
- 2026-12-26 — M1 App shell + Auth: ✅ Done
- 2026-12-26 — M2 Clients & Templates: ✅ Done (111 tests / 6,174 assertions; Pint clean; `npm run build` ok; 12 system templates / 78 items seeded)
- 2026-12-26 — M3 Requests (office side): ✅ Done (150 tests / 6,769 assertions; Pint clean; `npm run build` ok; request list/filters, create + snapshot, request page with files/preview/ZIP/timeline/reminders, lifecycle actions + audit, share/WhatsApp, link regeneration, PlanLimits enforcement)
- 2026-12-27 — M4 Client Portal (no login): ✅ Done (183 tests / 7,447 assertions; Pint clean; `npm run build` ok; token-scoped portal middleware + security headers + rate limits; mobile-first Livewire checklist with immediate answer/file saves, remove-before-submit, submit → confirmation + office notification; token-scoped file downloads)
- 2026-12-28 — M5 Reminders & Notifications: ✅ Done (201 tests / 7,662 assertions; Pint clean; `npm run build` ok; all four mailables queued after commit with 3 tries + backoff; idempotent due-reminder sending with atomic claim; trial-ending mailable + `reminders:send` / `billing:notify-trial-ending` commands + scheduler; WhatsApp message localized; schedule/sending/idempotency/cooldown/trial/WhatsApp tests)
- 2026-12-28 — M5 follow-up (reminder management): ✅ Done (212 tests / 7,896 assertions; Pint clean; `npm run build` ok; office can add a custom reminder, reschedule or skip a pending reminder from the request page; office-timezone datetime validation + future check; scoped bindings, read-only + non-active guards, activity events, AR/EN keys, RTL table actions; `ReminderManagementTest` 11 tests)
- 2026-12-28 — M6 Plans, Trial & Billing: ✅ Done (228 tests / 8,305 assertions; Pint clean; `npm run build` ok; `offices.plan_ends_at` migration + `Office` plan/trial/expired-plan states; `PlanLimits` `canAddUser`/`percent`/`withinStorage`; read-only enforcement for requests, reminders, clients, templates/items and office settings while reads/downloads/ZIP stay available; billing page at `/app/billing` with status, usage meters, market-currency plan grid and manual `mailto:` subscription flow; `ActivatePlan` action + `office:activate` command with ID/slug/owner-email lookup, months/until period rules and `plan.activated` audit log; subscription-ended vs trial-ended copy in sidebar, dashboard and requests/settings; AR/EN keys; `BillingTest` 9 + `OfficeActivationTest` 7 tests. Paddle via Cashier Paddle remains deferred until Paddle account approval)
- 2026-12-28 — M7 Hardening & Launch prep: ✅ Done (237 tests / 8,909 assertions; Pint clean; `npm run build` exit 0; `view:cache`/`view:clear` ok; dev DB `migrate:fresh --seed` verified; public pages `/pricing`, `/privacy`, `/terms` + `#refunds`, `/contact` with config-driven contact/privacy emails; landing pricing preview + contact strip; `DemoOfficeSeeder` + `DemoSeederTest`; `PublicPagesTest`; `TemplatePackSeederTest` updated; `docs/DEPLOYMENT.md` + `README.md`; git repo initialized and pushed to `https://github.com/mohannadjarad/awraq` private `main`)

---

## 8. Definition of Done

- [ ] Matches a **Must** requirement / user story in `docs/PRD.md`.
- [ ] Migration + model + factory (+ seeder if relevant).
- [ ] Policy + tenant scoping; cross-office isolation test.
- [ ] Validation + **Arabic and English** translations for all new UI strings.
- [ ] RTL and LTR checked (logical Tailwind utilities only).
- [ ] Feature/unit tests added or updated; `& $php artisan test` passes.
- [ ] `& $php vendor/bin/pint --dirty` clean.
- [ ] `.env.example` updated for any new env var; `.env` untouched; no secrets in code.
- [ ] No out-of-scope features, no debug code.
- [ ] PRD/AGENTS updated if scope or architecture changed (scope changes need user approval first).

---

## 9. Agent Workflow

1. Read the relevant sections of `docs/PRD.md` and this file.
2. Inspect existing code before editing; keep surrounding conventions; treat unfamiliar files/changes as user work.
3. Plan small steps; deliver one vertical slice at a time (migration → model → action → UI → tests).
4. Implement with tests and translations in the same change.
5. Run `& $php artisan test` and `& $php vendor/bin/pint --dirty`; fix all failures.
6. Report: what changed, files touched, test output, follow-ups/open questions.

**Never:** overwrite `.env`; commit or print secrets; set `HTTP_PROXY` / `HTTPS_PROXY`; delete user work; install incompatible packages; silently expand scope. If something conflicts with the PRD, stop and ask.

---

## 10. Planned `.env.example` Additions (when implementing)

```dotenv
APP_LOCALE=ar
APP_FALLBACK_LOCALE=en
APP_TIMEZONE=UTC

# Private document storage (local dev disk name; prod uses S3-compatible: AWS_* vars)
PRIVATE_FILESYSTEM_DISK=private

# Mail (prod: Resend/Postmark SMTP or API)
MAIL_MAILER=log

# Portal & uploads (config/portal.php defaults)
PORTAL_LINK_TTL_DAYS=30
MAX_UPLOAD_KB=25600
MAX_FILES_PER_ITEM=10

# Paddle (via Cashier Paddle — confirm exact key names against Cashier's published config)
PADDLE_API_KEY=
PADDLE_CLIENT_SIDE_TOKEN=
PADDLE_WEBHOOK_SECRET=
PADDLE_SANDBOX=true
PADDLE_PRICE_STARTER=
PADDLE_PRICE_PRO=
PADDLE_PRICE_FIRM=
```

---

## 11. Deployment Notes

- **Full free-stack guide: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md)** (GitHub Student Developer Pack domain, Cloudflare DNS + Email Routing + Origin Certificate, Oracle Cloud Always Free or GCP e2-micro, Ubuntu 24.04 + Nginx + PHP 8.4 FPM + PostgreSQL, private `local` disk, systemd `queue:work`, scheduler cron, Brevo/Resend SMTP, daily DB + private-file backups, security and Paddle launch checklists).
- Production is a single small server with database queue/cache/session and private `local` storage; S3-compatible storage (Cloudflare R2 / S3) is optional and not required to launch. Files are never served from the `public` disk.
- Run `php artisan migrate --force` only in production — never the demo seeder. Verify payment/availability from Palestine before relying on Paddle (Paddle payout) or a card-based host.
- Paddle integration (Cashier Paddle) starts only after Paddle approves the live site at `https://<real-domain>`; until then, activate design partners with `office:activate`.

---

## 12. References

- Product PRD: `docs/PRD.md` (Arabic)
- Research: `docs/research-ideas-ar.md`
- Laravel 13 docs: https://laravel.com/docs · Livewire 4: https://livewire.laravel.com/docs · Fortify: https://laravel.com/docs/fortify · Cashier Paddle: https://laravel.com/docs/cashier-paddle · Filament 5: https://filamentphp.com/docs
- Payment rails research: https://getpaidatlas.com/stripe-alternatives/palestine
