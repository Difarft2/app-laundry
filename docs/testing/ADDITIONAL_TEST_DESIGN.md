# Desain Pengujian Tambahan — Security, Integration, UI, Regression

**Status:** DRAFT — **menunggu persetujuan Owner**. Dokumen ini **tidak mengubah** 69 skenario baseline pada `CORE_MANUAL_TEST_PLAN.md` dan `BI_V2_MANUAL_TEST_PLAN.md`. ID baru (`SEC-*`, `INT-*`, `UI-*`, `REG-*`) **tidak masuk** jumlah baseline 69 dan **tidak dieksekusi** sebelum disetujui.

| Atribut | Nilai |
|---|---|
| Alasan teknis | Melengkapi cakupan yang diminta Owner (IDOR, mass assignment, parameter manipulation, pagination, search, audit lanjutan, integration eksplisit, regression gate) yang hanya tercakup sebagian oleh 69 skenario |
| Prinsip | Tambahan, bukan duplikat. Setiap ID memiliki alasan teknis dan tautan ke baseline yang terkait |
| Database | Hanya `mysql/laundry_phase1_test`, `APP_ENV=testing` |
| Status awal | `NOT RUN` untuk semua |
| Actual result | `Belum ada eksekusi` |
| Bukti | `Belum ada bukti` |
| Referensi bug | Kosong sampai ada temuan nyata |

---

## 1. Security & permission (SEC)

Alasan teknis: baseline sudah menguji permission berbasis peran (CORE-01/28/29, BI2-07/33), tetapi belum membuktikan akses langsung sistematis, IDOR, mass assignment, dan enumerasi endpoint ekspor.

| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| SEC-01 | Matriks endpoint tanpa autentikasi | Security/Authentication | guest | Daftar endpoint Core & V2 tersedia; permission matrix Q-C1/Q-O3 sudah diputuskan | Daftar URL endpoint Actuator; tanpa token | 1. Panggil setiap endpoint tanpa header otorisasi. 2. Catat status code & envelope. 3. Ulangi untuk GET/POST/PATCH/DELETE. | Semua endpoint terlindungi: `401` untuk Sanctum; JSON envelope; tidak ada data bocor; tidak ada redirect HTML untuk API | Belum ada eksekusi | NOT RUN | Belum ada bukti | Melengkapi BI2-07/24/33; bukan duplikat karena matriksinya menyeluruh | — |
| SEC-02 | Akses langsung role tanpa permission | Security/Permission | Owner, Admin, Karyawan, Kurir, user tanpa izin | Akun uji & permission dimuat ulang | Satu endpoint per permission kritis (finance, expense, refund, region, export, audit) | 1. Untuk tiap peran, panggil endpoint di luar grant. 2. Catat `403`. 3. Bandingkan dengan matriks resmi. | Semua akses di luar grant ditolak `403` dengan envelope JSON; tidak ada data partial | Belum ada eksekusi | NOT RUN | Belum ada bukti | Bergantung Q-C1/Q-O3; terkait CORE-28, BI2-07 | — |
| SEC-03 | IDOR detail/struk pesanan lintas pelanggan | Security/IDOR | Karyawan, Owner, Kurir | Dua order uji milik pelanggan berbeda dibuat dengan suffix unik | `UAT-SEC-03-A`, `UAT-SEC-03-B`, dua `customer_id` | 1. Login sebagai peran dengan akses order. 2. Panggil detail/lookup/receipt order A dengan token yang seharusnya hanya melihat B. 3. Ulangi lintas peran. | Akses lintas scope ditolak `403`/`404`; tidak ada nama, telepon, atau total order lain yang bocor | Belum ada eksekusi | NOT RUN | Belum ada bukti | Baseline CORE-18 hanya menyentuh task; ini order/receipt | — |
| SEC-04 | IDOR task, payment, refund, expense lintas aktor | Security/IDOR | Kurir, Karyawan, Admin, Owner | Task/attempt/refund/expense milik dua aktor berbeda tersedia | ID entitas `UAT-SEC-04-*` | 1. Gunakan token aktor A untuk mengakses/mengubah entitas aktor B. 2. Coba endpoint detail, update status, verify, pay, void. | Semua akses lintas aktor ditolak; tidak ada perubahan data; audit tidak mencatat aktor palsu | Belum ada eksekusi | NOT RUN | Belum ada bukti | Melengkapi CORE-18, BI2-25/26/27/28 | — |
| SEC-05 | Mass assignment parameter sensitif | Security/Input | Karyawan, Admin, Owner, guest | Endpoint create/update tersedia | Request body menyisipkan field terlarang: `role_id`, `user_id`, `created_by`, `status`, `jumlah_bayar`, `verified_amount`, `amount_applied`, `parent_attempt_id`, `completed_by`, `bi.*` permission | 1. Kirim payload sah + field terlarang. 2. Periksa respons dan baris DB. 3. Ulangi pada user, order, payment, expense, refund. | Field terlarang diabaikan atau ditolak `422`; nilai server tidak berubah; aktor tetap `auth()->user()`; audit mencatat aktor sebenarnya | Belum ada eksekusi | NOT RUN | Belum ada bukti | Automated test sudah menutup sebagian (`change_amount`, `parent_attempt_id`), belum matrix penuh | — |
| SEC-06 | Akses langsung ekspor & enumerasi kode laporan | Security/Export | Owner, Admin, Karyawan, Kurir, guest | 14 kode laporan aktif; export permission matriks tersedia | `RPT-01`..`RPT-14`, 5 periode, PDF/XLSX | 1. Panggil URL ekspor langsung tanpa token & dengan peran tanpa izin. 2. Coba kode laporan tidak dikenal. 3. Coba kombinasi periode invalid. | Tanpa izin → `401`/`403`; kode invalid → `404`/`422`; tidak ada file terunduh; tidak ada path traversal | Belum ada eksekusi | NOT RUN | Belum ada bukti | BI2-33 menguji sebagian; ini direct URL + enumerasi | — |
| SEC-07 | Upaya mengubah/menghapus audit trail | Security/Audit | Admin, Owner, Karyawan | Audit trail dari skenario void/refund/expense tersedia | ID audit `UAT-SEC-07-*` | 1. Coba PUT/PATCH/DELETE pada endpoint audit bila ada. 2. Coba mengulang aksi void/refund untuk menimpa audit. 3. Bandingkan jumlah baris audit sebelum/sesudah. | Audit bersifat append-only; Upaya ditolak atau tidak mengubah baris lama; jumlah entri bertambah hanya untuk aksi sah | Belum ada eksekusi | NOT RUN | Belum ada bukti | BI2-31 menguji isi audit; ini immutable test | — |
| SEC-08 | Landing API key invalid/missing & throttle | Security/Integration | Klien landing | `LANDING_API_KEY` testing diberikan Owner (nilai tidak dicatat di laporan) | Header `X-Landing-Api-Key`: missing, wrong, valid | 1. Kirim request tanpa kunci. 2. Kirim kunci salah. 3. Kirim kunci sah. 4. Ulangi melebihi batas throttle. | Missing/wrong → `401`; valid → sukses sesuai CORE-32; throttle → `429`; tidak ada kunci/sensitif di log | Belum ada eksekusi | NOT RUN | Belum ada bukti | CORE-32 menguji alur positif; ini negatif & limit | — |

---

## 2. Integration (INT)

Alasan teknis: 69 skenario membuktikan banyak alur, tetapi hubungan antar-modul belum selalu memiliki satu bukti kausal tunggal (id entitas → status → agregat BI).

| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| INT-01 | Order dibuat → antrean & riwayat status | Integration/Order | Karyawan, Admin | Master layanan & wilayah tersedia | Order `UAT-INT-01-*` | 1. Buat order. 2. Lihat antrean. 3. Ubah status mengikuti alur V2. 4. Periksa history & audit. | Order muncul di antrean; tiap transisi tercatat sekali; `siap_diambil` tetap sub-status Finishing | Belum ada eksekusi | NOT RUN | Belum ada bukti | Mengikat CORE-06/07/08 menjadi satu rantai bukti | — |
| INT-02 | Penugasan → pekerjaan kurir sesuai permission | Integration/Logistics | Admin, Owner, Kurir, Karyawan | Task internal & landing tersedia | Task `UAT-INT-02-*` | 1. Buat task. 2. Tetapkan kurir. 3. Kurir terima & update. 4. Karyawan/cross-role coba update. | Hanya kurir terassign yang dapat mengerjakan; status task berubah; audit mencatat aktor | Belum ada eksekusi | NOT RUN | Belum ada bukti | Turunan CORE-14/15/18 | — |
| INT-03 | Pengantaran → bukti, status, dan KPI logistik | Integration/Logistics | Kurir, Owner | Order dengan `fulfillment_type=delivery` | Bukti serah terima uji, `nama_penerima` | 1. Selesaikan task. 2. Lengkapi order V2 dengan bukti & penerima. 3. Periksa status `selesai`. 4. Bandingkan KPI operasional/logistik. | Bukti tersimpan; aktor = kurir; KPI O-02/L-* berubah sesuai aturan; V1 auto-complete dicatat terpisah | Belum ada eksekusi | NOT RUN | Belum ada bukti | Turunan CORE-10/15/16; bergantung Q-C4/Q-O18 | — |
| INT-04 | Pembayaran → catatan, struk, KPI periode | Integration/Payment | Karyawan, Admin, Owner | Order & metode pembayaran tersedia | Attempt tunai + transfer terverifikasi | 1. Bayar DP & pelunasan. 2. Lihat riwayat & struk. 3. Hitung F-04/F-05 pada periode `paid_at`. | `amount_applied` menggerakkan KPI; display `jumlah_bayar` tidak dijumlahkan ulang; struk cocok | Belum ada eksekusi | NOT RUN | Belum ada bukti | Turunan CORE-19/20/22 + BI2-05/10 | — |
| INT-05 | Refund dibayar → F-11/F-12 periode benar | Integration/Refund | Karyawan, Admin, Owner | Refund `expired_funds` diverifikasi & bukti ditetapkan Owner | Refund `UAT-INT-05-*`, paid_at dua periode | 1. Ajukan, verifikasi, bayar refund. 2. Buka KPI periode bayar & periode sebelumnya. 3. Bandingkan dengan query DB. | F-11 hanya periode `paid_at`; F-12 boleh negatif; refund void tidak ikut; audit lengkap | Belum ada eksekusi | NOT RUN | Belum ada bukti | Turunan BI2-14/27; bergantung Q-O9 | — |
| INT-06 | Expense lifecycle → RPT-04/RPT-14/F-13 | Integration/Expense | Kurir, Admin, Owner | Expense manual & otomatis tersedia | Expense `UAT-INT-06-*`, satu void | 1. Buat expense otomatis dari task. 2. Buat expense manual. 3. Void satu expense. 4. Bandingkan RPT-04/RPT-14/F-13/F-14. | Expense berlaku masuk agregat; void hanya di register; tidak ada duplikasi auto expense | Belum ada eksekusi | NOT RUN | Belum ada bukti | Turunan CORE-16/26/27 + BI2-12/22 | — |

---

## 3. UI/API boundary (UI)

Alasan teknis: F-002/F-003/F-004/F-007 sudah tercatat sebagai temuan statis. Desain ini menstandarkan cara membuktikan batasan UI dan pelengkap API tanpa mengubah expected result 69 skenario.

| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| UI-01 | Pagination pelanggan & wilayah | BI V2/UI | Admin, Owner | Data master lebih dari satu halaman di DB testing | `UAT-UI-01-*` customers/regions | 1. Buka halaman Pelanggan & Wilayah; catat apakah kontrol pagination ada. 2. Panggil API dengan `page=1` dan `page=2`. 3. Bandingkan hasil. | API mengembalikan halaman berbeda; UI limitation dicatat sebagai F-003; tidak ada duplikat entri | Belum ada eksekusi | NOT RUN | Belum ada bukti | Bergantung Q-O6; API melengkapi UI | F-003 |
| UI-02 | Pencarian pembayaran numerik vs teks | BI V2/UI | Admin | Dua attempt dengan ID numerik dan nama teks | `UAT-UI-02-*` | 1. Cari ID numerik di UI. 2. Cari teks non-numerik. 3. Panggil API filter setara. | Numerik memfilter; teks tidak memfilter sesuai F-004; API tidak dianggap salah bila kontrak tidak memuat pencarian teks | Belum ada eksekusi | NOT RUN | Belum ada bukti | Bergantung Q-O7 | F-004 |
| UI-03 | Selector format ekspor | BI V2/UI | Owner, Admin | Halaman Ekspor tersedia | Satu laporan, satu periode | 1. Pilih XLSX pada selector. 2. Klik tombol PDF. 3. Klik tombol XLSX. 4. Periksa file yang diunduh. | Tombol eksplisit menentukan format; selector tidak mengubah hasil sesuai F-002; kedua file valid | Belum ada eksekusi | NOT RUN | Belum ada bukti | Bergantung Q-O5 | F-002 |
| UI-04 | Filter lanjutan audit via API | BI V2/UI-API | Owner | Audit trail dengan beberapa actor/action/entity_type | `UAT-UI-04-*` | 1. Catat filter yang tersedia di UI. 2. Panggil API audit dengan `entity_type`, `action`, `actor_id`, status. 3. Bandingkan. | API filter mengembalikan subset yang benar; keterbatasan UI dicatat F-007 | Belum ada eksekusi | NOT RUN | Belum ada bukti | Bergantung Q-O16 | F-007 |

---

## 4. Regression (REG)

Alasan teknis: CORE-34 dan V1RegressionTest sudah ada, tetapi phase remediation perlu gate eksplisit agar perbaikan tidak merusak V1/V2.

| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| REG-01 | Regresi V1 setelah integrasi V2 | Regression/Core | Owner, Admin, Karyawan, Kurir | Perubahan V2 sudah diterapkan; DB testing snapshot tersedia | Akun 4 role, order V1/V2, expense V1/V2 | 1. Ulangi alur V1 inti: order, status, payment, expense, delete. 2. Ulangi alur V2 terkait. 3. Bandingkan snapshot. | V1 tetap berperilaku legacy; V2 tetap mengikuti Q-04/Q-05/Q-21/Q-28; tidak ada kontaminasi agregat | Belum ada eksekusi | NOT RUN | Belum ada bukti | Turunan CORE-30/34; dieksekusi setelah remediasi | — |
| REG-02 | Regresi automated suite per fase | Regression/Automated | Agent, Owner | `phpunit.xml` & guard DB testing aktif | 148 metode test statik | 1. Jalankan suite backend sesuai fase yang disetujui. 2. Simpan log ringkas tanpa secret. 3. Catat PASS/FAIL. | Semua test lulus atau kegagalan dicatat sebagai temuan; tidak ada test yang diubah agar lulus | Belum ada eksekusi | NOT RUN | Belum ada bukti | Tidak dijalankan pada Phase 0; butuh izin Phase 1/4 | — |

---

## 5. Ringkasan cakupan tambahan

| Kategori | Jumlah desain baru | Status | Masuk baseline 69? |
|---|---:|---|---|
| Security | 8 | NOT RUN | Tidak |
| Integration | 6 | NOT RUN | Tidak |
| UI/API boundary | 4 | NOT RUN | Tidak |
| Regression | 2 | NOT RUN | Tidak |
| **Total** | **20** | **NOT RUN** | **Tidak** |

Ringkasan otomatis `SUMMARY.md` menghitung **69 baseline**. 20 desain baru baru dihitung setelah Owner menyetujuinya dan ledger diperbarui.
