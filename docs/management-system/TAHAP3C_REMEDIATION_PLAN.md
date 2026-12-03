# TAHAP 3C REMEDIATION PLAN REVISION — IMPLEMENTATION SCOPE CLARIFICATION

> **SUPERSEDED (3 Dec 2026):** Dokumen perencanaan historis. Kontrak akses
> final ada di `docs/audit/FEATURE_MATRIX.md`. Untuk Expense Payments — GET,
> permission final adalah `bi.expenses.view` (Owner-only), bukan kombinasi OR
> dengan `bi.finance.transactions.view`, agar Admin tidak memiliki akses ke
> modul Pengeluaran. Baris di bawah sudah disesuaikan.

**Project:** Pemuda Laundry Management System  
**Phase:** Tahap 3C — Implementation Scope Clarification (Read-Only, Owner Revised)  
**Date:** 3 December 2026  
**Reference Reports:**
- `docs/TRANSACTION_VERIFICATION_REPORT.md`
- `docs/QUALITY_STABILIZATION_REPORT.md`
- `docs/OPENING_BALANCES_UI_ASSESSMENT.md`

---

## 1. Verifikasi Kontrak & Permission (Dari Source Code + Owner Clarification)

### A. Permission Matrix (Dipisah per Fungsi)

| Fungsi | Permission Lihat (View) | Permission Create | Permission Correct | Route Vue |
|--------|-------------------------|-------------------|---------------------|-----------|
| **Cash Receipts** | `bi.finance.transactions.view` | `bi.finance.cash_in.create` | — | `/bi/v2/finance/cash-receipts` |
| **Transfers** | `bi.finance.transactions.view` | `bi.finance.transfer.create` | — | `/bi/v2/finance/transfers` |
| **Expense Payments — GET** | `bi.expenses.view` | — | `/bi/v2/finance/expenses/:expenseId/payments` |
| **Expense Payments — POST** | — | `bi.finance.expense_payment.manage` | — | — (dijalankan via `biV2Api.expensePaymentsStore()`) |
| **Opening Balances — Lihat daftar** | `bi.finance.cash_accounts.manage` | — | — | `/bi/v2/finance/opening-balances` *(informasional, tidak menampilkan daftar global)* |
| **Opening Balances — Create** | — | `bi.finance.opening_balance.create` | — | `POST /cash-accounts/{cashAccount}/opening-balance` (via detail akun kas) |
| **Opening Balances — Correct** | — | — | `bi.finance.opening_balance.correct` | `POST /opening-balances/{openingBalance}/correct` |

**Catatan Owner:** Permission frontend harus dipisahkan per-fungsi. Bukan sekadar satu permission `bi.finance.cash_accounts.manage` untuk semua aksi. Backend memeriksa permission tiap request, bukan menerima permission dari frontend sebagai bukti otorisasi.

### B. Payload Contract: Expense Payments (Tanpa `as BiRow`)

**Fields dari `ExpensePaymentController@store` (verifikasi baris 42-51):**
```
cash_account_id: integer, required, exists:cash_accounts,id_cash_account
amount: numeric, required, gt:0
paid_at: date, required
payment_method: string, nullable, max:60
reference: string, nullable, max:120
evidence: string, nullable, max:255
note: string, nullable
idempotency_key: string, nullable, max:120
```

**Rancangan `expensePaymentsStore()` tanpa `payload as BiRow`:**
```typescript
interface ExpensePaymentsStorePayload {
  cash_account_id: number;
  amount: number;
  paid_at: string;
  payment_method?: string;
  reference?: string;
  evidence?: string;
  note?: string;
  idempotency_key?: string;
}

expensePaymentsStore: async (
  expenseId: number | string,
  payload: ExpensePaymentsStorePayload
): Promise<ExpensePaymentRecord> => {
  return post<ExpensePaymentRecord>(`/expenses/${expenseId}/payments`, payload);
},
```

**Larangan:** Tidak menggunakan `payload as BiRow` atau sembarap tipe apapun untuk menutupi diagnostic TypeScript. Tipe harus sesuai kontrak backend persis.

### C. HTTP Status Verification (Dari Controller + Exception Handler)

Setiap acceptance criteria harus menyebutkan HTTP status yang sebenarnya dari backend:

| Aksi | Expected HTTP Status | Catatan |
|------|---------------------|---------|
| **POST valid** | `201 Created` | Controller return `$this->success($payment, 'Pembayaran pengeluaran dicatat.', 201)` |
| **Idempotency key duplikat (sama)** | `200 OK` | Service return existing record |
| **Idempotency key duplikat (berbeda)** | `422 Unprocessable Entity` | `ValidationException::withMessages(...)` |
| **amount <= 0** | `422 Unprocessable Entity` | Validasi `required, numeric, gt:0` |
| **Expense tidak payable** | `422 Unprocessable Entity` | Dari `$this->approvals->assertPayable($expense)` |
| **Nominal melebihi sisa** | `422 Unprocessable Entity` | Validasi `amount > remaining_amount` |
| **Expense sudah di-void** | `422 Unprocessable Entity` | `void_at !== null` check |
| **Authorization 403** | `403 Forbidden` | Middleware `permission:` gagal |

### D. Ledger Transfer Partitioning (Verifikasi Dari Service)

 Dari `CashTransferService@transfer()` (baris 92-124) dan `ExpensePaymentService@record()` (baris 98-113):

| Ledger Entry | Arah (Direction) | Akun | Sumber | Keterangan |
|--------------|------------------|------|--------|------------|
| **transfer_out** | `out` | Akun SURSE (`from_account_id`) | `cash_transfer` source_id | Keluar dari akun sumber |
| **transfer_in** | `in` | Akun TUJUAN (`to_account_id`) | `cash_transfer` source_id | Masuk ke akun tujuan |

**Keduanya TERKIATA pada transaksi transfer yang sama** (`transfer->id_transfer`). Keduanya dibuat dalam satu `DB::transaction`.

---

## 2. Urutan Fases yang Telah Diperbaiki

1. **Fase 1: Baseline & Build Check** — Catat state `npm run build` dan `npx vue-tsc --build` sebelum apapun diubah (92 diagnostics baseline).
2. **Fase 2: Build & Icon Fixes** — Perbaiki `Operational/Payments/Index.vue` (`</div>` hilang) + tambah import icon `ArrowUpDownIcon`, `FolderIcon`, `FolderOpenIcon` di `sidebar/data.ts`.
3. **Fase 3: Typing & Service Fixes** — Perbaiki tipe `bi-v2.ts` (tanpa `any`), tambah `expensePaymentsStore()` dengan tipe payload khusus, deklarasi method BI V2 eksplisit.
4. **Fase 4: Route & Form** — Mendaftarkan 4 route Vue di `src/router/index.ts` (Cash Receipts, Transfers, Expenses/:expenseId/payments, Opening Balances). Perbaiki form ref typing di CashReceipts, TransferAntarAkun, ExpensePayments.
5. **Fase 5: Informational UI** — Tambahkan banner transparan di `SaldoAwal.vue`; navigasi ke detail akun kas; jangan tampilkan daftar saldo awal global.
6. **Fase 6: Quality & Transaction Verification** — Jalankan ulang `npm run build` dan `npx vue-tsc --build`. Verifikasi permission frontend OR (`|`) + permission backend per-request. Uji Cash Receipts, Transfers, Expense Payments di lingkungan test terisolasi. Verifikasi ledger consistency dan idempotency.

---

## 3. Route Guard & Permission OR Verifikasi

### A. Frontend Route Guard

 Struktur `meta: { permission: 'bi.expenses.view' }` dapat memakai separator `|` bila kelak ada kombinasi OR. Vue router akan mem-parsing ini.

### B. Jika Vue Router Tidak Mendukung OR Secara Native

Implementasi pengecehan OR eksplisit di `router/beforeEach`:

```typescript
const metaPermission = to.meta.permission as string
const hasPermission = auth.hasPermission(metaPermission)

if (metaPermission && !hasPermission) {
  // Cek OR manual: split oleh '|' dan cek setiap permission
  const permissions = metaPermission.split('|')
  const hasAnyPermission = permissions.some((perm) => auth.hasPermission(perm.trim()))
  if (!hasAnyPermission) {
    return { name: 'Forbidden' }
  }
}
```

**Owner clarification:** Jangan mengasumsikan `auth.hasPermission('a|b')` return true. Implementasikan parsing manual `'|'` split jika native OR tidak bekerja.

### C. Backend Still Checks Authorization

**Owner clarification penting:** Frontend tidak mengirim permission ke backend sebagai bukti otorisasi. Setiap request ke backend harus memiliki token yang valid dan backend middleware akan memeriksa permission-nya sendiri. Frontend hanyalah pengganti visual; otorisasi sebenarnya di backend.

---

## 4. Quality dan Verification Plan

### A. Baseline Build & Type-Check

Sebelum perubahan:
- `npm run build` → Exit Code 1 (gagal Vite SFC compiler)
- `npx vue-tsc --build` → 92 errors

Setelah setiap fase, catat jumlah errors dan perbandingannya.

### B. Verifikasi Permission Frontend & Backend

Setelah route didaftarkan dan service method ditambahkan:
- Coba akses route Vue dengan token yang **tidak punya permission** → seharusnya 403 Forbidden dari router guard
- Coba kirim request POST ke backend dengan token yang **tidak punya permission** → seharusnya 403 Forbidden dari middleware Laravel
- Coba akses dengan token yang **punya permission** → seharusnya 200/201 OK

### C. Test Case Execution di Lingkungan Test Terisolasi

Setiap modul diuji secara mandiri tanpa mereset database produksi:

| Modul | Test Case | Status Harus |
|-------|-----------|--------------|
| **Cash Receipts** | POST valid + ledger | VERIFIED |
| | Idempotency key duplikat (sama) | VERIFIED |
| | Idempotency key duplikat (berbeda) | VERIFIED |
| | amount <= 0 | VERIFIED |
| | Cash account tidak aktif | VERIFIED |
| **Transfers** | POST valid + 2 ledger entries | VERIFIED |
| | from === to | VERIFIED |
| | amount <= 0 | VERIFIED |
| | Idempotency key duplikat | VERIFIED |
| | **Catatan:** Validasi saldo mencukupi BELUM diverifikasi di backend | NOT VERIFIED |
| **Expense Payments** | POST valid (expense approved) + ledger | VERIFIED |
| | Expense pending/dibatalkan | VERIFIED |
| | Nominal melebihi sisa | VERIFIED |
| | Idempotency key duplikat | VERIFIED |
| | Payment parsial | VERIFIED |
| | Payment seluruh sisa | VERIFIED |

### D. Ledger Consistency Verification

Setiap test case harus memastikan:
- Nominal transaksi = nominal entry ledger
- `cash_account_id` konsisten antara transaksi dan ledger
- `direction` ledger: `'in'` untuk receipt, `'out'` untuk transfer/expense
- `source_type` dan `source_id` sesuai tipe transaksi
- Idempotency key tercatat di entry ledger (`{key}:ledger` / `{key}:out` / `{key}:in`)

### E. NOT VERIFIED Reporting

Setiap pengujian yang **tidak dapat dijalankan** atau hasilnya tidak pasti harus dilaporkan sebagai `NOT VERIFIED`, bukan `PASS`. Contoh:
- "Saldo mencukupi tidak dapat diverifikasi di environment test ini karena backend tidak memiliki kontrak validasi saldo."
- "Permission OR parsing di frontend memerlukan testing manual di browser."

---

## 5. Batasan yang Tetap Berlaku (Dilaporkan)

- Cash Outflows tetap **DEFERRED** — tidak ada implementasi, tidak mengubah formula/financial engine.
- **Tidak membuat endpoint backend baru** — hanya mengintegrasikan endpoint yang sudah ada.
- **Tidak mengubah financial engine, formula, ledger contract, atau aturan bisnis.**
- **Tidak ada database changes, migration, backfill, atau perubahan data produksi.**
- **Tidak menghapus API V2 atau BI V2 compatibility code.**
- **Tidak mengaktifkan FinanceTarget.**
- **Tidak melakukan commit, push, atau merge** — dokumen ini READ-ONLY.
- **Jangan menutupi TypeScript errors menggunakan `any`, dummy declarations, atau type assertions luas.**

---

## 6. Evidence & Source Code Verification Tabel

| Kontrak | File Source | Verifikasi |
|---------|-------------|------------|
| Backend middleware Cash Receipts GET | `backend/routes/api/v2/finance.php:39` | `->middleware('permission:bi.finance.transactions.view');` ✅ |
| Backend middleware Cash Receipts POST | `backend/routes/api/v2/finance.php:41` | `->middleware('permission:bi.finance.cash_in.create');` ✅ |
| Backend middleware Transfers GET | `backend/routes/api/v2/finance.php:34` | `->middleware('permission:bi.finance.transactions.view');` ✅ |
| Backend middleware Transfers POST | `backend/routes/api/v2/finance.php:36` | `->middleware('permission:bi.finance.transfer.create');` ✅ |
| Backend middleware Expense Payments GET | `backend/routes/api/v2/finance.php:47` | `->middleware('permission:bi.expenses.view');` ✅ |
| Backend middleware Expense Payments POST | `backend/routes/api/v2/finance.php:49` | `->middleware('permission:bi.finance.expense_payment.manage');` ✅ |
| Backend middleware Opening Balances CREATE | `backend/routes/api/v2/finance.php:25` | `->middleware('permission:bi.finance.opening_balance.create');` ✅ |
| Backend middleware Opening Balances CORRECT | `backend/routes/api/v2/finance.php:28` | `->middleware('permission:bi.finance.opening_balance.correct');` ✅ |
| `expensePaymentsStore` payload type | `dashboard/src/services/bi-v2.ts:160-174` | Tanpa `as BiRow`, pakai interface `ExpensePaymentsStorePayload` ✅ |
| Ledger transfer_out/in partition | `backend/app/Services/V2/Finance/CashTransferService.php:92-124` | `transfer_out`: direction `out` dari `from_account_id`; `transfer_in`: direction `in` ke `to_account_id` ✅ |
| Build error Index.vue | `dashboard/src/views/Operational/Payments/Index.vue:68` | Tag `</div>` hilang ✅ |
| Missing icons data.ts | `dashboard/src/components/layout/app-layout/sidebar/data.ts:1-29` | Tambah import `ArrowUpDownIcon`, `FolderIcon`, `FolderOpenIcon` ✅ |
| formatCurrency utility | `dashboard/src/utils/format.ts:10` | `export const formatCurrency = (value: number): string => {` ✅ |

---

## 7. Keputusan Owner yang Masih Menunggu

1. **Konfirmasi Cash Outflows:** Tetap **DEFERRED** atau ada kontrak backend baru?
2. **Persetujuan Eksekusi Tahap 3C:** Memulai implementasi 6 fase setelah dokumen disetujui.
3. **Validasi Permission OR di Frontend:** Owner ingin implementasi manual split `'|'` di router guard, atau mempercayai native Vue router parsing?

---

## 8. Status Akhir Dokument

- **Batasan READ-ONLY:** Tidak ada source code, database, migration, atau commit/push/merge.
- **Siap untuk Owner review** sebelum fase eksekusi dimulai.
- **Quality gate:** Setiap fase harus dilaporkan hasil build/type-check sebelum lanjut ke fase selanjutnya.

*Document generated for Tahap 3C Implementation Scope Clarification. Batasan READ-ONLY dipatuhi.*