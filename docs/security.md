# Security and privacy

## Workspace isolation — three layers

1. **Routes + middleware.** Everything inside a workspace lives under `/w/{workspace:public_id}/...`
   in the `auth + verified + workspace.member` group (`routes/web.php`, `routes/workspace.php`).
   `EnsureWorkspaceMember` returns **404** to anyone who is not a member (the workspace's existence
   is not revealed). Child records use scoped route bindings, so a valid id from another workspace
   is also a 404. Unverified users are stopped before any route-model lookup (`EnsureEmailIsVerified`
   is placed before `SubstituteBindings` in the middleware priority).
2. **Model layer.** `App\Modules\Shared\Concerns\BelongsToWorkspace` (on every financial model)
   adds a global scope on the current workspace, fills `workspace_id` on create, and refuses to
   save or delete a row of another workspace (`WorkspaceMismatchException` → 404).
3. **Policies.** `WorkspacePolicy` and `TransactionPolicy` are checked in every controller action
   and Livewire action (Livewire components re-check membership on every request; their
   workspace/scenario ids are `#[Locked]`).

Tests: `tests/Feature/Workspaces/IsolationTest.php` loops over **every** `/w/...` route and method
as a non-member and expects 404; `AcceptanceScenariosTest` (Scenario H) tries manipulated ids.

## Roles

| Action | Owner | Admin | Member |
|---|---|---|---|
| View, reports, export, add own transactions, goal contributions | yes | yes | yes |
| Edit or delete others' transactions | yes | yes | no |
| Edit plan, categories, income sources, recurring items, goals, scenarios | yes | yes | yes if "members can edit the plan" is on (default on) |
| Invite / remove members, change roles (never on the owner, never to "owner") | yes | yes | no |
| Workspace settings, delete workspace, transfer ownership | yes | no | no |
| Leave the workspace | must transfer ownership first | yes | yes |

Tested in `RoleMatrixTest`, `MembershipRulesTest`, the authorization sweep in `AcceptanceScenariosTest`.

## Authentication (Laravel Fortify)

- Registration (name, email, password ≥ 10 chars with letters and numbers, confirmation), bcrypt.
- Mandatory email verification before any workspace route; resend link (throttled 6/min).
- A personal workspace is created automatically when the email is verified.
- Login throttled to 5 attempts per minute per email + IP (Fortify limiter, fires `Lockout`).
- Registration: honeypot field + signed minimum fill time (3 s), 5 registrations / hour / IP.
- Password reset: 5 requests / 10 min per email + IP; the response never reveals whether an
  account exists.
- Optional TOTP two-factor authentication with recovery codes.
- Suspended users cannot log in, and are logged out on their next request.
- Session regeneration on login, encrypted database sessions, `HttpOnly`, `SameSite=Lax`,
  `Secure` cookie in production (`SESSION_SECURE_COOKIE=true`), CSRF on every form.
- Invitations: random 64-char token, only its SHA-256 hash is stored, 7-day expiry, single use
  (row lock), the logged-in email must match the invited email; 20 invitations / hour / user.

## Headers (`SecurityHeaders` middleware)

`Content-Security-Policy` with a per-request nonce: `default-src 'self'`, scripts only from the
app (+ nonce; `'unsafe-eval'` is required by Alpine.js), `frame-ancestors 'none'`,
`object-src 'none'`, `form-action 'self'`, no third-party origin at all. Also
`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`,
`Permissions-Policy`, `Cross-Origin-Opener-Policy`, HSTS over HTTPS, and `Cache-Control: no-store`
for authenticated pages.

## Platform administration

Separate `/admin` route group and `platform.admin` middleware (404 for others). Admins see users
(suspend/activate), workspace metadata (name, type, member count), security events and service
health. They never see amounts, transactions, plans, goals or reports, and they cannot open any
`/w/...` route (not members). An architecture test (`tests/Arch/ArchitectureTest.php`) fails if
anything in `App\Modules\Admin` or `App\Modules\Platform` uses a financial module or names a
financial table.

Admin settings (`platform_settings`): secrets (SMTP password, maintenance bypass code) are
encrypted with the application key, never rendered back (only "a value is saved"), and every
change is audited with the key name only. Uploaded SVG logos are sanitised (no scripts, event
handlers, `<use>`/`<image>`/`foreignObject`, external links, entities) and served with
`Content-Security-Policy: default-src 'none'; sandbox`; PNG files are decoded and re-encoded.
Legal pages written by the admin are Markdown with raw HTML stripped and unsafe links removed.
Optionally, admins must have two-step verification to open `/admin`.

**The one exception to "admins never see finances":** the encrypted database backup on the
System page dumps every table (it does so generically, without naming any). It is limited to
admins with two-step verification, asks for their current password, is encrypted with AES-256
using an archive password chosen at download time (never stored), is throttled, and each
download is written to the admin audit log.

## Logs, audit, privacy

- `audit_logs` store the **names** of changed fields only; `security_events` store hashed IP and
  user agent. Tests assert that amounts and descriptions never appear in audit logs or in
  `laravel.log`.
- Request bodies are never logged; passwords are never flashed back to forms.
- Encrypted at rest (Laravel `encrypted` cast): transaction notes, category/goal/scenario
  descriptions, goal movement notes, adjustment reasons. Amounts and transaction descriptions stay
  plain so search and totals work (protect them with database/disk encryption at the host).
- No external services: no CDN, no analytics, no AI, no bank connection. Fonts and Chart.js are
  bundled locally.
- Goal images: validated (jpg/png/webp, 2 MB, dimensions), random file names, stored on the
  private disk and streamed only to members.
- CSV/Excel exports neutralise spreadsheet formulas in text cells.
- The PWA service worker caches only static build files and the offline page — never a page,
  a Livewire response or any financial figure.
- Offline mode (admin switch `features.offline`, on by default) — see "Offline mode" below.

## Offline mode

What the device keeps, so the person can read their latest figures and add incomes or expenses
without a connection (`resources/js/offline`, `App\Modules\Offline`):

- **Only through the app's own encrypted store** (IndexedDB `mbw-offline`): every record is
  encrypted with AES-GCM 256 by a key made on the device as a non-extractable `CryptoKey`
  (scripts can use it, never read it out). Each record's additional data binds it to its owner
  and its name. Without IndexedDB or WebCrypto (some private windows, plain http) nothing is
  kept, never in clear. The service worker cache still holds no figure.
- **Minimal copy** (`SnapshotBuilder`): the current month's figures as the overview shows them,
  the month's lines, the last 10 operations (date, category, amount) and the choices of the
  offline form (categories, member names). No notes, merchants, descriptions, plan history,
  goal or debt details. Dropped after 30 days. Served with `no-store`, members only (404 for
  others, like every `/w/...` route).
- **Owner**: pages give the device a keyed hash of the account (HMAC with the app key, never the
  id or the email). Another account on the device → everything of the previous one is erased.
- **Logout** erases everything (key included); when entries made offline are still waiting,
  the person is asked first. A page seen logged out (session over) erases the figures and keeps
  the waiting entries encrypted and hidden until the same person logs in again (then sent).
  Copies of spaces the person left are erased at the next visit. Admin switch off → figures
  erased on devices at their next visit; entries already waiting are still accepted.
- **Sending entries made offline** (`POST /w/{ws}/offline/transactions`): session + CSRF,
  membership, `createTransaction` policy and the same validation as Quick Add. Each entry
  carries a UUID made on the device, stored in `transactions.client_uuid` (unique per space):
  a second sending (retry, two tabs, lost answer) returns the first result and creates nothing,
  also after the transaction was deleted; an id of another member gets 409. A month closed
  meanwhile is saved and marked to review (never reopened); a month settled between members
  refuses (422, the person changes the date). Entries the server refuses stay on the device,
  marked "to correct" or "refused", until the person corrects or deletes them: nothing is
  dropped silently. Sending is serialised across tabs (Web Locks).
- Tests: `tests/Feature/Offline/OfflineModeTest.php`; in a real browser:
  `node scripts/offline-check.cjs <url>` on a demo database.
- Users can export all their data (Excel) and delete their account (password + confirmation):
  they leave shared spaces, their single-member spaces are soft deleted and erased after 30 days.

## Production checklist

`APP_ENV=production`, `APP_DEBUG=false`, HTTPS only, `SESSION_SECURE_COOKIE=true`, real SMTP,
strong database password, `storage/` not web-accessible (only `public/` is the document root),
`php artisan config:cache route:cache view:cache`, scheduler cron, encrypted backups
(docs/backup.md).
