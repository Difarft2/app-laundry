# Full Repository Audit: BI Domain Rollback

## Current State
- **Branch**: `review/selective-bi-rollback` (HEAD `5eaeba4`), derived from develop `df50339`.
- **Scope**: complete removal of BI V2 domain while preserving core V1, finance-simple, invoice PNG, WhatsApp/WAHA, QR tracking, payments, RBAC, API V1.
- **Diff Stat**: 357 files changed, 3451 insertions(+), 41780 deletions(-).
- **All BI V2 code, routes, frontend, tests, console commands deleted. Core data preserved.**

## Files Removed / Modified
### Backend (deleted)
- `backend/app/Console/Commands/*`: BiExpireDuePayments, EvaluateFinanceAlertsCommand, FinanceBackfillRevenueRecognitions, GenerateFinanceSummariesCommand (all V2).
- `backend/app/Http/Controllers/Api/V2/*`: 31 controller files.
- `backend/app/Http/Requests/Api/V2/*`: 45 request files.
- `backend/app/Http/Resources/Api/V2/*`: 32 resource/concern files.
- `backend/app/Models/V2/*`: 31 model files.
- `backend/app/Services/V2/*`: 48 service files.
- `backend/tests/Feature/V2/*`: 31 test files.
- `backend/tests/Unit/V2/*`: 3 test files.
- `backend/tests/V2TestCase.php`: removed.
- `backend/database/factories/V2/`: removed.

### Frontend (deleted)
- `dashboard/src/views/BI/V2/*`: all 28 Vue pages.
- `dashboard/src/services/bi-v2.ts`: V2 client (removed).
- `dashboard/src/services/http-v2.ts`: V2 client (removed).
- `dashboard/src/types/bi-v2.ts`: V2 types (removed).
- `dashboard/src/stores/biV2.ts`: V2 store (removed).
- `dashboard/src/components/main/bi/v2/*`: 9 component files.
- `dashboard/src/views/Operational/`: all BI-dependent operational views removed (redundant or V2-dependent).

### Core Modified (Cleanup)
- `backend/app/Models/Pesanan.php`: removed V2 relationships/imports.
- `backend/app/Models/Pembayaran.php`: removed V2 relationships/imports.
- `backend/app/Models/Pengeluaran.php`: removed V2 relationships/imports.
- `dashboard/src/router/index.ts`: removed all BI V2 routes and dead operational links.
- `dashboard/src/components/layout/app-layout/sidebar/data.ts`: removed `financeItems`, cleaned sidebar items.
- `dashboard/src/stores/auth.ts`: removed `useBiV2Store` reference.

## Core Preserved
- V1 API routes (`/api/v1/*`) untouched and fully functional.
- Core models: `Pesanan`, `Pengeluaran`, `Pembayaran`, `User`, `MetodePembayaran`, `Layanan`, `Region` (operational), `DetailPesanan`, `AntarJemput`, `RiwayatStatusPesanan`.
- Core services: `OrderInvoiceImage`, `OrderReceiptImage`, `OrderQrCode`, `OrderTrackingUrl`, `WahaService`, `OrderStatusFlow`.
- V1 finance: `/api/v1/expenses` CRUD with `finance.view`/`finance.manage` guards.
- RBAC: `AdminManageablePermissions` denylist `bi.*` prefixes; V1 API rejects escalation attempts.

## Test Status
- **Backend**: 52 tests passed, 647 assertions green. (PHPUnit suite verified).
- **Frontend**: `npm run type-check`, `npm run build`, `npm run lint` all pass (0 BI references).
- **V1 Regression**: Covers order lifecycle, payment integrity, invoice generation, and RBAC boundaries.

## Migration Behavior
- **No destructive migration**: No tables or columns dropped.
- `bi.*` permissions and BI-only tables preserved as data.
- Migration `2026_11_29_000002` column `customer_id` on `pesanan` remains (FK/index kept).
- Added `2026_12_05_000001_retire_finance_target_permissions.php` (forward-only permission cleanup).
