# Struktur Hasil Pengujian

Direktori ini adalah satu-satunya tempat penyimpanan laporan, status, dan indeks bukti untuk Pemuda Laundry. Phase 0 selesai; Phase 1 automated selesai **79/79 PASS** (log & tabel per metode di `evidence/core/`). Manual UAT Phase 2 dan fase setelahnya masih `NOT RUN` dan menunggu Owner.

## 1. Daftar berkas

| Berkas | Fungsi |
|---|---|
| `PHASE_0_READINESS_REPORT.md` | Laporan readiness dan blocker Phase 0 |
| `PHASE_1_START_READINESS.md` | Pemetaan 17 blocker per phase & kesiapan Phase 1 |
| `PHASE_1_EXECUTION_REPORT.md` | Laporan eksekusi Phase 1: 79/79 PASS, bukti, risiko |
| `PHASE_2_UAT_COMPANION.md` | Panduan interaktif Manual UAT Core untuk Owner |
| `SUMMARY.md` | Ringkasan otomatis PASS/FAIL/BLOCKED/NOT RUN dan temuan |
| `STATUS_LEDGER.csv` | Ledger status kanonik 69 skenario baseline |
| `generate_summary.py` | Generator `SUMMARY.md` dari ledger + temuan |
| `build_scaffolding.py` | Generator scaffolding hasil dari tracker 69 skenario |
| `CORE_TESTING_REPORT.md` | Hasil Core (34 skenario) |
| `BI_V2_TESTING_REPORT.md` | Hasil BI V2 (35 skenario + matriks 140 ekspor) |
| `SECURITY_TESTING_REPORT.md` | Hasil security & permission |
| `INTEGRATION_TESTING_REPORT.md` | Hasil integrasi antarmodul |
| `REGRESSION_TESTING_REPORT.md` | Hasil regresi |
| `BUG_FINDINGS.md` | Daftar temuan statis dan temuan eksekusi |
| `TESTING_EVIDENCE_INDEX.md` | Indeks bukti |
| `FINAL_TESTING_REPORT.md` | Laporan akhir/sign-off (placeholder) |

Desain tambahan yang **belum** menjadi baseline ada di `../ADDITIONAL_TEST_DESIGN.md`.

## 2. Status yang diizinkan

| Status | Arti | Dihitung sebagai PASS? |
|---|---|---|
| `PASS` | Semua langkah sesuai dan bukti lengkap | Ya |
| `FAIL` | Ada penyimpangan/angka salah/permission bypass | Tidak |
| `BLOCKED` | Eksekusi dihentikan karena blocker/pencemaran data | Tidak |
| `NOT RUN` | Belum dieksekusi | Tidak |
| `DEFERRED` | Status lama di tracker; dinormalisasi menjadi `NOT RUN` oleh generator | Tidak |

`NR` pada tracker lama juga dinormalisasi menjadi `NOT RUN`.

## 3. Cara memperbarui hasil

1. Jalankan skenario sesuai urutan phase.
2. Isi `Actual result`, `Status`, `Bukti`, `Catatan`, dan `Bug ref.` di laporan terkait.
3. Perbarui baris yang sama di `STATUS_LEDGER.csv` dengan Test ID yang sama.
4. Tambahkan temuan baru ke `BUG_FINDINGS.md` bila ada.
5. Jalankan:

```bash
cd docs/testing/results
python3 generate_summary.py
```

Generator menimpa `SUMMARY.md`. Jangan mengedit angka ringkasan secara manual.

## 4. Aturan bukti

- Nama berkas bukti: `E-<nomor>-<TEST_ID>-<deskripsi-singkat>.<ekstensi>`.
- Simpan di subdirektori `evidence/core/`, `evidence/bi/`, `evidence/security/`, `evidence/integration/`, `evidence/regression/`, atau `evidence/final/`.
- Daftarkan setiap berkas di `TESTING_EVIDENCE_INDEX.md`.
- Bukti dapat berupa screenshot, response API (tanpa token), log error, query pembanding, hasil export, atau bukti perubahan status.
- **Dilarang** menyimpan password, token, API key, cookie, header `Authorization`, atau data pelanggan nyata.

## 5. Kesiapan eksekusi

- Phase 0 selesai. `AUTH-P1-DB-RESET` diterima; reset hanya untuk `mysql/laundry_phase1_test`.
- Phase 1 selesai: 79 metode Core automated PASS, 0 FAIL/ERROR; rincian di `PHASE_1_EXECUTION_REPORT.md`.
- Phase 2 menunggu Owner menjalankan Manual UAT dengan panduan `PHASE_2_UAT_COMPANION.md`. 17 keputusan BLOCKING di `../OWNER_TESTING_DECISION_SHEET.md` tetap belum dijawab dan tidak diisi agent.
- 20 skenario di `../ADDITIONAL_TEST_DESIGN.md` tetap di luar baseline 69 sampai persetujuan tersendiri.
