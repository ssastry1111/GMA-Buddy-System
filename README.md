# GMA Buddy System — WordPress Plugin

A production WordPress plugin for [Global Mentoring Academy](https://globalmentoringacademy.com) that connects newly-arrived international students (newbies) with experienced peer supporters (buddies) at their destination city.

---

## Requirements

- WordPress 6.0+
- PHP 8.0+
- MySQL 5.7+ (Hostinger shared hosting)
- [Paid Memberships Pro (PMP)](https://www.paidmembershipspro.com/) — for premium member gating
- WP Mail SMTP — for reliable transactional email delivery
- Admin Menu Editor (optional) — for WP admin sidebar ordering

---

## Solution Overview

The plugin implements an **Option B page model**: four front-end pages each powered by a WordPress shortcode, plus a full WP admin panel (also embeddable on a front-end page via shortcode for mobile-friendly admin access).

### The Four Pages

| Page | Slug | Shortcode | Purpose |
|---|---|---|---|
| Request a Buddy | `/request-a-buddy/` | `[gma_buddy_request]` | Newbie initiates a buddy request (2-step form) |
| Become a Buddy | `/become-a-buddy/` | `[gma_buddy_become]` | Buddy registers profile, pauses, or resumes availability |
| My Buddy Status | `/my-buddy-status/` | `[gma_buddy_status]` | Buddy accepts or declines incoming requests; views active matches |
| Stop Buddying | `/stop-buddying/` | `[gma_buddy_stop]` | Buddy exits the system gracefully |

Additional shortcodes: `[gma_buddy_response]`, `[gma_buddy_offer_response]`, `[gma_buddy_guide]`, `[gma_buddy_admin_panel]`.

### Matching Logic

1. Newbie submits destination city + arrival date + university/course details.
2. Plugin queries available buddies whose `dest_city` field matches (LIKE-based, handles spelling variants).
3. If one buddy is available → auto-assigned; buddy receives an accept/decline email with a tokenised link (configurable expiry, default 7 days).
4. If multiple buddies → admin assigns manually from the Overview tab.
5. On acceptance → both newbie and buddy receive confirmation emails; admin notified.
6. Each buddy can hold up to 3 active newbies (`effective_slots_used` capacity check).

### State Machine

```
pending → awaiting_response → matched → released/cancelled
        ↘ rejected (buddy declines) → pending (re-queued)
```

Buddy availability states: `active` | `paused`. Pausing resets any `awaiting_response` requests back to `pending`.

---

## Database Tables

All tables use the `wp_` prefix (configurable via `$wpdb->prefix`).

| Table | Purpose |
|---|---|
| `wp_gma_buddy_requests` | One row per newbie request; tracks status through the state machine |
| `wp_gma_buddy_matches` | Active and historical newbie–buddy pairings |
| `wp_gma_buddy_transactions` | Audit log of every state change |
| `wp_gma_email_log` | Record of every outgoing email (recipient, subject, status, timestamp IST) |

Buddy profile data is stored in `wp_usermeta` under the `gma_buddy_profile` key.

---

## Code Structure

```
gma-buddy-system/
├── gma-buddy-system.php          # Plugin bootstrap, constants, activation/deactivation hooks
├── uninstall.php                 # Conditional data wipe on deletion (respects keep_data option)
├── README.md                     # This file
│
├── includes/
│   ├── class-db.php              # DB table creation (dbDelta), upgrade logic
│   ├── class-buddy.php           # Buddy profile CRUD, availability, capacity, city matching
│   ├── class-request.php         # Request lifecycle, state transitions, token generation
│   ├── class-notifications.php   # All outgoing emails — newbie, buddy, admin CC
│   ├── class-email-log.php       # Email log read/write helpers
│   └── class-logger.php          # Debug log (wp_options based, IST timestamps)
│
├── admin/
│   ├── class-admin-menu.php      # WP admin menu registration, all admin-post.php handlers
│   └── views/
│       ├── page-wrapper.php      # Admin page shell (tabs nav)
│       ├── tab-overview.php      # Dashboard: clickable stat tiles, active matches, pending newbies, assign buddies
│       ├── tab-buddies.php       # All buddies list with filter and admin actions
│       ├── tab-newbies.php       # All newbie requests with status filter
│       ├── tab-matches.php       # Match history with active-only filter
│       ├── tab-transactions.php  # Full audit trail
│       ├── tab-emaillog.php      # Email send history
│       ├── tab-debuglog.php      # Debug log viewer + clear
│       └── tab-settings.php      # Admin emails, from name/email, token expiry, data retention
│
├── public/
│   ├── class-shortcodes.php      # All shortcode renderers + front-end action handlers
│   └── views/
│       ├── request-step1.php     # Newbie form step 1 (personal details)
│       ├── request-step2.php     # Newbie form step 2 (destination + preferences)
│       ├── become.php            # Buddy registration / pause / resume
│       ├── become-form.php       # Buddy profile form fields
│       ├── become-newbies.php    # Buddy's view of their current newbies
│       ├── status.php            # Buddy: incoming requests + active matches
│       ├── stop.php              # Buddy exit confirmation + summary
│       ├── buddy-response.php    # Token-based accept/decline landing page
│       └── guide.php             # Public guide page
│
└── assets/
    └── css/
        └── gma-buddy-admin.css   # Admin panel + front-end panel styles
```

---

## Key Implementation Notes

### dbDelta SQL formatting
`CREATE TABLE` statements must have no inline comments, no blank lines between column definitions, and exactly two spaces before `PRIMARY KEY`. Violations cause silent table-creation failures with no error output.

### Dual-context URL logic
`tab-overview.php` (and other admin views) are included by both the WP admin panel and the front-end `[gma_buddy_admin_panel]` shortcode. URL-building checks `isset( $panel_url )` to determine context and builds `gma_panel_tab=...` or `page=gma-buddies&tab=...` links accordingly.

### No nested HTML forms
The settings page previously had Test Email and Archive forms nested inside the Save Settings form — browsers silently closed the outer form early, breaking the Save button. All forms in `tab-settings.php` are now top-level siblings.

### Clickable stat tiles
The four overview stat tiles link directly to the corresponding tab with the correct filter applied, working in both WP admin and front-end panel contexts.

### Capacity management
`effective_slots_used` counts active matches plus pending `awaiting_response` requests to prevent over-allocation when multiple requests are in-flight simultaneously.

### Email timestamps
All email log and debug log timestamps are hardcoded to `Asia/Kolkata` (IST) regardless of WordPress timezone settings.

### Token expiry
Accept/decline links embed a signed token with a configurable expiry (default 7 days, set in Settings tab). Expired tokens show a clear error with instructions to contact admin.

### Cron
A WP-Cron daily job (`gma_buddy_daily_cron`) handles token expiry cleanup and scheduled maintenance tasks.

---

## Version History

| Version | Changes |
|---|---|
| v2.4.25 | Clickable stat tiles — link to correct filtered tab in both WP admin and front-end panel contexts; "View →" hover cue added; Settings Save button fix carried forward |
| v2.4.26 | Buddy guide wording: "or migrated" → "or moved to a new country" (site no longer uses "migration") |
| v2.4.24 | Settings Save button fix — nested `<form>` tags prevented saving; orphaned `<tr>` fixed; "Settings saved" confirmation notice added; separate forms for Test Emails, Archive, Debug Package |
| v2.4.23 | Previous stable release |

---

## Deployment

1. Upload zip via **WP Admin → Plugins → Add New → Upload Plugin**.
2. The internal folder **must** be named exactly `gma-buddy-system` — WordPress uses this as the plugin slug. A mismatched name causes a fatal `Cannot redeclare` error if an older version is still active.
3. Deactivate old version first, then activate the new zip.
4. No database migrations required for patch releases — `class-db.php` uses `dbDelta` which is additive-only.

---

## Packaging & Release Standard

Every release follows these steps in order:

```
1. Edit source files in gma-buddy-system/
2. python3 /home/claude/verify-php.py ./gma-buddy-system
   — checks: curly quotes, apostrophes in single-quoted strings, escaped dollars
3. php -l on all .php files (php lint)
4. Bump Version: and GMA_BUDDY_VERSION constant in gma-buddy-system.php
5. zip -qr gma-buddy-system-vX_Y_Z.zip gma-buddy-system/
   — root folder inside zip must be gma-buddy-system/ (not plugin-build/ or any other name)
6. Unzip to /tmp, re-run verify-php.py to confirm zip integrity
7. Copy zip to /mnt/user-data/outputs/ for download
8. Push updated source + README.md to SastryFamily/GMA-Buddy-System on GitHub
```
