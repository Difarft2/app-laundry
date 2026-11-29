# Bukti Ekspor UAT BI V2

`backend/tests/Feature/V2/ExportEvidenceTest.php` menghasilkan bukti ekspor PDF
dan XLSX dari data sintetis berprefiks `UAT-` untuk RPT-01 dan RPT-11. Data uji
dibuat di database uji oleh test case; tidak ada seeder, migrasi, atau tulisan
ke database produksi.

## Menulis berkas bukti

Secara default test hanya memvalidasi isi ekspor. Untuk menyimpan sample bukti:

```bash
cd backend
UAT_WRITE_EXPORT_EVIDENCE=1 php artisan test --filter=ExportEvidenceTest
```

Berkas akan ditulis ke `backend/storage/app/bi-v2-uat-evidence/`:

- `RPT-01.pdf`, `RPT-01.xlsx`, `RPT-01.json`
- `RPT-11.pdf`, `RPT-11.xlsx`, `RPT-11.json`

JSON memuat `metadata`, `summary`, dan `details` yang identik dengan payload API
`/api/v2/reports/{report}`. Timestamp metadata sudah diterjemahkan ke ISO UTC
(`…Z`) oleh resource V2; `business_timezone` tetap `Asia/Jakarta`.

Jalankan test hanya di lingkungan uji yang disetujui owner. Tidak ada perintah
migrasi/seed/reset yang boleh dijalankan hanya untuk menghasilkan bukti ini.
