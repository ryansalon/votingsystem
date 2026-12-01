# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Student Voters:** Enrolled Camiguin Polytechnic State College (CPSC) students voting on personal phones or shared campus computer labs during a scheduled semester election window. Their job is to verify eligibility, compare candidates across campus-wide and institute-specific races, cast one secret ballot quickly without errors, and save or verify their anonymous 12-character confirmation receipt.
- **Election Staff:** Student-government or college election clerks preparing rosters, importing Registrar enrollment lists, proposing candidate slates, and monitoring live turnout under administrator approval gates.
- **Chief Election Administrators (COMELEC):** Officials who create and govern elections, approve student signups and staff proposals, monitor real-time canvass integrity, close polls, and certify official multi-institute winners.

## Product Purpose

Provide Camiguin Polytechnic State College's Central Student Government (CSG) with a fast, auditable, secret-ballot electronic voting system capable of serving hundreds of concurrent voters across all CPSC institutes without paper bottlenecks, ballot secrecy leaks, or canvassing errors.

## Positioning

Split-ledger cryptographic ballot secrecy built specifically for CPSC's multi-institute structure: `voter_participation` enforces one vote per enrolled student while `ballot` and `vote` store zero student identity, coarse 5-minute timestamp buckets, and an independent 12-character verification receipt that any voter can check publicly without revealing candidate choices.

## Operating Context

- **Institution:** Camiguin Polytechnic State College (CPSC) — Central Student Government, Balbagon, Mambajao, Camiguin, Philippines.
- **Real Voting Scenes:** Shared campus computer labs (single NAT IP with 20–30 students voting back-to-back) and students on mobile phones over campus Wi-Fi or mobile data.
- **Academic Structure:** Term-scoped (`school_year`, `semester`) elections with campus-wide positions (`President`, `Vice President`, custom positions) and institute-scoped races (`Governor`, `Vice Governor`, `Senator`) across registered CPSC institutes.
- **Governance Rituals:** Registrar Excel/CSV enrollment verification, pre-poll readiness checks, anti-bandwagon sealed live tallies during open polls, staff-proposal approval queues, and formal Board of Canvassers certification after polls close.

## Capabilities and Constraints

- **Stack:** Laravel 12 (Blade templates, vanilla CSS + vanilla JS, no heavy SPA runtime required), MySQL/MariaDB in production, PHPUnit feature suite (30 passing tests).
- **Functional Invariants (must remain intact):** All existing routes, form field names, CSRF tokens, data hooks (`data-ballot-wizard`, `data-cand-filter`, `data-receipt-copy`, etc.), split-ledger privacy guarantees, multi-institute tallying, Registrar `.xlsx`/`.csv` import, and role-based access control.
- **Redesign Scope:** Full-system visual replacement across Public Landing, Verify Receipt, Student/Staff Auth, Student Portal, and Admin/Staff Panel.

## Brand Commitments

- **Official Names:** "Camiguin Polytechnic State College" (CPSC) and "Central Student Government" (CSG), Balbagon, Mambajao, Camiguin.
- **Official Seals (must be preserved):** `public/images/seal-cpsc.png` and `public/images/seal-csg.png`.
- **Visual Direction (User-Locked Canon):** Crisp Modern Civic SaaS calibrated to **Stripe & Linear (Light)** craft — pure white/cool-slate grounds, whisper 1px borders, `Figtree` + `JetBrains Mono` typography, vibrant royal-blue primary actions (`#2563eb`), high-density scannable tables, and surgical focus states across all guest, student, staff, and admin surfaces.

## Evidence on Hand

- Official institutional seals: `public/images/seal-cpsc.png`, `public/images/seal-csg.png`.
- Real election workflows, live database models, multi-institute canvassing, receipt verification, and Registrar spreadsheet templates already built and verified in the codebase.
- **Absences (must not fabricate):** No campus photography, no student testimonials, no external security audit certifications, and no fabricated historical vote numbers.

## Product Principles

1. **Verifiable Trust Over Decoration:** Every screen should reinforce ballot secrecy, eligibility clarity, and official governance without gimmicks or filler marketing claims.
2. **Zero-Hesitation Voting on Any Screen:** A first-time voter on a phone or crowded lab PC should immediately know poll status, eligible races, and next step.
3. **Calm Operational Precision:** Staff and administrators managing hundreds of students and live tallies need dense, scannable hierarchy where critical actions and pending approvals stand out unmistakably.
4. **Honest Institutional Authority:** Speak in CPSC's real civic/academic register—dignified, modern, crisp, and free of generic SaaS boilerplate.

## Accessibility & Inclusion

- WCAG AA contrast across all text, badges, form controls, and interactive states.
- Full keyboard navigation, visible focus rings, screen-reader friendly labels/ARIA states, and comfortable touch targets on mobile phones.
