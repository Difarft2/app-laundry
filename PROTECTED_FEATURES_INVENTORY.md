# Protected Features Inventory

## Core Services Preserved (not touched)
- `App\Services\OrderInvoiceImage` — invoice PNG generation
- `App\Services\OrderReceiptImage` — receipt PNG generation
- `App\Services\OrderQrCode` — QR code generation
- `App\Services\OrderTrackingUrl` — tracking URL creation
- `App\Services\WahaService` — WhatsApp integration
- `App\Services\OrderStatusFlow` — order status flow logic

## Core Controllers Preserved
- `App\Http\Controllers\Api\V1\OrderController` — V1 order CRUD
- `App\Http\Controllers\Api\V1\PengeluaranController` — V1 expense CRUD
- `App\Http\Controllers\Api\V1\DashboardController` — V1 dashboard
- `App\Http\Controllers\Api\V1\AuthController` — auth login
- `App\Http\Controllers\Api\V1\UserController` — user management

## Core Models Preserved
- `App\Models\Pesanan` — order core
- `App\Models\Pengeluaran` — expense core
- `App\Models\Pembayaran` — payment core
- `App\Models\User` — user core
- `App\Models\MetodePembayaran` — payment method core
- `App\Models\Layanan` — service core
- `App\Models\DetailPesanan` — detail order core
- `App\Models\AntarJemput` — logistics task core
- `App\Models\ProsesLaundry` — process core
- `App\Models\Region` — region core (operational, not BI-only after rollback)

## RBAC Preserved
- `Spatie\Permission\Permission` — grants/revokes via V1 endpoints
- `Spatie\Permission\Role` — role assignment
- `App\Support\AdminManageablePermissions` — denylists `bi.*` prefixes; V1 permission matrix intact
- `RolePermissionSeeder` — preserves each role's access; bi.* rejected at V1 API

## Finance-Simple Path (kept)
- `POST /api/v1/expenses` CRUD guarded by `finance.view`/`finance.manage`
- `GET /api/v1/expenses` list
- Invoice PNG via `OrderInvoiceImage`
- No V2 finance endpoints active; all `finance:*` permissions remain in DB as data only

## Protected API V1 Contract
- `/api/v1/auth/me`
- `/api/v1/users`
- `/api/v1/services`
- `/api/v1/payment-methods`
- `/api/v1/payments` (create, show)
- `/api/v1/orders` (index, show)
- `/api/v1/expenses` (index, store, show)
- `/api/v1/delivery-tasks` (index, show)
- `/api/v1/dashboard` (metrics revenue, totalOrders)
- `/api/v1/orders/{id}/receipt` (PNG image)
- `/api/v1/orders/{id}/invoice` (new in 72e1a20, V1 endpoint)

## What Was Removed (BI Only)
- All `/api/v2/*` endpoints and controllers
- All `finance:p4/p5` target/reconciliation/alert screens beyond V1 simple view
- BI Vue dashboard pages (`/keuangan/*`)
- Operational BI pages (`/operations/customers`, `/operations/logistics`, `/operations/payments/attempts`, `/operations/regions`)
- BI console commands (`bi:payments:expire-due`, `finance:evaluate-alerts`, `finance:generate-summaries`, `finance:backfill-revenue-recognitions`)
- BI store `useBiV2Store`, types `bi-v2`, icons, router entries, sidebar menu items
- V2 relationships added to shared models (marked V2-only; core does not read them)