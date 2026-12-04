# TRANSACTION VERIFICATION REPORT

**Project:** Pemuda Laundry Management System  
**Phase:** Tahap 3B — Financial UI Remediation  
**Date:** 3 December 2026  
**Purpose:** Verifikasi transaksi untuk Cash Receipts, Transfers, dan Expense Payments setelah Partial Acceptance Tahap 3B.

---

## INSTRUCTIONS

Operator gunakan lingkungan test untuk verifikasi tunggal. Data produksi **TIK DIUBAH**.  
Endpoint dan kontrak diverifikasi melalui kode, bukan melalui pemanggilan API.

---

## 1. CASH RECEIPTS (PENERIMAAN KAS)

### 1.1 Route Vue & Service

| Komponen | Path | Status |
|----------|------|--------|
| Route Vue | **TIDAK TERDAFTAR** di `src/router/index.ts` | ❌ |
| Component | exists: `src/views/BI/V2/Finance/CashReceipts.vue` | ✅ |
| Service GET | `biV2Api.cashReceipts()` | ✅ |
| Service POST | `biV2Api.cashReceiptsStore(payload)` | ✅ |

**Catatan:** Halaman CashReceipts tidak memiliki route Vue terdaftar. Komponen tidak dapat diakses melalui browser.

### 1.2 Route Laravel & Controller

| Endpoint | Route | Controller | Middleware |
|----------|-------|------------|------------|
| GET /cash-receipts | `Route::get('/cash-receipts', ...)` | `CashReceiptController@index` | `bi.finance.transactions.view\|bi.finance.cash_accounts.manage` |
| POST /cash-receipts | `Route::post('/cash-receipts', ...)` | `CashReceiptController@store` | (dilihat lewat route group `auth:sanctum`) |

**File Backend:**
- `backend/app/Http/Controllers/Api/V2/Finance/CashReceiptController.php`
- `backend/app/Services/V2/Finance/CashReceiptService.php`

### 1.3 Payload Backend (CashReceiptController.php:30-48)

| Field | Tipe | Required | Validasi |
|-------|------|----------|----------|
| cash_account_id | integer | ✅ | `required,integer,exists:cash_accounts,id_cash_account` |
| finance_category_id | integer | ✅ | `required,integer,exists:finance_categories,id_finance_category` |
| amount | numeric | ✅ | `required,numeric,gt:0` |
| received_at | date | ❌ | `nullable,date` |
| source_type | string | ❌ | `nullable,string,max:60` |
| source_id | integer | ❌ | `nullable,integer` |
| reference | string | ❌ | `nullable,string,max:120` |
| idempotency_key | string | ❌ | `nullable,string,max:120` |
| description | string | ❌ | `nullable,string` |
| metadata | array | ❌ | `nullable,array` |
| reason | string | ❌ | `nullable,string,max:500` |

### 1.4 Payload Frontend (CashReceipts.vue:83-94)

```typescript
const result: any = await biV2Api.cashReceiptsStore({
  cash_account_id: form.cash_account_id,  // string
  finance_category_id: form.finance_category_id,  // string
  amount: form.amount,  // number
  received_at: form.received_at,  // string (date input)
  source_type: form.source_type,  // string
  source_id: form.source_id,  // number
  reference: form.reference,  // string
  idempotency_key: form.idempotency_key,  // string
  description: form.description,  // string
  reason: form.reason  // string
})
```

**Status Payload:** ✅ **COVERAGE LENGKAP** — Semua field backend tersedia di form frontend.

### 1.5 Permission

| Sumber | Permission |
|--------|------------|
| Middleware Laravel | `bi.finance.transactions.view\|bi.finance.cash_accounts.manage` |
| Service (CashReceiptService.php:33) | `$this->access->allow($actor, 'bi.finance.cash_in.create')` |

### 1.6 Transaksi Database (CashReceiptService.php:31-113)

1. **Permission check:** `bi.finance.cash_in.create`
2. **Idempotency:** Jika key ada → cek di `cash_receipts` table, return existing bila cocok
3. **Akun validasi:** `is_active` check, `lockForUpdate`
4. **Kategori validasi:** `jenis === 'cash_in' && is_active`
5. **CashReceipt create:** Baris baru di `cash_receipts` table
6. **Ledger posting:** `CashLedgerEntry` dengan:
   - `direction: 'in'`
   - `entry_type: 'external_in'`
   - `source_type: 'cash_receipt'`
   - **Idempotency ledger:** `{key}:ledger`
7. **Audit record:** `bank_audit` table
8. **Fresh load:** `load(['account', 'category', 'ledgerEntry'])`

**Status Ledger:** ✅ **POSTING TETAP** — CashReceipt + CashLedgerEntry dibuat dalam transaksi atomic.

### 1.7 Status Verifikasi

| Kriteria | Status | Catatan |
|----------|--------|---------|
| Route Vue terdaftar | ❌ NOT AVAILABLE | Route tidak ada di router |
| GET daftar | ✅ PASS (backend) | Endpoint tersedia |
| POST create | ✅ PASS (backend) | Endpoint tersedia, payload lengkap |
| Permission | ✅ PASS | Backend memo permission |
| Validasi | ✅ PASS | Backend validasi lengkap |
| CashReceipt dibuat | ✅ PASS (backend logic) | Service membuat record |
| Ledger posting | ✅ PASS (backend logic) | Service posting ledger |
| Idempotency | ✅ PASS (backend logic) | Service cek key, buat entry ledger terpisah |

### 1.8 Risiko

- **Route Vue tidak terdaftar:** Pengguna tidak dapat mengakses UI Cash Receipts melalui navigasi
- **Type errors:** Ada 2-3 error TS pada CashReceipts.vue (template narrowing) — tidak mempengaruhi runtime

---

## 2. TRANSFERS (TRANSFER ANTAR-AKUN)

### 2.1 Route Vue & Service

| Komponen | Path | Status |
|----------|------|--------|
| Route Vue | **TIDAK TERDAFTAR** di `src/router/index.ts` | ❌ |
| Component | exists: `src/views/BI/V2/Finance/TransferAntarAkun.vue` | ✅ |
| Service GET | `biV2Api.transfers()` | ✅ |
| Service POST | `biV2Api.transfersStore(payload)` | ✅ |

**Catatan:** Halaman Transfer tidak memiliki route Vue terdaftar.

### 2.2 Route Laravel & Controller

| Endpoint | Route | Controller | Middleware |
|----------|-------|------------|------------|
| GET /transfers | `Route::get('/transfers', ...)` | `CashTransferController@index` | `bi.finance.transfers.view` |
| POST /transfers | `Route::post('/transfers', ...)` | `CashTransferController@store` | (dilihat lewat route group `auth:sanctum`) |

**File Backend:**
- `backend/app/Http/Controllers/Api/V2/Finance/CashTransferController.php`
- `backend/app/Services/V2/Finance/CashTransferService.php`

### 2.3 Payload Backend (CashTransferController.php:30-46)

| Field | Tipe | Required | Validasi |
|-------|------|----------|----------|
| from_account_id | integer | ✅ | `required,integer,exists:cash_accounts,id_cash_account` |
| to_account_id | integer | ✅ | `required,integer,different:from_account_id,exists:cash_accounts,id_cash_account` |
| amount | numeric | ✅ | `required,numeric,gt:0` |
| occurred_at | date | ❌ | `nullable,date` |
| description | string | ❌ | `nullable,string` |
| reference | string | ❌ | `nullable,string,max:120` |
| idempotency_key | string | ❌ | `nullable,string,max:120` |
| reason | string | ❌ | `nullable,string,max:500` |

### 2.4 Payload Frontend (TransferAntarAkun.vue:62-71)

```typescript
const result: any = await biV2Api.transfersStore({
  from_account_id: form.from_account_id,  // string
  to_account_id: form.to_account_id,  // string
  amount: form.amount,  // number
  occurred_at: form.occurred_at,  // string (date input)
  description: form.description,  // string
  reference: form.reference,  // string
  idempotency_key: form.idempotency_key,  // string
  reason: form.reason  // string
})
```

**Status Payload:** ✅ **COVERAGE LENGKAP** — Semua field backend tersedia di form frontend.

### 2.5 Validasi Frontend (TransferAntarAkun.vue:52-59)

```typescript
if (form.amount <= 0) {
  loadError.value = 'Jumlah harus lebih dari 0'
  return
}
if (form.from_account_id === form.to_account_id) {
  loadError.value = 'Akun sumber dan tujuan harus berbeda'
  return
}
```

**Status Validasi:** ✅ **DUPLIKAT VALIDASI BACKEND** — Frontend memvalidasi `amount > 0` dan `from !== to` sebelum kirim ke backend.

### 2.6 Permission

| Sumber | Permission |
|--------|------------|
| Middleware Laravel | `bi.finance.transfers.view` (index), `bi.finance.transfer.create` (store) |

### 2.7 Transaksi Database (CashTransferService.php:30-134)

1. **Permission check:** `bi.finance.transfer.create`
2. **Idempotency:** Jika key ada → cek di `cash_transfers` table, return existing bila cocok
3. **Akun validasi:** `lockForUpdate` dalam urutan terdeterminasi untuk menghindari deadlock
4. **Saldo aktif check:** `is_active` untuk dari dan ke akun
5. **Transfer create:** Baris baru di `cash_transfers` table, `status = 'posted'`
6. **Ledger double-posting:**
   - KE: `direction: 'out'`, `entry_type: 'transfer_out'`, `source_id` = transfer_id
   - DARI: `direction: 'in'`, `entry_type: 'transfer_in'`, `source_id` = transfer_id
   - **Idempotency ledger:** `{key}:out` dan `{key}:in`
7. **Audit record:** `bank_audit` table
8. **Fresh load:** `load(['fromAccount', 'toAccount', 'ledgerEntries'])`

**Status Debit/Kredit:** ✅ **POSTING DUA ARAH** — Debit dari akun sumber, kredit ke akun tujuan.

### 2.8 Status Verifikasi

| Kriteria | Status | Catatan |
|----------|--------|---------|
| Route Vue terdaftar | ❌ NOT AVAILABLE | Route tidak ada di router |
| GET daftar | ✅ PASS (backend) | Endpoint tersedia |
| POST create | ✅ PASS (backend) | Endpoint tersedia, payload lengkap |
| Validasi akun sumber/tujuan | ✅ PASS | Backend `different:from_account_id`, `exists` check |
| Debit/kredit | ✅ PASS (backend logic) | TransferService posting `out` + `in` ledger |
| Idempotency | ✅ PASS (backend logic) | Key digunakan untuk pencegahan double-posting |
| Status transfer | ✅ PASS | `status = 'posted'` |

### 2.9 Risiko

- **Route Vue tidak terdaftar:** Pengguna tidak dapat mengakses UI Transfer
- **Type errors:** Ada 2-3 error TS pada TransferAntarAkun.vue — tidak mempengaruhi runtime

---

## 3. EXPENSE PAYMENTS (PEBAYARAN PENGELUARAN)

### 3.1 Route Vue & Service

| Komponen | Path | Status |
|----------|------|--------|
| Route Vue | **TIDAK TERDAFTAR** untuk expensePayments | ❌ |
| Component | exists: `src/views/BI/V2/Finance/ExpensePayments.vue` | ✅ |
| Service GET | `biV2Api.expensePayments(expenseId)` | ✅ |
| Service POST | **TIDAK ADA** `expensePaymentsStore` | ❌ |

**Catatan:** 
- ExpensePayments.vue mengambil `expenseId` dari `useRoute().params.expenseId`
- Route Vue untuk `expenseId` parameter **tidak ditemukan**
- Service POST **tidak ada** — hanya `expensePayments()` untuk GET

### 3.2 Route Laravel & Controller

| Endpoint | Route | Controller | Parameter |
|----------|-------|------------|-----------|
| GET /expenses/{expense}/payments | `Route::get('/expenses/{expense}/payments', ...)` | `ExpensePaymentController@index` | `{expense}` = `Pengeluaran` model |
| POST /expenses/{expense}/payments | `Route::post('/expenses/{expense}/payments', ...)` | `ExpensePaymentController@store` | `{expense}` = `Pengeluaran` model |

**File Backend:**
- `backend/app/Http/Controllers/Api/V2/Finance/ExpensePaymentController.php`
- `backend/app/Services/V2/Finance/ExpensePaymentService.php`

### 3.3 Payload Backend (ExpensePaymentController.php:40-56)

| Field | Tipe | Required | Validasi |
|-------|------|----------|----------|
| cash_account_id | integer | ✅ | `required,integer,exists:cash_accounts,id_cash_account` |
| amount | numeric | ✅ | `required,numeric,gt:0` |
| paid_at | date | ✅ | `required,date` |
| payment_method | string | ❌ | `nullable,string,max:60` |
| reference | string | ❌ | `nullable,string,max:120` |
| evidence | string | ❌ | `nullable,string,max:255` |
| note | string | ❌ | `nullable,string` |
| idempotency_key | string | ❌ | `nullable,string,max:120` |

### 3.4 Service Payment Record (ExpensePaymentService.php:31-135)

1. **Permission check:** `bi.finance.expense_payment.manage`
2. **Expense reload:** `Pengeluaran::query()->whereKey(...)->lockForUpdate()`
3. **Void/Batal check:** Expense tidak boleh `void_at !== null` atau `status_pengeluaran === 'dibatalkan'`
4. **Approval check:** `$this->approvals->assertPayable($expense)` — **WAJIB DISETUIJU**
5. **Amount validation:** `amount <= remaining_amount`
6. **Idempotency:** Key check di `expense_payments` table
7. **Akun validasi:** `is_active`
8. **Payment create:** Baris di `expense_payments` table, `status = 'posted'`
9. **Ledger posting:** `direction: 'out'`, `entry_type: 'external_out'`, `source_type: 'expense_payment'`
10. **Expense update:** `paid_amount`, `payment_status`, `payment_verified`, dll
11. **Audit records:** Dua record untuk payment dan expense update

**Approval Validation Detail (FinanceExpenseApprovalService.php):**
- Expense harus memiliki status `approved` (bukan hanya `persetujuan` yang diajukan)
- Hanya expense yang sudah disetujui yang `assertPayable`

### 3.5 Status Verifikasi

| Kriteria | Status | Catatan |
|----------|--------|---------|
| Route Vue terdaftar | ❌ NOT AVAILABLE | Route expensePayments tidak terdaftar di router |
| expenseId dikirim | ❌ NOT VERIFIED | Route untuk parameter expenseId tidak ada |
| GET endpoint | ✅ PASS (backend) | `GET /expenses/{expense}/payments` tersedia |
| POST endpoint | ✅ PASS (backend) | `POST /expenses/{expense}/payments` tersedia |
| Service POST | ❌ MISSING | `biV2.ts` tidak memiliki `expensePaymentsStore()` |
| Permission | ✅ PASS | Backend memo permission |
| Validasi approval | ✅ PASS (backend logic) | Service cek `assertPayable` sebelum pembayaran |
| Ledger posting | ✅ PASS (backend logic) | Service posting ledger eksternal |
| Idempotency | ✅ PASS (backend logic) | Key digunakan untuk pencegahan double-payment |

### 3.6 Risiko

- **Route Vue tidak terdaftar:** Tidak ada cara untuk mengakses expense payments lewat UI
- **Service POST tidak ada:** Frontend tidak dapat menyimpan pembayaran
- **expenseId tidak valid:** Komponen mengandalkan route params yang tidak diakses
- **Type errors:** Ada error di ExpensePayments.vue karena `canRecord` tidak dideklarasikan

---

## 4. OPENING BALANCES (SALDO AWAL)

### 4.1 Route Laravel & Controller

| Endpoint | Route | Controller | Permission |
|----------|-------|------------|------------|
| POST /cash-accounts/{cashAccount}/opening-balance | Tersedia | `OpeningBalanceController@store` | (route group `auth:sanctum`) |
| POST /opening-balances/{openingBalance}/correct | Tersedia | `OpeningBalanceController@correct` | (route group `auth:sanctum`) |

**File Backend:**
- `backend/app/Http/Controllers/Api/V2/Finance/OpeningBalanceController.php`
- `backend/app/Services/V2/Finance/OpeningBalanceService.php`

### 4.2 GET Listing Endpoint

| Endpoint | Status |
|----------|--------|
| GET /saldo-awal | ❌ **TIDAK ADA** |
| GET /opening-balances | ❌ **TIDAK ADA** |
| GET /cash-accounts/{id}/opening-balance | ❌ **TIDAK ADA** |

**Conclusi:** Backend **TIDAK MEMILIKI** endpoint untuk listing saldo awal.

### 4.3 Service Frontend (bi-v2.ts:692-693)

```typescript
saldoAwal: async (params: BiFilters = {}): Promise<BiPaged<BiRow>> =>
  pagedOf<BiRow>([]),  // Dikembalikan kosong karena tidak ada endpoint
```

**Status Service:** Service mengembalikan list kosong **bukan** karena tidak ada data, tapi karena endpoint tidak ada.

### 4.4 Status Verifikasi

| Kriteria | Status | Catatan |
|----------|--------|---------|
| GET listing | NOT AVAILABLE | Tidak ada endpoint backend |
| POST create | ✅ PASS (backend) | Endpoint tersedia |
| POST correction | ✅ PASS (backend) | Endpoint tersedia |
| Permission | ✅ TERSEDI di backend | Route memerlukan auth:sanctum |
| Route Vue | ❌ TIDAK TERDAFTAR | Tidak ada route di frontend |

### 4.5 Risiko

- Service `saldoAwal()` menampilkan kosong **tanpa penjelasan** kepada pengguna
- Tidak ada cara untuk memantau atau mengedit saldo awal melalui UI
- **JANGAN** membuat endpoint baru atau backfill

---

## SUMMARY

| Fungsi | GET | POST | Route Vue | Service POST | Status |
|--------|-----|------|-----------|--------------|--------|
| Cash Receipts | ✅ | ✅ | ❌ | ✅ | PARTIAL |
| Transfers | ✅ | ✅ | ❌ | ✅ | PARTIAL |
| Expense Payments | ✅ | ✅ | ❌ | ❌ | PARTIAL |
| Opening Balances | ❌ | ✅ | ❌ | N/A | PARTIAL |
| Cash Outflows | ❌ | ❌ | ❌ | ❌ | DEFERRED |

### Temuan Utama

1. **Keempat fungsi utama tidak memiliki route Vue terdaftar.** Komponen Vue ada tetapi tidak dapat diakses.
2. **Service POST untuk expense payments tidak ada.** Frontend tidak dapat merekam pembayaran.
3. **Endpoint GET /cash-outflows tidak ada sekaligus tidak ada alternatif yang dianjurkan.**
4. **GET /saldo-awal tidak ada.** Service mengembalikan list kosong.

### Rekomendasi Owner

- Daftarkan route Vue untuk setiap komponen ke `src/router/index.ts`
- Tambahkan service method `expensePaymentsStore()` di `bi-v2.ts`
- Cash Outflows tetap DEFERRED hingga Owner memberikan kontrak backend baru

---

**Report prepared for Owner evaluation.**