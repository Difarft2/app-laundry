# Ringkasan Pengujian Otomatis

> Dihasilkan oleh `generate_summary.py` dari `STATUS_LEDGER.csv` dan `BUG_FINDINGS.md`. Jangan mengedit angka di bawah secara manual; perbarui ledger lalu jalankan ulang generator.

## 1. Ringkasan skenario

| Metrik | Nilai |
|---|---:|
| Total skenario baseline | 69 |
| Total PASS | 0 |
| Total FAIL | 0 |
| Total BLOCKED | 0 |
| Total NOT RUN | 69 |
| Persentase keberhasilan | 0.00% |

Aturan: `BLOCKED`, `NOT RUN`, dan `DEFERRED` **tidak pernah** dihitung sebagai `PASS`. Pada ledger ini `DEFERRED` dinormalisasi menjadi `NOT RUN`.

## 2. Temuan

| Severity | Jumlah |
|---|---:|
| Critical | 0 |
| High | 0 |
| Medium | 4 |
| Low | 4 |

> Temuan di atas adalah temuan statis Phase 0, bukan hasil eksekusi. Lihat [BUG_FINDINGS.md](BUG_FINDINGS.md).

## 3. Modul yang belum lolos

- BI V2/Audit & Exports
- BI V2/Customers & Regions
- BI V2/Dashboard & KPI
- BI V2/Payments & Expenses
- BI V2/Reports & Filters
- BI V2/UI Inventory
- Core/Access Control
- Core/Auth & Master
- Core/Boundary & Error
- Core/Expenses
- Core/Logistics & Tasks
- Core/Order & Process
- Core/Payments
- Core/Regression

## 4. Regression test

- Kandidat regression: 1 skenario (`CORE-34`).
- Regression yang sudah dijalankan dan PASS: 0.
- Phase 1 menjalankan 79 metode Core (8 file): 79 PASS, 0 FAIL, 0 ERROR.
- Sisa automated (69 metode) disiapkan untuk Phase 4; belum dijalankan.

## 5. Status fase

- Phase 0 selesai; otorisasi operasional `AUTH-P1-DB-RESET` diterima Owner.
- Phase 1 selesai: 79/79 PASS (lihat `evidence/core/PHASE_1_AUTOMATED_RESULT.md`); tidak mengubah 69 status manual.
- Phase 2 menunggu Owner menjalankan Manual UAT; 17 keputusan BLOCKING tetap terbuka pada fase terkait.
