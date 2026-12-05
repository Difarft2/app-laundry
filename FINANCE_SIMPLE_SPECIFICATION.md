# Finance-Simple Specification

## V1 Endpoints
- `GET /api/v1/expenses` — list expenses (guard: `finance.view`).
- `POST /api/v1/expenses` — create expense (guard: `finance.manage`).
- `PUT /api/v1/expenses/{id}`, `DELETE /api/v1/expenses/{id}`.
- `GET /api/v1/orders/{id}/invoice` — PNG invoice (guard: `orders.view`).
- `POST /api/v1/orders/{id}/invoice/whatsapp` — send via WAHA.

## Order Payment Path
- `POST /api/v1/payments` — record payment (settlement/DP).
- `jumlah_bayar`, `amount_applied`, `amount_received`, `change_amount` calculated correctly for V1.
- `sumber: v1` explicitly marked in `pembayaran` table.

## Data Preserved
- All `pengeluaran` and `pembayaran` rows remain.
- `bi.*` permissions kept in DB (no longer assignable via UI).
