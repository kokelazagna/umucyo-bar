# Server setup guide (2026-12-18, performance settings 2026-12-21)

Status: **guide only; nothing is installed.** For F8 option B (D-139): one Linux server runs **only the new app** on a new
database. The old app and `bar_management_db` stay on the laptop as the archive. **The owner runs every command on the server**
(`CLAUDE.md` §15); Claude prepares and reviews. General target and costs: `DEPLOYMENT_PLAN.md` §1.

Placeholders: `<domain>` (for example `app.example.rw`), `<db-password>`, `<you>` (your login on the server). Never paste a real
password, key or `.env` into a chat, a ticket or Git.

## 0. Before you start

| Need | Notes |
|---|---|
| A server | Ubuntu 24.04 LTS, 2 vCPU, 4 GB RAM, 50 GB SSD. **Where:** Rwanda, or abroad with the certificate the data law asks for (`docs/legal/README.md`) |
| A domain | An `A` record for `<domain>` pointing to the server's address |
| SSH key | On your computer: `ssh-keygen -t ed25519`. Give the public key to the provider when you create the server |
| A safe place | A password manager or a sealed paper copy, for `APP_KEY`, the database password and the backup key (§8) |
| A second backup place | Object storage (any S3-compatible service) or another server, in a place the law allows |
| Code change | Done (D-141): `DB_SERVER_DATABASE` names the one server database the setup commands may build; `bar_management_db` stays refused |

## 1. First login and safety (about 15 minutes)

```bash
ssh root@<server-address>
adduser <you> && usermod -aG sudo <you>
rsync --archive --chown=<you>:<you> ~/.ssh /home/<you>     # your key works for the new user
timedatectl set-timezone Africa/Kigali
apt update && apt -y upgrade && apt -y install ufw unattended-upgrades fail2ban git unzip curl
ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443/tcp && ufw --force enable
```

A small reserve on the disk, so a short peak in memory does not stop the database:

```bash
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
```

Then in `/etc/ssh/sshd_config`: `PermitRootLogin no` and `PasswordAuthentication no`; `systemctl restart ssh`. **Open a second
window and check that `ssh <you>@<server-address>` works before closing the first.** From now on, log in as `<you>` and use `sudo`.

## 2. Software

```bash
sudo add-apt-repository -y ppa:ondrej/php && sudo apt update
sudo apt -y install nginx php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip \
     php8.4-bcmath php8.4-intl php8.4-gd php8.4-opcache
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt -y install nodejs
```

**MariaDB 10.11** (the Ubuntu 24.04 package is 10.11): `sudo apt -y install mariadb-server mariadb-client`, then
`sudo mariadb-secure-installation` (no anonymous users, no remote root, remove the test database).

`/etc/mysql/mariadb.conf.d/60-umucyo.cnf`:

```ini
[mysqld]
bind-address      = 127.0.0.1
port              = 3306
default_time_zone = '+02:00'
sql_mode          = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'
character-set-server = utf8mb4
collation-server     = utf8mb4_unicode_ci
innodb_buffer_pool_size = 1G         # for a 4 GB server; 2G on 8 GB. The default is 128M
innodb_flush_log_at_trx_commit = 1   # every sale is on the disk before the cashier sees it: never change this
slow_query_log    = 1
slow_query_log_file = /var/log/mysql/mariadb-slow.log
long_query_time   = 1
```

`sudo systemctl restart mariadb`. The time zone and SQL mode are the ones the app is tested with (D-014, `DEPLOYMENT_PLAN.md` §7).

PHP (`/etc/php/8.4/fpm/conf.d/90-umucyo.ini` and the same in `cli/conf.d/`):

```ini
date.timezone = Africa/Kigali
memory_limit = 256M
expose_php = Off
opcache.enable = 1
opcache.validate_timestamps = 0      # new code counts only after "systemctl reload php8.4-fpm" (§10)
opcache.memory_consumption = 128
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 20000
```

How many requests PHP answers at the same time (`/etc/php/8.4/fpm/pool.d/zz-umucyo.conf`; the default is only 5):

```ini
[www]
pm = dynamic
pm.max_children = 16
pm.start_servers = 4
pm.min_spare_servers = 4
pm.max_spare_servers = 8
pm.max_requests = 500
```

`sudo php-fpm8.4 -t && sudo systemctl restart php8.4-fpm`.

**Where the 4 GB go** (estimate): database about 1.3 GB, PHP at most about 1 GB (16 × 60 MB), system and Nginx about 0.5 GB, the rest for the disk
cache and peaks. Raise `pm.max_children` only together with the server's memory.

## 3. Database and its user

```bash
sudo mariadb -e "CREATE DATABASE umucyo_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'umucyo'@'localhost' IDENTIFIED BY '<db-password>';
  GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, LOCK TABLES ON umucyo_prod.* TO 'umucyo'@'localhost';"
```

The app user can change only `umucyo_prod`. It has no `DROP` and no right on other databases.

## 4. The app

```bash
sudo mkdir -p /srv/umucyo && sudo chown <you>:www-data /srv/umucyo
git clone https://github.com/kokelazagna/umucyo-bar.git /srv/umucyo/repo
cd /srv/umucyo/repo && git checkout <approved-commit>
cd platform
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # also writes public/sw.js for offline use
cp .env.example .env && php artisan key:generate
sudo chown -R <you>:www-data storage bootstrap/cache && sudo chmod -R ug+rwX storage bootstrap/cache
chmod 640 .env
```

`.env` (change these lines and leave the rest as in `.env.example`; `DB_SERVER_DATABASE`, `SESSION_SECURE_COOKIE` and
`SANCTUM_STATEFUL_DOMAINS` are not in that file, so add them):

```ini
APP_NAME="ServeGrid"               # also names the session cookie: set it once, before the first sign-in
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<domain>
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=umucyo_prod
DB_USERNAME=umucyo
DB_PASSWORD=<db-password>
DB_SERVER_DATABASE=umucyo_prod     # the only database migrate and the setup commands may build here (D-141)
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=<domain>
MAIL_MAILER=log                  # until the e-mail account exists (O22)
BILLING_SELLER_NAME="CodeBridge Academy"   # registered name (D-143); address, phone and TIN: console, Settings
LOG_LEVEL=warning
```

`LANDING_PAGE` and `LANDING_REGISTRATION` stay unset (off): the public page and self sign-up open only after the legal texts and
e-mail (`REMAINING_WORK` step 8).

**Copy `APP_KEY` from `.env` to the safe place now** (O33). Losing it breaks the sessions and the authenticator codes.

## 5. Build the database (F8 plan §3, step 5; on the day)

```bash
# database/server_start.sql comes with the code: 31 empty tables, the four base roles, the record of migrations 001-003
mariadb -u umucyo -p umucyo_prod < /srv/umucyo/repo/database/server_start.sql
php artisan umucyo:adopt-baseline --database=mariadb
php artisan migrate --force      # the 13 Laravel migrations
php artisan umucyo:platform-admin:create
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Check: 48 tables, `migrations` holds 14 rows (the baseline and 13 more), 5 roles, `SELECT @@global.time_zone, NOW(), UTC_TIMESTAMP();` shows `+02:00` and two
hours' difference. Never run `migrate:fresh`, `db:wipe` or seeders here (the app refuses them).

**Then, in this order** (found in the rehearsal of 2026-12-21, `docs/reports/F8_CUTOVER_PLAN.md` §8):

1. The bar, its details, staff, areas, tables and each waiter's tables.
2. Products with units and prices.
3. **Opening stock as a purchase** from a supplier named "Opening stock", with the real cost of each product, paid in full by
   bank, then confirmed. Never as a stock adjustment: on a new product that has cost 0, and every profit would be too high.
4. Only now the staff sign in on their devices. A device keeps the product list for up to 15 minutes; one that signed in before
   the stock was entered shows "out of stock" when the internet is cut.

## 6. Nginx and HTTPS

`/etc/nginx/sites-available/umucyo`:

```nginx
server {
    listen 80;
    server_name <domain>;
    root /srv/umucyo/repo/platform/public;
    index index.php;
    client_max_body_size 10m;

    gzip on;
    gzip_vary on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_types text/css text/javascript application/javascript application/json application/manifest+json image/svg+xml;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    # The build puts a new name on every changed file, so devices may keep these for a year.
    location ^~ /build/ {
        add_header Cache-Control "public, max-age=31536000, immutable";
        add_header X-Content-Type-Options nosniff;
        try_files $uri =404;
    }
    location = /sw.js { add_header Cache-Control "no-cache"; try_files $uri =404; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/umucyo /etc/nginx/sites-enabled/ && sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo apt -y install certbot python3-certbot-nginx && sudo certbot --nginx -d <domain> --redirect
sudo sed -i 's/listen 443 ssl;/listen 443 ssl http2;/' /etc/nginx/sites-available/umucyo    # many files over one connection
sudo nginx -t && sudo systemctl reload nginx
```

Never add caching for `/api/` or the pages: they hold money, stock and one bar's data.

Only `platform/public` is served: `.env`, the code, `storage` and the old app are never reachable. The service worker must stay
uncached so a new version reaches the devices.

## 7. Scheduled tasks

`crontab -e` as `<you>`:

```cron
* * * * * cd /srv/umucyo/repo/platform && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * /srv/umucyo/backup.sh >> /srv/umucyo/backup.log 2>&1
```

The scheduler runs `umucyo:billing:mark-overdue` daily at 06:00 (Kigali).

## 8. Backups (encrypted, off the server)

1. On your own computer, make a backup key: `age-keygen -o umucyo-backup.key`. Keep the **private** key in the safe place, never on
   the server. Put only the public key (the `age1…` line) on the server.
2. `sudo apt -y install age rclone`; set up `rclone config` for the second place (name it `offsite`).
3. `/srv/umucyo/backup.sh` (mode 700):

```bash
#!/bin/bash
set -euo pipefail
STAMP=$(date +%Y-%m-%d_%H%M)
FILE=/srv/umucyo/backups/umucyo_prod_$STAMP.sql.gz.age
mkdir -p /srv/umucyo/backups
mariadb-dump --defaults-extra-file=/srv/umucyo/.backup.cnf --single-transaction --routines --triggers umucyo_prod \
  | gzip | age -r age1PUBLICKEY > "$FILE"
rclone copy "$FILE" offsite:umucyo-backups/
find /srv/umucyo/backups -name '*.age' -mtime +7 -delete     # local copies: 7 days; the off-site copies are kept
echo "$STAMP ok $(stat -c %s "$FILE") bytes"
```

`/srv/umucyo/.backup.cnf` (mode 600) holds `[client]`, `user=umucyo`, `password=<db-password>`.

4. **Test a restore before the first real day**, then once a month: download one file, decrypt it on your computer
   (`age -d -i umucyo-backup.key file.age | gunzip > restore.sql`), load it into a scratch database, and compare row counts. Write the
   date and result in `docs/operations/`. A backup that was never restored does not count.

## 9. Checks after setup

| Check | Expected |
|---|---|
| `https://<domain>/up` | 200 |
| `https://<domain>/.env`, `/storage/logs/laravel.log`, `/../.env` | 404 |
| `http://<domain>` | redirects to https |
| Sign-in per role, menu per role | as on the laptop |
| A sale paid in cash, then cancelled; open and close a cash session | figures as expected |
| Offline: sign in, cut the Wi-Fi, sell, reconnect | the sale arrives once |
| `storage/logs/laravel.log` | no errors |
| `sudo mariadb -e "SELECT @@innodb_buffer_pool_size/1024/1024, @@innodb_flush_log_at_trx_commit"` | 1024 and 1 |
| `sudo php-fpm8.4 -tt 2>&1 \| grep max_children` | 16 |
| `grep max_children /var/log/php8.4-fpm.log` after a busy evening | nothing; "reached" means too few |
| `free -m` after a busy evening | "available" above 500; swap almost unused |
| `F=$(cd /srv/umucyo/repo/platform/public && ls build/assets/app-*.css); curl -sI --compressed https://<domain>/$F` | `HTTP/2 200`, `content-encoding: gzip`, `cache-control: … immutable` |
| `curl -sI https://<domain>/sw.js` | `cache-control: no-cache` |
| `curl -sI https://<domain>/login` | `cache-control` holds `no-cache` and `private` |
| `sudo tail /var/log/mysql/mariadb-slow.log` after the first week | no daily page; yearly reports may appear |
| `backup.log` after the first night | `ok` and a size; the file is in the off-site place |
| Free uptime monitor on `/up` | alerts reach the owner's e-mail or phone |

## 10. Updating later

`git fetch && git checkout <approved-commit>`, `composer install --no-dev -o`, `npm ci && npm run build`, a backup, `php artisan
migrate --force` (only reviewed additive migrations), `php artisan optimize`, `sudo systemctl reload php8.4-fpm`. Way back: the
previous commit and, only if a migration changed data, the backup. Every update needs the owner's approval.

## 11. Open until the owner decides

Server company and country, the second backup place, the e-mail account (O22), the address, phone and TIN for invoices (O29).
The domain is `servegrid.codebridgecademy.com` (D-143). See `F8_CUTOVER_PLAN.md` §7.
