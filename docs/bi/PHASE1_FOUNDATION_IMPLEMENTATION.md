# Phase 1 — Foundation & Data Layer Implementation Report

| Field | Value |
|---|---|
| Date | 2026-12-01 |
| Branch | `docs/bi-financial-redesign-specification` |
| Scope | Phase 1 only: cash accounts/opening balances, cash ledger, transfers, cash-in categories, expense partial payment foundation, audit trail, V1/V2 compatibility |
| Spec/Plan | `docs/bi/BI_FINANCIAL_REDESIGN_SPECIFICATION.md` v1.4.0, `docs/bi/BI_IMPLEMENTATION_PLAN.md` v1.3-draft |
| DB execution | Migrations/tests executed only on isolated test DB `laundry_phase1_test` (phpunit.xml). No production DB touched. |

## 1. Database Changes

### New migrations
- `2026_12_01_000001_create_bi_phase1_cash_foundation_tables.php`
- `2026_12_01_000002_extend_pengeluaran_for_phase1_payments.php`
- `2026_12_01_000003_add_bi_phase1_finance_permissions.php`

### New tables
- `cash_accounts`: `id_cash_account`, `kode_akun`, `nama_akun`, `tipe_akun` (tunai/bank/e_wallet/other), `deskripsi`, `is_default`, `is_active`, `metadata`, `created_by`, `updated_by`, timestamps. Indexes on active/type, name. Default seed rows: Tunai, Rekening Bank, E-wallet.
- `cash_account_opening_balances`: `id_opening_balance`, `cash_account_id`, `amount`, `effective_date`, `status` (active/corrected/void), `superseded_by_id`, `corrected_from_id`, `reason`, `evidence_ref`, `created_by`, `created_by_name`, `recorded_at`, timestamps. FK to cash_accounts. No auto-zero, no auto-backfill.
- `finance_categories`: `id_finance_category`, `kode_kategori`, `nama_kategori`, `jenis` (cash_in/cash_out), `sumber`, `is_active`, `is_locked`, `deskripsi`, `created_by`, timestamps. Seeded Phase 1 cash-in categories: Pembayaran Pelanggan, Uang Muka Pelanggan, Modal Owner, Pinjaman, Penerimaan Lainnya.
- `cash_ledger_entries`: central posted cash mutation ledger. `id_ledger_entry`, `cash_account_id`, `direction` (in/out), `entry_type` (external_in/external_out/transfer_in/transfer_out), `source_type`, `source_id`, `source_ref`, `amount`, `occurred_at`, `finance_category_id`, `counterparty_account_id`, `transfer_id`, `idempotency_key` (unique), `description`, `metadata`, `actor_id`, `actor_name`, `status`, void fields, timestamps. FKs to account/category/transfer.
- `cash_transfers`: `id_transfer`, `kode_transfer`, `from_account_id`, `to_account_id`, `amount`, `occurred_at`, `description`, `reference`, `idempotency_key` (unique), `status`, `out_ledger_entry_id`, `in_ledger_entry_id`, actor, void fields, timestamps.
- `cash_receipts`: `id_cash_receipt`, `kode_receipt`, `cash_account_id`, `finance_category_id`, `amount`, `received_at`, `source_type`, `source_id`, `reference`, `idempotency_key` (unique), `description`, `metadata`, actor, `status`, `ledger_entry_id`, void fields, timestamps.
- `expense_payments`: `id_expense_payment`, `id_pengeluaran`, `cash_account_id`, `amount`, `paid_at`, `payment_method`, `reference`, `evidence`, `note`, `idempotency_key` (unique), `status`, `ledger_entry_id`, actor, void fields, timestamps.

### Changed table
- `pengeluaran`: added `payment_status` (default `unverified_historical` for existing rows), `paid_amount`, `paid_at`, `payment_verified`, `payment_verified_at`, `payment_verified_by`, `payment_evidence`, `payment_note`, `last_payment_at`; indexes on `payment_status`, `paid_at`. Existing historical rows are not assumed paid and keep `paid_at` null.

## 2. Backend Implementation

### Models
- New: `App\Models\V2\CashAccount`, `CashAccountOpeningBalance`, `FinanceCategory`, `CashLedgerEntry`, `CashTransfer`, `CashReceipt`, `ExpensePayment`.
- Updated: `App\Models\Pengeluaran` (fillable/casts/relations for payment fields and `payments()`).

### Services
- `App\Services\V2\Finance\CashLedgerService`: posts idempotent ledger entries, validates active account, computes account balance as `Saldo Awal + External In - External Out + Transfer In - Transfer Out`.
- `App\Services\V2\Finance\CashAccountService`: create/update/list cash accounts; manage permission required.
- `App\Services\V2\Finance\OpeningBalanceService`: owner-only create/correct; correction preserves prior record as `corrected` and creates new active record linked by `corrected_from_id/superseded_by_id`; audit trail recorded.
- `App\Services\V2\Finance\CashTransferService`: atomic two-sided transfer; same-account/invalid amount rejected; inactive accounts rejected; idempotent by key; creates `transfer_out` and `transfer_in` ledger entries.
- `App\Services\V2\Finance\CashReceiptService`: posts actual cash receipt with cash-in category; creates external_in ledger entry; idempotent; inactive account rejected.
- `App\Services\V2\Finance\ExpensePaymentService`: records partial/full actual expense payment; requires paid_at; creates external_out ledger entry; updates expense paid_amount/payment_status/paid_at; rejects overpayment; idempotent; audited.

### Controllers/API (all under `/api/v2/finance`, auth:sanctum + permission middleware)
- `GET /cash-accounts`, `POST /cash-accounts`, `PATCH /cash-accounts/{cashAccount}`
- `POST /cash-accounts/{cashAccount}/opening-balance`, `POST /opening-balances/{openingBalance}/correct`
- `GET /ledger`
- `GET /transfers`, `POST /transfers`
- `GET /cash-receipts`, `POST /cash-receipts`
- `GET /categories`
- `GET /expenses/{expense}/payments`, `POST /expenses/{expense}/payments`

### Validation / Security
- Backend route permission middleware enforced.
- Opening balance create/correct: Owner-only + `bi.finance.opening_balance.*` permissions.
- Inactive cash accounts rejected for new transactions.
- Transfer: different accounts, positive amount, idempotency.
- Cash receipt: active cash_in category required.
- Expense payment: paid_at required, amount > 0, no overpayment, idempotent.

### Audit trail
- Uses existing `BiAuditService` + `bi_audit_trails`.
- Recorded for cash account create/update, opening balance create/correct, ledger post, transfer create, cash receipt create, expense payment create, and expense payment-recorded state change.

### Permissions (Phase 1 migration)
- Added OP-03 permissions: `bi.finance.dashboard.view`, `bi.finance.reports.view`, `bi.finance.transactions.view`, `bi.finance.cash_in.create`, `bi.finance.cash_out.create`, `bi.finance.categories.manage`, `bi.finance.cash_accounts.manage`, `bi.finance.opening_balance.create`, `bi.finance.opening_balance.correct`, `bi.finance.transfer.create`, `bi.finance.expense_payment.manage`, `bi.finance.adjustment.submit`, `bi.finance.adjustment.approve`, `bi.finance.legacy.view`.
- Granted to Owner role by migration. Admin default-deny (no implicit grant).

## 3. V1/V2 Compatibility

- V1 routes/controllers not removed. V2 routes extended additively.
- Existing V2 expenses/payments/refunds routes unchanged.
- `ExpenseResource` extended with additive fields (`payment_status`, `paid_amount`, `remaining_amount`, `paid_at`, payment verification fields) for backward-compatible reads.
- `ExpenseService` now sets new expenses to `payment_status=unpaid`, `paid_amount=0`; existing behavior preserved.
- No double-write introduced for legacy flows. New ledger is Phase 1 foundation; legacy BI reports not redefined.

## 4. Automated Tests

### New
- `tests/Feature/V2/FinancePhase1Test.php` (13 tests, 94 assertions) covering cash account manage/additional/inactive, opening balance owner-only/create/correct/audit/no auto-zero, transfer atomic/neutral/idempotent/invalid cases, cash receipt categories/external-in, expense partial/full payment/overpayment/unpaid no cash reduction/historical unverified distinction, permissions, ledger idempotency.

### Updated
- `tests/Feature/V2/PermissionAndCompatibilityTest.php` updated for 75 routes including 13 finance routes.
- `tests/Feature/V2/RolePermissionMatrixTest.php` updated for 75 routes and 14 new OP-03 owner-only BI finance permissions.

### Executed on isolated test DB `laundry_phase1_test`
- `FinancePhase1Test`: PASS (13 tests, 94 assertions)
- `PermissionAndCompatibilityTest`: PASS (6 tests, 428 assertions)
- `PaymentIntegrityTest`: PASS (16 tests, 223 assertions)
- `LogisticsExpenseTest`: PASS (13 tests, 278 assertions)
- `RolePermissionMatrixTest`: PASS (3 tests, 525 assertions)
- `V1RegressionTest`: PASS (2 tests, 68 assertions)

### Not run / limitations
- Full backend suite not executed.
- Migration execution was performed only on isolated test DB; no production migration.
- Some older tests may be sensitive to expanded route/permission matrix; only targeted relevant suites were run.

## 5. Known Limitations / Next Phase

- Revenue recognition engine, customer advance liability, order adjustment, P&L, and final 6 Owner BI menus are out of scope (Phase 2+).
- Cash receipts endpoint records actual posted receipts; integration hooks from existing payment flows into finance ledger are not fully wired to avoid semantic drift/double-write risk in this phase.
- Expense payment verification workflow for historical records is foundational (status distinguished, paid_at not assumed); a dedicated Owner verification UI/API workflow can be extended in next phase.
- Opening balance correction currently creates a new active record and marks prior corrected; no delete.
- No frontend/nav changes.

## 6. Blockers / Owner Decisions Pending

- OP-01: cutover date BI (still pending).
- OP-02: actual verified opening balance values/effective dates per account (still pending). System does not auto-assume.
