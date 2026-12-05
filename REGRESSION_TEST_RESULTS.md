# Regression Test Results: selective-bi-rollback

## Environment
- `APP_ENV=testing`
- `BI_DB_MIGRATION_TARGET=laundry_phase1_test`

## Backend Tests (PHPUnit)
- **Total Tests**: 52
- **Total Assertions**: 647
- **Status**: PASSED
- **Key Suites**:
  - `V1RegressionTest`: OK
  - `V1OwnerRemediationTest`: OK (covers permission escalation/hard-delete)
  - `OrderInvoiceTest`: OK (PNG generation/WA)
  - `RolePermissionTest`: OK (RBAC matrix)

## Frontend Tests
- **Type Check**: `npx vue-tsc --noEmit` - PASSED.
- **Production Build**: `npx vite build` - PASSED.
- **Lint**: `npx eslint .` - PASSED.

## Core Feature Matrix
- [x] Order Lifecycle (Create/Update/Status)
- [x] Payment Recording (DP/Settlement)
- [x] Simple Expenses (CRUD)
- [x] Invoice PNG / Receipt PNG
- [x] WhatsApp/WAHA Integration
- [x] QR Nota Scan
- [x] RBAC (AdminManageable allowlist)
