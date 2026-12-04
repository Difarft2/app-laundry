# P0 — Governance & Contract Alignment
## BI Pemuda Laundry

| Informasi | Detail |
|---|---|
| Dokumen | P0 Governance & Contract Alignment |
| Versi | 1.0-draft |
| Tanggal | 2 Desember 2026 |
| Status | **Draft P0 — menunggu persetujuan Owner sebelum P1** |
| Baseline implementasi | `docs/bi/BI_IMPLEMENTATION_ROADMAP_FROM_DECISION_SPEC_v1.0.md` (Approved as Implementation Baseline) |
| Acuan keputusan | `docs/bi/BI_DECISION_AND_REQUIREMENTS_SPEC_v1.0.md` (v1.0, Owner-approved) |
| Acuan gap | Laporan Tahap 1+2 (2 Desember 2026) |
| Sifat | Governance/alignment dokumen. **Tidak mengubah kode, migration, route, konfigurasi, perilaku transaksi, atau database.** |

> **Batas P0:** Dokumen ini menyelaraskan kontrak, event, idempotensi, permission, audit, transisi legacy, dan strategi testing. Dokumen ini tidak menetapkan OP-01/OP-02, tidak mengulang keputusan A1–A8, dan tidak menghapus dokumen lama.

---

## 1. Tujuan P0

1. Menyelaraskan kontrak semantik keuangan dengan keputusan Owner dan spec v1.0.
2. Mendokumentasikan event dan sumber kebenaran setiap transaksi finansial.
3. Menetapkan aturan idempotensi dan pencegahan double-counting.
4. Menyelaraskan permission, audit, dan kebijakan transisi legacy.
5. Menyiapkan strategi testing untuk fase berikutnya.

## 2. Peta Konflik Dokumentasi dan Resolusi Alignment

Konflik di bawah ini **tidak mengubah keputusan Owner**. Resolusi dilakukan dengan memetakan dokumen lama sebagai legacy/compatibility/reference, dan menetapkan spec v1.0 sebagai acuan keputusan terbaru untuk implementasi BI baru.

| ID | Dokumen/Artefak | Konflik | Keputusan Owner v1.0 yang berlaku | Resolusi alignment P0 | Tindakan implementasi nanti (P1+) |
|---|---|---|---|---|---|
| C-01 | `BI_V2_INTERNAL_CONTRACT.md`, `BI_V2_FINAL_REPORT.md`, `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` | Basis pendapatan BI V2 lama menggunakan `amount_applied`/penerimaan; F-04/F-12 cash/applied semantics. | §5.1: Pendapatan Jasa diakui saat pesanan `selesai`, nilai final setelah diskon. §5.2: Pendapatan Bersih = Pendapatan Jasa - Refund Dibayar. | Tandai definisi revenue BI V2 lama sebagai **legacy/compatibility**. Semua menu/engine BI baru wajib memakai kontrak accrual v1.0. | Buat kalkulasi/report baru; jangan reuse KPI lama tanpa mapping eksplisit; label legacy pada tampilan lama. |
| C-02 | BI V2 refund/KPI lama | Refund treatment di KPI lama dapat bercampur dengan period/payment semantics berbeda. | §5.2: Refund mengurangi Pendapatan Bersih hanya saat dibayar (`paid_at`); refund disetujui belum dibayar = kewajiban refund. | Pisahkan tiga status finansial: `refund_approved_unpaid_liability`, `refund_paid_cash_out`, `refund_paid_revenue_deduction`. | Model/state machine refund finance; report P&L dan Arus Kas membaca status berbeda. |
| C-03 | BI V2/Phase 1 cash receipt categories | DP ada sebagai kategori cash-in, tetapi belum ada kontrak kewajiban DP sebelum selesai. | §5.5: DP sebelum selesai = kewajiban Uang Muka Pelanggan, bukan pendapatan jasa. | Definisikan DP sebagai `customer_advance_liability` sampai alokasi/penyelesaian. | Ledger advance, alokasi saat selesai, penyelesaian saat batal/refund aktual. |
| C-04 | `pengeluaran`/expense payment Phase 1, BI V2 expense semantics | Risiko mencampur beban diakui dengan kas keluar. | §5.3: Beban diakui saat biaya valid terjadi; kas keluar saat dibayar; pembayaran parsial tidak membuat beban baru. | Pisahkan `expense_accrual_event` (P&L) dan `expense_payment_cash_event` (Arus Kas). | Service/reporting terpisah; UI menampilkan dua dimensi status. |
| C-05 | Migration `2026_12_01_000003_add_bi_phase1_finance_permissions.php`, `BI_IMPLEMENTATION_PLAN.md` OP-03 lama | Admin default-deny finance bertentangan dengan A8. | §6 A8: semua Admin boleh melihat seluruh laporan keuangan; aksi finansial tetap permission granular. | Permission view finance dipetakan ke Admin; permission aksi tidak diberikan implisit. | Migration/seeder additive untuk assignment view; policy tests; jangan buka aksi. |
| C-06 | BI V2 dashboard/routes/sidebar | Struktur menu BI V2 lama berbeda dari 6 menu Owner v1.0. | §4: 6 menu wajib saat BI resmi digunakan: Dashboard Keuangan, Pendapatan, Pengeluaran, Laba Rugi, Arus Kas, Laporan. | BI V2 lama menjadi **legacy/compatibility** selama transisi. Menu baru v1.0 menjadi target navigasi Owner. | Route/menu baru; legacy diberi guard/label; cutover per fitur tervalidasi. |
| C-07 | `routes/api.php` legacy `finance.view/manage` vs `bi.finance.*` | Risiko akses implisit/tidak konsisten. | §7.2: permission granular; backend-enforced. | `finance.view/manage` diperlakukan legacy compatibility; endpoint BI baru hanya `bi.finance.*`/`bi.*` sesuai kontrak. | Compatibility map read-only; tidak auto-grant; audit akses. |
| C-08 | `BI_FINANCIAL_REDESIGN_SPECIFICATION.md` vs spec v1.0 | Banyak kesamaan (6 menu, accrual selesai), tetapi spec v1.0 menambah A1–A8, OP-01/OP-02, A8, dan ketentuan penerimaan. | Spec v1.0 adalah keputusan/kebutuhan terbaru yang disetujui Owner. | BI Financial Redesign Spec tetap referensi historis/desain; jika ada selisih, spec v1.0 menang. | Checklist implementasi mengacu ke spec v1.0; dokumen lama diberi catatan alignment bila Owner setuju nanti. |
| C-09 | BI V2 docs yang menyatakan backfill/deploy/production readiness | Risiko interpretasi bahwa BI lama sudah final untuk kebutuhan baru. | Spec v1.0 §11: go-live butuh 6 menu, A1–A8, audit, testing, OP-01/OP-02. | Status BI V2 lama tidak dianggap memenuhi kriteria go-live spec v1.0. | Gap closure plan dan UAT baru berdasarkan spec v1.0. |

## 3. Kontrak Semantik Keuangan Kanonik (v1.0)

### 3.1 Rumus dan Definisi

| Konsep | Definisi kanonik | Sumber kebenaran | Waktu pengakuan | Termasuk | Tidak termasuk | Catatan audit |
|---|---|---|---|---|---|---|
| Pendapatan Jasa | Nilai final pesanan laundry setelah diskon. | `pesanan` berstatus `selesai` + detail/diskon final; event completion kanonik. | Saat pesanan berstatus `selesai`. | Nilai final setelah diskon. | DP sebelum selesai; modal/pinjaman; transfer; biaya antar-jemput yang tidak ditagihkan ke pelanggan. | Simpan order id, completed_at/tanggal selesai kanonik, subtotal, diskon, total final, actor/sumber. |
| Refund Dibayar | Pengembalian dana yang benar-benar dibayar. | `refunds`/payment refund record dengan `paid_at` valid. | Saat pembayaran refund benar-benar dilakukan (`paid_at`). | Refund yang sudah dibayar. | Refund disetujui belum dibayar. | Simpan refund id, order id, approved_at, paid_at, amount, actor, bukti/ref. |
| Kewajiban Refund | Refund disetujui tetapi belum dibayar. | Refund approval state. | Saat refund disetujui. | Nominal refund disetujui belum dibayar. | Refund dibayar; refund ditolak. | Status approval, approver, timestamp, reason. |
| Pendapatan Bersih | `Pendapatan Jasa - Refund Dibayar`. | Agregasi revenue recognition + paid refunds. | Periode berdasar pengakuan masing-masing komponen. | Refund dibayar. | Refund belum dibayar. | Drilldown ke order/refund. |
| Beban Usaha | Biaya valid yang diakui sebagai beban. | `pengeluaran`/expense accrual event valid. | Saat biaya valid terjadi, meski belum dibayar. | Pengeluaran operasional valid; biaya aktual antar-jemput kurir (`antar_jemput.biaya_aktual`) sebagai beban operasional. | Pembayaran parsial yang membuat beban baru; transfer; modal/pinjaman. | Simpan source, occurred/valid date, amount, category, evidence, actor. |
| Kas Keluar | Uang yang benar-benar keluar dari akun kas. | `expense_payments`, refund paid cash, cash out lain yang valid. | Saat pembayaran aktual dilakukan (`paid_at`). | Pembayaran parsial aktual. | Beban belum dibayar; approval pengeluaran. | Simpan account, paid_at, amount, source ref, idempotency. |
| Kas Masuk | Uang yang benar-benar masuk ke akun kas. | `cash_receipts`, payment receipts actual, DP received actual. | Saat uang diterima. | DP diterima, modal owner, pinjaman, pembayaran pelanggan, penerimaan lain. | Pendapatan jasa yang belum diterima kasnya; transfer masuk sebagai pendapatan. | Simpan account, received_at, category, source ref. |
| Uang Muka Pelanggan | DP pesanan belum selesai. | Advance ledger / receipt category DP + order link. | Saat DP diterima (kas) dan sebagai kewajiban sampai selesai/batal. | DP diterima untuk pesanan belum selesai. | Pendapatan jasa sebelum selesai. | Link receipt, order, allocation, settlement/refund. |
| Piutang | Sisa tagihan belum dilunasi setelah pesanan selesai. | Receivable calc: final order amount - allocated/applied payments + adjustments. | Mulai saat pesanan selesai. | Sisa tagihan setelah selesai. | DP pesanan belum selesai sebagai piutang pendapatan jasa final; piutang negatif. | Aging dari tanggal selesai; drilldown order/payment. |
| Laba Bersih | `Pendapatan Bersih - Beban Usaha`. | P&L aggregation. | Periode laporan. | Beban usaha valid. | Kas keluar murni timing; transfer. | Margin N/A jika Pendapatan Bersih = 0. |
| Arus Kas | `Saldo Awal + Kas Masuk - Kas Keluar + Transfer Masuk - Transfer Keluar`. | Opening balance + cash ledger. | Berdasarkan tanggal aktual kas. | Modal/pinjaman sebagai kas masuk. | Modal/pinjaman sebagai pendapatan Laba Rugi. | Transfer netral total kas. |
| Koreksi/Adjustment | Delta adjustment periode koreksi. | `finance_adjustments` (future). | Dicatat pada periode koreksi. | Delta positif/negatif, referensi periode asal. | Rewrite periode asal; recreate transaksi sumber. | Before/after/delta, reason, actor, approval, source period. |

### 3.2 Aturan Kanonik Tambahan

- **Zona waktu bisnis:** `Asia/Jakarta` untuk periode/reporting; timestamp penyimpanan mengikuti standar aplikasi/UTC ISO yang konsisten dan dikonversi saat tampil.
- **Nilai uang:** decimal presisi uang (hindari float); pembulatan ditentukan terpusat.
- **Status data:** setiap angka/report harus bisa membawa flag `final`, `incomplete`, `unreconciled`, `legacy`, `test/simulation` bila relevan.
- **Anomali:** tampilkan dan audit; jangan auto-fix.

## 4. Katalog Event Finansial dan Sumber Kebenaran

| Event ID | Event finansial | Trigger/sumber operasional | Sumber kebenaran kanonik | Dampak P&L | Dampak Arus Kas | Dampak Piutang/Kewajiban | Idempotency key (rancangan) | Audit wajib |
|---|---|---|---|---|---|---|---|---|
| E-01 | Order revenue recognized | Pesanan berubah menjadi `selesai` | Order completion event + order final amount | +Pendapatan Jasa | Tidak langsung | Membentuk/memperbarui piutang setelah selesai; alokasi DP | `revenue_recognized:order:{order_id}` | Ya |
| E-02 | Customer advance received (DP) | Penerimaan kas DP untuk pesanan belum selesai | Cash receipt/payment record + category DP + order link | Tidak (sebelum selesai) | +Kas Masuk | +Kewajiban Uang Muka | `advance_received:source:{source_type}:{source_id}` | Ya |
| E-03 | Customer advance allocated | Pesanan selesai/batal dan DP dialokasikan | Allocation record | Dapat memengaruhi pendapatan/piutang sesuai aturan | Tidak langsung (kas sudah masuk) | -Kewajiban Uang Muka; +/-piutang/settlement | `advance_allocated:order:{order_id}:advance:{advance_id}` | Ya |
| E-04 | Customer payment received | Pembayaran pelanggan diterima/verified actual | Payment/cash receipt actual record | Tidak langsung (kecuali terkait pengakuan sudah ada) | +Kas Masuk | -Piutang atau settlement DP | `cash_in:payment:{payment_id}` atau `cash_receipt:{id}` | Ya |
| E-05 | Refund approved | Owner menyetujui refund | Refund approval record | Tidak mengurangi Pendapatan Bersih | Tidak | +Kewajiban Refund | `refund_approved:refund:{refund_id}` | Ya |
| E-06 | Refund paid | Refund benar-benar dibayar | Refund payment record `paid_at` | -Pendapatan Bersih (Refund Dibayar) | -Kas Keluar | -Kewajiban Refund | `refund_paid:refund:{refund_id}` | Ya |
| E-07 | Expense recognized | Biaya valid terjadi | Expense accrual record | +Beban Usaha | Tidak langsung | +Kewajiban bayar jika belum dibayar | `expense_recognized:expense:{expense_id}` | Ya |
| E-08 | Expense payment posted | Pembayaran pengeluaran aktual | Expense payment record | Tidak (tidak beban baru) | -Kas Keluar | -Kewajiban bayar | `expense_payment:expense_payment:{id}` | Ya |
| E-09 | Opening balance posted | Owner input saldo awal | Opening balance active record | Tidak | Mempengaruhi saldo awal kas | Tidak | `opening_balance:account:{account_id}:active:{id}` | Ya |
| E-10 | Opening balance corrected | Owner koreksi saldo awal | Opening balance correction record | Tidak | Memperbarui saldo awal efektif sesuai audit | Tidak | `opening_balance_corrected:{new_id}` | Ya |
| E-11 | Cash transfer posted | Transfer antar akun kas | Cash transfer + 2 ledger entries | Tidak | Transfer Masuk/Keluar; netral total | Tidak | `transfer:{transfer_id}` | Ya |
| E-12 | Manual cash receipt posted | Kas masuk non-order (modal/pinjaman/lainnya) | Cash receipt + category | Bukan pendapatan (modal/pinjaman) | +Kas Masuk | Tidak, kecuali kewajiban eksternal dicatat terpisah | `cash_receipt:{receipt_id}` | Ya |
| E-13 | Finance adjustment posted | Koreksi delta disetujui/berlaku | Finance adjustment record | Dampak sesuai delta pada periode koreksi | Dampak kas hanya jika ada transaksi kas aktual terkait | Dampak piutang/kewajiban sesuai delta | `adjustment:{adjustment_id}` | Ya |
| E-14 | Reconciliation recorded | Sesi rekonsiliasi dibuat/selesai | Reconciliation record | Tidak langsung | Tidak mengubah saldo otomatis | Tidak | `reconciliation:{id}:status:{status}` | Ya |
| E-15 | Expense approval decided | Approve/reject/revise | Approval event | Tidak | Tidak | Tidak | `expense_approval:{request_id}:decision:{event_id}` | Ya |
| E-16 | Budget/Target/Alert config changed | Owner/Admin berwenang ubah config | Config revision record | Tidak | Tidak | Tidak | `config:{entity}:{id}:revision:{revision_id}` | Ya |

## 5. Aturan Idempotensi dan Pencegahan Double-Counting

### 5.1 Aturan Idempotensi

| Area | Aturan | Implementasi rancangan P1+ | Test yang wajib |
|---|---|---|---|
| Ledger kas | Setiap posting ledger punya `idempotency_key` unik. | Unique constraint + lookup sebelum insert; replay mengembalikan record sama jika payload sama. | Replay sama, payload beda ditolak. |
| Transfer | Transfer menghasilkan tepat 2 ledger entries (out/in). | Transaction DB; dedup by transfer id/idempotency key. | Retry tidak membuat entry ketiga/keempat. |
| Expense payment | Pembayaran parsial tidak boleh dobel. | `expense_payments.idempotency_key` unik; cek total paid <= amount. | Retry bayar parsial sama. |
| Cash receipt | Penerimaan kas tidak dobel. | Unique idempotency key + source ref. | Retry receipt sama. |
| Revenue recognition | Satu order selesai hanya menghasilkan satu event pengakuan aktif. | Unique business key per order + adjustment mechanism untuk koreksi. | Complete event replay. |
| Refund paid | Refund dibayar hanya sekali berdampak ke P&L dan kas keluar. | Unique by refund id + paid status transition guard. | Pay replay. |
| Adjustment | Adjustment hanya apply sekali. | Status transition draft/submitted/approved/applied/rejected + unique apply marker. | Apply replay. |
| Scheduler/summary/alert | Job terjadwal tidak menghasilkan duplikat untuk periode/aturan yang sama. | Dedup key per period/rule/run window. | Scheduler rerun. |

### 5.2 Aturan Anti Double-Counting

| Risiko | Aturan | Guard |
|---|---|---|
| Revenue ganda | Pendapatan Jasa hanya saat `selesai`; DP sebelum selesai bukan pendapatan. | Pisahkan advance liability dari revenue. |
| Refund ganda | Approved unpaid tidak mengurangi Pendapatan Bersih; paid mengurangi sekali pada `paid_at`. | Dua bucket: liability dan paid deduction. |
| Expense ganda | Beban valid satu kali; pembayaran parsial hanya kas keluar. | Pisahkan expense accrual dan expense payment. |
| Transfer ganda | Transfer bukan income/expense; hanya mutasi kas. | Exclude transfer_in/out dari P&L dan cash-in/out usaha. |
| Cash receipt ganda | Receipt manual tidak boleh menduplikasi payment order/advance yang sama. | Source type/id wajib; reconciliation check. |
| Adjustment ganda | Koreksi pakai delta, bukan recreate source. | Adjustment table + period asal/correction + audit. |
| Legacy + new BI | Laporan baru tidak membaca angka final dari dua engine berbeda. | Read model baru/adapter tunggal; legacy label. |

## 6. Permission, Audit, dan Kebijakan Transisi Legacy

### 6.1 Matriks Permission Target (A8 + granular action)

Nama permission mengikuti spec v1.0 §7.2. Assignment di bawah ini adalah target P1+; P0 tidak mengubah assignment aktual.

| Permission | Owner | Admin | Karyawan | Kurir | Catatan |
|---|---:|---:|---:|---:|---|
| `bi.finance.dashboard.view` | Ya | Ya | Tidak | Tidak | A8: Admin boleh lihat semua laporan keuangan. |
| `bi.finance.reports.view` | Ya | Ya | Tidak | Tidak | A8. |
| `bi.finance.transactions.view` | Ya | Ya | Tidak | Tidak | A8; lihat detail transaksi keuangan. |
| `bi.finance.cash_in.create` | Ya | Hanya jika diberi | Tidak | Tidak | Aksi granular. |
| `bi.finance.cash_out.create` | Ya | Hanya jika diberi | Tidak | Tidak | Aksi granular. |
| `bi.finance.categories.manage` | Ya | Hanya jika diberi | Tidak | Tidak | Aksi granular. |
| `bi.finance.cash_accounts.manage` | Ya | Hanya jika diberi | Tidak | Tidak | Aksi granular. |
| `bi.finance.opening_balance.create` | Ya | Tidak | Tidak | Tidak | Owner-only. |
| `bi.finance.opening_balance.correct` | Ya | Tidak | Tidak | Tidak | Owner-only. |
| `bi.finance.transfer.create` | Ya | Hanya jika diberi | Tidak | Tidak | Aksi granular. |
| `bi.finance.expense_payment.manage` | Ya | Hanya jika diberi | Tidak | Tidak | Aksi granular. |
| `bi.finance.adjustment.submit` | Ya | Hanya jika diberi | Tidak | Tidak | Admin tidak boleh self-approve. |
| `bi.finance.adjustment.approve` | Ya | Tidak | Tidak | Tidak | Owner-only. |
| `bi.export` | Ya | Hanya jika diberi | Tidak | Tidak | Export sensitif terpisah. |
| `bi.audit.view` | Ya | Hanya jika diberi | Tidak | Tidak | Audit trail. |
| `bi.finance.legacy.view` | Ya | Hanya jika diberi oleh Owner | Tidak | Tidak | Legacy terbatas selama transisi. |

**Aturan enforcement P1+:**
- Backend policy/route middleware wajib; frontend hanya UX.
- Admin view-all tidak boleh diwariskan menjadi action permission.
- Karyawan/Kurir tidak dapat akses endpoint finance BI baru.
- Semua penolakan permission diuji (403/401 sesuai konteks).

### 6.2 Standar Audit Minimum

| Aksi sensitif | Data audit minimum | Tambahan |
|---|---|---|
| Saldo awal create/correct | actor, timestamp, action, before/after, reason, account ref, result | evidence ref; Owner-only. |
| Cash receipt/expense payment/transfer | actor, timestamp, action, before/after atau snapshot, source ref, idempotency key, result | account/category/amount/date. |
| Adjustment submit/approve/reject/apply | actor, approver, timestamps, before/after/delta, reason, source period, correction period, status, result | no self-approve. |
| Refund approve/pay/void | actor, approver, timestamps, before/after, reason, paid_at, amount, source order/refund | kewajiban vs paid separation. |
| Reconciliation | actor, timestamp, account/scope, saldo sistem, saldo aktual, selisih, bukti, status, resolution ref | no auto-adjust. |
| Budget/Target/Alert config | actor, timestamp, before/after, reason, effective period/threshold | revision history. |
| Export | actor, timestamp, report type, period/filter, format, row count/scope, result | permission `bi.export`. |
| Legacy access | actor, timestamp, resource, reason/context jika tersedia | `bi.finance.legacy.view`. |

### 6.3 Kebijakan Transisi Legacy

| Item | Status transisi | Aturan |
|---|---|---|
| BI V2 dashboards/reports/KPI lama | Legacy/compatibility | Boleh tetap tersedia selama belum diganti; tidak menjadi sumber kebenaran baru. |
| 6 menu Owner v1.0 | Target resmi | Setelah tervalidasi, menjadi navigasi utama BI. |
| `finance.view/manage` | Legacy compatibility | Tidak diperluas untuk BI baru; mapping eksplisit; no implicit grant. |
| `bi.finance.legacy.view` | Transition guard | Hanya Owner atau Admin yang diberi izin khusus; digunakan untuk fitur legacy belum terganti. |
| Data historis | Read-only by default | Tidak diubah tanpa prosedur backfill/reconciliation yang disetujui Owner. |
| OP-01/OP-02 | Pending | Tidak menghalangi P1–P5 berbasis data uji; menghalangi go-live operasional final. |

## 7. Strategi Testing untuk Fase Berikutnya

### 7.1 Prinsip Testing

- **Isolated DB only:** semua test otomatis pada DB test terisolasi; jangan menyentuh DB produksi/dev utama.
- **Deterministic fixtures:** dataset keuangan dengan skenario normal, edge case, dan anomali.
- **Golden cases:** hasil perhitungan penting dibandingkan expected values tetap.
- **No UI-only trust:** aturan keuangan diuji di unit/feature backend; UI diuji sebagai konsumsi API.
- **Regression-first:** perubahan BI baru tidak boleh merusak flow operasional existing.

### 7.2 Matriks Test per Fase

| Fase | Unit | Feature/API | Integration | Permission | Audit | Regression | E2E/UI | Data quality/idempotency |
|---|---|---|---|---|---|---|---|---|
| P1 | policy helpers, audit serializer | endpoint guard | permission cache/seed | wajib | wajib | route lama | minimal | - |
| P2 | rumus §5.1–§5.10, aging, margin N/A | order selesai, refund, DP, expense, transfer, adjustment | order-payment-refund-expense-ledger | wajib | wajib | payment/order/expense existing | - | wajib |
| P3 | formatter/aggregator | 6 menu endpoints, drilldown, export | parity summary=drilldown=export | wajib A8 | export/audit | BI V2 legacy routes | smoke 6 menu | wajib |
| P4 | budget/target/recon/approval rules | CRUD/workflow endpoints | notifications/config | wajib | wajib | expense flow | workflow UI | wajib |
| P5 | alert rules, summary scheduler, service metrics | alert center, summaries, service report | scheduler/jobs | wajib | wajib | dashboard/report | notification UI | dedup wajib |
| P6 | - | cutover checks | legacy/new parity on test data | wajib | wajib | full regression | UAT scripts | reconciliation/backfill dry-run |

### 7.3 Golden Case Minimum (Wajib Disiapkan di P1/P2)

1. Pesanan selesai, dibayar lunas, tanpa refund.
2. Pesanan selesai, DP sebelum selesai, pelunasan setelah selesai.
3. Pesanan belum selesai dengan DP: DP bukan pendapatan, kas masuk tetap tercatat.
4. Refund disetujui belum dibayar: kewajiban refund, Pendapatan Bersih belum turun.
5. Refund dibayar: Pendapatan Bersih turun, kas keluar tercatat, `paid_at` dipakai.
6. Pengeluaran biaya valid belum dibayar: beban tercatat, kas keluar belum tercatat.
7. Pembayaran pengeluaran parsial: kas keluar sesuai bayar, beban tidak bertambah.
8. Transfer antar akun: saldo akun berubah, total kas netral, bukan P&L.
9. Modal owner/pinjaman: kas masuk, bukan pendapatan.
10. Delta adjustment periode koreksi: periode asal tidak ditulis ulang.
11. Pendapatan Bersih nol: margin N/A.
12. Admin view laporan keuangan: boleh; Admin tanpa permission aksi: 403.

## 8. Daftar Keputusan yang Tetap Pending (Tidak Ditetapkan di P0)

| ID | Item | Status | Dampak |
|---|---|---|---|
| OP-01 | Tanggal cutover BI | Pending | Menghalangi aktivasi operasional final/cutover produksi. |
| OP-02 | Nilai/tanggal efektif saldo awal aktual per akun kas | Pending | Menghalangi klaim saldo akhir kas operasional final. |

## 9. Hasil P0 dan Batas Handoff ke P1

**Hasil P0:**
- Konflik dokumentasi utama dipetakan (C-01 s.d. C-09) dengan resolusi alignment tanpa mengubah keputusan Owner.
- Kontrak semantik keuangan kanonik ditetapkan untuk implementasi baru.
- Katalog event finansial dan sumber kebenaran disusun.
- Aturan idempotensi dan anti double-counting disusun.
- Matriks permission target A8 + audit minimum + kebijakan transisi legacy disusun.
- Strategi testing fase berikutnya disusun.

**Belum dilakukan (menunggu persetujuan P1):**
- Tidak ada migration/seed/policy/code baru.
- Tidak ada perubahan assignment permission aktual.
- Tidak ada perubahan route/UI/DB.
- Tidak ada backfill/cutover.

**Kriteria selesai P0:**
- Dokumen alignment tersedia dan dapat dijadikan acuan P1.
- Semua konflik utama punya status resolusi alignment.
- Event/idempotency/audit/permission/testing terdokumentasi.
- OP-01/OP-02 tetap pending.