# Lingkungan Uji Terisolasi — Tahap 1 BI Pemuda Laundry

| Informasi | Detail |
|---|---|
| Tujuan | Menyediakan lingkungan pengujian Tahap 1 yang terpisah dari database lokal `laundry` dan database produksi |
| Database target | `laundry_phase1_test` |
| Host | `127.0.0.1` |
| Port | `3306` |
| Driver | MySQL (`pdo_mysql`) |
| Status target | Dibuat baru pada Tahap 1; 0 tabel sebelum migration |
| Snapshot awal | `/tmp/opencode/laundry_phase1_test_snapshot.sql` |
| Kredensial | Disalin dari `.env` lokal ke `.env.testing`; tidak dicatat dalam dokumen ini |
| Konfigurasi uji | `backend/phpunit.xml` dan `backend/.env.testing` |
| Pemeriksaan keamanan | `backend/tests/TestCase.php` menolak eksekusi jika koneksi bukan `mysql` atau database bukan `laundry_phase1_test` |

## Aturan penggunaan

1. Database `laundry` lokal **tidak digunakan** untuk pengujian, migration, atau penulisan data Tahap 1.
2. Database `laundry_test` dan `app_laundry_test` **tidak digunakan** karena kepemilikan, konfigurasi, isi, dan skemanya belum diverifikasi pada tugas ini.
3. Database produksi **tidak disentuh**.
4. `phpunit.xml` tidak lagi memakai SQLite `:memory:` karena driver `sqlite`/`pdo_sqlite` tidak tersedia pada PHP 8.5.12.
5. `RefreshDatabase` hanya boleh berjalan pada `laundry_phase1_test`. Guard pada `tests/TestCase.php` akan menggagalkan test jika konfigurasi diarahkan ke database lain.
6. Guard tambahan di `backend/app/Providers/BiTestDatabaseGuardProvider.php` menolak perintah Artisan yang dapat menulis schema/data (`migrate*`, `db:seed`, `db:wipe`, `test`, `phpunit`) kecuali koneksi dan database sudah benar-benar `mysql/laundry_phase1_test`.
7. Selalu jalankan perintah uji/migration dengan `--env=testing`, misalnya `php artisan test --env=testing` dan `php artisan migrate --env=testing --force`. Script `composer test` tanpa argumen akan ditolak guard karena memakai konfigurasi `.env` utama.
8. `.env.testing` tidak boleh dikirimkan ke repository; entri `.env.testing` ditambahkan ke `backend/.gitignore`.

## Verifikasi awal

- Perintah `php artisan test --filter=ExampleTest --stop-on-failure` lulus (2 test, 4 assertion) dengan koneksi MySQL terisolasi.
- Konfigurasi cache dibersihkan setelah pembuatan `.env.testing`.
- Tidak ada perubahan pada `.env` utama.

## Pemulihan

Jika lingkungan uji perlu dikembalikan ke kondisi awal, hapus seluruh tabel hanya pada `laundry_phase1_test`, lalu jalankan ulang migration dan seeder dari konfigurasi uji. Jangan menjalankan perintah pemulihan pada database lain.
