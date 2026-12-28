# Awraq — Milestone Tracker

> Product scope: `docs/PRD.md` · Engineering rules: `AGENTS.md`
> **Working agreement:** build one milestone at a time. At the end of each milestone: run tests + Pint, report what changed, and **wait for the user's approval before starting the next milestone**.

## Status legend

- [x] Done
- [ ] Not started
- [ ] In progress

---

## M0 — Foundation (backend core)

- [x] Product docs (`docs/PRD.md`, `AGENTS.md`, `docs/research-ideas-ar.md`)
- [x] Packages installed: `livewire/livewire` ^4.4, `laravel/fortify` ^1.45
- [x] Config: `config/plans.php`, `config/portal.php`, `.env.example` keys, Fortify features (registration, reset passwords, email verification, profile/password updates)
- [x] Migrations: offices, users extension, clients, templates, template_items, requests, request_items, portal_links, uploaded_files, reminders, activity_logs
- [x] Models + factories + tenancy trait `BelongsToOffice`
- [x] Enums: UserRole, Market, RequestStatus, ItemType, ReminderType, ReminderStatus, ActivityEvent
- [x] Actions: CreateRequest, SendRequest, CompleteRequest, ReopenRequest, ArchiveRequest, CancelRequest, GeneratePortalLink, ScheduleReminders, SendDueReminders, SendManualReminder, BuildRequestZip, LogActivity
- [x] Policies + FormRequests (clients, requests, office settings, add item)
- [x] Translations: `lang/ar` + `lang/en` (`app.php`, auth, passwords, pagination, validation)

## M1 — App shell + Auth

- [x] Middleware registration (`SetLocale`, `office` alias) + `FortifyServiceProvider` bindings (`bootstrap/providers.php`)
- [x] Vite/Tailwind theme with Arabic font (Cairo, switched from IBM Plex Sans Arabic) + brand colors
- [x] Layouts + shared Blade components (app, guest, public, button, input, select, textarea, checkbox, badge, alert, progress, empty-state, brand, locale-switch, nav-link, settings-tabs)
- [x] Fortify auth views: login, register, forgot password, reset password, verify email
- [x] Registration creates Office + owner + 14-day trial
- [x] Locale switch (ar/en) with RTL/LTR
- [x] Dashboard shell with stats + onboarding checklist
- [x] Office settings (name, country, language, timezone, brand color, logo) + public logo route
- [x] Profile & password settings
- [x] Tests: Auth, Locale + translation parity, Dashboard, Office settings, Profile, Landing

## M2 — Clients & Templates

- [x] Clients CRUD + search + request counts; delete blocked with open requests
- [x] Template library (system + office templates), create/edit/delete/duplicate
- [x] Template item editor (all 7 item types, required, options, accepted types, max files, reorder)
- [x] `TemplatePackSeeder`: Saudi (5), Egypt (5), General (2) with bilingual fields
- [x] Tests: client CRUD/isolation, template CRUD/isolation, item types, snapshot isolation

## M3 — Requests (office side)

- [x] Requests list with filters (status, client, due) + progress bars
- [x] Create request from template or scratch, snapshot items in request locale
- [x] Request page: details, items/responses/files, preview/download, ZIP, timeline, reminders
- [x] Status transitions: send, complete, reopen, archive, cancel, delete (with audit log)
- [x] Share: copy portal link, email on send, WhatsApp `wa.me` reminder
- [x] Regenerate portal link (old link invalid)
- [x] Tests: lifecycle, snapshot, plan limit, ZIP/file authorization + logging, cross-office isolation

## M4 — Client Portal (no login)

- [x] Portal middleware: token lookup by hash, expiry/revoked/unavailable pages, locale, noindex/no-referrer headers, rate limits
- [x] Livewire mobile-first checklist: progress, per-item status, office branding
- [x] Uploads on private disk (type/size/count validation, storage limit, immediate save, remove before submit)
- [x] Text/textarea/date/select/number/checkbox answers with validation + auto-save
- [x] Submit when required items complete → confirmation screen + office notification
- [x] Portal file download (token-scoped) + activity logging
- [x] Tests: token lifecycle, uploads, responses, submit, security headers, isolation

## M5 — Reminders & Notifications

- [x] Queued mailables: invitation, reminder, office activity, trial ending
- [x] Automatic reminders day 3 / 7 / 14, stop on completion
- [x] Manual email reminder with 12h cooldown
- [x] `reminders:send` + `billing:notify-trial-ending` commands + scheduler
- [x] Tests: schedule, sending, idempotency, throttle, WhatsApp link

## M6 — Plans, Trial & Billing

- [x] `PlanLimits` helper (users, active requests, storage) + enforcement + upgrade prompts
- [x] Trial expiry → read-only mode (data retained, downloads allowed)
- [x] Billing page: current plan, status, usage, plans, manual activation instructions
- [x] `office:activate` manual activation command (design partners)
- [ ] Paddle via Cashier Paddle — deferred until Paddle account approval (not started; manual activation covers design partners)
- [x] Tests: limits, read-only, manual activation

## M7 — Hardening & Launch prep

- [x] Demo seeder (`migrate:fresh --seed`) with Saudi demo office: `DemoOfficeSeeder` (owner + member, 6 clients, 1 office template copy, 5 requests in every main state, 7 demo PDFs on the private disk, portal links, reminders, activity logs; idempotent, mailer faked)
- [x] Landing, pricing, privacy, terms and contact pages (ar/en) with shared public header/footer, mobile `<details>` nav, skip link, meta descriptions, pricing preview, refunds section (`/terms#refunds`) and config-driven contact emails
- [x] Full ar/en parity + RTL QA at 360px, accessibility pass (logical Tailwind utilities only, labels/semantic headings/current-page states, Blade view cache renders)
- [x] Vite production build (`npm run build` exit 0)
- [x] Deployment docs (`docs/DEPLOYMENT.md`: free stack — GitHub Student Pack domain, Cloudflare DNS/Email Routing, Oracle Cloud Always Free/GCP, Nginx + PHP 8.4 FPM, PostgreSQL, systemd queue worker, scheduler cron, Brevo/Resend SMTP, backups, security + Paddle checklist) and new `README.md`
- [x] Full test suite green (237 tests / 8,909 assertions), Pint clean, `php artisan view:cache` / `view:clear` ok
- [x] Git repository initialized, committed and pushed to GitHub (`https://github.com/mohannadjarad/awraq`, private `main`)
