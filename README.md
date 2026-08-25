# CPSC Voting System

A web-based **Electronic Voting System** built for Camiguin Polytechnic State College (CPSC) student elections. It supports student voting, staff-level candidate/election management with an admin approval workflow, live tallies, and printable ballot receipts.

## Tech Stack

| Layer | Technology |
|---|---|
| Language | PHP 8.x |
| Database | MySQL / MariaDB (via PDO, prepared statements) |
| Frontend | HTML5, CSS3, Bootstrap 5, Tailwind CSS, vanilla JavaScript |
| Icons/UI | Font Awesome, Lucide |
| Server | Apache (XAMPP) on Windows |

No framework — plain PHP with a shared bootstrap for session handling, auth guards, and CSRF.

## Features

### Students
- Self-registration and login (Student ID + password, bcrypt-hashed)
- Election ballot filtered by school year / semester and institute eligibility
- Ballot preview modal, server-validated votes, one vote per position
- Printable ballot receipt after submission
- Live tally and results pages

### Staff
- Submit change requests (candidates, elections, parties) for admin approval
- Pending-request approval workflow (`pending_requests.php`)

### Admins
- Full management of elections, candidates, positions, parties, institutes, students, and user accounts
- Approve/reject staff-submitted requests (whitelisted tables/columns)
- Candidate photo uploads (MIME-validated)
- Vote tallies and ballot records (anonymized - no voter identity stored in views)

## Security Features

- **Authentication guards** on every page (`require_role()`, `require_admin()`, `require_student()`)
- **CSRF tokens** on all state-changing forms and destructive actions
- **Prepared statements everywhere**; SQL identifiers whitelisted
- **Hardened sessions**: httponly/SameSite cookies, regeneration on login, idle (30 min) and absolute (8 h) timeouts
- **Server-side ballot validation**: candidate must be approved and belong to the posted position and active election
- **DB integrity constraints**: `UNIQUE(election_id, student_id)` on ballots, one-vote-per-position per ballot
- **Vote secrecy**: voter identity is not exposed in tallies or ballot views
- **Upload hardening**: real MIME checking via `finfo`, size limit, randomized filenames, script execution disabled via `.htaccess`
- Generic error messages (details go to `error_log`); DB credentials overridable via environment variables

## Project Structure

```
votingsystem/
├── public/                     # Web root - the only URL-exposed directory
│   ├── index.php               # Landing page
│   ├── login_student.php       # Student authentication
│   ├── student_signup.php      # Student self-registration
│   ├── logout.php              # Session destruction
│   ├── staff_login.php         # Staff login
│   ├── staff_admin_login.php   # Combined Admin/Staff portal
│   ├── forgot_password.php     # Password reset info (in-person verification)
│   ├── student_ballot.php      # Voting page (ballot casting)
│   ├── student_dashboard.php   # Student home
│   ├── student_candidates.php  # Browse candidates
│   ├── student_results.php     # Election results
│   ├── student_tally.php       # Live tally
│   ├── election.php            # Manage elections
│   ├── candidate.php           # Manage candidates (+ uploads)
│   ├── positions.php           # Positions list
│   ├── party.php / edit_party.php
│   ├── institute.php           # Institutes & programs
│   ├── students.php            # Student registry
│   ├── user_accounts.php       # Admin/staff account management
│   ├── edit_user.php / edit_election.php / edit_student.php (admin/)
│   ├── ballot.php              # Ballot records (anonymized)
│   ├── vote_tally.php          # Tally dashboard
│   ├── get_live_tally.php      # JSON endpoint for live updates
│   ├── pending_requests.php    # Staff request approvals
│   ├── uploads/                # Candidate photos (.htaccess: no script exec)
│   └── admin/
│       ├── admin_index.php     # Admin dashboard
│       ├── admin_login.php     # Admin login
│       ├── admin_signup.php    # Admin-only account creation
│       └── edit_student.php
├── config/
│   ├── bootstrap.php           # Sessions, CSRF, auth guards, helpers
│   ├── connect.php             # PDO connection (env-var overrides supported)
│   └── .htaccess               # Deny direct web access
├── database/
│   └── migration_001_security.sql  # Integrity constraints + indexes
├── registry_docs/              # Generated voter registry snapshots (gitignored, PII)
└── README.md
```

## Getting Started

1. Install [XAMPP](https://www.apachefriends.org/) (PHP 8.x).
2. Clone/copy this project into `C:\xampp\htdocs\votingsystem`.
3. Start **Apache** and **MySQL** from the XAMPP Control Panel.
4. Create the database `votingsystem` (import your schema dump), then run:

   ```sql
   SOURCE database/migration_001_security.sql;
   ```

   or import it via phpMyAdmin.
5. Configure credentials in one of two ways:
   - Set environment variables: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - Or edit `config/connect.php`
6. Open <http://localhost/votingsystem/public/index.php>.

> **Note:** there is no seeded admin account. Create the first admin by inserting a row into the `user` table with `role='admin'` and a `password_hash` generated by PHP's `password_hash()` - or temporarily run a one-off script locally, then delete it.
