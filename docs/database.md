# Database

MySQL 8+ (InnoDB, utf8mb4). Every financial table carries `workspace_id` with a foreign key
and an index. Money is `DECIMAL(15,2)`; months are stored as the first day of the month (`DATE`).
**No totals are stored**: every balance is recomputed by the financial engine from these rows.
Every record exposed in a URL has a random `public_id` (ULID); sequential ids never leave the server.

Migrations: `database/migrations` (`0001_*` users/cache/jobs, `2026_01_01_000100` workspaces,
`000200` audit and security, `000300` all financial tables).

## Identity and workspaces

| Table | Key columns | Notes |
|---|---|---|
| `users` | public_id, name, email (unique), password, email_verified_at, locale (fr/en), theme (dark/light), planning_view (monthly/annual), platform_role (null/admin), suspended_at, two_factor_secret, two_factor_recovery_codes, two_factor_confirmed_at, last_workspace_id | No other personal data |
| `workspaces` | public_id, name, type (personal/household/trip/property/other), color, currency char(3) default CAD, start_month, opening_balance, warn_pct (80), exceed_pct (100), members_can_edit_plan, owner_id, deleted_at | Soft delete; erased for good after 30 days (`mybudgetway:purge`) |
| `workspace_members` | workspace_id, user_id, role (owner/admin/member), joined_at | Unique (workspace, user); exactly one owner |
| `invitations` | public_id, workspace_id, email, role, token_hash (SHA-256), expires_at (+7 days), accepted_at, invited_by | The clear token exists only in the email |
| `password_reset_tokens`, `sessions`, `cache`, `jobs`, `failed_jobs` | Laravel defaults | Sessions are encrypted |

## Planning

| Table | Key columns | Notes |
|---|---|---|
| `categories` | public_id, workspace_id, parent_id, kind (expense/income), name, description (encrypted), icon, color, is_essential, annual_target, warn_pct/exceed_pct overrides, sort, archived_at | `parent_id` = subcategory; plans are on top-level categories and subcategory spending rolls up |
| `income_sources` | public_id, workspace_id, category_id, member_id, name, frequency, active | Salary, benefits, rent... |
| `recurring_rules` | public_id, workspace_id, kind (income/expense/savings), category_id / income_source_id / goal_id, member_id, label, amount, frequency (weekly, biweekly, twice_monthly, monthly, quarterly, annual), interval, anchor_date, end_date, paused_at, generated_through | Generates plan entries, never transactions |
| `plan_entries` | public_id, workspace_id, month, kind (income/expense/savings), category_id / income_source_id / goal_id, member_id, amount, expected_date, recurring_rule_id, occurrence, status (expected/received/cancelled), line_key | **Unique (workspace_id, month, line_key)** → recurring generation is idempotent. `line_key` = `kind:target:member:source:occurrence` (`m` = manual line, `r{id}` = recurring rule) |
| `plan_revisions` | plan_entry_id, workspace_id, month, line_key, old_amount, new_amount, changed_by, source (manual/recurring/copy/scenario/import), scenario_id, created_at | Append-only (updates throw). "Original plan" = value at the start of the month |
| `balance_adjustments` | public_id, workspace_id, month, amount (signed), reason (encrypted), created_by | Applied to planned, actual and projected chains |
| `month_closures` | workspace_id, month, closed_at, closed_by | Unique per month; a closed month projects with actuals only |

## Tracking

| Table | Key columns | Notes |
|---|---|---|
| `transactions` | public_id, workspace_id, type (income/expense), amount (positive), occurred_on, category_id, member_id (null = shared), description, merchant, payment_method, notes (encrypted), plan_entry_id, recurring_rule_id, import_batch_id, created_by, deleted_at | One table for income and expenses; soft delete gives undo. `plan_entry_id` links a receipt to the planned income line |
| `merchant_rules` | workspace_id, merchant_key (normalised), category_id, hits | Unique (workspace, merchant_key); learned category suggestions |

## Goals

| Table | Key columns | Notes |
|---|---|---|
| `goals` | public_id, workspace_id, name, description (encrypted), target_amount, target_date, priority (1–3), image_path (private disk), status (active/paused/completed), monthly_amount | The monthly amount is planned through a `savings` recurring rule |
| `goal_movements` | public_id, goal_id, workspace_id, type (initial/contribution/withdrawal), amount, occurred_on, member_id, note (encrypted), created_by | `initial` counts toward the goal but never touches the balance |
| `goal_items` | public_id, goal_id, workspace_id, name, planned_amount, paid_amount, paid_by_member_id, status | Optional project budget |
| `goal_funding_sources` | public_id, goal_id, workspace_id, name, amount, status (confirmed/possible) | "Not financed" gap |

## What-if

| Table | Key columns | Notes |
|---|---|---|
| `scenarios` | public_id, workspace_id, name, description (encrypted), start_month, horizon_months (3/6/12/24), status (draft/applied), applied_at, created_by | |
| `scenario_changes` | public_id, scenario_id, workspace_id, target_type (category/income_source/goal/new_expense/new_income), target_id, new_line_name, mode (set/add/percent), amount, start_month, end_month, one_time | Stored as deltas over the real plan |

## Audit and security

| Table | Key columns | Notes |
|---|---|---|
| `audit_logs` | workspace_id, user_id, action, subject_type, subject_id, changed_fields (JSON, **names only**), ip_hash, created_at | Never values, amounts or descriptions |
| `security_events` | user_id, type, ip_hash, user_agent_hash, created_at | Login success/failure, lockout, role change, invitation accepted, suspension, 2FA, account deletion. IP and user agent are HMAC-SHA256 hashed with the app key |

## Import, allowance link, platform (round 2)

| Table | Key columns | Notes |
|---|---|---|
| `import_batches` | public_id, workspace_id, kind (plan/actual), source, status (preview/done/undone), payload (encrypted JSON), summary, created_by, applied_at, undone_at | One spreadsheet import; `transactions.import_batch_id` points to it so it can be undone |
| `allowance_links` | public_id, workspace_id (household), category_id, member_id, personal_workspace_id, income_source_id | Links a household allowance line to the member's personal space; `plan_entries.linked_entry_id` and `transactions.linked_transaction_id` keep both sides in sync |
| `platform_settings` | key, value, updated_by | Admin settings; secret values encrypted with the app key |
| `announcements` | public_id, title_fr/en, body_fr/en, type, display, audience, starts_at, ends_at, dismissible, once, active, created_by | Banners and popups |
| `announcement_dismissals` | announcement_id, user_id, dismissed_at | Unique per user |

## Relationships

- A user belongs to many workspaces through `workspace_members` (role on the pivot).
- A workspace has many categories, income sources, recurring rules, plan entries, transactions,
  goals, scenarios, adjustments and closures; deleting it (after the grace period) cascades to all of them.
- A plan entry has many revisions; a transaction optionally points to the plan entry it fulfils.
- A recurring rule has many plan entries (`recurring_rule_id`, nulled if the rule is cancelled; past entries stay).
- A goal has items, funding sources and movements; a scenario has changes.
- Deleting a user nulls authorship columns (`created_by`, `member_id`, ...) so shared history survives.
