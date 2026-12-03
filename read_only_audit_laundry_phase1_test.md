# LAPORAN BACAAN-LANJUTAN — AUDIT DATABASE `laundry_phase1_test`

## 1. Audit Seluruh Isi Database (read-only)

**Total tabel:** 67 tabel

**Tabel dengan data (row count > 0):**
| Tabel | Row |
|---|---|
| `bi_audit_trails` | 8 |
| `cash_accounts` | 3 |
| `finance_categories` | 5 |
| `finance_summary_runs` | 11 |
| `finance_summary_snapshots` | 8 |
| `finance_summary_windows` | 5 |
| `permissions` | 59 |
| `roles` | 4 |
| `role_has_permissions` | 107 |
| `migrations` | 43 |
| `users` | 1 |
| **Jumlah tabel dengan data** | **11** |

**Tabel dengan data nol (0 row):** 56 tabel (monitoring/cache/sessions/transaksi kosong)

**Tabel operasional dengan data:**
- `cash_accounts`: 3 row — CASH-TUNAI, CASH-BANK, CASH-EWALLET (semua status active=1)
- `finance_categories`: 5 row — berisi kategori keuangan (jenis: manual/sistem)
- `users`: 1 row — `joey.glover@example.com`, role `owner`, status active
- `roles`: 4 row — owner, admin, karyawan, kurir
- `role_has_permissions`: 107 row — granular permission mapping
- `permissions`: 59 row — daftar permission lengkap

**Tabel finansial:** Struktur ada (finance_refund_records, finance_reconciliations, finance_revenue_recognitions, expense_status_histories, finance_customer_advances) tapi **semua row = 0**. Tidak ada transaksi finansial nyata.

**Tabel transaksi:** `detail_pesanan`, `pembayaran`, `pesanan`, `proses_laundry`, `riwayat_*`, `riwayat_status_pesanan` — Struktur ada, tapi **0 row**. Tidak ada data pesanan historis.

**Identifikasi risiko:**
- Database memiliki struktur lengkap fitur operasional (pembayaran, pengeluaran, refund, ledger, audit), tapi **kosong data**.
- 1 user dummy (`joey.glover@example.com`) hanya untuk testing, bukan akun operasional.
- Tidak ada data customer, pesanan, atau transaksi finansial nyata → **aman untuk testing** tanpa risiko menimpa data produksi.

## 2. Audit Akun Login

**Akun di `laundry_phase1_test`:**
- `id=95`, `name=Owner`, `email=joey.glover@example.com`, `status=active`
- Role: `owner` (guard web guard)
- Password hash: `$2y$` prefix (BCrypt), panjang 60 char — **jangan tampilkan di laporan**
- Email verified: Ya (`email_verified_at` not null)
- Not deleted: Ya (`deleted_at` null)

**Kredensial login:**
- Dari `docs/test-accounts.md`: password `owner123` untuk role Owner.
- **Jangan menampilkan hash password** atau mereset.
- Akun ini dibuat sebagai dummy testing, tidak pernah di-seed ke database produksi.

**Role & Permission:**
- `roles`: owner, admin, karyawan, kurir
- `permissions`: 59 granular permission (contoh: `users.view`, `orders.create`, `payments.*`, `finance.*`, `regions.*`, dll)
- `model_has_roles`: mapping user → role
- `role_has_permissions`: role → permission assignment
- **Tidak ada** permission yang mengarah ke produksi.

## 3. Audit Konfigurasi Environment

**.env (development):**
- `DB_DATABASE=laundry` — database produksi/ development.

**.env.testing:**
- `DB_DATABASE=laundry_phase1_test` — sudah disetujui target testing.
- `APP_ENV=testing` — guard aktif.

**Dampak mengubah `DB_DATABASE` dari `laundry` ke `laundry_phase1_test`:**
- Guard `BiTestDatabaseGuardProvider` akan **memblokir** command mutasi (migrate, db:seed, db:wipe, phpunit) kecuali `mysql` + `laundry_phase1_test` saat `APP_ENV=testing`.
- HTTP request tidak kena guard — bisa serve tanpa masalah.
- Cache/Laravel config: `bootstrap/cache/` terpisah per environment. `.env.testing` sudah benar, tidak perlu `config:cache`.
- Tidak ada konfigurasi database lama yang "tersimpan" — konfigurasi baca `.env` saat runtime.

**Cache/Laravel:**
- `bootstrap/cache/` ada tapi akan baca dari `.env` yang aktif.
- `config:cache` **jangan** jalankan tanpa Owner persetujuan — akan mengoverride env dan bisa menyebabkan konfigurasi DB salah.

## 4. Audit PHP intl

**Status:** `intl` **TIDAK TERPASTI** di runtime PHP.

**Konfigurasi saat ini:**
- `/etc/php/php.ini` baris 925: `;extension=intl` — **dikomentari**.
- `/usr/lib/php/modules/intl.so` — file modul ada (616KB).
- `php -m` tidak menampilkan `intl`.
- `php -r "extension_loaded('intl')"` → false.

**Solusi Arch Linux:**
- **Cukup** hapus tanda titik koma (`;`) pada baris `extension=intl` di `/etc/php/php.ini`.
- **Jangan** upgrade, install, atau rebuild paket PHP.
- Setelah di-uncomment: `php -m` akan menampilkan `intl`, dan `extension_loaded('intl')` → true.
- Tidak ada paket tambahan perlu dipasang — intl sudah tercompile ke `php` tapi dimatikan via php.ini.

## 5. Status Kesiapan Akun Owner

| Database | Akun | Status |
|---|---|---|
| `laundry` (prod/dev) | `owner@owner.com` | Ada di sini, tapi **dilarang** untuk testing. |
| `laundry_phase1_test` | `joey.glover@example.com` (id=95) | Ada, role `owner`, status active. **Bisa dipakai testing.** |
| `laundry_test` | — | Tidak ada user. |
| `app_laundry_test` | — | Tidak ada user. |

**Blocker:** Akun Owner opsional (`owner@owner.com`) ada di database `laundry`, tapi **dilarang** untuk diakses testing. Akun dummy `joey.glover@example.com` di `laundry_phase1_test` sudah cukup untuk testing awal. Jika butuh akun Owner di DB testing, harus dibuat manual lewat API — **tidak boleh** `db:seed` atau reset.

## 6. Rekomendasi Tindakan Selanjutnya

1. **Database target:** `laundry_phase1_test` — sudah terbukti struktur lengkap, data minimal, sudah di-guard. **Lanjutkan** tanpa mengubah `DB_DATABASE` di `.env` (bisa pakai `.env.testing` saja).

2. **Aktifkan intl:** **Satu baris** di `/etc/php/php.ini` — hapus `;` pada `extension=intl` (baris 925). **Jangan** mengupgrade package PHP. Setelah itu `php artisan` perintah yang butuh intl akan bekerja.

3. **Jalankan aplikasi read-only:**
   - `APP_ENV=testing` + `DB_DATABASE=laundry_phase1_test` (via `.env.testing`).
   - `php artisan serve --env=testing`.
   - Guard akan memblokir `migrate`, `db:seed`, `phpunit` jika koneksi salah — tapi **tidak memblokir** HTTP atau `tinker`.
   - Buka ke jaringan publik **dilarang**.

4. **Akun testing:** Pakai `joey.glover@example.com` / password sesuai `docs/test-accounts.md`. **Jangan** menjalankan `db:seed` atau `AdminUserSeeder`.

5. **Owner decision needed:**
   - Izinkan uncomment `extension=intl` di php.ini?
   - Izinkan menggunakan `joey.glover@example.com` untuk testing lanjutan?
   - Izinkan `Carbon::setTestNow()` untuk jendela expiry 1 jam + pembuatan akun override di DB testing?

---

**Batasan dipatuhi:** Semua audit read-only. Tidak ada INSERT/UPDATE/DELETE/DROP/migration/reset/seeder/.env perubahan/config:cache. Tidak ada akses publik. Laporan selesai, menunggu evaluasi Owner.