# Phase 2 report — Foundation

Commit `e278452` (local git only). Later phases built on top of it; see `final-report.md`.

## Environment (checked before building)

- PHP 8.3.14 CLI (WAMP), all required extensions except `sodium` (present but not enabled; not
  needed by Laravel/Fortify, not changed because it is a system-wide setting).
- Composer 2.10.2, Node 24.14.1 / npm 11.11.0.
- MySQL: WAMP ships **MySQL 9.1.0** (compatible with the MySQL 8 requirement). The WAMP services
  were stopped and could not be started without admin rights, so `mysqld.exe` from WAMP's folder
  was started as a normal background process with WAMP's own `my.ini`.
- Git was missing at first; installed by the owner during the build; repository is local only.
- Folder contained only `context.txt` (spec) — kept and git-ignored.

## Implemented

1. **Auth (Fortify)**: register (name, email, password, confirmation), mandatory email
   verification before any workspace route, resend link, login, logout, password reset, optional
   TOTP 2FA; rate limits on login, registration, reset, verification and invitations; honeypot +
   signed minimum fill time on registration; session regeneration; encrypted sessions,
   HttpOnly/SameSite cookies; CSP + security headers middleware; mail driver `log` locally.
2. **Users** with ULID `public_id`, locale, theme, planning view, platform role, suspension, 2FA
   columns. Suspended users cannot log in and are logged out on the next request.
3. **Workspaces**, members (owner/admin/member), invitations (hashed token, 7 days, bilingual
   email, email must match, single use). Personal workspace created on verification. Create,
   rename, invite, accept, change roles, remove, leave, transfer ownership, delete (owner, typed
   name confirmation, soft delete).
4. **Isolation** in three layers (route + membership middleware → 404, `BelongsToWorkspace` trait,
   policies). No sequential id in URLs or forms.
5. **Workspace switcher**: pill + bottom sheet on mobile, sidebar selector on desktop; last used
   workspace remembered.
6. **i18n** FR/EN from `lang/` only, locale from user setting → session → Accept-Language,
   switch on guest pages and in settings.
7. **Design system** tokens as CSS variables (dark + light), Inter self-hosted, tabular numbers;
   components button, input (inline validation), select, card, amount (sign + colour + word),
   status badge (word + colour), progress, bottom sheet, toast with undo, empty state, month
   switcher; `/dev/components` (local only).
8. **Navigation shell**: mobile bottom bar (Overview, Planning, +, Goals, More), desktop
   collapsible sidebar, workspace selector on top, profile at the bottom.
9. **Admin stub** `/admin`: users (suspend/activate), workspace metadata, security events, health;
   arch test forbids financial modules/tables in the admin module.
10. **Audit + security events** (field names only; hashed IP / user agent).
11. **Seeder** with invented users and spaces.

## Tests at the end of Phase 2

92 passed, 0 failed (565 assertions) — registration, verification gate on every workspace route,
resend, login/logout, lockout, password reset, suspended users, personal workspace, invitation
flow (send, accept, wrong email, expired, reuse), role matrix, non-member 404 on every `/w` route,
manipulated ids, leave/transfer rules, locale persistence and FR/EN key parity, admin access and
arch test, switcher shows only own workspaces.
