<div align="center">

# 🖼️ PixelPress — Image Compressor & Resizer

**Shrink images by up to 90% — batch compression that respects privacy.**

[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Open%20in%20browser-2563eb)](https://shubhamgautambagde.github.io/image-compressor-and-resizer/demo/)
[![No Dependencies](https://img.shields.io/badge/Dependencies-None-16a34a)](#-tech-stack)

### 🚀 [Live Demo →](https://shubhamgautambagde.github.io/image-compressor-and-resizer/demo/)

*Batch-compress, resize and convert images in your browser with honest before/after sizes, savings totals and a real ZIP download. The full app is core PHP + MySQL with no framework, no Composer and no CDN.*

</div>

---

## ✨ Features

### ⚡ Browser engine (primary)
- Drag & drop / pick multiple images (JPEG/PNG/WebP/GIF/BMP as the browser can decode), sequential batch queue, quality slider, max width/height (aspect preserved, never upscaled).
- Output JPEG/PNG, and **WebP only when the browser can actually encode it** (detected live; the option is disabled otherwise, and a requested/produced MIME mismatch is reported, not hidden).
- Side-by-side before/after preview with bytes, dimensions and % saved per file plus batch totals. Re-encoding **strips EXIF/metadata**; transparency is preserved for PNG/WebP, JPEG gets a white background; animated GIF/WebP keep the first frame only (the UI warns).
### ⬇️ Downloads & private history
- Per-file download for everyone. Download-all: guests get sequential individual downloads (labeled); logged-in users get one ZIP (server-side, ownership-checked).
- Saved results are re-validated on the server by content (`fileinfo` + `getimagesize`), size/dimension/pixel caps, stored outside `public/` under random names, served only to their owner — with format, size, dimensions, % saved, SHA-256, expiry, delete and re-download.
### 🔐 Platform
- **Server engine (GD), when present** — an optional server-side form appears automatically if the host has GD; on hosts without GD it is labeled NOT available and the browser engine is used — never faked. AVIF output is not in this build.
- Accounts with hashed passwords, session regeneration, login rate limits, CSRF on every POST (including the save API), admin panel (first user = admin) with stats and audit log.

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.1+ (8.3 tested, no framework, no Composer) |
| Database | MySQL 8 via PDO prepared statements (InnoDB / utf8mb4) |
| Demo fallback | SQLite with a clearly labeled DEMO banner when `config/config.php` is absent |
| Frontend | Vanilla HTML/CSS/JS |
| Hosting | cPanel / shared hosting friendly |

## 💰 Pricing (sample — owner-editable)

| Plan | Price | Includes |
|---|---:|---|
| Free | ₹0/month | Guest batch up to 10 images, JPEG/PNG/WebP output (browser permitting), account history with 30-day expiry |
| Pro | ₹999/month | Batch up to 30 images, private saved library + ZIP download, higher limits (owner to define) |
| Team | ₹2,499/month | Everything in Pro; shared workspace is not in this build, owner to define seats |

> Sample pricing in ₹ — the owner sets real prices before launch. **Payment gateway is not connected** in this build; an admin assigns plans manually until the owner connects one. The placeholder brand “PixelPress” can be renamed via `app_name` in config.

## 📦 Installation

### Quick demo (no MySQL needed)

```bash
php -S 127.0.0.1:1832 -t public
```

Without `config/config.php` the app runs in labeled **SQLite demo mode** (`storage/demo.sqlite`). Register the first account — it becomes admin.

### Production (cPanel / shared hosting)

1. Select **PHP 8.1+** with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip` and `json`. Create a MySQL database and a least-privilege user.
2. Upload the project and point the domain/subdomain document root at `public/` if possible (the root `.htaccess` routes to `public/` and blocks private directories on Apache; add equivalent rules on Nginx).
3. Open `install.php` and enter your brand and MySQL details — it tests the connection, writes `config/config.php` and creates tables without dropping data. Manual alternative: copy `config/config.example.php` to `config/config.php`, or import `database/schema.sql`.
4. Register in the app — the first user becomes admin. **Delete `public/install.php` afterwards.**
5. Make `storage/private` and `storage/logs` writable by PHP; the installer also reports GD availability. Cron (hourly is fine): `php scripts/cron.php` deletes expired files and old tokens/attempts.
6. Enable HTTPS and replace the sample pricing, placeholder privacy/terms and brand before charging anyone.

## 🧪 Demo vs Full App — Honest Limits

| | Browser demo (`demo/`) | Full PHP app |
|---|---|---|
| Compression | Real Canvas re-encode in your browser (same quality/resize/format rules) | Browser engine + optional server GD engine when installed |
| Download all | Real ZIP built in your browser | Server ZIP for logged-in users; sequential downloads for guests |
| History | Metadata in your browser; results in tab memory | Private server library, re-validated, expiry + cron |
| AVIF / animation | Not available — first frame only, warned | Not available in this build |
| Email / payments | Not connected | Not connected — reset links on-screen in demo mode only; plans are admin-assigned |

Nothing is faked: unconnected services are labeled in the UI and in this README, and sample data is marked as sample.

## 📁 Project Structure

```text
app/bootstrap.php          config, PDO, schema, auth, image validation/GD, layout
public/index.php           front controller (?r= routes, JSON save API)
public/install.php         one-time MySQL installer (self-locking)
public/assets/             style.css, app.js (batch tool), image-core.js (pure math)
config/config.example.php  config template (no secrets)
database/schema.sql        MySQL 8 reference schema
storage/private|logs/      private files (contents gitignored)
scripts/cron.php           expiry cleanup
tests/run.php, tests/smoke.sh, tests/image-core.test.js
demo/index.html            standalone interactive browser demo
```

## 🔐 Security

- No live `config.php`, `.env` or secrets in this repo; `.gitignore` blocks `config/config.php`, `.env*`, SQLite databases, private storage contents and logs.
- Saved images validated by content (not extension), random stored names, owner-checked download/ZIP routes; dimension/pixel caps against decompression abuse.
- PDO prepared statements; `password_hash`; HttpOnly + SameSite=Lax cookies (+Secure on HTTPS); CSRF on every POST; security headers (CSP, nosniff, referrer policy).
- Before production: HTTPS/HSTS, real privacy/terms, a mail provider, backups of DB + `storage/private`, independent security review.

## 🧪 Tests

```bash
php tests/run.php          # PHP unit tests + Node image-core tests when node is present
bash tests/smoke.sh        # HTTP smoke on port 1832
node tests/image-core.test.js
find . -name '*.php' -exec php -l {} \;
```

The MySQL path uses the same portable SQL as the fully tested SQLite demo; verify against your MySQL server during installation.

## 🗺 Roadmap / Owner Setup

- [ ] Add AVIF output where the host supports it
- [ ] Connect email (SMTP/API) for password resets
- [ ] Connect a payment gateway with verified webhooks; replace sample pricing
- [ ] Replace placeholder brand, privacy and terms

---

<div align="center">

**Built by Shubham Bagde** · PixelPress — Image Compressor & Resizer

[Live Demo](https://shubhamgautambagde.github.io/image-compressor-and-resizer/demo/)

</div>
