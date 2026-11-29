# School Election Production Deployment & Scaling Runbook

This guide prepares the **CPSC Central Student Government Voting System (Laravel 12)** to serve **500–5,000+ concurrent student voters** reliably while protecting voter privacy on campus devices and servers.

---

## 1. Pre-Election Environment Hardening (`.env`)

Before election day, configure `.env` with production values:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://vote.cpsc.edu.ph
APP_TIMEZONE=Asia/Manila

# Generate unique 64-char hex secret: php -r "echo bin2hex(random_bytes(32));"
BALLOT_HMAC_SECRET=<64-char-random-hex>

# Multi-user concurrency (use 'redis' on Linux VPS or 'database' on XAMPP/MySQL)
SESSION_DRIVER=database
SESSION_LIFETIME=20
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
BALLOT_TIMESTAMP_BUCKET=5
TALLY_CACHE_ACTIVE_TTL=5
TALLY_CACHE_CLOSED_TTL=300
BALLOT_CACHE_TTL=60

# Set to false after importing the official registrar CSV to lock self-signup
VOTING_ALLOW_SIGNUP=false
```

Run Laravel production caches after updating `.env`:
```bash
php artisan migrate --force
php artisan optimize
```

---

## 2. Privacy & Security Architecture Checklist

- **Split-Ledger Ballot Secrecy:** `voter_participation` tracks *who voted* (`UNIQUE(election_id, student_id)`), while `ballot` and `vote` contain **zero `student_id`** and round timestamps into 5-minute buckets (`BALLOT_TIMESTAMP_BUCKET=5`). Even a full SQL dump cannot link any student to their candidate choices.
- **Shared Computer Lab Safety:** Authenticated routes emit `Cache-Control: no-store, no-cache, must-revalidate, private`, idle sessions expire after 20 minutes, and post-vote confirmation receipts include a one-click **Sign Out Now (Shared Computer)** button.
- **Anti-Bandwagon Protection:** By default, active elections hide live candidate vote totals on `/student/tally` (displaying voter turnout % only) until polls close, unless **Show Live Candidate Counts to Students** is explicitly checked on the election.
- **Admin Hygiene:** Rotate the default `admin` password via **Change Password** before opening polls. Review `/admin/audit-logs` periodically.

---

## 3. Scaling for 500–5,000 Concurrent Students

### Option A: Campus LAN Server (XAMPP / Windows) — up to ~500–800 concurrent voters
1. Enable PHP OPcache in `C:\xampp\php\php.ini`:
   ```ini
   zend_extension=opcache
   opcache.enable=1
   opcache.memory_consumption=128
   opcache.max_accelerated_files=10000
   opcache.validate_timestamps=0
   ```
2. Tune MySQL in `C:\xampp\mysql\bin\my.ini`:
   ```ini
   max_connections = 300
   innodb_buffer_pool_size = 512M
   innodb_flush_log_at_trx_commit = 1
   ```
3. Tune Apache `httpd-mpm.conf` (`mpm_winnt_module`): `ThreadsPerChild 250`.

### Option B: Linux VPS (Recommended for 1,000–5,000+ voters)
- **Stack:** Ubuntu + Nginx + PHP 8.2/8.3-FPM + MySQL 8 / MariaDB 10.11 + Redis + Let's Encrypt HTTPS.
- Set `SESSION_DRIVER=redis` and `CACHE_STORE=redis` in `.env`.
- Tune PHP-FPM (`pm = dynamic`, `pm.max_children = 60–120` depending on RAM) and MySQL (`innodb_buffer_pool_size = 50% RAM`, `max_connections = 500`).

---

## 4. Election-Day Operations Checklist

1. **T-24 Hours:** Import official student roll via `/admin/students` (**Import CSV**), verify all institutes & candidates, and set `VOTING_ALLOW_SIGNUP=false` if registrar-only.
2. **T-12 Hours:** Run automated database backup:
   ```bash
   mysqldump --single-transaction -u root votingsystem > backup_pre_election.sql
   ```
3. **T-1 Hour:** Run `php artisan optimize` and verify `/verify-receipt` and `/student/login` over HTTPS.
4. **During Polls:** Monitor `/admin/tally` (auto-refreshes every 10 seconds using cached aggregates) and `/admin/audit-logs`.
5. **Post-Polls:** Once the election window ends (or **End Now** is clicked), print the **Board of Canvassers Certification** from `/admin/tally` and export anonymized ballot records from `/admin/ballots` + audit log from `/admin/audit-logs`.
