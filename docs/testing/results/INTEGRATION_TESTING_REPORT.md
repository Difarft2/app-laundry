# Laporan Pengujian Integration

**Status:** NOT RUN — Phase 0 hanya menyiapkan desain dan placeholder. **Tidak ada skenario yang dijalankan.**

| Atribut | Nilai |
|---|---|
| Phase | 0 — Testing Readiness Audit |
| Lingkup | Integration: Core → antrean, status, task, pembayaran, refund, BI |
| Baseline | 69 skenario: CORE-01..CORE-34 dan BI2-01..BI2-35 |
| Database | Tidak dipakai untuk eksekusi; target konfigurasi `mysql/laundry_phase1_test` |
| Ringkasan otomatis | [SUMMARY.md](SUMMARY.md) |
| Aturan status | `PASS` hanya dengan bukti. `FAIL`, `BLOCKED`, `NOT RUN`, dan `DEFERRED` tidak pernah dihitung sebagai PASS. |

> Field lengkap (`Test ID`, nama, modul, role, preconditions, data, langkah, expected result, actual result, status, bukti, catatan, referensi bug) tersedia pada tabel berikut. Tautan **Rencana** mengarah ke desain detail yang sudah ada; results tidak mengubah desain tersebut.

---

## 1. Skenario baseline yang terkait

| Test ID | Nama pengujian | Modul | Role | Preconditions | Data | Langkah | Expected result | Actual result | Status | Bukti | Catatan | Bug ref. |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| CORE-06 | Pemesanan V2 multi-baris | Core/Order & Process | Karyawan/Admin | [Lihat rencana CORE-06](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-06 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-06 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-06 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Khusus; keputusan: Q-C1, Q-O3 | — |
| CORE-07 | Detail/struk/lookup/antrean | Core/Order & Process | Karyawan/Admin | [Lihat rencana CORE-07](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-07 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-07 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-07 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal | — |
| CORE-08 | Transisi status V1 vs V2 | Core/Order & Process | Karyawan/Owner | [Lihat rencana CORE-08](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-08 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-08 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-08 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Validasi/Khusus; keputusan: Q-C3 | — |
| CORE-10 | Penyelesaian & aktor | Core/Order & Process | Kurir/Karyawan | [Lihat rencana CORE-10](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-10 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-10 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-10 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus/Validasi; keputusan: Q-C4 | — |
| CORE-14 | Penugasan kurir | Core/Logistics & Tasks | Owner/Admin/Karyawan | [Lihat rencana CORE-14](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-14 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-14 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-14 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Validasi/Permission | — |
| CORE-15 | Kurir update status task | Core/Logistics & Tasks | Kurir | [Lihat rencana CORE-15](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-15 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-15 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-15 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Validasi | — |
| CORE-16 | Link order & expense otomatis | Core/Logistics & Tasks | Karyawan/Kurir/Admin | [Lihat rencana CORE-16](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-16 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-16 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-16 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus | — |
| CORE-17 | Void task & independensi biaya | Core/Logistics & Tasks | Owner/Admin | [Lihat rencana CORE-17](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-17 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-17 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-17 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Pembatalan/Khusus | — |
| CORE-20 | Tunai V2 & idempotensi | Core/Payments | Karyawan | [Lihat rencana CORE-20](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-20 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-20 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-20 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Validasi | — |
| CORE-22 | Retry & anti double count | Core/Payments | Karyawan/Admin | [Lihat rencana CORE-22](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-22 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-22 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-22 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus | — |
| CORE-26 | Expense otomatis & anti-duplikasi | Core/Expenses | Kurir/Admin | [Lihat rencana CORE-26](../CORE_MANUAL_TEST_PLAN.md) | [Data demo CORE-26 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Langkah CORE-26 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | [Kriteria PASS CORE-26 sesuai rencana](../CORE_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus | — |
| BI2-05 | KPI keuangan & anti double count | BI V2/Dashboard & KPI | Owner | [Lihat rencana BI2-05](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-05 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-05 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-05 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus; keputusan: Q-O9 | — |
| BI2-14 | RPT-06 refund & expired funds | BI V2/Reports & Filters | Owner | [Lihat rencana BI2-14](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-14 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-14 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-14 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus; keputusan: Q-O9 | — |
| BI2-23 | Paritas summary/detail/dashboard/ekspor | BI V2/Reports & Filters | Owner | [Lihat rencana BI2-23](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-23 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-23 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-23 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Khusus | — |
| BI2-27 | Alur refund lengkap | BI V2/Payments & Expenses | Karyawan/Admin/Owner | [Lihat rencana BI2-27](../BI_V2_MANUAL_TEST_PLAN.md) | [Data demo BI2-27 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Langkah BI2-27 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | [Kriteria PASS BI2-27 sesuai rencana](../BI_V2_MANUAL_TEST_PLAN.md) | Belum ada eksekusi | NOT RUN | Belum ada bukti | Jenis: Normal/Pembatalan; keputusan: Q-O9 | — |

## 2. Desain tambahan (menunggu persetujuan Owner)

| ID | Nama | Modul | Role | Status | Bukti | Catatan | Referensi |
|---|---|---|---|---|---|---|---|
| INT-01 | Order dibuat → antrean & riwayat status | Integration/Order | Karyawan | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| INT-02 | Penugasan → pekerjaan kurir sesuai permission | Integration/Logistics | Admin/Owner/Kurir | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| INT-03 | Pengantaran → bukti + status + KPI | Integration/Logistics | Kurir/Owner | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| INT-04 | Pembayaran → catatan, struk, KPI periode | Integration/Payment | Karyawan/Admin | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| INT-05 | Refund dibayar → F-11/F-12 periode benar | Integration/Refund | Owner | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |
| INT-06 | Expense lifecycle → RPT-04/RPT-14/F-13 | Integration/Expense | Admin/Owner | NOT RUN | Belum ada bukti | Menunggu persetujuan Owner | [Desain](../ADDITIONAL_TEST_DESIGN.md) |

## 3. Catatan

- Integrasi dibuktikan dengan delta agregat dan ID entitas, bukan hanya HTTP 200.
