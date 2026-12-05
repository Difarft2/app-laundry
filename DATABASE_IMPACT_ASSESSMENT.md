# DATABASE_IMPACT_ASSESSMENT.md

## Overview
This assessment documents the database impact of the selective BI domain rollback. All operational data is preserved. BI-specific tables and columns are marked as legacy.

## Preserved Operational Tables
These tables remain fully operational with no data changes:

| Table | Purpose | Key Data |
|---|---|---|
| `pengeluaran` | Expense recording | All expense records, categories, audit trail |
| `pembayaran` | Payment recording | All payment records, DP, pelunasan, transaction integrity |
| `pesanan` | Order management | All orders, statuses, customer info, DP tracking |
| `customers` / `pelanggan` | Customer data | All customer records, contact info |
| `layanan` / `services` | Service definitions | All laundry services, pricing |
| `metode_pembayaran` | Payment methods | All payment method configurations |
| `users` / `users` | User management | All user accounts, roles, permissions |
| `settings` | Global configuration | All app settings, branding |
| `orders` / Operational tables | Laundry operations | All laundry process data |

## BI-Specific Tables / Columns (Legacy)
These tables/columns exist but are marked as legacy. They are not used by operational code.

### Tables (BI Domain Only)
These tables contain BI-specific analytics data and are not referenced by V1 core code:

| Table | Purpose | Action |
|---|---|---|
| `finance_targets` | BI financial targets/goals | Mark as legacy |
| `finance_budgets` | BI budget planning | Mark as legacy |
| `finance_summary_snapshots` | BI periodic snapshots | Mark as legacy |
| `finance_summary_runs` | BI run records | Mark as legacy |
| `finance_summary_windows` | BI time windows | Mark as legacy |
| `bi_audit_trails` | BI audit logging | Mark as legacy |
| `finance_revenue_recognitions` | BI revenue recognition | Mark as legacy |
| `finance_refund_records` | BI refund records | Mark as legacy |
| `finance_reconciliations` | BI reconciliations | Mark as legacy |
| `finance_adjustments` | BI adjustments | Mark as legacy |
| `finance_categories` | BI expense categories | Mark as legacy |
| `finance_customer_advances` | BI customer advances | Mark as legacy |
| `finance_alert_rules` | BI alert rules | Mark as legacy |
| `finance_alert_events` | BI alert events | Mark as legacy |
| `finance_alert_reads` | BI alert reads | Mark as legacy |
| `finance_target_revisions` | BI target revisions | Mark as legacy |
| `finance_budget_revisions` | BI budget revisions | Mark as legacy |
| `finance_revenue_recognition_events` | BI recognition events | Mark as legacy |

### Columns Added by BI V2 Migrations (on Core Tables)
These columns were added to core tables by BI migrations and are now legacy:

#### On `pesanan` table:
| Column | Type | Legacy Note |
|---|---|---|
| `customer_id` | `unsignedBigInteger` | BI-only relationship, data preserved but no V1 relationship |
| `tipe_diskon` | `enum` ['persen', 'nominal'] | BI extension |
| `nilai_diskon` | `decimal(15,2)` | BI extension |
| `sub_status` | `enum` ['siap_diambil'] | BI extension |
| `provinsi_code` | `string(50)` | BI extension |
| `kota_kabupaten_code` | `string(50)` | BI extension |
| `kecamatan_code` | `string(50)` | BI extension |
| `fulfillment_type` | `enum` ['delivery', 'dropoff', 'pickup_outlet'] | BI extension |
| `nama_penerima` | `string(150)` | BI extension |
| `bukti_serah_terima` | `string(255)` | BI extension |
| `completed_at` | `timestamp` | BI extension |
| `completed_by` | `unsignedBigInteger` | BI extension |

#### On `pembayaran` table:
| Column | Type | Legacy Note |
|---|---|---|
| `kode_metode` | `string(50)` | BI extension |
| `id_percobaan` | `uuid` | BI extension |
| `parent_attempt_id` | `unsignedBigInteger` | BI extension |
| `attempt_no` | `unsignedInteger` | BI extension |
| `is_latest_attempt` | `boolean` | BI extension |
| `sumber` | `enum` ['v1', 'v2'] | Default 'v1', BI extension |

#### On `pengeluaran` table:
No BI-only columns beyond the relationships that were removed. Core expense recording preserved.

## Foreign Key Relationships Preserved
These foreign keys remain intact on operational tables:

| Parent Table | Child Table | Field | Action |
|---|---|---|---|
| `users` | `pengeluaran` | `id_user` | Preserved |
| `pesanan` | `pembayaran` | `id_pesanan` | Preserved |
| `metode_pembayaran` | `pembayaran` | `id_metode_pembayaran` | Preserved |
| `pesanan` | `pengeluaran` | `id_user` (via source) | Preserved |
| `pembayaran` | `refund` (V2) | `id_pembayaran` | Preserved (V2) |
| `pesanan` | `refund` (V2) | `id_pesanan` | Preserved (V2) |

## Foreign Key Relationships Removed (BI)
These foreign keys were BI-only and have been removed:

| Removed FK | Parent | Child | Reason |
|---|---|---|---|
| `pesanan_customer_id_foreign` | `customers` | `pesanan.customer_id` | BI-only relationship |
| `pesanan_pesanan_customer_id_foreign_key` index | `customers` | `pesanan.customer_id` | BI-only index |

## Migration Impact
### Non-Destructive Changes
- No `TRUNCATE` or `DELETE` operations on any tables
- No `DROP TABLE` operations
- No `ALTER TABLE ... DROP COLUMN` on core columns
- All BI-specific columns preserved (no data loss)
- All operational data preserved

### Schema Changes
- Removed V2 model relationships from core model definitions (`Pengeluaran.kategoriBi`, `Pengeluaran.statusHistories`, `Pengeluaran.payments`, `Pesanan.customer`, `Pesanan.refunds`, `Pesanan.discountAllocations`, `AntarJemput.kecamatan`)
- Core models now reference only V1/operational relationships
- Database schema structurally unchanged (same tables, same columns)

### Index Changes
- Dropped `pesanan_customer_id_index` and `pesanan_customer_id_foreign` foreign key index (BI-only)
- Preserved all other indexes

## Data Integrity Verification
### Operational Data Integrity (PASS)
- All expense records (`pengeluaran`) intact with audit trail
- All payment records (`pembayaran`) intact with DP/pelunasan tracking
- All order records (`pesanan`) intact with status history
- All customer records intact
- All service records intact
- All user accounts intact
- All global settings intact

### BI Data Status
- BI-specific tables exist but are legacy (not used by V1 code)
- BI-specific columns on core tables preserved (no data loss, no references)
- No BI data is being written by operational code

## Recommendations
1. **Mark BI tables as legacy** in documentation and ORM models
2. **Add migration to set BI tables to read-only** in future deployment
3. **Monitor for any orphaned BI data** during operational transactions
4. **Do not truncate or drop BI tables** — keep as historical legacy
5. **Database testing should use `laundry_phase1_test`** connection only
6. **Backup operational data** before any schema migration