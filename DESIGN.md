# Design System — CPSC Central Student Government Electronic Voting System

## Visual Direction

**Crisp Modern Civic SaaS** calibrated to the **Stripe & Linear (Light)** craft bar. Replaces the previous heavy dark-navy/gold/serif portal with luminous daylight surfaces, whisper-thin `1px` borders, modern sans-serif hierarchy, light hairline sidebars, and surgical royal-blue interactive cues.

## Color Tokens (`public/css/cpsc.css`)

| Role | Token | Value | Usage |
| :--- | :--- | :--- | :--- |
| Canvas Ground | `--cpsc-canvas` | `#f8fafc` | App background, table headers, subtle inset blocks, auth aside |
| Primary Surface | `--cpsc-surface` | `#ffffff` | Cards, panels, topbar, light sidebar, modals, auth form canvas |
| Hover Surface | `--cpsc-surface-hover` | `#f1f5f9` | Sidebar hover pills, subtle secondary surfaces |
| Border / Hairline | `--cpsc-border` | `#e2e8f0` | Structural card, sidebar, topbar, and metric-bar borders |
| Strong Border | `--cpsc-border-strong` | `#cbd5e1` | Form inputs and secondary buttons |
| Primary Ink | `--cpsc-ink` | `#0f172a` | Headings, values, active text |
| Secondary Ink | `--cpsc-ink-soft` | `#334155` | Body copy, navigation links |
| Muted Ink | `--cpsc-muted` | `#64748b` | Captions, table headers, metadata |
| Primary Accent | `--csg-cobalt` | `#2563eb` (`#1d4ed8` hover) | Primary CTA buttons, active nav pills, focus rings, tally leaders |
| Active / Verified | `--cpsc-success` | `#059669` (`#ecfdf5` tint) | Polls Open status, confirmed ballots, official winners |
| Attention / Pending | `--csg-gold-bright` | `#d97706` (`#fffbeb` tint) | Pending signups, staff approval queues, abstained race chips |
| Destructive | `--csg-crimson` | `#dc2626` (`#fef2f2` tint) | Errors, force delete, destructive confirmations |

## Typography

- **Primary UI & Display:** `Figtree` (`400`, `500`, `600`, `700`, `800`) — tight display tracking (`-0.025em` to `-0.035em`), balanced headings (`text-wrap: balance`), zero decorative serif overrides.
- **Data & Verification Mono:** `JetBrains Mono` (`500`, `600`) — reserved strictly for 12-character confirmation receipts, verification digests, and proof badges (`font-variant-numeric: tabular-nums` across all counts and dates).

## Layout & Component Grammar

- **Guest Header & Landing (`layouts/guest.blade.php`, `home.blade.php`):** Sticky translucent white navbar (`border-bottom: 1px solid #e2e8f0`) carrying official `seal-cpsc.png` and `seal-csg.png` marks; full-bleed daylight hero (`#ffffff` → `#f8fafc`) pairing monumental `Figtree 800` headline + royal-blue primary CTA with an elevated crisp Polling Status card and 3-column bento process strip.
- **Full-Viewport Auth Split (`auth/student-login.blade.php`, `auth/staff-login.blade.php`):** Soft dot-grid `#f8fafc` left information panel separated by a `1px` vertical hairline from the pure `#ffffff` sign-in canvas, with an inset white Polling Status card.
- **Student & Admin/Staff App Shell (`layouts/student.blade.php`, `layouts/admin.blade.php`):** Fixed `252px` light `#ffffff` sidebar with `1px` border, soft `#eff6ff` active nav pills, translucent sticky white topbar, unified 4-column metric bar, high-density scannable tables, and mobile bottom navigation bar for student voters.

## Asset Provenance

- `public/images/seal-cpsc.png` — Official Camiguin Polytechnic State College institutional seal (provided by institution).
- `public/images/seal-csg.png` — Official CPSC Central Student Government seal (provided by institution).
