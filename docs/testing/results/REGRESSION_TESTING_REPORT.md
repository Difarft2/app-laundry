# Laporan Pengujian Regression

**Status:** NOT RUN — Phase 0 hanya menyiapkan desain dan placeholder. **Tidak ada skenario yang dijalankan.**

| Atribut | Nilai |
|---|---|
| Phase | 0 — Testing Readiness Audit |
| Lingkup | Regression: regresi V1, boundary V1/V2, automated suite |
| Baseline | 69 skenario: CORE-01..CORE-34 dan BI2-01..BI2-35 |
| Database | Tidak dipakai untuk eksekusi; target konfigurasi `mysql/laundry_phase1_test` |
| Ringkasan otomatis | [SUMMARY.md](SUMMARY.md) |
| Aturan status | `PASS` hanya dengan bukti. `FAIL`, `BLOCKED`, `NOT RUN`, dan `DEFERRED` tidak pernah dihitung sebagai PASS. |

> Field lengkap (`Test ID`, nama, modul, role, preconditions, data, langkah, expected result, actual result, status, bukti, catatan, referensi bug) tersedia pada tabel berikut. Tautan **Rencana** mengarah ke desain detail yang sudah ada; results tidak mengubah desain tersebut.

---

## 1. Skenario baseline yang terkait

| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| CORE-30 | Boundary V1/V2 & legacy | Core/Boundary & Error | Owner/Admin | [Lihat rencana CORE-30](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-30 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-30 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-30 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus; keputusan: Q-C5, Q-C12 | — |
| CORE-34 | Regresi dashboard V1 | Core/Regression | 4 role | [Lihat rencana CORE-34](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-34 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-34 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-34 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal | — |
| BI2-23 | Paritas summary/detail/dashboard/ekspor | BI V2/Reports & Filters | Owner | [Lihat rencana BI2-23](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-23 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-23 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-23 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus | — |
| BI2-35 | Inventarisasi keterbatasan UI | BI V2/UI Inventory | Owner | [Lihat rencana BI2-35](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-35 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-35 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-35 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus; keputusan: Q-O5, Q-O6, Q-O7 | — |

## 2. Desain tambahan (menunggu persetujuan Owner)

| ID | Nama | Modul | Role | Status | Bukti | Catatan | Referensi |
|---|---|---|---|---|---|---|---|
| REG-01 | Regresi V1 setelah integrasi V2 | Regression/Core | 4 role | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| REG-02 | Regresi automated suite per fase | Regression/Automated | Agent/Owner | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |

## 3. Automated regression inventory (statik, belum dijalankan Phase 0)

- `backend/tests/Feature/V2/V1RegressionTest.php` — 2 metode.
- `backend/tests/Feature/BiOwnerRemediationTest.php` — 12 metode.
- `backend/tests/Feature/RolePermissionTest.php` — 10 metode.
- Total static inventory backend: 148 metode `test*` pada 22 berkas.
- Hasil 148/148 yang disebut user **belum diverifikasi ulang** pada Phase 0 ini.
