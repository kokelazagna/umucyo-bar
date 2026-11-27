# Environment Requirements

**Status: Verified facts + recommendation (2026-11-27).** The recommendation needs owner
approval (P-001, P-002).

## 1. Current local environment [V]

| Item | Value |
|---|---|
| OS | Windows 11 Pro |
| Stack | XAMPP at `C:\xampp`: Apache 2.4.58, **PHP 8.2.12** (ZTS x64, `memory_limit=512M`), **MariaDB 10.4.32** |
| PHP extensions | bcmath, bz2, calendar, ctype, curl, date, dom, exif, fileinfo, filter, ftp, gd, gettext, hash, iconv, json, libxml, mbstring, mysqli, mysqlnd, openssl, pcre, PDO, pdo_mysql, pdo_sqlite, Phar, random, readline, Reflection, session, SimpleXML, SPL, standard, tokenizer, xml, xmlreader, xmlwriter, zip, zlib. **Missing: intl** |
| Composer | 2.9.5 (`C:\composer`) |
| Node | 22.19.0 |
| Docker | 29.6.1 installed |
| Laragon | not installed |
| Git | `core.autocrlf=true` (causes the migration checksum issue, audit H3) |

### 1.1 Re-verification for the S0 review (2026-11-27) [V]

| Check | Result | Command |
|---|---|---|
| PHP CLI | **8.2.12** ZTS x64, `C:\xampp\php\php.exe`, ini `C:\xampp\php\php.ini` (also first on `PATH`) | `php -v`, `PHP_BINARY` |
| PHP used by Apache | **8.2.12**, the same install: `LoadModule php_module "C:/xampp/php/php8apache2_4.dll"`, `PHPINIDir "C:/xampp/php"`; response header `X-Powered-By: PHP/8.2.12` | `httpd-xampp.conf:17-43`; `curl -I` on `/umucyo-bar/auth/login` |
| Apache | 2.4.58 (Win64), running as a service; `AllowOverride All` for `C:/xampp/htdocs`; `ServerTokens Full`, `ServerSignature On`, `expose_php=On` (version disclosure) | `httpd.conf:273`, `httpd-default.conf:55,65`, `php.ini:398` |
| MariaDB server | **10.4.32**, basedir `C:/xampp/mysql`, datadir `C:\xampp\mysql\data\`, running as a service | `SELECT VERSION(), @@basedir, @@datadir` |
| XAMPP path | `C:\xampp` (the only XAMPP install) | `ls -d /c/xampp*` |
| Composer | 2.9.5 (2026-01-29) | `composer -V` |
| Laravel 13 extensions | ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl, pcre, pdo, session, tokenizer, xml: **all present**; pdo_mysql and bcmath present; **intl missing** | `php -m` |

**Why two versions appeared in the reports:** PHP 8.4 and MariaDB 10.11 are the
**approved target versions** (P-001/P-002): they are what the XAMPP 8.4.28 download
bundles (apachefriends.org). They are **not installed**. The **actual** environment is
PHP 8.2.12 / MariaDB 10.4.32, as `PROJECT_STATUS.md` states. Nothing has been upgraded
(stage E comes after S0–S2).

### 1.2 Laravel 13 readiness report (2026-11-27, read-only inspection) [V]

| Requirement | Installed | Required | Status | Recommended action |
|---|---|---|---|---|
| PHP CLI | 8.2.12 ZTS x64, `C:\xampp\php\php.exe` (the only PHP on `PATH`) | ≥ 8.3 (target 8.4) | **Needs update** | Side-by-side PHP 8.4 from XAMPP 8.4.28 in `C:\xampp84`; leave the global `PATH` unchanged |
| Apache PHP | 8.2.12 (`php8apache2_4.dll`) | n/a for Laravel dev (`artisan serve`), 8.4 for an Apache-served platform | **Needs update (later)** | The second Apache on 8080/8443 from `C:\xampp84` (not as a service) |
| Laravel extensions | ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl, pcre, pdo, session, tokenizer, xml present; pdo_mysql, bcmath, gd, zip, exif present | the 13 listed | **Ready** (on 8.2) | Re-check on 8.4 after install |
| intl | `php_intl.dll` present, disabled (`php.ini:934`) | recommended (Number/localization) | **Missing** | Enable in the *new* `C:\xampp84\php\php.ini` only |
| OPcache | disabled (CLI and web) | optional in dev | Ready | Leave off in dev |
| `date.timezone` | `Europe/Berlin` (`php.ini:1996`) | `Africa/Kigali` (the app sets it at runtime) | Needs config (new PHP) | `date.timezone=Africa/Kigali` in the new php.ini |
| CA bundle | `curl.cainfo`/`openssl.cafile` set | needed for Composer HTTPS | Ready | – |
| Composer | 2.9.5, `C:\composer\composer.bat` → runs `php` from `PATH` (8.2.12); `platform-check=php-only` | 2.x | **Ready, but runs on PHP 8.2** | Run it with PHP 8.4 for `platform/` via a shim (no `PATH` change) |
| Node.js | 22.19.0 | Vite 7: ≥ 20.19 / 22.12 [A] | **Ready** | – |
| npm / npx | 10.9.3 | ≥ 10 | **Ready** | – |
| Git | 2.55.0.windows.5; `core.autocrlf=true` (global); `core.longpaths` unset | 2.x; long paths for `vendor/`/`node_modules/` | **Needs config** | `git config --global core.longpaths true`; repo `.gitattributes` (S0-C) |
| Windows long paths | `LongPathsEnabled=1` | enabled | **Ready** | – |
| VC++ runtime | 14.50 x64 (VS 2015–2026) | VS17-built PHP 8.4 needs ≥ 14.3x | **Ready** | – |
| MariaDB (current) | 10.4.32 on port 3306, `C:\xampp\mysql`; listens on `::` (all interfaces, no `bind-address`); `max_allowed_packet=1M` (`my.ini:37`); root and pma accounts have **no password** | Laravel 13: MariaDB ≥ 10.3 (target 10.11) | **Usable, outdated and insecure** | Target 10.11 from XAMPP 8.4 on port 3307 bound to 127.0.0.1. Move the data in stage E (after the S0-D backup) |
| Apache (current) | 2.4.58 service `Apache2.4` (Automatic), ports 80/443 on all interfaces; `ServerTokens Full`, `expose_php=On` | – | Reuse for legacy | Keep. The new stack must not be installed as services (name clash: `Apache2.4`, `mysql`) |
| Disk | C: 20.9 GB free | about 3 GB (XAMPP 8.4 ≈ 1.5 GB, vendor + node_modules ≈ 0.5–1 GB) [A] | Ready | – |
| WSL2 / Docker | WSL2 with Ubuntu (default); Docker CLI 29.6.1, engine **not running** | optional | Optional | No action. Use only for optional Linux-parity checks |
| Laragon | not installed | – | Not needed | – (D-012) |
| Legacy on PHP 8.4 | 0 implicitly nullable parameters found (8.4 deprecation); no other 8.4-sensitive calls found by grep | must keep running | Likely OK [A] | Lint and test on a copy after install |

**Reuse without conflicts [R]:** keep `C:\xampp` (PHP 8.2 + MariaDB 10.4 services) for the
legacy app until cutover. Install XAMPP 8.4.28 portable in `C:\xampp84`, **without
registering services**, with Apache on **8080/8443** and MariaDB 10.11 on **3307** bound
to `127.0.0.1`. Composer, Node, npm, Git and the VC++ runtime are reused (no duplicates).

### 1.3 Side-by-side XAMPP 8.4.28 – installed and verified (2026-11-27) [V]

The owner installed XAMPP 8.4.28 (`xampp-windows-x64-8.4.28-0-VS17-installer.exe`) to
**`C:\xamp84`** (single "p"; kept as is, because XAMPP writes absolute paths into its
configs). The Windows uninstall entry now lists "XAMPP 8.4.28-0" at `C:\xamp84`. The
legacy `C:\xampp` (PHP 8.2.12, MariaDB 10.4.32, services `Apache2.4` and `mysql`) is
unchanged and still serves the app.

| Component | Version | Configuration (backups `*.bak-2026-11-27` next to each file) |
|---|---|---|
| PHP | 8.4.28 ZTS VS17 x64 | `C:\xamp84\php\php.ini`: `extension=intl`, `extension=zip`, `extension=gd` enabled; `date.timezone=Africa/Kigali`. All Laravel 13 extensions present |
| Apache | 2.4.71 | `httpd.conf`: `Listen 8080`, `ServerName localhost:8080`; `extra\httpd-ssl.conf`: `Listen 8443`, `<VirtualHost _default_:8443>`, `ServerName localhost:8443`. `httpd -t` → Syntax OK |
| MariaDB | 10.11.19 | `mysql\bin\my.ini`: `port=3307` ([client] and [mysqld]), `bind-address=127.0.0.1`, `max_allowed_packet=64M`. sql_mode left non-strict (D-014). User `root` with an **empty password**, by owner decision for local development only (D-016); acceptable because MariaDB listens on 127.0.0.1 only |
| Composer | 2.9.5 on PHP 8.4.28 | `C:\composer\composer84.cmd` → `C:\xamp84\php\php.exe`. Global `composer` is unchanged (PHP 8.2) |
| Git | 2.55.0 | `core.longpaths=true` (global) |

Live test: both stacks ran at the same time. New Apache on 8080/8443 (HTTP 302 from
the XAMPP start page), new MariaDB on 127.0.0.1:3307, old app on port 80 → 200. The test
processes were stopped afterwards. Neither component is registered as a Windows service.

**Day-to-day use:** start and stop from `C:\xamp84\xampp-control.exe`. Its settings
(`C:\xamp84\xampp-control.ini`) use service names `Apache2.4-xamp84`/`mysql-xamp84`
(so they never touch the legacy services `Apache2.4`/`mysql`) and ports 8080/8443/3307.
Confirmed working by the owner (screenshot): Apache PIDs on 8080/8443, MySQL on 3307.
The Tomcat port-8080 warning is harmless (Tomcat is unused).

**Legacy app on PHP 8.4 (compatibility testing):** `C:\xamp84\apache\conf\extra\httpd-umucyo.conf`
(included at the end of `httpd.conf`; backup `httpd.conf.bak-2026-11-27-alias`) adds
`Alias /umucyo-bar "C:/xampp/htdocs/umucyo-bar"` with `AllowOverride All` and
`Require local`. Verified: `http://localhost:8080/umucyo-bar` → 302 to the login page
(200, `X-Powered-By: PHP/8.4.28`); assets, `sw.js` and the manifest → 200; A1's private
folders → 403; no new entries in the app log. **The legacy app on 8080 still uses the
real DB** (MariaDB 10.4, port 3306, no `.env`), the same as port 80.

## 2. Official compatibility [V]

| Source | Fact |
|---|---|
| laravel.com/docs/13.x/releases | Laravel 13 released 2026-03-17; PHP 8.3–8.5; bug fixes until Q3 2027; security until 2028-03-17. Laravel 12: PHP 8.2–8.5, security until 2027-02-24. Laravel 11: end of life |
| laravel.com/docs/13.x/deployment | "Laravel 13 requires PHP 8.3 or higher"; extensions Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer, XML |
| laravel.com/docs/13.x/database | MariaDB 10.3+, MySQL 5.7+ |
| apachefriends.org/download.html | XAMPP for Windows 8.3.37 / 8.4.28 / 8.5.13; Apache 2.4.71; **MariaDB 10.11.19** |

**Conclusion [V]:** PHP 8.2.12 cannot run Laravel 13. Laravel 12 could, but it is
security-only and ends 2027-02-24, so it is not recommended for a new platform.
MariaDB 10.4 is technically supported by Laravel but is end of life upstream.

## 3. Development environment comparison [R]

| Criterion | Updated XAMPP 8.4.28 | Laragon | Docker (Compose / Sail on WSL2) |
|---|---|---|---|
| Reliability on this machine | High; same tool as today | High | High, but depends on WSL2 and Docker Desktop resources |
| Ease of use for the owner | **Highest** (familiar) | High (new tool) | Medium (containers, volumes) |
| Cost | Free | Free (newer versions ask for a licence key for some features [A]) | Free for personal/small business [A] |
| Prod parity (Linux, Nginx, PHP-FPM) | Low–medium (Apache on Windows) | Medium | **High** |
| Runs the legacy app too | Yes (PHP 8.4 compatible, to verify by lint + tests) | Yes | Yes |
| DB version | MariaDB 10.11 (matches the recommended prod) | Configurable | Any |

**Recommendation:** install **XAMPP 8.4.28 side by side** (e.g. `C:\xampp84`), keeping
the current `C:\xampp` untouched as a fallback. Move the DB by verified dump → restore.
Enable `extension=intl` (needed for Laravel's `Number` helpers and localized
formatting). Use **Docker** (already installed) only for an optional Linux-parity check
before releases (Nginx + PHP-FPM + MariaDB compose file). Laragon isn't needed.

## 4. Production requirements [R]

Ubuntu 24.04 LTS, Nginx, PHP-FPM 8.4 (+ extensions above, plus intl and opcache),
MariaDB 10.11, Composer 2, Node 22 (build only, or prebuilt assets), certbot, cron,
`age`/`gpg` for backups, UFW. Details: `DEPLOYMENT_PLAN.md`.

## 5. Pre-upgrade checks (when approved)

`php -l` on all legacy files with PHP 8.4; the legacy CLI tests on a **copy** DB;
deprecation scan (`E_DEPRECATED` in logs).
