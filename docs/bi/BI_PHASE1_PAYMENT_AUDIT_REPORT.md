# Laporan Audit Terpadu Jalur Pembayaran — Tahap 1 BI Pemuda Laundry

| Informasi | Detail |
|---|---|
| Dokumen | `docs/bi/BI_PHASE1_PAYMENT_AUDIT_REPORT.md` |
| Tanggal | 29 November 2026 |
| Branch | `develop` |
| HEAD | `6802acee463344999ea7e1b8f91272016f9f85b8` |
| Sifat pekerjaan | Audit terpadu. Belum ada implementasi kode pembayaran, migration baru, controller, service, request, route, permission, atau backfill. |
| Acuan | PRD v2.0.0; Q-01 s.d. Q-30; Q-09.5 final; Q-12.5 final; BI Requirements v2.0.0-r4; BI Decision Log v1.3.0; Roadmap Tahap 1 |
| Status | **Selesai untuk ditinjau Owner. Implementasi Tahap 1 masih menunggu instruksi lanjutan.** |

---

## 1. Metode dan Lingkup Audit

Audit ini menggabungkan hasil audit subagent dengan pemeriksaan mandiri langsung pada working tree aktual. Setiap temuan subagent diverifikasi ulang dengan membaca file, konfigurasi, migration, rute, dan skema database. Tidak ada kesimpulan yang hanya mengandalkan laporan sebelumnya.

Yang diperiksa:

1. Git state: branch, HEAD, staged, unstaged, untracked, stash, dan status branch `feature/payment-integrity`.
2. Seluruh jalur tulis pembayaran: `OrderController::store`, `PaymentController::store`, dan pencarian seluruh pemanggilan `Pembayaran`, `pembayaran()->create`, serta `DB::table('pembayaran')`.
3. Model dan relasi: `Pesanan`, `Pembayaran`, `MetodePembayaran`, `User`.
4. Request, resource, route, middleware, permission, seeder, dan pengganti hak akses per user.
5. Migration pembayaran dan status penerapannya.
6. Pemanggil read-only: `OrderResource`, `PaymentResource`, `PaymentMethodResource`, `DashboardController`, `WahaService`, dashboard frontend, dan landing page.
7. Lingkungan uji terisolasi `laundry_phase1_test`.
8. Branch `feature/payment-integrity` secara read-only melalui `git show`, tanpa merge atau checkout.

### 1.1 Koreksi terhadap temuan subagent/laporan lama

| Temuan sebelumnya | Hasil verifikasi langsung | Kesimpulan |
|---|---|---|
| Seeder memakai kode `transfer` | `MetodePembayaranSeeder.php:12-29` memakai `tunai`, `transfer_bank`, `qris` | Koreksi: kode aktual adalah `transfer_bank`, bukan `transfer`. Ini justru membuat verify pada branch lama lebih rusak karena mengecek `transfer`. |
| Branch `feature/payment-integrity` sudah menyediakan verifikasi yang benar | Branch memang punya route `payments.verify`, tetapi `PaymentController.php:300` hanya menerima `kode === 'transfer'` dan `:329-332` hanya mengubah status plus catatan teks | Tidak bisa dipakai sebagai dasar: QRIS dan `transfer_bank` ditolak, tidak ada `verified_at`/`verified_by`, tidak ada lock/audit trail. |
| Factory dan `PaymentIntegrityTest` ada di working tree | Working tree hanya memiliki `UserFactory.php`, `ExampleTest.php`, `RolePermissionTest.php`, `TestCase.php` | Klaim tersebut berasal dari branch yang belum di-merge; bukan kondisi aktual. |
| `payload_hash` missing column | Skema aktual `laundry` memiliki `payload_hash varchar(64)` dari migration integritas | Laporan QA lama sudah stale terhadap skema saat ini. |
| 13/13 test lulus | Tidak ditemukan `PaymentIntegrityTest.php` di working tree; laporan tambahan mencatat 17/22 gagal pada branch | Tidak bisa dijadikan bukti Tahap 1 saat ini. |

---

## 2. Kondisi Git dan Perubahan Pre-existing

### 2.1 Sebelum dan sesudah audit

| Item | Sebelum audit | Sesudah audit |
|---|---|---|
| Branch | `develop` | `develop` (tidak diubah) |
| HEAD | `6802acee463344999ea7e1b8f91272016f9f85b8` | Sama |
| Staged | Tidak ada | Tidak ada |
| Stash | 2 stash | Tidak diubah |
| Commit/push/merge/reset/checkout/clean | Tidak dilakukan | Tidak dilakukan |

Perubahan yang sudah ada dan wajib dipertahankan:

| Status | File | Analisis konflik Tahap 1 |
|---|---|---|
| `D` | `backend/database/migrations/2026_11_15_181616_adjust_waktu_layanan_estimation.php` | Tidak terkait pembayaran. Migration ini mengubah `waktu_layanan`/`layanan`, bukan `pembayaran`. Jangan dikembalikan. Migration baru Tahap 1 tidak boleh bergantung pada kolom dari migration ini. |
| `M` | `landingpage/server/api/delivery-requests.post.ts` | Hanya perubahan pemanggilan `useRuntimeConfig(event)` menjadi `useRuntimeConfig();`. Tidak ada jalur pembayaran di landing page. Jangan ditimpa. |
| `??` | `AUDIT_REPORT.md`, `AUDIT_REPORT_ADDITIONAL.md`, `docs/review/TEAMMATE_CHANGES_REVIEW.md`, `docs/bi/*.md` | Sebagian adalah baseline keputusan, sebagian laporan lama yang sudah stale. Jangan ditimpa. |
| `M` (Tahap 1) | `backend/.gitignore`, `backend/phpunit.xml`, `backend/tests/TestCase.php` | Bagian dari lingkungan uji terisolasi, bukan implementasi pembayaran. |
| Ignored (Tahap 1) | `backend/.env.testing` | Konfigurasi lokal untuk `laundry_phase1_test`; tidak masuk Git. |
| `??` (Tahap 1) | `docs/bi/BI_PHASE1_TEST_ENVIRONMENT.md`, `docs/bi/BI_PHASE1_PAYMENT_AUDIT_REPORT.md` | Dokumentasi lingkungan uji dan laporan audit ini. |

### 2.2 Branch `feature/payment-integrity`

- Branch ada, tetapi **belum di-merge** ke `develop` (`git merge-base --is-ancestor` mengembalikan status 1).
- Branch mengubah banyak file yang juga akan disentuh Tahap 1: `OrderController.php`, `PaymentController.php`, `PaymentResource.php`, `DashboardController.php`, `routes/api.php`, `RolePermissionSeeder.php`, `phpunit.xml`, frontend pembayaran, dan migration `waktu_layanan`.
- Branch juga menghapus `2026_11_28_000001_simplify_order_statuses.php`, yang saat ini masih ada di working tree.
- Karena itu branch ini **tidak boleh di-merge atau di-cherry-pick otomatis**. Implementasi Tahap 1 harus dibangun dari working tree `develop` saat ini.

---

## 3. Lingkungan Database Pengujian

| Item | Nilai |
|---|---|
| Database uji | `laundry_phase1_test` |
| Host/port | `127.0.0.1:3306` |
| Driver | MySQL |
| Kondisi saat dibuat | Kosong, 0 tabel |
| Kondisi saat audit ini | 0 tabel, 0 migration |
| Snapshot | `/tmp/opencode/laundry_phase1_test_snapshot.sql` |
| Guard | `backend/tests/TestCase.php` menolak koneksi selain MySQL dan database selain `laundry_phase1_test` |
| Verifikasi awal | `php artisan test --filter=ExampleTest --stop-on-failure`: 2 test, 4 assertion, lulus |
| `.env` utama | Tidak diubah |

Database lokal `laundry` hanya dibaca secara read-only untuk audit skema dan status migration. Tidak ada penulisan data. Database `laundry_test`, `app_laundry_test`, dan produksi tidak dipakai.

---

## 4. Inventarisasi Seluruh Jalur Pembayaran

### 4.1 Jalur tulis aktual

| ID | Jalur | Lokasi | Apa yang ditulis | Masalah utama |
|---|---|---|---|---|
| A | `POST /api/v1/orders` dengan `cara_bayar=now` | `backend/app/Http/Controllers/Api/V1/OrderController.php:356-375` | `id_metode_pembayaran`, `id_user`, `kode_pembayaran`, `jumlah_bayar` mentah dari klien, `jenis_pembayaran`, `status_pembayaran` dari klien (`pending`→`menunggu`, `berhasil`→`berhasil`), `tanggal_pembayaran=now()`, `catatan` | Tidak mengisi `amount_received`, `amount_applied`, `change_amount`; tidak ada idempotency; tidak ada attempt/expiry; tidak ada batas alokasi terhadap `total_harga`; metode pembayaran hanya divalidasi ada, tidak harus aktif; klien dapat menetapkan non-tunai menjadi `berhasil`. |
| B | `POST /api/v1/payments` | `backend/app/Http/Controllers/Api/V1/PaymentController.php:93-217` | `jumlah_bayar = amount_applied`, `idempotency_key`, `payload_hash`, `amount_received`, `amount_applied`, `change_amount`, `jenis_pembayaran`, `status_pembayaran='berhasil'`, `tanggal_pembayaran=now()` | Perhitungan tunai benar, tetapi transfer/QRIS langsung `berhasil`; `status_pembayaran` dan `tanggal_pembayaran` dari request diterima validator tetapi diabaikan controller; `jumlah_bayar` tidak dipakai untuk alokasi sehingga bisa beda dengan `amount_received`. |

Tidak ditemukan jalur lain yang melakukan `UPDATE`, `DELETE`, `updateOrCreate`, atau penulisan lain ke `pembayaran` di working tree aktual.

### 4.2 Jalur read-only dan konsumen

| Komponen | Lokasi | Perilaku saat ini |
|---|---|---|
| Riwayat/detail pembayaran | `PaymentController::index/show`, `PaymentResource.php:39-51` | `PaymentResource` sudah menampilkan empat field uang dan menghitung `sisa_tagihan` dari `amount_applied`. |
| Order resource | `OrderResource.php:32-41` | `total_terbayar` dan `sisa_pembayaran` masih menjumlahkan `jumlah_bayar`. |
| Update order | `OrderController.php:498-507` | Guard total minimum menjumlahkan `jumlah_bayar`, bukan `amount_applied`. |
| Payment method summary | `PaymentMethodResource.php:18-22`, `PaymentMethodController.php:19-24` | `amount` menjumlahkan `jumlah_bayar` dari relasi yang dimuat; filter `with_summary` hanya memuat status `berhasil`. |
| Dashboard | `DashboardController.php:213`, `:332-334`, `:470-474`, `:511-513`, `:576-589` | Revenue, daily chart, unpaid tracking, net income, dan activity feed sebagian besar memakai `jumlah_bayar`; `paymentMethods()` memakai `amount_applied`. Tidak ada filter refund/void; periode revenue dan expense juga tidak konsisten. |
| Notifikasi WhatsApp | `WahaService.php:81-85` | Status LUNAS/DP dihitung dari `sum(jumlah_bayar)`. |
| Dashboard payment list | `dashboard/src/views/Payments/Index.vue:60-67`, `PaymentHistoryList.vue:93-102` | Total dan tampilan memakai `jumlah_bayar`; tidak menampilkan rincian received/applied/change; tidak ada aksi verifikasi. |
| Dashboard form | `RecordPaymentDialog.vue:65-75`, `:204-214`, `:355-372`; `OrderFormDialog.vue:310-326`, `:662-674` | Klien mengirim `status_pembayaran`, `tanggal_pembayaran`, dan idempotency key. Status default `berhasil`. |
| Landing page | `landingpage/**` | Tidak ada pengiriman data pembayaran. Halaman tracking hanya menampilkan data pesanan; label `subtotal` sebagai “Total Pembayaran” berpotensi menyesatkan. |
| API docs | `docs/api-docs/07-payments.md:40-81`, `docs/api-docs/05-orders-api.md:215-243` | Belum mendokumentasikan field integritas, verifikasi, expiry, retry, atau refund; masih mendokumentasikan `status_pembayaran='berhasil'` dari klien. |

### 4.3 Relasi Pesanan ↔ Pembayaran

- `Pesanan::pembayaran()` adalah `HasMany` ke `Pembayaran` via `id_pesanan` (`Pesanan.php:60-67`).
- `Pembayaran::pesanan()` adalah `BelongsTo` (`Pembayaran.php:46-53`).
- FK `pembayaran.id_pesanan` menggunakan `cascadeOnDelete()` (`2026_11_15_174626_create_pembayaran_table.php:14-16`).
- `Pembayaran` juga berelasi ke `MetodePembayaran` dan `User`.
- `OrderController::destroy():585-590` menolak menghapus pesanan yang sudah memiliki pembayaran, sehingga secara aplikasi audit terselamatkan. Namun FK `cascadeOnDelete` tetap berisiko jika ada jalur hapus lain.
- `OrderController::updateStatus():617-679` mengubah status pesanan menjadi `dibatalkan` tanpa membuat refund dan tanpa mengubah data pembayaran. Pembayaran tidak hilang, tetapi tetap berpotensi dihitung sebagai pendapatan oleh dashboard.

---

## 5. Konsistensi `amount_received`, `amount_applied`, `change_amount`

### 5.1 Definisi yang berlaku

| Field | Arti |
|---|---|
| `amount_received` | Uang yang benar-benar diterima dari pelanggan. |
| `amount_applied` | Bagian dari uang yang dialokasikan ke tagihan pesanan; dasar BI/KPI menurut Q-10. |
| `change_amount` | Kembalian tunai; bukan pendapatan. |

Untuk tunai: `amount_received = amount_applied + change_amount`.
Untuk transfer/QRIS: `change_amount = 0`; sebelum verifikasi, `amount_received` dan `amount_applied` tidak boleh dianggap diterima/dialokasikan. Nominal yang diminta perlu identitas tersendiri atau setara pada percobaan, agar tidak tertukar dengan uang diterima.

### 5.2 Kondisi aktual per jalur

| Jalur | Tunai | Transfer/QRIS |
|---|---|---|
| `POST /orders` (`cara_bayar=now`) | `jumlah_bayar` = nominal klien; tiga field integritas tetap default `0`; kembalian tidak dihitung. Melanggar Q-11. | Sama; status bisa dikirim klien sebagai `berhasil`. Melanggar Q-08/Q-11. |
| `POST /payments` | `amount_received` = request; `amount_applied = min(received, outstanding)`; `change_amount = received - applied`; `jumlah_bayar = applied`. Ini sudah benar. | `amount_received = amount_applied = request`; overpayment ditolak; tetapi status langsung `berhasil`. Melanggar Q-08. |

### 5.3 Catatan penting

- `StorePaymentRequest.php:25-39` mewajibkan `jumlah_bayar`, `idempotency_key`, `jenis_pembayaran`, `amount_received`, dan mengizinkan `status_pembayaran`/`tanggal_pembayaran`, tetapi controller hanya memakai `amount_received`, `jenis_pembayaran`, `catatan`, dan idempotency. `jumlah_bayar`, status, dan tanggal klien tidak dipakai untuk penulisan, namun masuk `payload_hash`.
- Karena `jumlah_bayar` bisa berbeda dari `amount_received`, idempotency dapat menghasilkan 409 hanya karena klien mengubah field yang sebenarnya tidak dipakai.
- Outstanding dihitung dari `sum(amount_applied)` untuk status `berhasil` (`PaymentController.php:144-149`). Ini sesuai Q-10, tetapi tidak ada constraint database yang menjamin total per pesanan tidak melebihi `total_harga`.
- Tidak ada backfill. Database lokal `laundry` memiliki 0 baris pembayaran, sehingga tidak ada bukti historis lokal yang diubah. Produksi tidak disentuh.

---

## 6. Siklus Hidup Percobaan Pembayaran

### 6.1 Kondisi saat ini

Struktur aktual belum mendukung konsep “percobaan pembayaran” sesuai Q-09.5:

| Kebutuhan | Kondisi aktual |
|---|---|
| Identitas unik percobaan | Hanya ada `id_pembayaran` dan `kode_pembayaran` acak; tidak ada `id_percobaan`. |
| Relasi ke pesanan | Ada `id_pesanan`. |
| Metode pembayaran | Ada `id_metode_pembayaran`. |
| Nominal diminta | Tidak ada field eksplisit; `jumlah_bayar` dipakai tidak konsisten antarjalur. |
| Waktu dibuat | Ada `created_at`, tetapi belum diposisikan sebagai awal jendela retry. |
| `expires_at` | Tidak ada. |
| Status percobaan | Hanya `status_pembayaran` enum `berhasil`, `menunggu`, `dibatalkan`. |
| Referensi penyedia | Tidak ada field provider/reference. |
| Waktu verifikasi | Tidak ada. |
| Pelaku verifikasi | Tidak ada; `id_user` hanya pencatat. |
| Riwayat perubahan status | Tidak ada khusus pembayaran. |
| Tautan ke percobaan sebelumnya | Tidak ada `parent_attempt_id`/`attempt_no`. |

### 6.2 Kebutuhan desain Tahap 1

Model data perlu menyediakan minimal:

1. `id_percobaan` unik dan `attempt_no` per pesanan.
2. `parent_attempt_id` yang menautkan percobaan baru ke percobaan sebelumnya pada pesanan yang sama.
3. Penanda percobaan terakhir/aktif.
4. `expires_at` per percobaan.
5. `requested_amount`, `amount_received`, `amount_applied`, `change_amount` yang terpisah maknanya.
6. `verified_at`, `verified_by`, hasil verifikasi, dan alasan penolakan.
7. `reopened_at`, `reopened_by`, `reopen_reason`, serta bukti persetujuan Owner.
8. Riwayat transisi status pembayaran yang tidak bisa ditimpa.
9. Relasi refund ke percobaan sumber.

Pilihan antara menambahkan kolom ke `pembayaran` atau membuat tabel `pembayaran_attempt` terpisah adalah keputusan teknis, bukan keputusan bisnis baru. Spesifikasi BI saat ini mengarahkan representasi pada `pembayaran`, sehingga implementasi sebaiknya mengikuti itu kecuali ada alasan teknis yang terdokumentasi.

---

## 7. Expiry dan Pembayaran Ulang (Q-09 / Q-09.5)

| Aspek | Aturan final | Kondisi aktual | Kebutuhan |
|---|---|---|---|
| Percobaan awal transfer/QRIS | 1 jam sejak pesanan dibuat | Tidak ada `expires_at`, tidak ada penanda kedaluwarsa | Hitung dari `pesanan.created_at`/`tanggal_masuk` sesuai keputusan, simpan `expires_at` awal |
| Status kedaluwarsa | Harus dapat dibedakan | Enum tidak memuat `kedaluwarsa` | Migration enum/additif dan logika transisi |
| Verifikasi normal setelah expiry | Ditolak | Tidak ada verifikasi normal sama sekali | Endpoint verifikasi dengan guard expiry |
| Pembayaran ulang | Pesanan sama, percobaan baru | Tidak ada retry endpoint/identitas retry | Buat attempt baru dengan parent, jangan buat pesanan baru |
| Jendela retry | 1 jam sejak attempt baru dibuat | Tidak ada | `expires_at` dihitung dari `created_at` attempt baru |
| Riwayat lama | Tetap tersimpan | Baris lama tidak dihapus, tetapi tidak tertaut | Tautan attempt dan tampilan riwayat |
| Dana expired diterima | Default refund | Tidak ada refund | Relasi refund ke attempt sumber; alur penuh refund ada di Tahap 3 |
| Expired tidak mengurangi piutang | Harus | Tidak ada status expired, jadi tidak ada jalur penurunan piutang dari expired | Pastikan agregasi hanya attempt `berhasil` dan tidak void |
| Pesanan tidak auto-batal | Harus | Tidak ada auto-batal | Jangan tambahkan tanpa keputusan baru |

---

## 8. Verifikasi dan Permission

### 8.1 Kondisi aktual

- `routes/api.php:140-149` hanya menyediakan:
  - `GET /payments` → `payments.view`
  - `GET /payments/{payment}` → `payments.view`
  - `POST /payments` → `payments.create`
- Tidak ada endpoint verify, reject, reopen, atau refund.
- `RolePermissionSeeder.php:17-59` tidak memuat `payments.verify`, `payments.reopen`, atau refund permission.
- Role assignment:
  - Admin: `payments.view` saja.
  - Owner: `payments.view` saja.
  - Karyawan: `payments.view` + `payments.create`.
  - Kurir: tidak ada permission pembayaran.
- `User.php` mendukung override `GRANT`/`DENY` per user, tetapi tidak menggantikan pemeriksaan server-side.
- `RolePermissionTest.php:45-103` menguji admin tidak memiliki `payments.create`; ini selaras dengan seeder, bukan dengan kebutuhan verifikasi Q-08.

### 8.2 Konflik Q-08

- Karyawan memiliki `payments.create`.
- Melalui `POST /orders`, karyawan dapat mengirim `status_pembayaran='berhasil'` untuk transfer/QRIS.
- Melalui `POST /payments`, karyawan tidak bisa memilih status karena controller menetapkan `berhasil`, sehingga semua metode langsung sukses.
- Artinya authorization saat ini tidak memisahkan pencatatan dan verifikasi.

### 8.3 Branch lama

Branch `feature/payment-integrity` menambahkan `payments.verify` untuk Admin/Owner dan route `PATCH /payments/{payment}/verify`, tetapi:

- Hanya menerima `kode === 'transfer'`, sedangkan seeder aktual memakai `transfer_bank` dan `qris`.
- Tidak mencatat `verified_at` atau `verified_by`.
- Tidak mencatat hasil/penolakan terstruktur.
- Tidak ada lock eksplisit saat verifikasi.
- Tidak menangani status `kedaluwarsa` atau pembukaan kembali Owner.

Jadi branch tersebut bukan solusi yang bisa langsung dipakai.

### 8.4 Kebutuhan

1. Tambahkan permission server-side minimal:
   - `payments.verify` untuk Owner/Admin.
   - `payments.reject` untuk penolakan bila diperlukan Q-08.
   - `payments.reopen` khusus Owner.
   - permission refund sesuai Q-07/Q-16, dengan tetap mempertimbangkan Tahap 3 untuk alur penuhnya.
2. Pemisahan peran harus diuji di API, bukan hanya UI.
3. Verifikasi wajib mencatat pelaku, waktu, hasil, status sebelum/sesudah, dan alasan.
4. Verifikasi ulang harus menolak percobaan yang bukan `menunggu`, sudah terverifikasi, kedaluwarsa, atau di-void.
5. Pembukaan kembali hanya Owner, dengan alasan dan bukti persetujuan.

---

## 9. Idempotency dan Double Counting

### 9.1 Yang sudah ada

- `idempotency_key` unik nullable ditambahkan oleh `2026_11_27_121256_2026_11_27_000001_add_payment_integrity_fields_to_pembayaran_table.php:16`.
- `PaymentController::store`:
  - membuka transaksi dengan 3 retry (`:107`, `:217`);
  - mengunci baris pesanan dengan `lockForUpdate()` (`:109-111`);
  - mencari idempotency key setelah lock (`:114-136`);
  - key sama + payload hash sama → mengembalikan data lama dengan HTTP 200;
  - key sama + payload beda → HTTP 409.
- `payload_hash` dihitung dari seluruh payload tervalidasi (`:105`).

### 9.2 Celah

| Celah | Dampak |
|---|---|
| `POST /orders` tidak memakai idempotency | Request ulang dapat membuat order dan pembayaran ganda. |
| Idempotency key hanya dicek untuk `id_pesanan` yang sama | Key yang sama dipakai untuk pesanan lain jatuh ke unique constraint database dan belum diterjemahkan menjadi 409 yang jelas. |
| `jumlah_bayar`, status, dan tanggal ikut payload_hash meski tidak dipakai controller | Retry yang secara ekonomi identik dapat dianggap konflik hanya karena field dekoratif berubah. |
| Tidak ada constraint DB untuk `SUM(amount_applied) <= total_harga` | Race/akses langsung ke DB dapat melewati batas. |
| Tidak ada verifikasi endpoint saat ini | Risiko verifikasi ganda baru akan muncul saat implementasi; perlu dirancang sejak awal dengan lock + status guard. |
| Agregasi memakai dua field berbeda (`jumlah_bayar` dan `amount_applied`) | KPI dapat menunjukkan angka berbeda untuk fakta yang sama. |
| Tidak ada refund/void filter | Pembayaran yang direfund atau pada pesanan batal masih dihitung revenue. |

### 9.3 Kebutuhan pencegahan

1. Satu attempt hanya dihitung sekali: unique `id_percobaan`, unique idempotency per scope yang jelas, unique refund per attempt.
2. Semua transisi kritis memakai transaksi DB + row lock.
3. Constraint DB minimal: unique attempt, unique idempotency, unique refund source, dan validasi nominal non-negatif.
4. Agregasi BI/KPI diseragamkan memakai `amount_applied` untuk attempt `berhasil`, tidak void, belum direfund, dan bukan percobaan kedaluwarsa.
5. Verifikasi ulang mengembalikan hasil idempoten atau 409/422 yang jelas, bukan mengubah status dua kali.

---

## 10. Refund dan Keterkaitannya dengan Pembayaran

| Aspek | Kondisi aktual | Ketentuan | Kebutuhan Tahap 1 |
|---|---|---|---|
| Entitas refund | Tidak ada tabel/model/API | Q-07/Q-16: transaksi terpisah, Owner, traceable | Siapkan relasi/refund linkage minimal; alur refund penuh Tahap 3 |
| Hubungan refund–pembayaran | Tidak ada | Refund harus menunjukkan pesanan dan sumber pembayaran/attempt | `id_pembayaran`/`id_percobaan` sumber refund |
| Batas nominal | Tidak ada | Refund maksimal pembayaran berhasil yang diterima | Validasi di Tahap 3; Phase 1 menjaga field sumber tersedia |
| Refund ganda | Tidak ada mekanisme | Harus dicegah | Unique constraint per source attempt/order |
| Revenue | `DashboardController.php:213` menjumlahkan semua `berhasil` tanpa refund filter | Refund bukan pendapatan; pesanan batal tidak memiliki piutang | Siapkan filter/qd indicator; KPI final ada Tahap 3/6 |
| Pembatalan order | `OrderController.php:650-663` hanya mengubah status + riwayat | Q-16: pembayaran dibatalkan via refund | Jangan ubah status order di Tahap 1; dokumentasikan dependensi Tahap 3 |
| Pembayaran pada order batal | `PaymentController.php:138-142` menolak pembayaran baru | Q-16 | Sudah baik, tetapi refund lama belum ada |

Catatan: roadmap menetapkan refund penuh di Tahap 3, tetapi kriteria selesai Tahap 1 mensyaratkan “refund linkage” dan anti-double counting. Dengan demikian Tahap 1 cukup menyiapkan struktur dan jaminan bahwa dana kedaluwarsa/pesanan batal dapat ditautkan ke refund tanpa mengubah keputusan bisnis atau mengerjakan fitur refund penuh.

---

## 11. Matriks Terpadu: Kondisi, Masalah, Perubahan, File, dan Uji

| No | Area | Kondisi saat ini | Masalah | Kebutuhan perubahan Tahap 1 | File terdampak | Skenario uji |
|---|---|---|---|---|---|---|
| M1 | Jalur order bayar sekarang | Membuat `pembayaran` dengan `jumlah_bayar` mentah dan status dari klien | Tiga field integritas kosong; status non-tunai bisa `berhasil`; metode nonaktif bisa dipakai | Satukan dengan aturan integritas: hitung received/applied/change, status non-tunai `menunggu`, validasi metode aktif, idempotency, attempt | `OrderController.php`, `StoreOrderRequest.php`, request/service pembayaran baru | S1, S2, S3, S4, S5, S8 |
| M2 | `POST /payments` | Cash benar; non-cash langsung `berhasil` | Q-08 dilanggar; status/tanggal klien diterima tapi diabaikan | Status non-tunai menunggu verifikasi; hapus/status-abaikan field klien secara eksplisit; selaraskan `jumlah_bayar` | `PaymentController.php`, `StorePaymentRequest.php`, `PaymentResource.php` | S4, S5, S6, S7, S8, S20 |
| M3 | Field uang | Dua definisi aktif: `jumlah_bayar` dan `amount_applied` | Agregasi bisa beda; kembalian berisiko masuk pendapatan di jalur order | Pakai `amount_applied` sebagai alokasi; `change_amount` bukan revenue; validasi `received=applied+change` untuk tunai | Model, request, controller, resource, dashboard | S1, S2, S3, S20 |
| M4 | Attempt identity | Tidak ada `id_percobaan`, parent, attempt_no | Riwayat retry tidak dapat ditelusuri | Tambah identitas, parent, nomor, penanda terakhir, status attempt | migration, `Pembayaran.php`, `Pesanan.php`, resource | S10, S11, S12, S19 |
| M5 | Expiry awal | Tidak ada `expires_at`/status expired | Transfer/QRIS bisa menunggu selamanya; verifikasi normal tidak punya guard | `expires_at` dari order created; enum `kedaluwarsa`; command/observer penanda expired | migration, model, service expiry, controller verify | S9, S13 |
| M6 | Pembayaran ulang | Tidak ada retry resmi | Pesanan harus dibuat ulang atau data lama tertimpa secara logis | Retry pada order sama; jendela 1 jam dari attempt baru; riwayat lama tetap | controller/service, request, route, resource, frontend | S10, S11, S12, S13 |
| M7 | Reopen expired | Tidak ada jalur | Tidak ada audit Owner | Endpoint khusus Owner dengan alasan, pelaku, waktu, bukti persetujuan | route, controller, permission, request, migration audit | S14, S15 |
| M8 | Verifikasi | Tidak ada endpoint di tree aktual | Pencatat bisa menentukan `berhasil` | `payments.verify`; Owner/Admin; Karyawan ditolak; verifier/time/hasil tercatat | route, permission seeder, controller, request, resource, test | S6, S7, S8, S17 |
| M9 | Dana expired diterima | Tidak ada refund | Default refund tidak bisa dipatuhi | Relasi refund ke attempt sumber; pastikan tidak jadi penerimaan retry | migration refund linkage, model, service, test | S16, S21 |
| M10 | Idempotency | Hanya di `POST /payments`, scope key per order | Order path ganda; key reuse lintas order error mentah; hash field dekoratif | Idempotency di semua jalur tulis; 409 konsisten; hash hanya payload ekonomi | request, controller service, migration constraint | S18, S19 |
| M11 | Aggregation/KPI | `jumlah_bayar` dan `amount_applied` tercampur | Double count/undercount KPI | Satu lapisan agregasi `amount_applied`, filter status/void/refund | `OrderResource.php`, `PaymentMethodResource.php`, `DashboardController.php`, `WahaService.php`, frontend | S19, S20, S21, S22 |
| M12 | Relasi order/payment | FK cascade delete; aplikasi menolak delete jika ada payment | Risiko histori hilang lewat jalur lain | Evaluasi constraint; minimal jangan tambah hard delete; dependence Q-21 Tahap 3 | migration FK, `Pesanan.php`, `OrderController.php` | S22 |
| M13 | Refund/cancel | Cancel hanya ubah status order | Payment lama tetap dihitung revenue | Siapkan refund linkage; KPI tidak menganggap refund sebagai pendapatan; jangan ubah status order di Phase 1 | `OrderController.php`, refund model/migration, dashboard | S21, S22 |
| M14 | API contract/UI | Form mengirim status & tanggal klien; daftar tampilkan `jumlah_bayar` | UI mendorong perilaku melanggar Q-08/Q-10 | Form hapus status klien untuk non-tunai; tampilkan received/applied/change; tambah riwayat attempt | `RecordPaymentDialog.vue`, `OrderFormDialog.vue`, `PaymentHistoryList.vue`, `payments.ts`, types, constants | S4, S5, S8, S20 |
| M15 | Migration | Integrity fields sudah ada; enum belum `kedaluwarsa`; simplify status belum applied lokal | Risiko duplikasi kolom, dependency migration lintas tahap | Migration additif baru setelah `2026_11_28_140000`; jangan edit applied migration | `database/migrations/**` | Semua skenario dengan `RefreshDatabase` |
| M16 | Test assets | Tidak ada factory payment/test integritas di tree | Tidak bisa menjalankan 22 skenario | Buat factory/test di tree aktual, bukan dari branch lama | `database/factories/**`, `tests/Feature/**` | S1–S22 |

---

## 12. Katalog Skenario Pengujian Wajib

| ID | Skenario | Status di audit |
|---|---|---|
| S1 | Pembayaran tunai lunas | Jalur `POST /payments` benar; jalur order belum |
| S2 | Tunai dengan kembalian | Jalur `POST /payments` benar; jalur order belum |
| S3 | Tunai kurang dari tagihan | Perlu keputusan apakah diizinkan; implementasi saat ini menerima DP |
| S4 | Transfer menunggu verifikasi | Belum benar: direct `berhasil` |
| S5 | QRIS menunggu verifikasi | Belum benar: direct `berhasil` |
| S6 | Verifikasi oleh Owner | Belum ada endpoint di tree |
| S7 | Verifikasi oleh Admin berwenang | Belum ada permission/endpoint |
| S8 | Karyawan tidak dapat verifikasi | Tidak diuji server-side; karyawan saat ini bisa men-set `berhasil` |
| S9 | Percobaan kedaluwarsa | Tidak ada status/expiry |
| S10 | Pembayaran ulang pada order sama | Tidak ada attempt/resmi retry |
| S11 | Jendela 1 jam attempt baru | Tidak ada `expires_at` |
| S12 | Attempt lama dan baru identitas berbeda | Tidak ada `id_percobaan` |
| S13 | Expired tidak diverifikasi normal | Belum ada guard |
| S14 | Reopen tanpa izin ditolak | Belum ada endpoint/permission |
| S15 | Reopen dengan persetujuan Owner tercatat | Belum ada audit trail |
| S16 | Dana expired benar-benar diterima → default refund | Belum ada refund |
| S17 | Verifikasi ganda dicegah | Belum ada verifikasi; harus dirancang dengan lock/guard |
| S18 | Idempotency ganda dicegah | Sebagian di `POST /payments`; order path belum |
| S19 | Double counting dicegah | Agregasi dan constraint belum seragam |
| S20 | Konsistensi tiga field uang | Sebagian; order path belum |
| S21 | Refund tidak menambah pendapatan | Belum ada refund/KPI filter |
| S22 | Cancel tidak menghilangkan pembayaran dari audit | Data tidak dihapus, tapi FK cascade dan KPI refund belum aman |

Waktu pengujian harus memakai jam yang dapat dikontrol (`travelTo`/`travelBack` atau equivalent), bukan menunggu satu jam nyata.

---

## 13. Migration: Status dan Konflik

### 13.1 Status

| Migration | File status | Lokal `laundry` | `laundry_phase1_test` | Catatan |
|---|---|---|---|---|
| `2026_11_15_174626_create_pembayaran_table.php` | Ada | Applied | Belum dijalankan | Enum status belum `kedaluwarsa`; FK `cascadeOnDelete` |
| `2026_11_15_180639_finalize_laundry_database_constraints.php` | Ada | Applied | Belum dijalankan | `tanggal_pembayaran` jadi nullable |
| `2026_11_24_000100_add_finance_manage_permission.php` | Ada | Applied | Belum dijalankan | `finance.manage` baru untuk Owner via migration; seeder juga memberi Admin |
| `2026_11_27_121256_2026_11_27_000001_add_payment_integrity_fields_to_pembayaran_table.php` | Ada | Applied | Belum dijalankan | Menambah `idempotency_key`, `payload_hash`, tiga field uang |
| `2026_11_28_000001_simplify_order_statuses.php` | Ada | **Belum applied** | Akan ikut jika fresh migrate | Milik Tahap 3; jangan dijadikan asumsi Tahap 1 |
| `2026_11_28_140000_create_user_permission_overrides_table.php` | Ada | Applied | Belum dijalankan | Override `GRANT`/`DENY` per user |
| `2026_11_15_181616_adjust_waktu_layanan_estimation.php` | Dihapus pre-existing | Tidak applied | Tidak ada | Jangan dipulihkan; bukan pembayaran |

Lokal `laundry` memiliki 28 migration terapply dan 0 baris `pembayaran`. `laundry_phase1_test` masih 0 tabel dan 0 migration.

### 13.2 Konflik dan risk

1. **Jangan mengubah migration yang sudah applied.** Tambahkan migration baru dengan timestamp setelah `2026_11_28_140000`.
2. **Jangan duplikasi field integritas.** `idempotency_key`, `payload_hash`, `amount_received`, `amount_applied`, `change_amount` sudah ada.
3. **Enum status perlu diperluas** untuk `kedaluwarsa`; lakukan dengan migration additif yang aman dan `down()` teruji.
4. **Fresh test DB akan menjalankan `simplify_order_statuses`**, berbeda dengan lokal `laundry`. Test harus menyadari perbedaan ini.
5. **`feature/payment-integrity` mengubah migration `waktu_layanan` dan menghapus `simplify_order_statuses`.** Ini konflik dengan pre-existing deletion dan working tree saat ini; jangan di-merge.
6. **Migration baru tidak boleh mengubah PRD, data historis, atau status pesanan.** Backfill bukan bagian Tahap 1.
7. **Constraint unik** untuk attempt, idempotency scope, dan refund source harus dibuat di database, bukan hanya validasi aplikasi.

---

## 14. Konflik dengan Perubahan Pre-existing

| Perubahan | Risiko | Penanganan |
|---|---|---|
| Deleted `2026_11_15_181616_adjust_waktu_layanan_estimation.php` | Branch lama mengubah file Migration `waktu_layanan` lain; bisa menimbulkan skema estimasi不一致 jika di-merge | Pertahankan deletion; jangan restore; jangan sentuh migration `waktu_layanan` di Phase 1 |
| Modified `landingpage/server/api/delivery-requests.post.ts` | Bisa tertimpa jika ada operasi Git destruktif | Biarkan; tidak ada hubungan dengan payment write path |
| Untracked `AUDIT_REPORT*.md`, `docs/review/*` | Klaim lama bisa menyesatkan implementasi | Perlakukan sebagai histori; pakai laporan ini untuk kondisi aktual |
| Untracked dokumen BI | Merupakan baseline keputusan | Jangan diubah dalam implementasi kode tanpa instruksi |
| Stash 0/1 | Bisa tertimpa oleh operasi Git destruktif | Tidak disentuh |
| Branch `feature/payment-integrity` | Banyak file overlap verifikasi, migration, phpunit, UI | Tidak di-merge; evaluasi manual bila diperlukan |
| `phpunit.xml` sudah diubah untuk pengujian | Branch lama juga mengubah file ini | Implementasi berikutnya harus menjaga guard DB uji |

---

## 15. Kesesuaian dengan Keputusan dan PRD

| Aturan | Status saat ini | Kesimpulan |
|---|---|---|
| Q-07 Refund 100%, Owner, pencatatan terpisah | Tidak ada refund | Belum memenuhi; Phase 1 hanya menyiapkan linkage |
| Q-08 Owner/Admin verifikasi, Karyawan hanya mencatat | Tidak ada verifikasi; karyawan dapat men-set `berhasil` | Belum memenuhi |
| Q-09 Expiry 1 jam sejak order, expired tidak diverifikasi normal, reopen Owner | Tidak ada expiry/status/reopen | Belum memenuhi |
| Q-09.5 Retry pada order sama, jendela baru dari attempt baru, riwayat, anti-double count | Tidak ada attempt identity/retry | Belum memenuhi |
| Q-10 `amount_applied` sebagai dasar BI | `PaymentResource` dan sebagian dashboard sudah, tetapi banyak agregasi masih `jumlah_bayar` | Parsial |
| Q-11 Received/applied/change terpisah | Benar hanya di `POST /payments` tunai | Parsial |
| Q-16 Pembayaran order batal refund, bukan pendapatan | Payment baru ditolak pada order batal, tetapi payment lama tetap dihitung revenue | Belum memenuhi |
| PRD 8.3 Status berdasarkan alokasi berhasil | OrderResource dan update order masih pakai `jumlah_bayar` | Belum konsisten |
| PRD 8.4 Kembalian bukan pendapatan | PaymentController benar; order path tidak mengisi kembalian | Parsial |
| PRD 8.6 Pembayaran sama tidak dihitung ulang | Idempotency hanya sebagian | Belum memenuhi |
| PRD 9.3 Refund transaksi tersendiri | Tidak ada | Belum memenuhi; Tahap 3 |

PRD v2.0.0 resmi belum diubah. P-01 s.d. P-18 hanya disetujui sebagai dasar revisi dan tetap memerlukan tinjauan Owner sebelum menjadi PRD resmi.

---

## 16. Kebutuhan Keputusan Owner

**Tidak ada keputusan bisnis baru yang diperlukan dari audit ini.** Seluruh Q-01 s.d. Q-30, Q-09.5, Q-12.5, dan detail lanjutannya sudah final.

Hal yang masih perlu ditinjau Owner bukan keputusan bisnis baru, melainkan:

1. Persetujuan untuk mulai menulis kode implementasi Tahap 1 berdasarkan laporan ini.
2. Pastikan ruang lingkup tetap Tahap 1 saja; Tahap 2–8 tidak dijalankan otomatis.
3. Jika Owner memilih mengubah aturan refund, expiry, status, atau otorisasi, itu akan menjadi keputusan bisnis baru dan harus dicatat terlebih dahulu.

Keputusan teknis yang akan diambil saat implementasi—misalnya representasi attempt sebagai kolom atau tabel terpisah, nama constraint, dan bentuk payload API—tidak mengubah aturan bisnis dan akan didokumentasikan dalam laporan akhir Tahap 1.

---

## 17. Kesimpulan

Audit terpadu selesai. Kondisi aktual menunjukkan bahwa Tahap 1 **belum diimplementasikan**: dua jalur tulis pembayaran masih inkonsisten, status non-tunai dapat langsung `berhasil`, tidak ada identitas/riwayat attempt, tidak ada expiry/retry/reopen, verifikasi dan permission belum tersedia, idempotency hanya sebagian, refund belum ada, dan agregasi KPI masih bercampur antara `jumlah_bayar` dan `amount_applied`.

Semua temuan telah diverifikasi langsung pada kode aktual, bukan hanya pada laporan subagent. Koreksi penting: seeder memakai `transfer_bank`, bukan `transfer`; branch lama tidak bisa dipakai apa adanya; factory/test integritas tidak ada di working tree.

Implementasi kode Tahap 1 sengaja **belum dimulai** sesuai instruksi. Langkah berikutnya menunggu tinjauan Owner atas laporan ini.

### 17.1 File yang berubah sampai saat ini

| File | Status | Alasan |
|---|---|---|
| `backend/.gitignore` | Modified | Mengabaikan `.env.testing` |
| `backend/phpunit.xml` | Modified | Mengarahkan test ke MySQL `laundry_phase1_test` |
| `backend/tests/TestCase.php` | Modified | Guard database uji |
| `backend/.env.testing` | Ignored, lokal | Konfigurasi test terpisah |
| `docs/bi/BI_PHASE1_TEST_ENVIRONMENT.md` | New | Dokumentasi lingkungan uji |
| `docs/bi/BI_PHASE1_PAYMENT_AUDIT_REPORT.md` | New | Laporan audit terpadu ini |

Perubahan pre-existing tetap terjaga. Belum ada commit, push, merge, reset, checkout, stash perubahan, atau cleanup.
