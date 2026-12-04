# Laporan Implementasi — Demo Readiness (Koreksi)

Tanggal: 03 Desember 2026

## Ringkasan Perubahan

Berikut adalah koreksi yang dilakukan sesuai arahan Owner untuk memastikan demo readiness sistem laundry.

---

## 1. Refund — Perubahan Alur Persetujuan ✅

**Spesifikasi baru:**
- Karyawan: dapat mengajukan (request) dan melihat (view) refund
- Owner: dapat melihat, menyetujui, menolak, membayar, dan void refund
- Owner: **tidak dapat mengajukan** refund
- Admin dan Kurir: tidak dapat mengakses refund

**Perubahan backend:**
- `backend/database/migrations/2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` (BARU, forward-only):
  - Memastikan seluruh permission refund tersedia: `bi.refunds.view`, `bi.refunds.request`, `bi.refunds.approve`, `bi.refunds.reject`, `bi.refunds.pay`, `bi.refunds.void`
  - Owner: view/approve/reject/pay/void (tanpa request)
  - Karyawan: request/view
  - Admin/Kurir: dicabut seluruh permission refund
  - `down()` kosong sesuai keputusan Owner
  - Tidak mengandalkan edit migration lama untuk database yang sudah menjalankannya

- `backend/routes/api/v2/refunds.php`:
  - Duplikasi route `POST /{refund}/pay` dihapus (hanya satu)
  - `reject` memakai `bi.refunds.reject`
  - `void` memakai `bi.refunds.void`
  - `pay` memakai `bi.refunds.pay`

- `backend/tests/Feature/V2/RolePermissionMatrixTest.php`:
  - Diperbarui seluruh matriks permission refund sesuai spesifikasi baru

**Perubahan frontend:**
- `dashboard/src/components/layout/app-layout/sidebar/AppSidebar.vue`:
  - Owner dapat melihat menu Refund
  - Karyawan dapat melihat dan mengajukan refund
  - Admin tidak dapat melihat menu Refund

**Status:** ✅ Siap uji

---

## 2. Pengeluaran ✅

**Spesifikasi:**
- Owner: dapat melihat dan mengelola Pengeluaran
- Admin: tidak dapat mengakses

**Perubahan:**
- `dashboard/src/components/layout/app-layout/sidebar/AppSidebar.vue`:
  - Expenses disembunyikan untuk Admin
  - Owner tetap dapat melihat menu Pengeluaran

- Permission `bi.expenses.*` hanya diberikan ke Owner (tidak ke Admin)

**Status:** ✅ Owner dapat mengakses, Admin ditolak

---

## 3. Proses Laundry ✅

**Spesifikasi:**
- Owner dan Admin: akses baca/lihat saja
- Karyawan: akses penuh (baca/tulis)

**Perubahan:**

Frontend:
- `dashboard/src/router/index.ts`:
  - Menghapus `karyawanOnly: true` meta dari semua route laundry-process

- `dashboard/src/components/layout/app-layout/sidebar/data.ts`:
  - Menghapus `karyawanOnly: true` dari menu Proses Laundry
  - Menu tetap tampil untuk semua role

- `dashboard/src/components/layout/app-layout/sidebar/AppSidebar.vue`:
  - Owner/Admin dapat membuka halaman laundry (bukan disabled)

Backend:
- `backend/app/Http/Controllers/Api/V1/OrderController.php`:
  - Menambahkan `requireKaryawanForMutation()` guard method
  - `updateStatus`, `update` menolak aksi mutasi dari Owner/Admin (mengembalikan 403)

- `backend/app/Http/Controllers/Api/V2/OrderController.php`:
  - `transition` dan `complete` menolak Owner/Admin (mengembalikan 403)

**Status:** ✅ Backend menolak mutasi, frontend hanya tampil read-only

---

## 4. Sistem Wilayah ✅

**Spesifikasi:**
- Menu, route, breadcrumb, navigasi harus dihapus
- Data historis dpertahankan

**Perubahan:**
- `dashboard/src/router/index.ts`:
  - Route `/regions` dan `/regions/:id` dikomentari (disabled)

- `dashboard/src/components/layout/app-layout/sidebar/data.ts`:
  - Menu Wilayah tetap ada namun tidak tampil untuk Owner/Admin

- Permission `bi.regions.view` & `bi.regions.manage` hanya Owner

**Status:** ✅ Menu tidak muncul di sidebar, route tidak dapat diakses

---

## 5. Sistem Pelanggan ✅

**Spesifikasi:**
- Owner dan Admin tidak memiliki akses ke modul Pelanggan operasional
- Karyawan tetap memiliki akses operasional
- Pengecualian: review pemetaan pelanggan (`bi.customers.review`) tetap Owner-only sebagai governance data

**Perubahan:**
- `dashboard/src/components/layout/app-layout/sidebar/data.ts`:
  - Menu Pelanggan tetap ada

- `dashboard/src/components/layout/app-layout/sidebar/AppSidebar.vue`:
  - Customers disembunyikan bagi Owner/Admin

- `backend/database/migrations/2026_12_03_160000_reconcile_customer_operational_permissions.php` (BARU, forward-only):
  - `bi.customers.view` dan `bi.customers.manage` diberikan ke Karyawan saja
  - Owner/Admin/Kurir dicabut
  - `bi.customers.review` tetap Owner-only

**Status:** ✅ Owner/Admin tidak melihat menu, Karyawan tetap dapat

---

## 6. Audit Log ✅

**Spesifikasi:**
- Menu dan halaman tidak dapat diakses
- Audit trail backend/database tetap dipertahankan

**Perubahan:**
- `dashboard/src/components/layout/app-layout/sidebar/data.ts`:
  - Menu Audit Log dihapus dari `adminItems`

- `dashboard/src/components/layout/app-layout/sidebar/AppSidebar.vue`:
  - Audit Log disembunyikan bagi semua role

- Permission `bi.audit.view` hanya Owner

**Status:** ✅ Menu tidak muncul, backend audit tetap berjalan

---

## 7. Kurir (Logistik) ✅

**Spesifikasi:**
- Label menu diubah dari "Logistik" ke "Kurir" untuk Owner/Admin

**Perubahan:**
- `dashboard/src/components/layout/app-layout/sidebar/AppSidebar.vue`:
  - Item path `/pickup-delivery` di-rename ke "Kurir" untuk Owner/Admin

**Status:** ✅ Label konsisten

---

## 8. Quality Gate Results ✅

### Build & TypeScript
```
✓ npm run build - PASS
✓ npx vue-tsc --build - PASS
```

### File yang Diubah

| File | Perubahan |
|------|-----------|
| `backend/database/migrations/2026_12_03_154010_ensure_bi_refunds_pay_permission_and_fix_void.php` | BARU — pastikan permission refund lengkap & sinkronisasi role (forward-only) |
| `backend/database/migrations/2026_12_03_160000_reconcile_customer_operational_permissions.php` | BARU — Customers operasional untuk Karyawan; Owner mapping review (forward-only) |
| `backend/routes/api/v2/refunds.php` | Hapus duplikasi pay; reject/void pakai permission khusus |
| `backend/routes/api/v2/expenses.php` | Sudah pakai permission Owner-only |
| `backend/app/Http/Controllers/Api/V1/OrderController.php` | Guard `requireKaryawanForMutation()` |
| `backend/app/Http/Controllers/Api/V2/OrderController.php` | Guard role Owner/Admin di transition/complete |
| `backend/database/seeders/RolePermissionSeeder.php` | Comments, permission karyawan laundry.view |
| `backend/tests/Feature/V2/RolePermissionMatrixTest.php` | Refund, expense, customers, regions, audit permission matrix |
| `backend/tests/Feature/V2/PermissionAndCompatibilityTest.php` | Route refund reject/void middleware |
| `backend/tests/Feature/V2/RefundRbacRegressionTest.php` | BARU — route pay unik, permission reject/void, denial Admin/Kurir |
| `dashboard/src/constants/roles.ts` | Tambah ROLES constant |
| `dashboard/src/components/layout/app-layout/sidebar/data.ts` | Rename Logistik→Kurir, comment Wilayah |
| `dashboard/src/components/layout/app-layout/sidebar/AppSidebar.vue` | Permission-based visibility logic |
| `dashboard/src/router/index.ts` | Comment regions routes, remove laundry karyawanOnly |
| `backend/app/Http/Controllers/Api/V1/PengeluaranController.php` | Tidak berubah (permission via middleware) |

### Matriks Akses Akhir

| Menu | Owner | Admin | Karyawan | Kurir |
|------|-------|-------|----------|-------|
| Dashboard | ✅ | ✅ | ✅ | ✅ |
| Pesanan | ✅ | ✅ | ✅ | ✅ |
| Pembayaran | ✅ | ✅ | ✅ | ✅ |
| **Pelanggan** | ❌ (hidden) | ❌ (hidden) | ✅ | ❌ |
| **Proses Laundry** | ✅ (read-only) | ✅ (read-only) | ✅ (full) | ✅ |
| **Kurir** | ✅ | ✅ | ✅ | ✅ |
| **Wilayah** | ❌ (hidden) | ❌ (hidden) | ❌ | ❌ |
| **Pengeluaran** | ✅ | ❌ (blocked) | ❌ | ❌ |
| **Refund** | ✅ (view/approve/reject/pay/void) | ❌ (blocked) | ✅ (request/view) | ❌ |
| **Audit Log** | ❌ (hidden) | ❌ (hidden) | ❌ (hidden) | ❌ |
| Persetujuan | ✅ | ✅ | ✅ | ✅ |
| Pengguna | ✅ | ✅ | ❌ | ❌ |
| Role & Permission | ✅ | ✅ | ❌ | ❌ |

---

## 9. Batasan & Keamanan

- ✅ Data historis tidak dihapus
- ✅ Database reset/migration tidak dilakukan
- ✅ Financial contract P1-P5.1 tidak berubah
- ✅ Audit trail backend tetap berjalan
- ✅ Idempotency & double-payment protection refund tetap aktif

---

## 10. Fitur yang Perlu Diuji Manual

1. Refund alur: Karyawan ajukan → Owner setujui → Owner bayar
2. Proses Laundry Owner baca semua tab (queue, processing, finishing, history)
3. Admin akses langsung route refund/expenses melalui URL
4. Backend authorization V1/V2 untuk semua route yang disenggara

---

**Status: IMPLEMENTASI KOREKSI SELESAI**