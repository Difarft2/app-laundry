# Finance-Simple Specification (Post-BI Rollback)

## V1 Endpoints (unchanged)
- `GET /api/v1/expenses` — list expenses (guard: `finance.view`)
- `POST /api/v1/expenses` — create expense (guard: `finance.manage`)
- `GET /api/v1/expenses/{id}` — show expense
- `PUT /api/v1/expenses/{id}` — update expense (guard: `finance.manage`)
- `PATCH /api/v1/expenses/{id}/status` — change status (guard: `finance.manage`)
- `PATCH /api/v1/expenses/{id}/correct` — correct expense (guard: `finance.manage`)
- `POST /api/v1/expenses/{id}/void` — void expense (guard: `finance.manage`)

## Invoice PNG (protected)
- `GET /api/v1/orders/{id}/invoice` — returns PNG image (guard: `orders.view`)
- `POST /api/v1/orders/{id}/invoice/whatsapp` — send via WAHA (guard: `orders.view`)
- Controllers: `OrderInvoiceImage`, `OrderReceiptImage`

## Payment V1 Path
- `POST /api/v1/payments` — create payment (guard: `payments.view` or `finance.manage`)
- `GET /api/v1/payments` — list payments
- `GET /api/v1/payments/{id}` — show payment
- Model: `Pembayaran` with `jumlah_bayar`, `amount_received`, `amount_applied`, `change_amount`

## Cash & Methods
- `GET /api/v1/payment-methods` — list
- `GET /api/v1/payment-methods/{id}` — show
- `GET /api/v1/services` — list layanan
- `GET /api/v1/service-times` — list waktu layanan

## RBAC for Finance V1
- Permission `finance.view` — view finance data
- Permission `finance.manage` — manage (create/update/void) expenses
- Permission `orders.view` — view orders and invoice
- Permission `bi.*` — remain in DB but not granted to any role via V1 API; V1 endpoints reject `bi.*` prefix management

## Data Preserved
- All `pengeluaran` rows (expenses) remain with their columns (`kode_pengeluaran`, `kategori`, `deskripsi`, `jumlah`, `tanggal`, `status_pengeluaran`, etc.)
- All `pesanan` rows remain; `customer_id` column added by migration `2026_11_29_000002` stays (FK to BI `customers` table; operational UI no longer references it)
- All `pembayaran` rows remain; V2 relationships (`attemptEvents`) marked V2-only, core V1 does not read them
- `bi.*` permission rows in `permissions` table preserved for historical/audit purposes; no grants assigned via V1

## What Changed
- BI V2 periodic summaries, dashboards, reports, and advanced finance screens removed
- Operational UI no longer calls `/v2/...` endpoints; fallback to V1 where possible
- BI `customers` table data preserved but no UI reads it; migration FK/index kept for potential re-integration
- `bi.*` permissions remain in migrations as forward-only reconciliation; not assigned to any role via V1