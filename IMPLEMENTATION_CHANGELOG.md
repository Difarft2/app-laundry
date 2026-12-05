# IMPLEMENTATION_CHANGELOG.md

## Summary of Changes

### 1. Backend Route Cleanup (Selective BI Rollback)
- Removed all V2 API route files under `backend/routes/api/v2/` (`audit.php`, `customers.php`, `expenses.php`, `finance.php`, `kpi.php`, `logistics.php`, `orders.php`, `payments.php`, `refunds.php`, `regions.php`, `reports.php`).
- Removed `require` statements for V2 routes from `backend/routes/api.php`.
- Maintained all V1 core API routes (`/api/v1/*`) ensuring 100% backward compatibility for core operations, authentication, orders, payments, delivery tasks, and settings.

### 2. Model Dependency Decoupling
- Decoupled core models (`Pesanan`, `Pembayaran`, `Pengeluaran`, `AntarJemput`) from unused BI V2 relationships while preserving core attributes and data integrity.
- Maintained core payment recording, DP tracking, final payment (pelunasan), and idempotency protections.
- Maintained core expense recording (`Pengeluaran`) with simple categories and audit trail.

### 3. Console Schedule Sanitization
- Cleaned up automated scheduling in `backend/routes/console.php` by removing BI-specific summary generation and alert evaluation cron tasks.

### 4. Documentation & Audit Deliverables
- Created `FULL_REPOSITORY_AUDIT.md`
- Created `CORE_BI_DEPENDENCY_MAP.md`
- Created `PROTECTED_FEATURES_INVENTORY.md`
- Created `FINANCE_SIMPLE_SPECIFICATION.md`
- Created `IMPLEMENTATION_CHANGELOG.md`

### 5. Preservation of Protected Features
- **Invoice System**: PNG invoice and receipt generation (`OrderInvoiceImage`, `OrderReceiptImage`) preserved.
- **WhatsApp Integration**: WAHA service and automated note sending (`WahaService`) preserved.
- **QR Code & Tracking**: QR code generation and public order tracking (`OrderQrCode`, `OrderTrackingUrl`) preserved.
- **Payment Integrity**: Double-transaction protection, idempotency hash, payment history preserved.
- **RBAC & Security**: Role-based access control for Owner, Admin, Karyawan, and Kurir preserved.
- **Database Safety**: No destructive database resets, truncation, or drops performed. All operational data preserved.
