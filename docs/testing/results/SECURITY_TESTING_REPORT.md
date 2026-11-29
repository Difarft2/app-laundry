# Laporan Pengujian Security & Permission

**Status:** NOT RUN — Phase 0 hanya menyiapkan desain dan placeholder. **Tidak ada skenario yang dijalankan.**

| Atribut | Nilai |
|---|---|
| Phase | 0 — Testing Readiness Audit |
| Lingkup | Security: autentikasi, permission, IDOR, mass assignment, export, audit |
| Baseline | 69 skenario: CORE-01..CORE-34 dan BI2-01..BI2-35 |
| Database | Tidak dipakai untuk eksekusi; target konfigurasi `mysql/laundry_phase1_test` |
| Ringkasan otomatis | [SUMMARY.md](SUMMARY.md) |
| Aturan status | `PASS` hanya dengan bukti. `FAIL`, `BLOCKED`, `NOT RUN`, dan `DEFERRED` tidak pernah dihitung sebagai PASS. |

> Field lengkap (`Test ID`, nama, modul, role, preconditions, data, langkah, expected result, actual result, status, bukti, catatan, referensi bug) tersedia pada tabel berikut. Tautan **Rencana** mengarah ke desain detail yang sudah ada; results tidak mengubah desain tersebut.

---

## 1. Skenario baseline yang terkait

| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| CORE-01 | Login/me/dashboard per role | Core/Auth & Master | 4 role | [Lihat rencana CORE-01](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-01 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-01 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-01 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Permission | — |
| CORE-02 | Master layanan & waktu layanan | Core/Auth & Master | Admin/Karyawan/Owner | [Lihat rencana CORE-02](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-02 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-02 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-02 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Permission/Validasi | — |
| CORE-03 | Metode pembayaran & pengaturan | Core/Auth & Master | Admin | [Lihat rencana CORE-03](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-03 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-03 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-03 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Permission/Validasi | — |
| CORE-04 | Pengguna & persetujuan | Core/Auth & Master | Admin/Owner | [Lihat rencana CORE-04](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-04 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-04 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-04 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Permission; keputusan: Q-C1 | — |
| CORE-07 | Detail/struk/lookup/antrean | Core/Order & Process | Karyawan/Admin | [Lihat rencana CORE-07](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-07 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-07 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-07 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal | — |
| CORE-18 | Transisi invalid & akses task | Core/Logistics & Tasks | Kurir/Karyawan/guest | [Lihat rencana CORE-18](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-18 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-18 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-18 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Kegagalan/Permission | — |
| CORE-28 | Role permission & penolakan `bi.*` | Core/Access Control | Admin/Owner | [Lihat rencana CORE-28](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-28 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-28 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-28 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Permission/Validasi | — |
| CORE-29 | Override GRANT/DENY | Core/Access Control | Admin | [Lihat rencana CORE-29](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-29 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-29 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-29 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus/Permission; keputusan: Q-C8 | — |
| CORE-31 | Error envelope & timestamp V2 | Core/Boundary & Error | Owner/guest | [Lihat rencana CORE-31](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-31 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-31 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-31 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Kegagalan | — |
| CORE-32 | Landing request & tracking | Core/Boundary & Error | Klien landing | [Lihat rencana CORE-32](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-32 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-32 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-32 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Kegagalan; keputusan: Q-C7 | — |
| CORE-33 | State UI Core | Core/Boundary & Error | Karyawan/Admin | [Lihat rencana CORE-33](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-33 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-33 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-33 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Kegagalan | — |
| BI2-03 | Dashboard Kurir & scope | BI V2/Dashboard & KPI | Kurir | [Lihat rencana BI2-03](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-03 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-03 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-03 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Permission | — |
| BI2-07 | Scope KPI per role | BI V2/Dashboard & KPI | 4 role + negatif | [Lihat rencana BI2-07](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-07 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-07 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-07 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Permission; keputusan: Q-O2, Q-O3 | — |
| BI2-24 | State UI & error envelope | BI V2/Reports & Filters | Owner/guest | [Lihat rencana BI2-24](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-24 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-24 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-24 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Kegagalan | — |
| BI2-31 | Audit 5 seksi & immutable | BI V2/Audit & Exports | Owner/Karyawan | [Lihat rencana BI2-31](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-31 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-31 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-31 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus/Permission; keputusan: Q-O16 | — |
| BI2-33 | Ekspor ditolak tanpa izin | BI V2/Audit & Exports | Karyawan/Kurir/guest | [Lihat rencana BI2-33](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-33 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-33 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-33 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Permission | — |

## 2. Desain tambahan (menunggu persetujuan Owner; tidak masuk 69 baseline)

| ID | Nama | Modul | Role | Status | Bukti | Catatan | Referensi |
|---|---|---|---|---|---|---|---|
| SEC-01 | Matriks endpoint tanpa autentikasi | Security/Authentication | guest | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| SEC-02 | Akses langsung role tanpa permission | Security/Permission | 4 role + tanpa izin | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| SEC-03 | IDOR detail/struk pesanan | Security/IDOR | Karyawan/Admin | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| SEC-04 | IDOR task/payment/refund/expense | Security/IDOR | Kurir/Karyawan/Admin | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| SEC-05 | Mass assignment parameter sensitif | Security/Input | Karyawan/Admin/Owner/guest | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| SEC-06 | Akses langsung ekspor & enumerasi report | Security/Export | Karyawan/Kurir/guest | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| SEC-07 | Upaya mengubah/menghapus audit trail | Security/Audit | Admin/Owner | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| SEC-08 | Landing API key invalid/missing & throttle | Security/Integration | Klien landing | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |

## 3. Catatan

- IDOR dan mass assignment belum memiliki skenario khusus pada 69 baseline; lihat SEC-03..SEC-05.
- Jangan menandai PASS tanpa matrix permission hasil keputusan Q-C1/Q-O3.
