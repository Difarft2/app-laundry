# Protected Features Inventory

## Core Services Preserved
- `App\Services\OrderInvoiceImage` — invoice PNG generation.
- `App\Services\OrderReceiptImage` — receipt PNG generation.
- `App\Services\OrderQrCode` — QR code generation (nota code payload).
- `App\Services\OrderTrackingUrl` — tracking URL creation (LANDING_URL).
- `App\Services\WahaService` — WhatsApp integration.
- `App\Services\OrderStatusFlow` — order status flow logic.

## Core Controllers
- `App\Http\Controllers\Api\V1\OrderController` — V1 order CRUD + invoice/WA.
- `App\Http\Controllers\Api\V1\PengeluaranController` — V1 simple expense CRUD.
- `App\Http\Controllers\Api\V1\DashboardController` — V1 dashboard metrics.
- `App\Http\Controllers\Api\V1\AuthController` — auth login.
- `App\Http\Controllers\Api\V1\UserController` — user management.
- `App\Http\Controllers\Api\V1\RolePermissionController` — safe RBAC management.

## RBAC Protection
- `App\Support\AdminManageablePermissions`: strict allowlist for Karyawan/Kurir management.
- Rejection of `bi.*` permission management through V1 endpoints.
- Rejection of Owner/Admin management by Admin role.

## What Was Removed
- All `/api/v2/*` endpoints.
- All BI finance dashboard and reporting screens.
- BI scheduled commands.
- V2 imports and stores from frontend.
