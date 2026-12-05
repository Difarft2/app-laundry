# Core BI Dependency Map

## Namespaces & Directories Removed
- `backend/app/Services/V2/` — all V2 service layer.
- `backend/app/Models/V2/` — all V2 Eloquent models.
- `backend/app/Http/Controllers/Api/V2/` — V2 API controllers.
- `backend/app/Http/Requests/Api/V2/` — V2 form requests.
- `backend/app/Http/Resources/Api/V2/` — V2 resource responses.
- `backend/tests/Feature/V2/` — removed.
- `backend/tests/Unit/V2/` — removed.
- `dashboard/src/services/http-v2.ts`, `bi-v2.ts` — V2 HTTP clients.
- `dashboard/src/types/bi-v2.ts` — V2 TypeScript types.
- `dashboard/src/stores/biV2.ts` — V2 Pinia store.
- `dashboard/src/components/main/bi/v2/` — all BI components.
- `dashboard/src/views/BI/V2/` — all BI Vue pages.
- `dashboard/src/views/Operational/` — all BI-dependent operational views.

## Core Models Cleaned (V2 refs removed)
- `App\Models\Pesanan`: removed `customer()`, `refunds()`, `discountAllocations()`.
- `App\Models\Pembayaran`: removed `attemptEvents()`, `refunds()`.
- `App\Models\Pengeluaran`: removed `kategoriBi()`, `statusHistories()`, `payments()`.
- `App\Models\AntarJemput`: removed `kecamatan()`.

## DB Columns / Tables Preserved (historical data)
- All `bi.*` permission rows remain.
- All BI tables (`customers`, `regions`, `finance_*`, etc.) remain.
- Migration `2026_11_29_000002` FK/index/column `customer_id` on `pesanan` remains.

## V1 Compatibility
- All `/api/v1/*` routes functional.
- `RolePermissionController` reject `bi.*` prefix management.
- `OrderInvoiceImage` (PNG) asserts correctly via V1 order detail.
