# Indeks Bukti Pengujian

**Status:** Bukti eksekusi Phase 1 tersedia (log, tabel per metode, snapshot DB testing). Bukti persiapan lingkungan Phase 2 tersedia; bukti hasil UAT manual Phase 2/4/5 belum ada. Placeholder tetap dipertahankan.

| Atribut | Nilai |
|---|---|
| Root bukti | `docs/testing/results/evidence/` |
| Subdirektori | `core/`, `bi/`, `security/`, `integration/`, `regression/`, `bug/`, `final/` |
| Penamaan | `E-<nomor>-<TEST_ID>-<deskripsi-singkat>.<ekstensi>` |
| Aturan sensitif | Dilarang menyimpan password, token, API key, cookie, header `Authorization`, nomor pelanggan nyata, atau data produksi |

---

## 1. Jenis bukti yang diterima

| Jenis | Contoh | Catatan |
|---|---|---|
| Screenshot dashboard | `E-001-CORE-01-dashboard-owner.png` | Sertakan test clock & ID entitas di caption |
| Response API | `E-002-BI2-05-kpi-f04.json` | Token/header otorisasi wajib dihapus |
| Log error | `E-003-CORE-31-error-envelope.log` | Jangan memuat secret/stack trace sensitif |
| Query pembanding | `E-004-BI2-23-rekonsiliasi.sql.txt` | Hanya DB testing; tampilkan angka agregat |
| Hasil export | `E-005-BI2-32-rpt01-monthly.pdf`, `.xlsx` | Simpan hashing/ukuran bila perlu |
| Bukti status/transaksi | `E-006-CORE-10-bukti-serah-terima.txt` | Referensi bukti uji, bukan data pelanggan nyata |
| Bukti permission | `E-007-SEC-02-matrix-permission.csv` | Berisi status code & ID aturan, bukan token |

---

## 2. Placeholder indeks

| No bukti | Test ID | Kategori | File | Deskripsi | Status | Bug ref. |
|---|---|---|---|---|---|---|
| E-001 | CORE-01 | core | Belum ada | Login/me/dashboard per role | NOT RUN | — |
| E-002 | BI2-05 | bi | Belum ada | Rekonsiliasi KPI finance | NOT RUN | — |
| E-003 | SEC-01 | security | Belum ada | Matriks endpoint tanpa auth | NOT RUN | — |
| E-004 | INT-05 | integration | Belum ada | Refund → F-11/F-12 | NOT RUN | — |
| E-005 | REG-01 | regression | Belum ada | Regresi V1 pasca-integrasi | NOT RUN | — |
| E-006 | F-001 | bug | Belum ada | Menu `/laundry-process` 404 | NOT RUN | F-001 |
| E-007 | FINAL | final | Belum ada | Berita acara sign-off | NOT RUN | — |
| E-008 | AUTO-CORE-P1 | core | `evidence/core/PHASE_1_core_backend.log` | Log eksekusi 79 metode; `result=passed`, `EXIT_CODE=0` | PASS | — |
| E-009 | AUTO-CORE-P1 | core | `evidence/core/PHASE_1_AUTOMATED_RESULT.md` | Tabel 79 metode: 79 PASS, 0 FAIL | PASS | — |
| E-010 | AUTO-CORE-P1 | core | `evidence/core/PHASE_1_snapshot_before.txt`, `evidence/core/PHASE_1_snapshot_after.txt` | Agregat `laundry_phase1_test` sebelum/sesudah; hanya `sessions` berubah 1→0 | PASS | — |
| E-011 | PREP-P2 | core | `evidence/core/PHASE_2_account_setup.log` | Seeder master/akun di `laundry_phase1_test`; `EXIT_CODE=0` | PASS | — |
| E-012 | PREP-P2 | core | `evidence/core/PHASE_2_environment_snapshot.txt` | Agregat setelah seeder: users=4, roles=4, layanan=17, waktu_layanan=3, metode_pembayaran=3 | PASS | — |
| E-013 | FINAL-ENV | core | `evidence/core/PHASE_FINAL_environment_check.txt` | Verifikasi nyata: env=testing, DB `mysql/laundry_phase1_test`, Development `.env` tetap `laundry` | PASS | — |
| E-014 | FINAL-ENV | core | `evidence/core/PHASE_FINAL_db_guard_probe.log` | Probe negatif: guard menolak `migrate:status` pada DB non-testing `mysql/laundry` | PASS | — |
| E-015 | FINAL-BUILD | core | `evidence/core/PHASE_FINAL_dashboard_type_check.log` | `npm run type-check` exit 0 | PASS | — |
| E-016 | FINAL-BUILD | core | `evidence/core/PHASE_FINAL_dashboard_build.log` | `npm run build` exit 0, Vite 6.4.3, 1389 modul | PASS | — |

> Saat eksekusi, tambahkan satu baris untuk setiap berkas bukti. Jangan menghapus baris placeholder yang masih NOT RUN.

---

## 3. Hubungan dengan laporan

- Setiap `Actual result = PASS/FAIL` wajib memiliki minimal satu nomor bukti di kolom **Bukti** laporan terkait.
- `BLOCKED`/`NOT RUN` boleh tidak memiliki berkas bukti, tetapi harus mencatat alasan di kolom **Catatan**.
- Ringkasan otomatis tidak menghitung PASS hanya karena kolom bukti terisi; status tetap harus diubah manual setelah diverifikasi.
