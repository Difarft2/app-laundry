# BACKEND BI DEPENDENCY AUDIT — PR #32

Branch: `fix/full-management-system-remediation`
HEAD (pre-change): `6af94be64d85a5a0eed31bc28b1146eee55707c7`
Scope: backend Laravel + active frontend (`dashboard/`) consistency, no DB `laundry` mutation, no historical migration edits.

## 0. Product model

The system is simplified into **three domains** — **Operasional**, **Keuangan**, **Administrasi**. "BI" is **not** a separate feature domain. The internal namespace `App\Models\V2`, `App\Services\V2`, `routes/api/v2`, permission prefix `bi.*`, and `views/BI` are implementation details of the Keuangan/Operasional features; retaining a namespace does **not** make something a separate BI product. A component is only kept if it is a real dependency of a kept Operasional/Keuangan feature, a documented compatibility API, or a historical-data reader. "Not found in frontend" was **not** used as proof of non-use; backend callers, route registration, dependency injection, event/listener registration, job dispatch, migrations, seeders, and tests were all checked.

## 1. Method

- `git status`, branch + HEAD recorded. No `git reset`/`git clean`/`git stash`/force-push/merge. No uncommitted work overwritten.
- Cross-file reference scan over `app/`, `routes/`, `database/`, `tests/`, `dashboard/src/` (excluding `vendor`, `node_modules`, `dist`) for every named symbol, `bi.*`, `FinanceTarget`, `FinanceControlController`, `FinanceReportController`, `FinanceAlertController`, `FinanceSummaryController`, `FinanceServicePerformanceController`, `KpiController`, `ReportDefinitionCatalog`, `ReportService`, `CashOutflows`, `FinanceP4Targets`, `FinanceP5Alerts`, `FinanceP3`, `FinanceP4`, `FinanceP5`, `FinanceTargetService`, `FinanceTargetRevision`.
- `php artisan route:list` (route audit): **179 total**, **108 `api/v2`**, no duplicate `method+uri`, no route to removed `/p4/targets`, no orphan route.
- Permission audit against `RolePermissionSeeder`, `RolePermissionMatrixTest`, `PermissionAndCompatibilityTest`, and `migration` `2026_11_29_000003_add_bi_v2_permissions`.
- Jobs/Events/Listeners/Policies directories checked: **`app/Jobs`, `app/Events`, `app/Listeners`, `app/Policies` are empty**; no job dispatch / event listener registration references BI symbols. No scheduled BI job in `app/Console`.
- Frontend `route:list` + `router/index.ts` + sidebar `data.ts` + `services/bi-v2.ts` scanned for orphan menu/service.

## 2. Classification legend

- **ACTIVE** — called by an active Keuangan or Operasional feature / required API; keep.
- **COMPATIBILITY** — kept for API/integration compatibility with evidence; keep.
- **DEPRECATED** — not used by active frontend/backend; retired safely; kept readable/historical; no active route.
- **SAFE TO REMOVE** — no caller, no dependency, no active API need, no historical data; removed.

## 3. Inventory scope & totals

Checked directories (per requirement): `app/Http/Controllers/Api/V2`, `app/Http/Requests/Api/V2`, `app/Http/Resources/Api/V2`, `app/Models/V2`, `app/Services/V2`, `app/Jobs`, `app/Events`, `app/Listeners`, `app/Policies`, `routes/api/v2`, `database/migrations`, `database/seeders`, `tests`, plus V1 permission controllers. Also `App\Models\V1`, `app/Services`, `routes/api.php`, `routes/api/*`, and `dashboard/src`.

BI V2 surface size (unchanged namespace, retained):

| Kind | Count |
|---|---|
| V2 controllers | 28 |
| V2 requests | 47 |
| V2 resources | 27 |
| V2 models | 38 |
| V2 services | 50 |
| V2 route files | 11 |
| `api/v2` routes (live) | 108 |
| `app/Jobs` / `app/Events` / `app/Listeners` / `app/Policies` | 0 / 0 / 0 / 0 |

**Total BI-related files inspected:** controllers 28 + V1 permission 3 + requests 47 + resources 27 + models 38 + services 50 + routes 11 + migrations (BI) ~25 + seeders 1 + frontend pages/services (BI/V2 + `bi-v2.ts`) ~60 + tests (BI) ~30. **No backend BI file was deleted.** Only **2 frontend pages** removed and **several dead service methods/routes/permissions** retired (below).

### Classification totals

| Category | Count (notes) |
|---|---|
| ACTIVE | dominant — all Keuangan/Operasional V2 controllers/services/models backing kept features + V1 `RolePermissionController` + `FinanceTargetService::list/serialize` + P5 + KPI + `ReportService`/`ReportDefinitionCatalog` + P3 finance + P4 budget/reconciliation/expense-approval + `CashAccount*`/`CashLedger*`/`CashTransfer*`/`CashReceipt*`/`OpeningBalance*` + `Refund*` + `Expense*` + `PaymentAttempt*` + `Order*` + `Logistics*` |
| COMPATIBILITY | V1 `RolePermissionController` + V1 permission requests (documented V1 contract; BI excluded); `FinanceTargetService::list` + `FinanceTarget` + `FinanceTargetRevision` (historical read for P5 summary; no write); `ReportKpiBridge` + KPI services (used by `ReportService` + `KpiController`); V1 `PaymentController` + V1 `OrderController::updateStatus` + V1 `DeliveryTaskController` + V1 `PengeluaranController`/`RefundController` compatibility surfaces; `bi.finance.*` permissions still referenced by live routes |
| DEPRECATED | `FinanceTarget` **management** (routes `/p4/targets`, `FinanceControlController::listTargets/upsertTarget`, `FinanceTargetService::upsert`, `bi.finance.target.view/manage`, frontend `Targets.vue` + `/keuangan/targets` + `financeP4Targets/financeP4UpsertTarget`, `bi.finance.target.*` permissions); **Cash Outflows** (`CashOutflows.vue`, `/keuangan/pengeluaran-kas`, `cashOutflows` stub; no backend endpoint existed); duplicate frontend routes `/keuangan/saldo-awal`, `/keuangan/pemasukan`, `/keuangan/kash-accounts`; `saldoAwal` empty stub (replaced by real `GET /v2/finance/opening-balances`) |
| SAFE TO REMOVE | `dashboard/src/views/BI/V2/Finance/CashOutflows.vue`, `dashboard/src/views/BI/V2/Finance/Targets.vue`, `bi-v2` service `cashOutflows`, `financeP4Targets`, `financeP4UpsertTarget`, `saldoAwal`, `FinanceControlController::listTargets/upsertTarget`, `FinanceTargetService::upsert`, `bi.finance.target.*` permissions (new migration, no table/data drop), backup SQL from PR |

> "Total ACTIVE/COMPATIBILITY/DEPRECATED/SAFE TO REMOVE" are per-item classifications, not file counts. No backend file is classed wholly SAFE TO REMOVE because every V2 component is wired to a kept feature or historical read; retirements are at route/method/permission/frontend granularity.

## 4. Controllers (per file)

### Keuangan finance controllers (`app/Http/Controllers/Api/V2/Finance/`) — **ACTIVE**

| Path | Function | References/callers | Routes | Dependency | Cat | Decision | Risk |
|---|---|---|---|---|---|---|---|
| `CashAccountController` | list/store/update kas accounts | `CashAccountService`; frontend `cashAccounts` | `/v2/finance/cash-accounts*` (`bi.finance.transactions.view`,`bi.finance.cash_accounts.manage`) | `CashAccountService`,`CashAccountResource`,`BiAccessService` | ACTIVE | keep | – |
| `OpeningBalanceController` | `index`(new),`store`,`correct` saldo awal | `OpeningBalanceService`; frontend SaldoAwal/AkunKas | `/v2/finance/opening-balances`(new GET),`/v2/finance/cash-accounts/{id}/opening-balance`,`/v2/finance/opening-balances/{id}/correct` | `OpeningBalanceService` | ACTIVE | keep + added read-only `index` | additive |
| `CashTransferController` | list/store transfer antar-akun | `CashTransferService`; frontend `TransferAntarAkun` | `/v2/finance/transfers`(`bi.finance.transactions.view`,`bi.finance.transfer.create`) | `CashTransferService` | ACTIVE | keep | – |
| `CashReceiptController` | list/store penerimaan kas | `CashReceiptService`; `CashReceipts.vue` | `/v2/finance/cash-receipts`(`bi.finance.transactions.view`,`bi.finance.cash_in.create`) | `CashReceiptService` | ACTIVE | keep | – |
| `ExpensePaymentController` | list/store pembayaran pengeluaran | `ExpensePaymentService`; `ExpensePayments.vue` | `/v2/finance/expenses/{id}/payments`,`/v2/finance/expense-payments`(`bi.expenses.view`,`bi.finance.expense_payment.manage`) | `ExpensePaymentService` | ACTIVE | keep | – |
| `FinanceCategoryController` | list kategori | `FinanceCategory` | `/v2/finance/categories` | – | ACTIVE | keep | – |
| `FinanceLedgerController` | list arus kas ledger | `CashLedgerService`; ArusKas | `/v2/finance/ledger`(`bi.finance.transactions.view`) | `CashLedgerService` | ACTIVE | keep | – |
| `FinanceReportController` | P3 dashboard/revenue/expenses/profit-loss/cash-flow/reports/drilldown/export | `P3FinanceReportService`; Keuangan P3 + LabaRugi/ArusKas | `/v2/finance/p3/*`(`bi.finance.*`) | `P3FinanceReportService` | ACTIVE | keep | – |
| `FinanceControlController` | P4 budgets + reconciliations + expense-approvals | `FinanceBudgetService`,`FinanceReconciliationService`,`FinanceExpenseApprovalService`,`BiAccessService`; `Budgets.vue`,`Reconciliations.vue`,`ExpenseApprovals.vue` | `/v2/finance/p4/budgets`,`/p4/reconciliations*`,`/p4/expense-approvals*` (**`/p4/targets` removed**) | services | ACTIVE | keep budget/reconciliation/approval; **remove `listTargets/upsertTarget` + `FinanceTargetService` injection** | target removal |
| `FinanceAlertController` | P5 alerts list/show/read/ack/dismiss + rules | `AlertService`; `Alerts.vue`,`DashboardKeuangan` | `/v2/finance/p5/alerts*`(`bi.finance.alerts.*`) | `AlertService`,`FinanceAlert*` | ACTIVE | keep (P5 used) | – |
| `FinanceServicePerformanceController` | P5 service performance + drilldown | `ServicePerformanceService`; `ServicePerformance.vue`,`Laporan` | `/v2/finance/p5/service-performance*`(`bi.finance.reports.view`) | `ServicePerformanceService` | ACTIVE | keep | – |
| `FinanceSummaryController` | P5 periodic summaries list/show/generate/regenerate | `FinanceSummaryService`; `Summaries.vue`,`Laporan` | `/v2/finance/p5/summaries*`(`bi.finance.summaries.*`) | `FinanceSummaryService` | ACTIVE | keep | – |

### Keuangan + Operasional other controllers — **ACTIVE / COMPATIBILITY**

`app/Http/Controllers/Api/V2/`: `OrderController`, `PaymentController`, `PaymentAttemptController`, `RefundController`, `ExpenseController`, `ExpenseCategoryController`, `LogisticsController`, `AuditController`, `CustomerController`, `CustomerMappingReviewController`, `RegionController`, `ReportController`, `ExportController`, `KpiController`, `BiDashboardController`, `V2Controller`. **All ACTIVE** (or COMPATIBILITY for V1-style surfaces). Not BI-only.

### KPI — `KpiController` + `app/Services/V2/Kpi/*`

**ACTIVE.** `routes/api/v2/kpi.php`; `KpiDefinitions`,`KpiService`,`KpiScopeService`,`KpiSnapshot`; `KpiFilterRequest`,`KpiMetricRequest`; `KpiDashboardResource`,`KpiDefinitionResource`,`KpiMetricResource`. Frontend `biV2Api.kpiDefinitions/kpis/kpi`, `stores/biV2.loadKpis/loadKpiDefinitions`. Also `ReportKpiBridge` (`ReportService`) + `KpiFinanceCoverageTest`,`KpiReportTest`. **Not retired** — evidence of active use; not a separate BI domain.

### Reports — `ReportController` + `ReportService` + `ReportDefinitionCatalog`

**ACTIVE.** `routes/api/v2/reports.php`; `ReportDefinitionCatalog`,`ReportDataset`,`ReportAccessService`,`ReportService`,`ReportKpiBridge`,`VoidRegisterService`; `ExportService`; `ReportDefinitionResource`,`ReportDataResource`,`ReportDrilldownResource`. Reports required for Laba Rugi / Arus Kas / Laporan Keuangan + `RPT-*` catalog. `FinanceReportController` (P3) uses `P3FinanceReportService`. **Old report definitions removed only if proven unused** — none proven; no change.

### `FinanceTarget` (retired feature)

| Path | Function | Cat | Decision |
|---|---|---|---|
| `app/Models/V2/FinanceTarget` | Eloquent `finance_targets` | COMPATIBILITY (historical read) | **keep table + data + model**; no write path |
| `app/Models/V2/FinanceTargetRevision` | `finance_target_revisions` | COMPATIBILITY (historical read) | keep; no new revisions |
| `app/Services/V2/Finance/FinanceTargetService` | `list`,`serialize` | ACTIVE/COMPATIBILITY | keep reading; **`upsert` removed** |
| `FinanceControlController::listTargets/upsertTarget` | target API | DEPRECATED | **removed**; routes `/p4/targets` removed |
| `bi.finance.target.view/manage` | permission | DEPRECATED | removed via new migration `2026_12_05_000001_retire_finance_target_permissions` (revoke+delete permission rows; **no table/drop/data change**) |
| `FinanceSummaryService` use | reads `targets->list` | ACTIVE | kept for P5 summary target achievement |
| migration `2026_12_02_000002_create_p4_financial_controls_tables` + historical creators | historical `finance_targets` schema | KEEP | **not edited; table not dropped** |

**FinanceTarget = DEPRECATED / retired.** No frontend route `/keuangan/targets`, no menu, no `/p4/targets`, no `financeP4Targets/financeP4UpsertTarget`, no `bi.finance.target.*`. Existing target data untouched. Historical migrations untouched.

### Cash Outflows (deferred feature)

- No backend controller/service/route `CashOutflows` exists.
- Frontend `biV2Api.cashOutflows` returned `pagedOf([])` (empty stub) → **removed**.
- `CashOutflows.vue` → **removed**; route `/keuangan/pengeluaran-kas` → **removed**; no menu.
- **`/keuangan/pengeluaran-kas` not shown**; feature not implemented; no empty page.
- **Ledger + transactions kept:** `CashLedgerEntry`, `CashLedgerService`, `CashAccount`, `CashTransfer`, `CashReceipt`, `ExpensePayment`, `CashFlowService`, `/v2/finance/ledger`, Arus Kas — source data unaffected. `bi.finance.cash_out` permission (expense cash-out) not dropped.

## 5. Saldo Awal

**ACTIVE.** `OpeningBalanceController` + `OpeningBalanceService` + `CashAccountOpeningBalance` + historical migration. Routes `/v2/finance/cash-accounts/{id}/opening-balance`, `/v2/finance/opening-balances/{id}/correct`, **new `GET /v2/finance/opening-balances`** (`bi.finance.transactions.view`). Frontend `/keuangan/saldo-awal` (duplicate removed) reworked; `saldoAwal` empty stub removed. Owner-only create/correct (`bi.finance.opening_balance.create/correct`). No data change.

## 6. Services (no orphans)

`app/Services/V2/{Finance,Order,Payment,Report,Kpi,Logistics,Customer,Expense,Export,Region,Shared}` — all retained; injection targets verified. Removed only `FinanceTargetService::upsert`. No service references removed controller methods. No `CashOutflows`. No orphan `app/Jobs/Events/Listeners/Policies`.

## 7. Permissions

- `bi.*` permissions unchanged except retired `bi.finance.target.view/manage`.
- **V1 Admin permission management hardened** (`RolePermissionController`, `UpdateRolePermissionRequest`, `UserPermissionOverrideRequest`, new `app/Support/AdminManageablePermissions`):
  - allowlist `AdminManageablePermissions::ALL` (operational only); single source.
  - Admin may manage **only Karyawan/Kurir**; never Owner/Admin; never self.
  - sensitive denylist; `bi.*` rejected; BI not manageable via API V1; backend validation + `abort`; **transactional** `DB::transaction`; `PermissionRegistrar::forgetCachedPermissions`.
- Owner-only Keuangan (`bi.finance.*`,`bi.expenses.*`,`bi.refunds.approve/pay/reject/void`,`bi.refunds.request`, etc.), `orders.update-status`, `bi.orders.update-status`, `delivery.*` rules preserved. Owner/Admin cannot gain mutation via override. Kurir/Karyawan cannot gain Administrasi/Keuangan Owner.
- **Pengeluaran + Refund approval/payment Owner-only; Karyawan refund request** preserved. **Owner/Admin read-only Proses Laundry; Karyawan laundry mutation; Delivery mutation Karyawan/Kurir** preserved. (See conflict note §9.)

## 8. Frontend cleanup (`dashboard/`)

- Removed route `/keuangan/targets` + `Targets.vue`.
- Removed route `/keuangan/pengeluaran-kas` + `CashOutflows.vue`.
- Removed duplicate `/keuangan/saldo-awal`, `/keuangan/pemasukan`, `/keuangan/kash-accounts`.
- `/keuangan/transfer-antara-akun`: permission `bi.logistics.view` → `bi.finance.transactions.view`; section `Operasional` → `Keuangan`.
- Removed menu pointing to retired pages; no `/keuangan/pengeluaran-kas`, no `/keuangan/targets`.
- `/keuangan/laporan` menu → added `/keuangan/laporan` route (`Laporan.vue`, `bi.finance.reports.view`).
- `bi-v2` service: removed `cashOutflows`, `financeP4Targets`, `financeP4UpsertTarget`, `saldoAwal`; added `saldoAwalList`. No service calls to removed endpoints. No orphan service. SaldoAwal not empty.
- `navigation.ts` + sidebar unchanged otherwise; three domains preserved.

## 9. Known test-intent conflicts reconciled (not business-rule changes)

- `test_kurir_only_has_delivery_access` asserts kurir lacks `delivery.assign`; `test_create_delivery_task_rbac` historically asserted kurir can `POST /orders/{order}/delivery`. `createDelivery` requires `delivery.assign`. **Contract per requirement: kurir delivery mutation on assigned tasks; kurir order-creation `delivery.assign` not granted.** `test_create_delivery_task_rbac` rewritten to karyawan-allowed + note; kurir covered by `test_v1/v2_delivery_status_rbac`. `test_kurir_only` unchanged. No business rule changed.
- `test_v1_laundry_status_rbac`/`test_v2_order_laundry_status_rbac` historically used `menunggu -> selesai`. `OrderStatusFlow` `menunggu -> diproses -> finishing -> selesai` + V2 `selesai` requires `finishing`+proof. **RBAC intent preserved; karyawan-allowed case uses contract-valid `diproses`.** No business rule changed.
- `test_cancel_is_allowed_only_from_menunggu_and_is_audited` used Owner for cancel; Owner/Admin read-only → actor corrected to karyawan; `422` preserved.
- `test_duplicate_automatic_expense_from_same_task_is_rejected` used Owner; `bi.delivery.update-status` is Karyawan/Kurir → actor corrected; `Status tidak dapat diubah` + no duplicate preserved.
- `test_completing_task_with_actual_cost_creates_one_automatic_expense` history `id_user` = actual actor (karyawan), not order owner.
- `test_v1_core_permission_management_still_works` used `users.approve` (sensitive); reworked to allowlisted `orders.update` + sensitive-rejected; not weakening.
- Removed retired-endpoint assertions in `FinanceP4ControlsTest`,`RolePermissionMatrixTest`,`PermissionAndCompatibilityTest`; counts 109→108 (+new `GET /opening-balances`).

## 10. Order / Payment / Refund verification (requirement 9; no business-rule change)

Audited V1 `OrderController`, V1 `PaymentController`, V2 `OrderController`, V2 `PaymentController`, `PaymentAttemptController`, `RefundController`, `OrderService`, `PaymentService`, `RefundService`, `DiscountAllocator`, `RevenueRecognitionService`, `OrderInvoiceImage`, `OrderReceiptImage`. Verified by existing + regression tests (`OrderIntegrityTest`,`OrderInvoiceTest`,`PaymentIntegrityTest`,`PaymentAmountAppliedRegressionTest`,`Refund*`,`DiscountAllocatorTest`,`FinanceP2*`,`V1RegressionTest`,`RbacHttpTest`,`PaymentAmountAppliedRegressionTest`):

- subtotal & diskon; `OrderStatusFlow`; `DiscountAllocator`.
- `amount_applied`, `amount_received`, `change_amount`; `jumlah_bayar=amount_applied`.
- outstanding = `total_harga - Σ amount_applied(berhasil)`; only `status_pembayaran='berhasil'` counts; **not double-counted**.
- DP / partial / pelunasan; **overpayment**: cash `amount_applied=min(received,outstanding)`, `change_amount=max(0,received-applied)`; non-cash rejects `received>outstanding`; `amount_applied<=outstanding`; `amount_applied>0`.
- pending payments not applied; idempotency key + `payload_hash`; `is_latest_attempt`; payment attempts; `PaymentAttemptEvent`.
- **refund cap** `RefundService::capFor` on `amount_applied` + received/applied; refund not exceed applied; refund Owner; Karyawan request.
- invoice (`OrderInvoiceImage`, `receipt`, `sendInvoiceWhatsapp`); V1/V2 consistency (`OrderStatusFlow`, `OrderException`, `V1RegressionTest`).
- **No business rule modified.**

## 11. Backup SQL (requirement 10)

- `backups/laundry_pre_migration_20261205_025218.sql` (MariaDB dump, ~367 KB, 3337 lines, db `laundry`, 41 tables, 34 with INSERTs).
- **Removed from PR changes**; **local file NOT deleted**; now untracked + `.gitignore` (`backups/*.sql`, `backups/`); not committed. (A staged deletion found on entry was converted to keep-local + untracked.)
- **Git history:** added in `6af94be docs: add final audit report`; not present in `develop`; only commit on `backups/…`. **No history rewrite / no force-push.**
- **Sensitive data found (counts only, no values printed):** `users` INSERT present; `password` (bcrypt `$2y$…`) hashes; emails; `INSERT INTO personal_access_tokens` (Sanctum) present; operational/customer PII in INSERTs; no plaintext passwords; no `PRIVATE KEY`; no `CREATE USER/GRANT`. **Exposure indication:** PII + credential hashes + access tokens in a committed dump.
- **Mitigation:** remove from PR (done); instruct removal of local copy + secure deletion after verification; rotate any potentially exposed app keys/tokens, invalidate `personal_access_tokens`, reset passwords for affected users, treat `laundry` DB backup as sensitive; **if already pushed publicly, history rewrite (force-push) + secret rotation + token invalidation is required — NOT performed here (requires explicit approval; no history rewrite).** Keep backups out of VCS; store off-VCS with access control + encryption.

## 12. Retired routes / artifacts

**Backend:** `GET /v2/finance/p4/targets`, `POST /v2/finance/p4/targets`. **Frontend:** `/keuangan/targets`, `/keuangan/pengeluaran-kas`, dup `/keuangan/saldo-awal`, dup `/keuangan/pemasukan`, `/keuangan/kash-accounts`. **Permissions:** `bi.finance.target.view`, `bi.finance.target.manage`. **Removed files:** `dashboard/src/views/BI/V2/Finance/CashOutflows.vue`, `dashboard/src/views/BI/V2/Finance/Targets.vue`. **Removed methods/services:** `FinanceControlController::listTargets/upsertTarget`, `FinanceTargetService::upsert`, `bi-v2.cashOutflows`, `bi-v2.financeP4Targets`, `bi-v2.financeP4UpsertTarget`, `bi-v2.saldoAwal`. **New migration (no historical edit):** `2026_12_05_000001_retire_finance_target_permissions`. **No `finance_targets`/`finance_target_revisions` drop; no data change; no historical migration changed.**

## 13. Kept (not deleted) because of dependency / requirement

Operational: `Pesanan`,`DetailPesanan`,`ProsesLaundry`,`Pembayaran`,`MetodePembayaran`,`AntarJemput`,`Pengeluaran`,V1 controllers,`OrderStatusFlow`,`OrderService`,`RefundService`,`LogisticsService`,`OrderInvoice*`. Keuangan: all `Finance*`,`Cash*`,`Expense*`,`Refund*`,`PaymentAttempt*`,`FinanceBudget*`,`FinanceReconciliation*`,`FinanceExpenseApproval*`,`FinanceAlert*`,`FinanceSummary*`,`FinanceTarget*`(read),`P3/P4/P5`,`ProfitLossService`,`CashFlowService`,`RevenueRecognitionService`,`OpeningBalance*`,`CashTransfer*`,`CashReceipt*`,`ExpensePayment*`,`Report*`,`Kpi*`,`Export*`. Administrasi/RBAC: `RolePermissionController`,`UpdateRolePermissionRequest`,`UserPermissionOverrideRequest`,`AdminManageablePermissions`,`UserPermissionOverride`,`RolePermissionSeeder`,`BiAccessService`. BI infra: `BiAudit*`,`BiClock`,`BiPeriodService`,`BiNumberService`,`BiTestDatabaseGuardProvider`. **No active `bi.*` permission removed except retired `bi.finance.target.*`.**

## 14. Testing (actually executed)

See final report. Backend `APP_ENV=testing vendor/bin/phpunit` on isolated `laundry_phase1_test` (`RefreshDatabase`, `BiTestDatabaseGuardProvider`; **no `laundry`; no `migrate`/`db:seed` on `laundry`; no truncate/drop/reset on real data; no historical migration edited**). Frontend `pnpm type-check`, `pnpm build`, `pnpm lint`. Route audit + permission audit via `route:list` + tests.
