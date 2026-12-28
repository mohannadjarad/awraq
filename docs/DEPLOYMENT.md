# Awraq — Free-Stack Deployment & Launch Guide

This guide takes Awraq from the GitHub repository to a live, HTTPS-protected production site using **free plans only** (plus a domain, which can be free for one year through the GitHub Student Developer Pack if you are eligible).

- **Target server:** Ubuntu 24.04 LTS on Oracle Cloud **Always Free** (ARM Ampere A1 preferred; AMD micro works with swap). GCP e2-micro is documented as an alternative.
- **Database:** PostgreSQL 16 (Ubuntu 24.04 default).
- **Web:** Nginx + PHP 8.4 FPM (ondrej PPA).
- **Queue / scheduler / cache / session:** Laravel `database` driver (no Redis needed) + systemd queue worker + one cron entry.
- **Files:** private `local` disk (`storage/app/private`, outside the web root). Local + off-site backups.
- **DNS, TLS, contact email routing:** Cloudflare Free.
- **Transactional email:** Brevo (300/day free) or Resend (3,000/month free) over SMTP.
- **Payments:** Paddle is the planned Merchant of Record and is applied for **after** the site is live. Until approval, activate design partners manually with `php artisan office:activate`.

> **Never** run `php artisan db:seed` / `migrate:fresh --seed` in production. The demo seeder creates accounts with the known password `password`. Production only runs `php artisan migrate --force`.

---

## 0. The zero-cost stack at a glance

| Need | Free option | Notes |
|---|---|---|
| Domain | GitHub Student Developer Pack → Namecheap (1 yr `.me`), Name.com (eligible extensions), or `.TECH` (1 yr) | Student verification required. Renews at normal price after year 1. Otherwise buy a domain (~$10–12/yr). |
| DNS + proxy + TLS | Cloudflare Free (DNS, proxy, Origin Certificate, Email Routing) | Free for any domain; card not required. |
| Server (24/7) | Oracle Cloud Always Free (Ampere A1 ARM or AMD micro) | Card required for identity verification, never charged on Always Free resources. |
| Server (alternative) | GCP Free Tier e2-micro | Card for verification; 1 GB RAM, 30 GB disk, US regions; 1 GB/month egress. |
| Transactional email | Brevo Free (300 emails/day) or Resend Free (3,000/month, 100/day) | Verify your sending domain (SPF/DKIM) in the provider dashboard. |
| Contact inbox | Cloudflare Email Routing | Free forwarding of `hello@`, `privacy@`, `support@` to your personal inbox. |
| Code hosting | GitHub Free (private repo) | `https://github.com/mohannadjarad/awraq`. |
| Backups | Oracle Object Storage Always Free (20 GB) or download to your PC | Optional Cloudflare R2 (10 GB free) requires a card. |
| Payments | Paddle (free to apply; revenue share only) | Apply once the live site and legal pages are ready. Manual activation meanwhile. |
| Invoicing (manual) | Wave (free) or a simple PDF invoice | For design partners paid outside Paddle. |

**What does not work for hosting Laravel:** GitHub Pages (static sites only), and free PaaS tiers that sleep after inactivity or do not allow a long-running queue worker + scheduler. Do not rely on them for production.

---

## 1. Get a free domain with the GitHub Student Developer Pack

1. Sign in to GitHub as **`mohannadjarad`** and open <https://education.github.com/pack> → **Get your pack**.
2. Verify your student status: add your school-issued email, or upload a student ID / enrollment document, and fill in your school name and GitHub billing email. Approval usually takes a few days.
3. After approval, open the offers page and claim a domain partner offer:
   - **Namecheap** — free `.me` registration for 1 year (A records/DNS editable).
   - **Name.com** — free domain for 1 year across eligible extensions.
   - **.TECH** — free `.tech` domain for 1 year.
4. Follow the partner link to claim the coupon and register the domain with **real registrant details** (ICANN requires accurate contact data).
5. **Caveats**
   - Free is for the first year only; renewals are regular price. Set a calendar reminder before the expiry date.
   - GitHub Pages cannot host Laravel — use the Student Pack for the domain (or Heroku/Azure credits if you have a card; note the Heroku student credit, $13/month for 24 months, requires a card on file).
   - DigitalOcean's student credit offer ended on 31 July 2026. Offers change — verify on the pack page when claiming.
   - **Azure for Students** ($100 credit, no card, student verification) is another possible host; VM sizes and regions vary.

If you are not eligible for the pack, buy a `.com` from any registrar (~$10–12/yr) — it is the only unavoidable cost of launching.

---

## 2. Create the free server (Oracle Cloud Always Free)

1. Sign up at <https://www.oracle.com/cloud/free/> and choose a home region close to your users (for Saudi Arabia / Egypt: Jeddah, Riyadh, Dubai, or Frankfurt cannot be changed later).
2. **Compute → Instances → Create instance**
   - Image: **Ubuntu 24.04** (Canonical).
   - Shape: **VM.Standard.A1.Flex** (Ampere ARM, Always Free up to 4 OCPU / 24 GB RAM — availability varies by region) or **VM.Standard.E2.1.Micro** (AMD, Always Free).
   - Add your SSH public key.
   - Boot volume: default (Always Free includes 200 GB total block storage).
3. After the instance is running, note its **public IP**.
4. In the VCN **Security List** add ingress rules:
   - TCP 80 from `0.0.0.0/0`
   - TCP 443 from `0.0.0.0/0`
   - keep TCP 22 limited to your own IP if possible.
5. SSH in (`ssh ubuntu@SERVER_IP`) and open the OS firewall too — Oracle Ubuntu images ship with iptables rules that reject new ports:

```bash
sudo iptables -L INPUT --line-numbers         # find the REJECT rule's line number
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT
sudo apt-get update && sudo apt-get install -y iptables-persistent
sudo netfilter-persistent save
```

(If `-I INPUT 6` puts the rules after the REJECT rule on your image, insert before it using the line number shown by the first command.)

6. On a 1 GB RAM shape add swap before installing anything:

```bash
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile
sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

> Always Free compute is subject to Oracle's idle-reclamation policy and capacity limits. Keep local backups (section 8), and note that a micro instance can be reclaimed if it sits idle for a long period. GCP e2-micro (steps are almost identical after SSH) is a good fallback.

### Alternative: GCP Free Tier e2-micro

Create an `e2-micro` instance in `us-west1`, `us-central1`, or `us-east1` with Ubuntu 24.04 and a 30 GB standard persistent disk; allow HTTP/HTTPS in the VPC firewall; the rest of this guide is unchanged.

---

## 3. Connect the domain through Cloudflare

1. Create a free Cloudflare account → **Add a site** → enter the domain from section 1 → choose the **Free** plan.
2. At your registrar, replace the nameservers with the two Cloudflare nameservers shown. Wait until Cloudflare reports the zone as active.
3. In **DNS → Records**:
   - `A` `@` → `SERVER_IP` — **Proxied** (orange cloud).
   - `CNAME` `www` → `yourdomain.com` — **Proxied**.
4. In **SSL/TLS → Overview**: set the encryption mode to **Full (strict)** (never Flexible).
5. In **SSL/TLS → Edge Certificates**: enable **Always Use HTTPS** and **Automatic HTTPS Rewrites**.
6. In **SSL/TLS → Origin Server → Create Certificate**: keep `yourdomain.com` and `*.yourdomain.com`, RSA 2048, 15-year validity. Copy the certificate and key to the server:

```bash
sudo mkdir -p /etc/ssl/cloudflare
# paste the certificate into /etc/ssl/cloudflare/origin.pem and the key into /etc/ssl/cloudflare/origin.key
sudo chmod 644 /etc/ssl/cloudflare/origin.pem
sudo chmod 600 /etc/ssl/cloudflare/origin.key
```

(If you prefer Let's Encrypt instead of the Cloudflare Origin Certificate, set the DNS records to **DNS only** during issuance, install `certbot` + `python3-certbot-nginx`, run `sudo certbot --nginx -d yourdomain.com -d www.yourdomain.com`, then you may re-enable the proxy.)

7. **Email Routing** (DNS → Email → Email Routing): enable it, add your personal inbox as a destination and verify it, then create routes:
   - `hello@yourdomain.com` → your inbox (general / billing)
   - `privacy@yourdomain.com` → your inbox (privacy requests)
   - optionally a catch-all → your inbox.
   Cloudflare adds the required MX/SPF records automatically.

---

## 4. Install the server stack

```bash
# 1. Base packages + PHP 8.4 (ondrej PPA)
sudo apt-get update && sudo apt-get upgrade -y
sudo apt-get install -y software-properties-common ca-certificates curl git unzip acl
sudo add-apt-repository -y ppa:ondrej/php
sudo apt-get update
sudo apt-get install -y nginx postgresql \
  php8.4-fpm php8.4-cli php8.4-pgsql php8.4-sqlite3 php8.4-mbstring php8.4-xml \
  php8.4-curl php8.4-zip php8.4-intl php8.4-bcmath php8.4-gd

# 2. Composer (installed with PHP 8.4)
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
php8.4 /tmp/composer-setup.php --install-dir=/tmp --filename=composer
sudo mv /tmp/composer /usr/local/bin/composer && sudo chmod +x /usr/local/bin/composer

# 3. Node.js 22 LTS (needed to run `npm run build`; Vite 8 requires Node 20.19+ / 22.12+)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt-get install -y nodejs
node -v && npm -v
```

PHP-FPM + OPcache limits for 25 MB client uploads:

```bash
sudo tee /etc/php/8.4/fpm/conf.d/99-awraq.ini > /dev/null <<'EOF'
upload_max_filesize = 30M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 120
expose_php = Off
EOF
sudo systemctl restart php8.4-fpm
```

Create the database and user (use a long random password and keep it in a password manager):

```bash
sudo -u postgres psql <<'SQL'
CREATE USER awraq WITH PASSWORD 'CHANGE_ME_LONG_RANDOM_PASSWORD';
CREATE DATABASE awraq OWNER awraq ENCODING 'UTF8' TEMPLATE template0;
SQL
```

Harden SSH (after confirming key-based login works): edit `/etc/ssh/sshd_config` → `PasswordAuthentication no`, `PermitRootLogin no`, then `sudo systemctl restart ssh`. Enable automatic security updates: `sudo apt-get install -y unattended-upgrades`.

---

## 5. Deploy the application

The repository is private, so give the server read-only access with a **GitHub Deploy Key**:

```bash
ssh-keygen -t ed25519 -C "awraq-server" -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub
```

GitHub → repository **Settings → Deploy keys → Add deploy key** → paste the public key (leave "Allow write access" off). Then:

```bash
sudo mkdir -p /var/www/awraq
sudo chown ubuntu:www-data /var/www/awraq
git clone git@github.com:mohannadjarad/awraq.git /var/www/awraq
cd /var/www/awraq

composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
```

Create the production `.env` (do this in a local editor or with `nano .env`; never commit it):

```dotenv
APP_NAME=Awraq
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://yourdomain.com

APP_LOCALE=ar
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=ar_SA

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=awraq
DB_USERNAME=awraq
DB_PASSWORD=CHANGE_ME_LONG_RANDOM_PASSWORD

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_SECURE_COOKIE=true

FILESYSTEM_DISK=local
PRIVATE_FILESYSTEM_DISK=local
PORTAL_LINK_TTL_DAYS=30
MAX_UPLOAD_KB=25600
MAX_FILES_PER_ITEM=10
QUEUE_CONNECTION=database
CACHE_STORE=database

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=465
MAIL_USERNAME=CHANGE_ME
MAIL_PASSWORD=CHANGE_ME
MAIL_FROM_ADDRESS="no-reply@yourdomain.com"
MAIL_FROM_NAME="${APP_NAME}"

BILLING_CONTACT_EMAIL=hello@yourdomain.com
```

> `BILLING_CONTACT_EMAIL` controls the footer/contact/pricing/billing address **and** the legal pages derive the privacy address from it (`privacy@yourdomain.com`). `MAIL_FROM_ADDRESS` must be on a domain verified in Brevo/Resend.
>
> **Back up `APP_KEY`** in your password manager. It encrypts stored portal links; if it is lost, existing portal links can no longer be re-displayed (you would send fresh links).

Generate the key, migrate, and cache:

```bash
php8.4 artisan key:generate --force
php8.4 artisan migrate --force
php8.4 artisan config:cache
php8.4 artisan route:cache
php8.4 artisan view:cache
```

Do **not** run the demo seeder in production. The app starts empty; visitors create their own office from `/register` and receive the 14-day Pro trial.

Permissions (web server must write only to `storage` and `bootstrap/cache`):

```bash
sudo chown -R ubuntu:www-data /var/www/awraq
sudo chmod -R ug+rwX /var/www/awraq
sudo chmod -R 775 /var/www/awraq/storage /var/www/awraq/bootstrap/cache
```

---

## 6. Configure Nginx

First, make Nginx see real visitor IPs behind Cloudflare (important so the portal rate limits apply per client, not per Cloudflare IP):

```bash
{
  echo "# Cloudflare real IP ranges - regenerate if Cloudflare changes them"
  curl -fsS https://www.cloudflare.com/ips-v4 | sed 's/^/set_real_ip_from /; s/$/;/'
  curl -fsS https://www.cloudflare.com/ips-v6 | sed 's/^/set_real_ip_from /; s/$/;/'
  echo "real_ip_header CF-Connecting-IP;"
} | sudo tee /etc/nginx/conf.d/cloudflare-realip.conf > /dev/null
```

Create `/etc/nginx/sites-available/awraq` (replace `yourdomain.com`):

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name yourdomain.com www.yourdomain.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name yourdomain.com www.yourdomain.com;

    root /var/www/awraq/public;
    index index.php;
    charset utf-8;
    client_max_body_size 64m;
    server_tokens off;

    ssl_certificate     /etc/ssl/cloudflare/origin.pem;
    ssl_certificate_key /etc/ssl/cloudflare/origin.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Strict-Transport-Security "max-age=31536000" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_read_timeout 120s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Enable it and reload:

```bash
sudo ln -sf /etc/nginx/sites-available/awraq /etc/nginx/sites-enabled/awraq
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

If `nginx -t` reports `unknown directive "set_real_ip_from"`, your Nginx build lacks the realip module; remove `/etc/nginx/conf.d/cloudflare-realip.conf` and reload (the site still works, but portal rate limits will then be shared per Cloudflare edge IP).

Open `https://yourdomain.com` — the Arabic landing page should load. `https://yourdomain.com/up` is the health endpoint (returns HTTP 200).

### Document root safety

- Client documents live in `/var/www/awraq/storage/app/private`, outside `public/`. Do not create a `public/storage` symlink and never move documents to the `public` disk.
- Nginx's `root` is `/var/www/awraq/public`; `.env`, `storage`, and `vendor` are not reachable over HTTP.

---

## 7. Queue worker and scheduler

All invitation, reminder, office-activity and trial-ending emails are queued in the `jobs` table, so a worker must run continuously; automatic reminders and trial notices rely on the scheduler.

**Queue worker (systemd)** — `/etc/systemd/system/awraq-queue.service`:

```ini
[Unit]
Description=Awraq queue worker
After=network.target postgresql.service

[Service]
User=www-data
Group=www-data
Restart=always
RestartSec=5
WorkingDirectory=/var/www/awraq
ExecStart=/usr/bin/php8.4 artisan queue:work --sleep=3 --tries=3 --backoff=60 --max-time=3600

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now awraq-queue
sudo systemctl status awraq-queue --no-pager
```

**Scheduler (cron)** — add one entry for `www-data` (`sudo crontab -u www-data -e`):

```cron
* * * * * cd /var/www/awraq && /usr/bin/php8.4 artisan schedule:run >> /dev/null 2>&1
```

Verify:

```bash
sudo -u www-data php8.4 /var/www/awraq/artisan schedule:list
# reminders:send .............. every 15 minutes (without overlapping)
# billing:notify-trial-ending .. hourly (without overlapping)
```

Manual test: `sudo -u www-data php8.4 /var/www/awraq/artisan reminders:send`.

---

## 8. Email: sending domain + contact inbox

1. Pick one provider and create a free account: **Brevo** (<https://www.brevo.com>, 300 emails/day) or **Resend** (<https://resend.com>, 3,000 emails/month, 100/day).
2. Add and verify your sending domain (e.g. `yourdomain.com` or a subdomain like `mail.yourdomain.com`) and add the DNS records the provider gives you (SPF, DKIM, and DMARC if offered). In Cloudflare DNS, set these records to **DNS only** (grey cloud).
3. Copy the SMTP credentials into `.env`:

| Provider | `MAIL_HOST` | `MAIL_PORT` | `MAIL_SCHEME` | `MAIL_USERNAME` | `MAIL_PASSWORD` |
|---|---|---|---|---|---|
| Brevo | `smtp-relay.brevo.com` | `465` | `smtps` | your Brevo SMTP login | your SMTP key |
| Resend | `smtp.resend.com` | `465` | `smtps` | `resend` | your API key |

4. Set `MAIL_FROM_ADDRESS` to an address on the verified domain (e.g. `no-reply@yourdomain.com`).
5. Re-cache config and send a test:

```bash
cd /var/www/awraq
php8.4 artisan config:cache
sudo systemctl restart awraq-queue
sudo -u www-data php8.4 artisan tinker --execute="Mail::raw('Awraq test', fn(\$m) => \$m->to('your-personal@email.com')->subject('Awraq mail test'));"
```

6. Confirm that `hello@yourdomain.com` and `privacy@yourdomain.com` (Cloudflare Email Routing, section 3) actually arrive in your inbox, and that the footer/contact/pricing/legal pages show them.

If mail fails, check `storage/logs/laravel.log` and `sudo journalctl -u awraq-queue -n 100 --no-pager`.

---

## 9. Backups

Back up **both** the database and the private document files every day; keep 14 days locally and copy at least the latest dump off the server (your PC, Oracle Object Storage Always Free 20 GB, or Cloudflare R2 — R2 requires a card).

Create `/usr/local/sbin/awraq-backup`:

```bash
#!/usr/bin/env bash
set -euo pipefail
STAMP="$(date -u +%Y%m%d-%H%M%S)"
DIR=/var/backups/awraq
mkdir -p "$DIR"
chmod 700 "$DIR"

# Database (custom format, compressed)
sudo -u postgres pg_dump -Fc awraq > "$DIR/awraq-db-$STAMP.dump"

# Private client documents only (never web-accessible)
tar -C /var/www/awraq -czf "$DIR/awraq-files-$STAMP.tar.gz" storage/app/private

# Keep 14 days
find "$DIR" -type f -mtime +14 -delete
```

```bash
sudo chmod 700 /usr/local/sbin/awraq-backup
sudo /usr/local/sbin/awraq-backup
sudo crontab -e
# add:
30 2 * * * /usr/local/sbin/awraq-backup >> /var/log/awraq-backup.log 2>&1
```

Off-site copy (do this from your own computer at least weekly):

```bash
scp ubuntu@SERVER_IP:/var/backups/awraq/awraq-db-*.dump  ./awraq-backups/
scp ubuntu@SERVER_IP:/var/backups/awraq/awraq-files-*.tar.gz ./awraq-backups/
```

Also store `.env` (it contains `APP_KEY` and the DB/app passwords) in a password manager — never in the same folder as the database dump.

**Restore drill** (run it once so you know it works):

```bash
cd /var/www/awraq
sudo systemctl stop awraq-queue
sudo -u postgres dropdb --if-exists awraq
sudo -u postgres createdb -O awraq awraq
sudo -u postgres pg_restore --no-owner -d awraq /var/backups/awraq/awraq-db-YYYYMMDD-HHMMSS.dump
tar -C /var/www/awraq -xzf /var/backups/awraq/awraq-files-YYYYMMDD-HHMMSS.tar.gz
sudo chown -R ubuntu:www-data /var/www/awraq/storage
sudo systemctl start awraq-queue
```

---

## 10. Launch checklist

**Security**

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://yourdomain.com`, `SESSION_SECURE_COOKIE=true`.
- [ ] Cloudflare SSL/TLS mode **Full (strict)**; HTTP redirects to HTTPS; Origin Certificate (or Let's Encrypt) valid.
- [ ] SSH: key-only login, root login disabled, port 22 limited to your IP if possible; OS security updates enabled (`unattended-upgrades`).
- [ ] Oracle VCN Security List and host firewall expose only 22, 80, 443.
- [ ] `.env` is not committed, not web-accessible, and `storage/app/private` is never under `public/`.
- [ ] PostgreSQL listens only on `127.0.0.1` with a strong password (default on Ubuntu).
- [ ] Demo seeder **not** run in production; no `@awraq.test` users exist (`php8.4 artisan tinker --execute="echo App\\Models\\User::count();"` → 0 on a fresh launch).
- [ ] `APP_KEY` and database/files backups stored safely; restore drill passed.

**Function**

- [ ] `/`, `/pricing`, `/privacy`, `/terms`, `/contact` load in Arabic (RTL) and English (LTR) with real contact emails.
- [ ] Register a test office at `/register` → lands on the dashboard on a 14-day Pro trial.
- [ ] Create a client and a request from a template → send it → the invitation email arrives → the portal link opens in a private window and accepts a file upload → the request completes and the office gets the "submitted" email.
- [ ] `/locale/en` switcher works; `/terms#refunds` scrolls to the refund section.
- [ ] `reminders:send` and `billing:notify-trial-ending` run via cron (`schedule:list`, check logs after 15 minutes).
- [ ] Queue worker is active (`systemctl status awraq-queue`) and `jobs` drains.
- [ ] A manual backup file appears in `/var/backups/awraq` and was copied off-site.
- [ ] `/up` returns 200.

**Optional, free uptime check:** Cloudflare Health Checks are paid; use a free external monitor (e.g. UptimeRobot free plan) pointed at `https://yourdomain.com/up`.

---

## 11. Updating the live app

```bash
cd /var/www/awraq
git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
php8.4 artisan migrate --force
php8.4 artisan config:cache
php8.4 artisan route:cache
php8.4 artisan view:cache
php8.4 artisan queue:restart          # tells workers to exit and be restarted by systemd
sudo systemctl reload php8.4-fpm
```

Run the backup before every deploy. Rollback: check out the previous commit, reinstall composer/npm dependencies, re-run the caches; restore the database dump only if the release included a destructive migration.

---

## 12. Going live with payments

### Design partners first (no payment gateway needed)

While Paddle is pending, you can onboard offices and activate their plan manually:

```bash
cd /var/www/awraq
php8.4 artisan office:activate owner@their-office.com --plan=pro --months=1
# or: --plan=firm --until=2027-03-31   (end of that day in the office's timezone)
```

The billing page (`/app/billing`) shows your `BILLING_CONTACT_EMAIL` as the address for manual subscription requests and invoices.

### Paddle (after the site is live)

The Paddle application is free (they take a revenue share per transaction). Apply **only when the live site is ready**, and submit `https://yourdomain.com` (the landing root — not `/app`, not a tunnel, not a `.test` or free-subdomain URL).

Checklist before applying:

- [ ] Landing, `/pricing`, `/privacy`, `/terms` (with the cancellation & refunds section) and `/contact` are live on the real domain, with your real `hello@` and `privacy@` addresses working.
- [ ] Business details are truthful and complete; verify that Paddle supports your seller country and payout method (for a Gaza-based founder, confirm this with Paddle support before relying on it).
- [ ] Domain has been active for a reasonable period and shows a real product, not a placeholder.
- [ ] Pricing shown on the site matches the prices you configure in Paddle (Awraq's reference prices are in `config/plans.php`: USD / SAR / EGP per plan).

After approval, integrating Paddle belongs to a follow-up milestone (install `laravel/cashier-paddle`, map Starter/Pro/Firm to Paddle prices, webhook to activate/extend `Office` plans, replace manual activation instructions on the billing page). That package is **not installed yet**.

---

## 13. Troubleshooting

| Symptom | Check |
|---|---|
| 502 Bad Gateway | `sudo systemctl status php8.4-fpm`; confirm `fastcgi_pass` socket path matches `ls /run/php/`. |
| 403 / blank page | Nginx `root` must be `/var/www/awraq/public`; check `storage/logs/laravel.log` and `bootstrap/cache` permissions. |
| 419 Page Expired | Session/cookie mismatch: confirm `APP_URL`, `SESSION_SECURE_COOKIE=true`, HTTPS, and `CACHE_STORE=database`; run `php artisan config:cache`. |
| Emails not arriving | `systemctl status awraq-queue`, `journalctl -u awraq-queue`, provider logs, domain SPF/DKIM verified, `MAIL_FROM_ADDRESS` on the verified domain. |
| Uploads fail near 25 MB | PHP-FPM ini (`upload_max_filesize`, `post_max_size`), Nginx `client_max_body_size`, and Cloudflare's 100 MB request limit. |
| Reminders never send | Cron entry for `www-data`, `php8.4 artisan schedule:list`, `storage/logs/laravel.log`; run `reminders:send` manually. |
| CSS/JS missing | You skipped `npm ci && npm run build` after deploy; `public/build` is not committed. |
| Portal links stop opening after redeploy | `APP_KEY` changed or `.env` was replaced — restore the original `APP_KEY` from your password manager. |
