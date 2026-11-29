# CPSC Voting System (Laravel 12)

A web-based **Electronic Voting System** built with **Laravel 12 (PHP 8.2+)** and MySQL/MariaDB for **Camiguin Polytechnic State College (CPSC) Central Student Government (CSG)** elections.

## Tech Stack

- **Backend:** Laravel 12, PHP 8.2+, Eloquent ORM, dual session guards (`web` for Admin/Staff, `student` for Student Voters)
- **Database:** MySQL / MariaDB (preserving legacy table/column names: `user`, `student`, `institute`, `election`, `positions`, `party`, `candidate`, `ballot`, `vote`, `pending_requests`, `notifications`)
- **Frontend:** Blade layouts (`layouts/guest`, `layouts/student`, `layouts/admin`) + unified CPSC civic stylesheet (`public/css/cpsc.css`)
- **Testing:** PHPUnit 11 Feature & Unit tests running against SQLite `:memory:`

## Security & Integrity Highlights

- Dual Laravel auth guards + `role` & `student.auth` middleware (JSON `401`/`403` for AJAX)
- Native Laravel CSRF protection + POST/PUT/DELETE forms for every state-changing action
- `RateLimiter` brute-force protection on student and admin/staff logins (5 attempts / 10 min)
- Transactional ballot casting (`BallotService`): row-locked active student verification, term & active-window checks, campus-wide vs. institute eligibility validation, one ballot per election, one vote per position, HMAC-SHA256 + nonce signature digest, and anonymous participation receipts
- Anonymized ballot records (`BallotRecordController`): never selects or exports `student_id`, and neutralizes CSV formula injection
- Transactional staff approval workflow (`ApprovalService`): row locking, table/column whitelisting, election overlap & candidate/party business-rule checks, and staff notifications

## Quick Start (XAMPP / Local)

1. Start **Apache** and **MySQL** in XAMPP Control Panel.
2. Configure `.env` (already pre-set for default XAMPP MySQL `votingsystem` / `root` / empty password):
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS votingsystem CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   C:\xampp\php\php.exe artisan migrate --seed
   ```
   *(If upgrading an existing `votingsystem` MySQL database with data, skip `migrate` or import `database/migration_001_security.sql` — all Eloquent models map directly to the existing table and column names.)*
3. Run the development server (or serve via XAMPP Apache at `http://localhost/votingsystem/public`):
   ```powershell
   C:\xampp\php\php.exe artisan serve
   ```
   - **Home / Student Portal:** `http://127.0.0.1:8000`
   - **Admin / Staff Portal:** `http://127.0.0.1:8000/staff/login` (default seeded admin: `admin` / `AdminPass123!`)

## Running Tests

```powershell
C:\xampp\php\php.exe artisan test
```
