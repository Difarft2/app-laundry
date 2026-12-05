# Implementation Changelog: selective-bi-rollback

## 2026-12-05 (HEAD 5eaeba4)
- **Full V2 Removal**: 191 PHP files (backend V2), 31 V2 tests, 28 Vue BI pages, 9 components, V2 stores/types/services deleted.
- **Dead Code Cleanup**: `http-v2.ts`, `operational.ts`, and `Operational/Dashboard.vue` (dead) removed.
- **Router Cleanup**: Removed all `/keuangan/*` and `/operations/*` (BI-dependent) routes.
- **Sidebar Cleanup**: Removed `financeItems` (7 items) from sidebar menu.
- **Model Refactoring**: Removed all `App\Models\V2` imports and relationship methods from core models.
- **V1 Hardening**: Added `AdminManageablePermissions` for strict RBAC control; fixed V1 dashboard to avoid V2 dependencies.
- **Test Results**: 52 tests, 647 assertions PASSED.
