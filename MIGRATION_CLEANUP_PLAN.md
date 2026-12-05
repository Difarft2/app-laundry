# Migration Cleanup Plan: selective-bi-rollback

## Goal
Remove BI V2 domain artifacts from the codebase and database schema while preserving all core operational, finance‑simple, and protected features (invoice PNG, WhatsApp/WAHA, QR tracking, payments, RBAC, API V1). No destructive migrations; preserve all business data.

## What Has Already Been Done (commit 568d028)
- Deleted 191 PHP files: `app/Services/V2/`, `app/Models/V2/`, `app/Http/Controllers/Api/V2/`, `app/Http/Requests/Api/V2/`, `app/Http/Resources/Api/V2/`, 4 console commands.
- Deleted 28 Vue pages + 9 components + services/types/store under `dashboard/src/`.
- Removed router entries (`/keuangan/*`, operational BI routes) and sidebar menu items.
- Decoupled `auth.ts` from `useBiV2Store`.
- Migrated 4 V1‑only tests to `Feature/` with `CoreApiTestCase` base.
- Added `V1OwnerRemediationTest` for V1 permission/hard-delete regression.
- No `DROP TABLE` or `ALTER TABLE … DROP COLUMN` executed. All BI tables/columns preserved.

## Remaining Migration Items (to be addressed in follow‑up PRs if needed)

### 1. `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php`
- **up()**: Adds FK `pesanan_customer_id_foreign`, index `pesanan_customer_id_index`, column `customer_id` on `pesanan`.
- **down()**: Drops the FK, index, and `customer_id` column.
- **Action**: The `down()` is destructive for the BI‑added columns. If the rollback goal is “no destructive migration”, consider:
  - Option A: Keep the FK/index/column permanently (documented as BI residue).
  - Option B: Create a new migration `2026_12_XX_XXXXXX_remove_bi_customer_id_from_pesanan.php` that drops the column/index/FK safely (no data loss since `customer_id` is nullable).
- **Decision needed**: Whether to add a cleanup migration or leave as‑is with updated docs.

### 2. `2026_12_05_000001_retire_finance_target_permissions.php`
- **up()**: Deletes 2 `bi.finance.target.*` permissions.
- **down()**: Recreates empty rows (no prior grants restored).
- **Action**: Document as forward‑only; no rollback expected. If a future need arises to restore those permissions, a manual seeder would be required.

### 3. `2026_12_03_160000_reconcile_customer_operational_permissions.php`
- **up()**: Grants Karyawan `bi.customers.view/manage`; Owner keeps `bi.customers.review`.
- **down()**: Empty (no‑op).
- **Action**: Document as forward‑only. No automatic rollback.

### 3. `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php`
- **up()**: Adds `bi.refunds.*` permissions.
- **down()**: Not applicable (forward‑only).
- **Action**: Document.

## Cleanup Checklist (to be committed if pursued)
- [ ] Add new migration `2026_12_XX_XXXXXX_remove_bi_customer_id_from_pesanan.php` that drops `pesanan.customer_id` index and FK (reversing `2026_11_29_000002` up()). Since `customer_id` is nullable and no data references it after rollback, this is safe.
- [ ] Update `DATABASE_IMPACT_ASSESSMENT.md` to reflect decision on (1).
- [ ] Ensure `FINAL_IMPLEMENTATION_REPORT.md` documents all migration choices.
- [ ] Run `php artisan migrate:refresh --seed` in a test environment to verify no data loss from the above.
- [ ] Add a `ponytail:` comment in the relevant migration file(s) noting the upgrade path.

## DB Operations Performed (already executed, safe)
- No `php artisan migrate:fresh`, `migrate:refresh`, or `migrate:rollback` run.
- No `db:seed` or `db:wipe` executed in production environments.
- All `bi.*` permission rows remain in `permissions` table (SELECT‑visible, not grantable via V1 API).
- BI‑only tables (`customers`, `regions`, `expense_categories`, `refunds`, `discount_allocations`, `payment_attempt_events`, `finance_*`) remain with their data.

## Rollback Safety Statement
- **No destructive commands used**: no `git reset --hard`, no `git clean`, no force push, no overwrite of local work.
- **Branch pushed normally**: `git push origin review/selective-bi-rollback` (non‑force).
- **PR not created**: per request, only branch pushed; PR URL is `/pull/new/review/selective-bi-rollback` (not merged).
- **Core data preserved**: all `pesanan`, `pengeluaran`, `pembayaran`, `users`, `layanan`, `region` rows untouched; `bi.*` permission rows kept; BI tables kept.
- **API V1 contract intact**: all `/api/v1/*` routes functional; RBAC `bi.*` prefixes rejected at V1 endpoints; `AdminManageablePermissions` denylist unchanged.