# CPSC Voting System

A web-based **Electronic Voting System** built for Camiguin Polytechnic State College (CPSC) student elections. It supports student voting, staff-level candidate/election management with a transactional admin approval workflow, live tallies, and printable ballot receipts.

## Tech Stack

| Layer | Technology |
|---|---|
| Language | PHP 8.x |
| Database | MySQL / MariaDB (via PDO, prepared statements) |
| Frontend | HTML5, CSS3, Bootstrap 5, Tailwind CSS, vanilla JavaScript |
| Icons/UI | Font Awesome, Lucide |
| Server | Apache (XAMPP) on Windows |

No framework — plain PHP with a shared bootstrap (`config/bootstrap.php`) and modular domain libraries (`lib/`).

## Features

### Students
- Self-registration (`student_signup.php`) creates accounts with `status = 'pending'` until activated by an administrator
- Login with Student ID + bcrypt-hashed password (minimum 8 characters) and brute-force rate limiting
- Read-only academic enrollment card on the dashboard (`school_year` and `semester` are admin-managed)
- Election ballot filtered by school year, semester, and institute eligibility (enforced both on display and server-side on cast)
- Ballot preview modal, transactional vote casting, one vote per position, and printable ballot receipt
- Live tally (`student_tally.php`) and completed election results (`student_results.php`)

### Staff
- Unified Admin/Staff login portal (`staff_admin_login.php`)
- Submit create/update/delete change requests for students, candidates, elections, and parties into the admin approval queue (`pending_requests.php`)
- Receive notifications when requests are approved or rejected

### Admins
- Full management of elections, candidates, positions, parties, institutes, students, and user accounts
- Transactional approval/rejection of staff requests with row locking, table/column whitelisting, and business-rule checks (overlap prevention, duplicate candidate/party checks, school-year matching)
- Admin-only immediate election start/end and force-delete controls
- Candidate photo uploads (real MIME validation via `finfo`, 5 MB cap, randomized filenames)
- Anonymized ballot records (`ballot.php`) with CSV export (no `student_id`, CSV formula injection neutralized) and live vote tallies (`vote_tally.php`)

## Security Features

- **Authentication guards** on every page (`require_role()`, `require_admin()`, `require_student()`, with JSON `401`/`403` mode for AJAX endpoints)
- **POST-only CSRF tokens** on all state-changing forms and destructive actions (no state changes via GET links)
- **Login rate limiting**: 5 failed attempts per account/IP trigger a 10-minute lockout
- **Prepared statements everywhere**; dynamic SQL identifiers strictly whitelisted against live table metadata
- **Hardened sessions**: `HttpOnly` / `SameSite=Lax` cookies, ID regeneration on login, idle (30 min) and absolute (8 h) timeouts
- **Server-side ballot validation**: verifies active student, active election window, matching school year/semester, approved candidate, institute eligibility for Senator/Governor/Vice Governor, and one vote per position inside a locked transaction
- **DB integrity constraints**: `UNIQUE(election_id, student_id)` on `ballot`, `UNIQUE(ballot_id, position_id)` on `vote`
- **Vote secrecy**: voter identity (`student_id`) is omitted from ballot views, CSV exports, and tally feeds; `ballot.signature_hash` uses HMAC-SHA256 with a server secret and random nonce
- **Upload hardening**: real MIME check via `finfo`, size limit, randomized filenames, PHP execution disabled in `public/uploads/.htaccess`
- Generic error messages (details go to `error_log`); DB credentials overridable via environment variables (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`)

## Project Structure

```
votingsystem/
├── config/
│   ├── bootstrap.php               # Sessions, POST-only CSRF, rate limiting, URL/asset helpers, auth guards
│   ├── connect.php                 # PDO connection (env-var overrides supported)
│   └── .htaccess                   # Deny direct web access
├── lib/
│   ├── .htaccess                   # Deny direct web access
│   ├── voting.php                  # Election status, single-query ballot loader, transactional ballot casting
│   ├── requests.php                # Transactional staff approval engine + overlap/business-rule validation
│   ├── tally.php                   # Shared vote tally, term-eligible voter turnout, and winner calculation
│   └── registry.php                # Election voter registry snapshot helpers
├── database/
│   ├── schema.sql                  # Full base MySQL schema + integrity constraints & indexes
│   └── migration_001_security.sql  # Standalone migration for existing databases
├── tests/
│   └── run_tests.php               # Automated PHP CLI unit/integration & static security contract tests
├── public/                         # Web root
│   ├── index.php                   # Landing page
│   ├── login_student.php           # Student login (rate-limited)
│   ├── student_signup.php          # Student self-registration (pending admin approval)
│   ├── staff_admin_login.php       # Unified Admin/Staff login (rate-limited)
│   ├── logout.php                  # Session destruction
│   ├── forgot_password.php         # Password reset instructions (in-person verification)
│   ├── student_dashboard.php       # Student home
│   ├── student_ballot.php          # Voting page (ballot casting + receipt)
│   ├── student_candidates.php      # Browse approved candidates
│   ├── student_results.php         # Completed election results
│   ├── student_tally.php           # Student live tally view
│   ├── staff_index.php             # Staff dashboard shell
│   ├── election.php                # Election management
│   ├── candidate.php               # Candidate management (+ photo uploads)
│   ├── positions.php               # Positions overview
│   ├── party.php / edit_party.php  # Party management
│   ├── institute.php               # Institutes & programs directory
│   ├── students.php                # Student registry
│   ├── user_accounts.php / edit_user.php # Admin/staff account management
│   ├── ballot.php                  # Anonymized ballot records & CSV export
│   ├── vote_tally.php              # Admin/staff live tally dashboard & printable canvass
│   ├── get_live_tally.php          # JSON endpoint for live tally updates
│   ├── pending_requests.php        # Admin approval queue for staff requests
│   ├── uploads/                    # Candidate photos (.htaccess: no script exec)
│   └── admin/
│       ├── admin_index.php         # Admin dashboard shell
│       └── edit_student.php        # Dedicated student edit view
├── registry_docs/                  # Generated voter registry snapshots (gitignored, PII)
└── README.md
```

## Getting Started

1. Install [XAMPP](https://www.apachefriends.org/) (PHP 8.x).
2. Clone/copy this project into `C:\xampp\htdocs\votingsystem`.
3. Start **Apache** and **MySQL** from the XAMPP Control Panel.
4. Create the database `votingsystem` and import the base schema (which already includes all security constraints and indexes):

   ```sql
   SOURCE database/schema.sql;
   ```

   *(If upgrading an existing database, run `SOURCE database/migration_001_security.sql;` and ensure `student.status` accepts `'pending'`.)*
5. Configure credentials in one of two ways:
   - Set environment variables: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` (and optionally `BALLOT_HMAC_SECRET`)
   - Or edit `config/connect.php`
6. Open <http://localhost/votingsystem/public/index.php>.

> **Note:** There is no seeded admin account. Create the first admin by inserting a row into the `user` table with `role='admin'` and a `password_hash` generated by PHP's `password_hash()`.

> **Offline/LAN Campus Deployment Note:** Bootstrap, Font Awesome, Tailwind CSS, and Lucide are currently loaded from public CDNs. For offline LAN-only election deployments, download and vendor those CSS/JS assets under `public/assets/` and point the `<link>`/`<script>` tags to `asset_url('assets/...')`.

## Running Tests

Run the automated test suite (uses PHP's built-in SQLite in-memory PDO — no live MySQL instance required):

```powershell
C:\xampp\php\php.exe tests\run_tests.php
```
