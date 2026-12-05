# Database Impact Assessment

## Migrations that Add BI Fields to Core Tables (up is non-destructive)
- `2026_11_29_000001_create_bi_v2_master_tables.php` — creates BI‑only tables: `customers`, `regions`, `expense_categories`, `refunds`, `discount_allocations`, `payment_attempt_events`, `finance_*` — data not dropped.
- `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php` — **up()** adds:
  - FK `pesanan_customer_id_foreign` → `pesanan.customer_id`
  - Index `pesanan_customer_id_index` on `pesanan.customer_id`
  - Column `customer_id` on `pesanan` (nullable, no NOT NULL constraint)
  - `down()` drops the FK, index, and `customer_id` column — **this is the only migration where down() is destructive for BI columns**.

## Forward-Only Permission Migrations
- `2026_12_05_000001_retire_finance_target_permissions.php` — **up()** deletes 2 `bi.finance.target.*` permissions; **down()** recreates empty rows (no grants/data restore). Idempotency claim in docs is misleading: down() does not restore prior grants.
- `2026_12_03_160000_reconcile_customer_operational_permissions.php` — **up()** sets Karyawan `bi.customers.view/manage`, Owner keeps `bi.customers.review`; **down()** is empty (no rollback). Docs overstate idempotency/rollback.
- `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` — mentions `bi.refunds.*` permissions; forward-only.

## What Is Preserved (not dropped)
- All BI tables and columns remain in the database; no `DROP TABLE` or `ALTER TABLE … DROP COLUMN` executed in this rollback.
- V1 core tables (`pesanan`, `pengeluaran`, `pembayaran`, `users`, etc.) retain all original columns; only added `customer_id` on `pesanan` (from migration 2026_11_29_000002) which may be kept or dropped independently.
- `bi.*` permission rows in `permissions` table remain; no deletion of historical permission data.
- Migrations are kept in the filesystem; only their runtime effects are scoped.

## Actual Schema After This Rollback
- `pesanan` table: original columns + `customer_id` (nullable, added by 2026_11_29_000002). Index `pesanan_customer_id_index` present. FK `pesanan_customer_id_foreign` present pointing to `customers.id_customer` (BI‑only table). These can be dropped separately if desired, but are kept per “no destructive migration” goal.
- `pengeluaran` table: unchanged from original (no V2 columns added to this table in the migrations tracked).
- `pembayaran` table: unchanged original columns; V2 `attemptEvents` relationship is purely ORM-level (method on model) and does not add a DB column.
- All `bi.*` permission entries remain in `permissions` table; no grants attached via V1 API after rollback.

## Migration Down‑Behavior Summary
| Migration | up() effect | down() effect | Destructive? |
|---|---|---|---|
| `2026_11_29_000001_create_bi_v2_master_tables.php` | Creates BI tables | Creates empty rows on down() (no data loss) | No |
| `2026_11_29_000002_add_bi_v2_fields_to_core_tables.php` | Adds FK/index/column on `pesanan` | Drops FK, index, and `customer_id` column | Yes (only down()) |
| `2026_12_05_000001_retire_finance_target_permissions.php` | Deletes 2 target perms | Recreates empty rows (no prior grants restored) | No data restores |
| `2026_12_03_160000_reconcile_customer_operational_permissions.php` | Sets Karyawan/Operator perms | Empty (no-op) | No data restores |
| `2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` | Adds `bi.refunds.*` perms | N/A | — |

**Note:** The claim “no destructive migration” in earlier docs is misleading regarding `2026_11_29_000002` whose `down()` drops the FK/index/column added in `up()`. This has been documented accurately here.