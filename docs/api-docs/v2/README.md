# API V2 — Pemuda Laundry BI

Seluruh endpoint BI berada di bawah `/api/v2` dan memakai `auth:sanctum`. V1 tidak diubah. Klien dashboard V2 memakai `dashboard/src/services/http-v2.ts`, bukan klien HTTP V1.

## Ringkasan grup

| Grup | Endpoint |
|---|---|
| Payments | `GET /payments`, `POST /payments`, `GET /payments/attempts/{order}`, `POST /payments/{payment}/verify`, `POST /payments/{payment}/reject`, `POST /payments/{payment}/expire`, `POST /payments/expire-due`, `POST /payments/{payment}/reopen`, `POST /payments/{payment}/retry`, `GET /payments/{payment}/history` |
| Refunds | `GET /refunds`, `POST /refunds`, `POST /refunds/{refund}/approve`, `POST /refunds/{refund}/reject`, `POST /refunds/{refund}/pay`, `POST /refunds/{refund}/void` |
| Expenses | `GET /expenses`, `POST /expenses`, `GET /expenses/{expense}/history`, `POST /expenses/{expense}/status`, `POST /expenses/{expense}/correct`, `POST /expenses/{expense}/void`, `GET /expense-categories`, `POST /expense-categories` |
| Customers | `GET /customers`, `POST /customers`, `GET /customers/{customer}`, `GET /customers/mapping-reviews`, `POST /customers/mapping-reviews/{review}/review` |
| Regions | `GET /regions`, `GET /regions/{region}`, `GET /regions/lookup`, `POST /regions/import` |
| Orders | `GET /orders`, `POST /orders`, `GET /orders/{order}`, `POST /orders/{order}/status`, `POST /orders/{order}/complete`, `POST /orders/{order}/void` |
| Logistics | `GET /tasks`, `POST /tasks`, `GET /tasks/{task}`, `POST /tasks/{task}/assign`, `POST /tasks/{task}/status`, `POST /tasks/{task}/link-order`, `POST /tasks/{task}/verify`, `POST /tasks/{task}/void` |
| Audit | `GET /audit`, `GET /audit/payment-attempts`, `GET /audit/expense-status`, `GET /audit/refunds`, `GET /audit/void` |
| KPI & dashboard | `GET /kpi/definitions`, `GET /kpi`, `GET /kpi/{code}`, `GET /dashboard/owner`, `GET /dashboard/operational`, `GET /dashboard/courier` |
| Reports & export | `GET /reports`, `GET /reports/{report}`, `GET /reports/{report}/drilldown`, `GET /reports/{report}/export?format=pdf\|xlsx` |

Jumlah rute V2 yang terdaftar: **62** (`php artisan route:list --env=testing --path=api/v2`, verifikasi read-only 29 November 2026). Angka historis **61** pada `docs/bi/BI_V2_FINAL_REPORT.md` dan `BI_OWNER_REVIEW.md` dipertahankan sebagai bukti periode sebelumnya; selisihnya adalah rute `POST /expenses/{expense}/correct` yang sudah terdaftar. Seluruh rute terverifikasi memakai `auth:sanctum` dan `permission:`; tidak ada endpoint BI di `/api/v1`. Rincian verifikasi akhir ada di `docs/bi/BI_V2_FINAL_REPORT.md` dan addendum `docs/bi/BI_V2_REMEDIATION_ADDENDUM_2026-11-29.md`.

## Konvensi umum

- Semua response: `{ "success": true, "message": "...", "data": ... }` atau `{ "success": false, "message": "...", "errors": ... }`.
- Filter periode: `period=daily|weekly|monthly|yearly|custom`; untuk `custom`, sertakan `from` dan `to` (`Y-m-d`).
- Zona waktu pelaporan: `Asia/Jakarta`; batas periode inklusif. Semua timestamp pada response API V2 memakai ISO 8601 UTC eksplisit berakhiran `Z` (mis. `2026-11-29T03:00:00Z`).
- Pendapatan dan settlement memakai `amount_applied`, bukan `jumlah_bayar`. Field `jumlah_bayar` hanya untuk tampilan attempt pending/expired (F-08/F-18).
- Refund dihitung pada periode `paid_at` (Q-33); F-12 boleh negatif; F-04 periode asal tidak direstate.
- `jenis_refund=expired_funds` dikecualikan dari plafon `amount_applied`, tetapi wajib menautkan `id_pembayaran`, mendapat approval Owner, dan tetap masuk F-11/R-02 serta mengurangi F-12 (Q-31). Sejak remediasi UAT, refund `expired_funds` juga wajib membawa `evidence_type`, `evidence_reference`, `evidence_detail`, serta verifikasi Owner (`verified_amount`) sebelum `pay()`; tanpa bukti/verifikasi, approval/pembayaran ditolak 422. Bukti ini tidak mengubah aturan periode `paid_at`.
- Pengeluaran yang masuk KPI hanya yang berstatus `berlaku`; status pengeluaran independen dari status sumber (Q-12/Q-12.5).
- Void/soft-delete dikecualikan dari KPI aktif, tetapi tetap tersedia pada endpoint audit.
- Semua aksi sensitif memerlukan izin V2 dan meninggalkan audit trail berisi actor, waktu, dan alasan bila diwajibkan.
- Role: Owner memiliki semua izin; Admin tidak dapat reopen pembayaran, approve refund, mengelola region, atau mengelola kategori pengeluaran; Karyawan tidak dapat memverifikasi/mengelola keuangan; Kurir hanya melihat/memperbarui tugasnya sendiri.
- Requirement pembayaran non-tunai memakai kode metode `tunai`, `transfer_bank`, atau `qris` (bukan `transfer`).

### Error envelope V2 (universal)

Seluruh kegagalan pada `/api/v2/*` memakai envelope `{ "success": false, "message": "...", "errors": ... }` dan tidak pernah mengembalikan HTML: validasi **422**, autentikasi **401**, model tidak ditemukan **404**, otorisasi **403**, `HttpException` lain memakai status aslinya, dan fallback server **500**. Envelope sukses tetap `{ "success": true, "message": "...", "data": ... }`. Implementasi: `backend/bootstrap/app.php` (`shouldRenderJsonWhen()` + `render()`); bukti: `backend/tests/Feature/V2/CompletionRemediationTest::test_v2_validation_not_found_and_timestamps_follow_contract_envelope` (422/403/404) dan `::test_unauthenticated_v2_request_uses_contract_error_envelope` (401 dengan `errors.auth.0`).

### Normalisasi timestamp V2

Semua timestamp pada response JSON `/api/v2/*` dinormalisasi menjadi ISO 8601 UTC eksplisit berakhiran `Z` (mis. `2026-11-29T03:00:00Z`) oleh `backend/app/Http/Middleware/NormalizeV2Timestamps.php`, didaftarkan sebagai middleware global di `backend/bootstrap/app.php`. Middleware ini **no-op di luar `/api/v2/*`**. Zona waktu bisnis pelaporan tetap `Asia/Jakarta`; aturan expiry 1 jam tidak berubah (#17).

## Catatan implementasi

- Tidak ada backfill historis dan tidak ada deployment produksi pada pekerjaan ini.
- Semua percobaan pembayaran memiliki `id_percobaan`, `attempt_no`, dan `is_latest_attempt`; retry membuat attempt baru pada pesanan yang sama.
- Expiry attempt awal dihitung 1 jam sejak pesanan dibuat; retry/reopen memakai jendela 1 jam sejak aksi.
- Verifikasi normal atas attempt kedaluwarsa ditolak (409), tetapi transisi `kedaluwarsa` beserta event/audit/rekonsiliasinya tetap tersimpan.
- Penyelesaian pesanan memerlukan bukti serah terima dan nama penerima; kurir mengonfirmasi `delivery`, kasir/outlet mengonfirmasi `dropoff`/`pickup_outlet` (Q-34).
- Status lama dan `proses_laundry` tetap read-only; tidak ada auto-mapping (Q-36).
- Master wilayah bertingkat: provinsi → kota/kabupaten → kecamatan wajib; desa/kelurahan opsional (Q-35).
- C-05 memakai kohort bulanan berdasarkan `customer_id` dengan observation window M+1; kohort belum lengkap berstatus `Belum final` (Q-32).

## Konvensi pasca-remediasi UAT (29 November 2026)

- `POST /payments`: klien **dilarang** mengirim `change_amount` maupun `parent_attempt_id`; keduanya ditolak validasi (422). `change_amount` dihitung server untuk tunai; `parent_attempt_id` hanya ditentukan server melalui `POST /payments/{payment}/retry`. Induk retry yang tidak memenuhi syarat ditolak 409.
- `parent_attempt_id` **hanya** berasal dari endpoint khusus `POST /payments/{payment}/retry`, satu-satunya sumber event audit `retried` dengan `parent_attempt_id` nyata. `pembayaran.parent_attempt_id` bersarang pada `POST /orders` juga ditolak 422. Bukti: `backend/tests/Feature/V2/CompletionRemediationTest::test_only_dedicated_retry_emits_retried_event_with_parent_attempt_id` dan `::test_order_region_chain_and_client_retry_parent_are_rejected`.
- `POST /payments/{payment}/expire`: expiry manual **sebelum** jendela 1 jam sejak attempt dibuat ditolak **409** dan status tetap `menunggu`; setelah jendela terlampaui transisi `kedaluwarsa` berhasil. `POST /payments/expire-due` dipakai untuk expiry massal; tidak ada scheduler/queue yang dikonfigurasi untuk tujuan ini. Bukti: `CompletionRemediationTest::test_manual_expiry_cannot_happen_before_the_one_hour_window`.
- `POST /expenses/{expense}/correct` memakai middleware `permission:bi.expenses.manage` (verifikasi `backend/routes/api/v2/expenses.php:20-21`) dan merupakan satu-satunya jalur penghapusan flag Q-12.5. Wajib membawa `alasan` dan `bukti_biaya`; actor berasal dari user terautentikasi, waktu tercatat, dan perubahan meninggalkan `bi_audit_trails`. Jalur lain menolak 422.
- `POST /expenses`: duplikat manual dicegah server dengan fingerprint `kategori + nominal + tanggal + deskripsi` dan ditolak 409. Owner dapat menimpa lewat `override_duplicate: true` + `override_reason`; audit trail tetap dicatat.
- Flag Q-12.5 (`biaya_benar_dikeluarkan`) bersifat satu arah lewat `POST /expenses/{expense}/status`. Penghapusan flag hanya melalui `POST /expenses/{expense}/correct` (Owner) dengan `alasan` dan `bukti_biaya`; jalur lain menolak 422.
- `GET /reports/RPT-13`: `pending` dan `kedaluwarsa` adalah `unit=count`; `nominal_pending`, `nominal_kedaluwarsa`, dan `nominal_tampilan_pending` adalah `unit=rupiah` (display-only). `mergeKpi()` tidak menimpa entri bila keluarga satuan tidak sama; referensi KPI yang incompatible tetap dilampirkan sebagai `kpi_reference`.
- Label RPT-11 dan dashboard BI V2 tetap `Selisih Pendapatan dan Pengeluaran` (bukan `Pendapatan bersih`/`Laba Bersih`). UI V1 lama tidak diubah.
- Actor logistik divalidasi backend dari user terautentikasi: Owner melakukan supervisi/koreksi, Admin/Karyawan menangani drop-off/pickup di outlet, Kurir hanya delivery. Peran dari body request tidak dipercaya.
- Timestamp di response V2 memakai ISO 8601 UTC eksplisit berakhiran `Z`; aturan expiry 1 jam tidak berubah.

Detail kontrak internal: `docs/bi/BI_V2_INTERNAL_CONTRACT.md`. Matriks pengujian: `docs/bi/BI_V2_TEST_MATRIX.md`.
