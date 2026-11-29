# PHASE 2 — Pendamping UAT Core untuk Owner

**Status:** Lingkungan siap. **0 skenario manual dieksekusi** dan **0 skenario berstatus PASS**. Owner menjalankan langkah, agent mencatat hasil ke tracker setelah konfirmasi + bukti.

| Atribut | Nilai |
|---|---|
| Phase | 2 — Core Manual UAT |
| Branch/commit | `feature/bi-v2-core-integration` @ `a3fabce` |
| Database | `mysql/laundry_phase1_test` hanya |
| Backend | `APP_ENV=testing`, `APP_URL=http://localhost:8000` |
| API base URL | `http://127.0.0.1:8000/api` (`dashboard/.env`) |
| Paradigma | Bertahap per modul/kelompok kecil; tidak semua 69 skenario sekaligus |
| Sumber skenario | `docs/testing/CORE_MANUAL_TEST_PLAN.md` — 34 skenario `CORE-01`..`CORE-34` |

---

## 1. Lingkungan yang sudah disiapkan agent

| Persiapan | Hasil | Bukti |
|---|---|---|
| `RefreshDatabase` Phase 1 selesai; guard aktif | DB testing saja | `evidence/core/PHASE_1_snapshot_before.txt`, `PHASE_1_snapshot_after.txt` |
| Seeder env UAT dijalankan di DB testing | `users=4`, `roles=4`, `layanan=17`, `waktu_layanan=3`, `metode_pembayaran=3`, `app_settings=1` | `evidence/core/PHASE_2_account_setup.log`, `PHASE_2_environment_snapshot.txt` |
| Akun uji | `owner@owner.com`, `admin@admin.com`, `karyawan@karyawan.com`, `kurir@kurir.com` (role sesuai email) | Kredensial testing lihat `docs/test-accounts.md` / `database/seeders/AdminUserSeeder.php` |
| Tabel transaksi | `pesanan=0`, `pembayaran=0`, `pengeluaran=0`, `antar_jemput=0`, `refunds=0` | `PHASE_2_environment_snapshot.txt` |

> Belum ada server yang dijalankan oleh agent. Untuk mengakses API/dashboard, jalankan backend testing dan dev server dashboard sesuai konvensi lokal; jangan mengubah `APP_ENV`, `DB_CONNECTION`, atau `DB_DATABASE`.

---

## 2. Cara kerja UAT

1. Agent mengirim **satu batch kecil** (maksimal 3 skenario) seperti Batch 1 di bawah.
2. Owner menjalankan langkah satu per satu di lingkungan testing dan mengirim hasil.
3. Agent mencatat ke `MANUAL_TEST_EXECUTION_TRACKER.md`, `STATUS_LEDGER.csv`, `BUG_FINDINGS.md`, dan `TESTING_EVIDENCE_INDEX.md`, lalu menjalankan `generate_summary.py`.
4. Agent baru mengirim batch berikutnya setelah batch sebelumnya selesai dicatat.
5. Skenario hanya berstatus **PASS** jika Owner mengonfirmasi hasil dan bukti tersedia. Tanpa itu → `NOT RUN`/`BLOCKED`/`DEFERRED`.

### Template balasan Owner per skenario

```text
Test ID: CORE-xx
Status: PASS | FAIL | BLOCKED | DEFERRED
Role/akun yang dipakai:
Langkah yang gagal (jika ada):
Expected result:
Actual result:
Bukti: <path screenshot/response API>

Catatan / dugaan bug:
```

Jangan mengirim satu pesan untuk seluruh 34 skenario. Kirim per skenario atau per batch kecil.

---

## 3. Batch 1 — Akun, master data, dan dashboard V1 (3 skenario)

### CORE-01 — Login, `/auth/me`, dan dashboard per role

| Field | Isi |
|---|---|
| Modul | Autentikasi & dashboard V1 |
| Role | Owner, Admin, Karyawan, Kurir |
| Preconditions | Akun uji tersedia; backend testing aktif |
| Data | 4 akun seeded; transaksi belum ada (catat empty state apa adanya) |
| Langkah | 1. `POST /api/v1/auth/login` untuk tiap akun.<br>2. `GET /api/v1/auth/me`; cocokkan role & permission.<br>3. `GET /api/v1/dashboard` dengan token tiap role.<br>4. Buka dashboard di browser; bandingkan widget dengan API. |
| Expected result | Login sukses; `me` mengembalikan role/permission benar; dashboard `200` untuk keempat role; widget mengikuti role (Owner: pendapatan/pengeluaran/aktivitas; Admin: monitoring; Karyawan: aksi operasional & antrean; Kurir: hanya tugas antar-jemput). |
| Bukti | Response login/me/dashboard per role + screenshot dashboard per role |
| Catatan | Karena `pesanan/pembayaran/task` masih 0, angka widget akan kosong/0. Itu **bukan FAIL**; yang dinilai adalah hak lihat widget. Widget angka diverifikasi ulang sekali setelah data transaksi dibuat di batch berikutnya (alasan: prasyarat data). |

### CORE-02 — Master layanan & waktu layanan

| Field | Isi |
|---|---|
| Modul | Master data V1 |
| Role | Admin, Karyawan (penulis); Owner, Kurir (negatif) |
| Preconditions | `layanan=17`, `waktu_layanan=3` tersedia |
| Data | Nama unik `UAT-CORE-02-LAYANAN` |
| Langkah | 1. Admin/Karyawan buat layanan uji via `POST /api/v1/services`.<br>2. Tambah `POST /api/v1/service-times`; periksa `estimasi_min_jam`/`estimasi_max_jam`.<br>3. Update & lihat detail; coba duplikat nama dan estimasi negatif.<br>4. Owner & Kurir coba `POST /api/v1/services` → `403`.<br>5. Nonaktifkan layanan uji; pastikan tidak bisa dipakai order baru. |
| Expected result | Role dengan `services.*`/`service-times.*` dapat mengelola; duplikat/invalid ditolak; Owner/Kurir ditolak `403`; layanan nonaktif tidak muncul di pilihan order. |
| Bukti | Response CRUD, error validasi, screenshot form, ID layanan/waktu layanan |

### CORE-03 — Metode pembayaran & pengaturan aplikasi

| Field | Isi |
|---|---|
| Modul | Master data & pengaturan V1 |
| Role | Admin (penulis); Owner, Karyawan (negatif) |
| Preconditions | `metode_pembayaran=3`, `app_settings=1` |
| Data | Kode metode uji `UAT-CORE-03`; nilai `nama_app`, `versi`, `nomor_laundry` |
| Langkah | 1. Admin buat/update/nonaktifkan metode uji via `/api/v1/payment-methods`; coba kode `transfer` (kode lama di luar kontrak `tunai`/`transfer_bank`/`qris`).<br>2. Karyawan/Owner coba membuat metode → `403`.<br>3. Admin ubah pengaturan via `PUT /api/v1/settings` dan unggah logo bila tersedia.<br>4. Owner/Karyawan coba `PUT /api/v1/settings` → `403`; semua role tetap bisa `GET /api/v1/settings`. |
| Expected result | Hanya pemegang `payment-methods.*` dan `settings.manage` yang dapat menulis; kode metode sesuai daftar yang disetujui (`tunai`/`transfer_bank`/`qris`); branding terbaca publik. |
| Bukti | Response API, error `403/422`, screenshot pengaturan |

---

## 4. Skenario yang sengaja belum included pada Batch 1

| ID | Alasan |
|---|---|
| CORE-04 | Menunggu Q-C1 (matriks permission V1) dan `BLOKIR` pembuatan akun uji — akan dimasukkan setelah Owner menjawab Q-C1. |
| CORE-05..CORE-34 | Menunggu Batch 1 selesai dicatat; sebagian bergantung data dari batch awal, Q-C3/C4/C6/C7/C8/C12/Q-O12, berkas bukti, `LANDING_API_KEY`, atau jam terkontrol. |

> 17 keputusan BLOCKING tetap belum dijawab dan tidak diisi agent. Jika suatu skenario membutuhkannya, agent akan menandai `BLOCKED`/`DEFERRED` dan tetap melanjutkan skenario independen.

---

## 5. Aturan pencatatan setelah Owner mengirim hasil

- `PASS` hanya dengan konfirmasi Owner + bukti.
- `FAIL` jika ada penyimpangan perilaku, angka uang salah, aktor salah, privilege bypass, atau kontrak V2 dilanggar.
- `BLOCKED`/`DEFERRED` tidak dihitung PASS dan tidak menghentikan batch independen lain.
- Temuan baru diberi ID `F-009` dan seterusnya di `BUG_FINDINGS.md`.
- `SUMMARY.md` di-regenerate dari `STATUS_LEDGER.csv`; tidak ada hasil automated yang dicampur ke status manual.

**Langkah berikutnya:** Owner menjalankan Batch 1 dan mengirim hasil menggunakan template di atas. Agent belum akan menandai skenario mana pun PASS sebelum konfirmasi dan bukti diterima.
