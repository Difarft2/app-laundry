# P5 Design Contract — Alerts, Service Performance, Periodic Summaries
## BI Pemuda Laundry

| Informasi | Detail |
|---|---|
| Dokumen | P5 Design Contract |
| Versi | 1.0-draft |
| Tanggal | 2 Desember 2026 |
| Status | **Draft P5.0 — dokumen desain/analisis, menunggu evaluasi dan persetujuan Owner sebelum implementasi P5** |
| Acuan | `BI_DECISION_AND_REQUIREMENTS_SPEC_v1.0.md`, `BI_IMPLEMENTATION_ROADMAP_FROM_DECISION_SPEC_v1.0.md`, `P0_GOVERNANCE_CONTRACT_ALIGNMENT_v1.0.md`, implementasi aktual P1–P4, Audit Kesiapan P5, keputusan arah desain Owner |
| Sifat | **READ-ONLY DESIGN / DOKUMENTASI SAJA**. Tidak ada migration, model, service, controller, API, UI, job, command, scheduler, backfill, atau perubahan domain P2–P4. |

---

## 1. Keputusan Owner yang Sudah Final

Keputusan berikut dianggap final untuk P5.0 dan menjadi batas desain; implementasi baru hanya boleh dimulai setelah Owner mengevaluasi dan menyetujui dokumen ini.

### 1.1 Batas Umum P5
1. P5.0 hanya menghasilkan kontrak desain; **tidak ada implementasi P5**.
2. OP-01 tanggal cutover BI tetap **Pending**.
3. OP-02 saldo awal aktual dan tanggal efektif per akun tetap **Pending**.
4. Tidak ada historical backfill.
5. Tidak ada perubahan domain P2–P4.
6. Tidak ada commit, push, atau merge.
7. Semua perilaku P5 harus menjaga kontrak P0: single financial truth, idempotensi, no double-counting, no double-write, audit, A8.

### 1.2 A3 Alerts — Final untuk Tahap Awal
1. Trigger tahap awal hanya:
   - Budget near limit dan over limit.
   - Refund approved tetapi belum dibayar.
   - Rekonsiliasi terbuka atau memiliki selisih.
   - Data tidak lengkap atau belum direkonsiliasi.
   - Expense approval yang membutuhkan tindakan.
2. Kanal awal: **in-app alert center** saja.
3. Alert harus memiliki kategori, prioritas, **status baca per user**, riwayat, dan link sumber.
4. Dedup berdasarkan **rule, entitas, periode, dan perubahan kondisi bermakna** (bukan setiap perubahan angka aktual).
5. Lifecycle alert harus memisahkan **status kondisi global** dari **status baca per user**, dan mencegah alert berulang tanpa alasan.
6. Evaluator bersifat **read-only** dan tidak boleh mengubah transaksi atau saldo.
7. Permission/visibilitas mengikuti **A8 dan permission granular**; visibility, intended recipient/action owner, dan permission aksi harus dipisahkan.
8. Audit wajib untuk perubahan konfigurasi dan tindakan yang relevan.

**Di luar tahap awal (tidak diimplementasikan P5 awal):** saldo kas rendah, pengeluaran tidak biasa, target tertinggal, email/Telegram/WhatsApp. Formula/keputusan tambahan untuk ini tetap Pending dan didokumentasikan.

### 1.3 A6 Service Performance — Final
1. Pendapatan layanan dialokasikan proporsional menggunakan `detail_pesanan.netto` terhadap total netto layanan dalam pesanan.
2. Atribusi hanya dilakukan setelah pesanan selesai dan revenue recognition terbentuk.
3. Total alokasi layanan per pesanan harus konsisten dengan nilai pendapatan yang dialokasikan dari revenue recognition.
4. Aturan pembulatan dan residual harus deterministik agar tidak ada selisih.
5. Pesanan tanpa detail layanan valid harus ditandai sebagai data bermasalah, bukan dipaksakan masuk kategori layanan.
6. Volume kilogram harus dipisahkan dari satuan lain.
7. Tampilkan jumlah pesanan, pendapatan layanan, tren, AOV, pembatalan, dan perbandingan periode.
8. Jangan menggunakan order-level revenue dan line-level revenue sebagai dua sumber pendapatan yang dijumlahkan.
9. Laba dan margin per layanan **tidak boleh ditampilkan** sampai model biaya langsung dan alokasi biaya bersama valid serta disetujui Owner.

### 1.4 A7 Periodic Summaries — Final
1. Ringkasan harian, mingguan, dan bulanan dibuat otomatis.
2. Periode khusus dibuat manual/on-demand.
3. Snapshot menyimpan periode laporan, waktu pembuatan, sumber data, metadata run, dan indikator kualitas data.
4. Riwayat run dan status pembuatan harus tersedia.
5. Scheduler dan queue harus idempotent.
6. Notifikasi in-app sebagai kanal awal.
7. Data incomplete, unreconciled, dan OP-01/OP-02 pending harus terlihat jelas.
8. Snapshot historis tidak boleh diam-diam berubah ketika sumber data berubah; regenerasi dan versi snapshot harus didefinisikan.

## 2. Kontrak A3 — Alerts

### 2.1 Tujuan dan Batas
A3 menyediakan pusat peringatan operasional/finansial in-app yang membantu Owner/Admin melihat kondisi yang memerlukan perhatian. A3 **bukan** engine koreksi otomatis, bukan pengubah saldo/transaksi, dan bukan kanal eksternal pada tahap awal.

### 2.2 Trigger Tahap Awal

| Rule key | Kategori | Prioritas default | Sumber data aktual | Kondisi trigger | State/kondisi bermakna | Link sumber | Catatan dedup |
|---|---|---|---|---|---|---|---|
| `budget.near_limit` | Budget | Medium | `finance_budgets`, actual dari `pengeluaran` valid via `FinanceBudgetService` | `usage_percent >= warning_threshold_percent && usage_percent < 100` | `near_limit` | budget detail / P3 expenses | `rule+budget_id+period+state`; perubahan persen dalam state yang sama tidak membuat alert baru |
| `budget.over_limit` | Budget | High | sama | `usage_percent >= 100` | `over_limit` | budget detail / P3 expenses | transisi `near_limit -> over_limit` membuat episode/alert baru sesuai lifecycle; tidak duplikat saat tetap `over_limit` |
| `refund.approved_unpaid` | Refund | High | `finance_refund_records` status `approved_unpaid`, refund source | Ada kewajiban refund approved belum dibayar | `approved_unpaid` | refund detail / P3 revenue | `rule+refund_id+state`; **tidak boleh ada duplikasi alert** untuk refund unpaid yang sama selama kondisi masih sama |
| `reconciliation.open` | Reconciliation | Medium | `finance_reconciliations` status `open/investigated` dan `difference_amount == 0` | Rekonsiliasi masih terbuka tanpa selisih nilai yang belum terselesaikan | `open_no_difference` | reconciliation detail / P3 cash flow | `rule+reconciliation_id+state`; dibedakan dari unresolved difference |
| `reconciliation.unresolved_difference` | Reconciliation | High | `finance_reconciliations` `difference_amount != 0` dan belum resolved sesuai kontrak P4 | Rekonsiliasi memiliki selisih yang belum terselesaikan | `unresolved_difference` | reconciliation detail / P3 cash flow | `rule+reconciliation_id+state`; transisi open->diff atau diff amount bucket bermakna mengikuti policy; perubahan kecil yang tidak mengubah state tidak membuat alert baru |
| `data.incomplete_or_unreconciled` | Data Quality | Medium/High | `P3FinanceReportService::dataQualityAlerts()` sources: OP pending, `pesanan` selesai tanpa `completed_at`, `payment_reconciliations.status != seimbang` | Indikator incomplete/unreconciled aktif | `indicator_active` per `indicator_key` | menu P3 terkait + drilldown sumber | `rule+indicator_key+scope+period+state`; setiap indikator dibedakan, tidak digabung buta |
| `expense_approval.action_required` | Expense Approval | High | `finance_expense_approvals` status `pending` atau `revision_requested` | Pengajuan membutuhkan tindakan sesuai status P4 | `pending_owner_decision` atau `revision_requested` | expense approval detail / expense | `rule+approval_id+state`; transisi pending->revision_requested atau sebaliknya adalah transisi bermakna |

**Catatan konsistensi:**
- Trigger "Rekonsiliasi terbuka atau memiliki selisih" dari keputusan Owner dipenuhi oleh dua rule key yang **dibedakan**: `reconciliation.open` dan `reconciliation.unresolved_difference`.
- Alert refund unpaid tidak boleh duplikat: evaluator harus upsert/idempotent pada dedup key yang sama.
- Alert A3 adalah domain notifikasi P5; ia tidak mengubah atau menggantikan event/audit P4.

### 2.3 Lifecycle Alert — Identitas Alert/Episode dan Read State

**Keputusan desain (eksplisit): Model A — setiap episode adalah alert record tersendiri.**

- Satu **alert record** (`finance_alerts.id`) mewakili **satu episode** kondisi bermakna.
- Transisi kondisi bermakna membuat **alert record baru** (episode baru), bukan menimpa episode lama.
- Episode lama mempertahankan status kondisi, riwayat event, dan read state-nya sendiri.
- Hubungan antar-episode disimpan dengan `episode_group_key` (stabil untuk rule+entity+period/scope) dan `previous_alert_id` (nullable, menunjuk episode sebelumnya dalam grup yang sama). `root_alert_id` opsional untuk query.

**Prinsip:** status kondisi alert adalah **global per episode** (melekat pada alert record), sedangkan status baca adalah **per user per episode**. Membaca alert tidak mengubah status kondisi global.

#### A. Status Kondisi Global (per Episode)

| Status kondisi | Makna | Masuk dari | Keluar ke | Aturan |
|---|---|---|---|---|
| `active` | Kondisi sumber masih berlaku dan membutuhkan perhatian | new detection, reopened episode | `acknowledged`, `resolved`, `dismissed` | Default saat episode terdeteksi |
| `acknowledged` | User berwenang sadar dan sedang memantau; kondisi sumber masih bisa berlaku | `active` | `resolved`, `active` (jika policy reopen diperlukan) | Tidak mengubah transaksi/saldo; diaudit |
| `resolved` | Kondisi sumber untuk episode ini tidak lagi berlaku | `active`, `acknowledged` | - (episode resolved tidak diaktifkan lagi; kondisi baru membuat episode baru) | Diset otomatis oleh evaluator read-only saat kondisi hilang; resolve manual jika diizinkan harus diaudit dan tidak mengubah data sumber |
| `dismissed` | Disembunyikan untuk konteks tertentu sesuai policy | `active`, `acknowledged` | - (perubahan kondisi bermakna membuat episode baru) | Hanya untuk alert non-kritis yang diizinkan; dismissal diaudit; tidak boleh menyembunyikan selisih finansial kritis tanpa jejak |

#### B. Status Baca Per User (Wajib Terpisah, per Episode)

- `finance_alert_reads` adalah **komponen wajib**.
- Minimal field: `alert_id`, `user_id`, `read_at`, `read_channel` (in-app), `created_at`.
- **Unique constraint:** `(alert_id, user_id)` — cukup karena setiap episode adalah alert record tersendiri.
- `unread` dihitung per user: alert visible untuk user dan belum punya read record untuk `alert_id` tersebut.
- **Membaca alert tidak menyelesaikan kondisi alert.** Aksi read hanya menulis read state per user.
- **Admin membaca episode lama tidak mengubah status baca Owner.** Read state Owner dan Admin independen.
- **Episode baru kembali unread bagi setiap user yang berhak**, meskipun episode lama dalam grup yang sama sudah dibaca.
- Riwayat baca episode lama tetap tersimpan.

#### C. Aturan Lifecycle/Episode
- Evaluator read-only hanya membaca sumber; tidak menulis transaksi finansial. Ia boleh menulis tabel domain alert P5 (alert/event/read model), bukan domain finansial P2-P4.
- Kondisi bermakna sama pada episode aktif: tidak membuat alert record baru; hanya update metadata nilai aktual terbaru.
- Transisi kondisi bermakna: episode aktif saat ini di-resolve/closed sesuai aturan, lalu dibuat **alert record baru** dengan `episode_group_key` sama dan `previous_alert_id` menunjuk episode sebelumnya.
- Penyelesaian alert tidak menyelesaikan sumber masalah. Sumber tetap diselesaikan melalui alur sah.

#### D. Contoh Transisi Kondisi/Episode

Contoh budget usage (rule sama, budget sama, period sama):

| Waktu | Usage aktual | Kondisi bermakna | Aksi sistem | Episode/Alert | Status kondisi | Read state |
|---|---:|---|---|---|---|---|
| T1 | 75% | Normal | Tidak ada alert | - | - | - |
| T2 | 82% | `near_limit` | Buat episode baru `A1` | `A1` (`group=G1`) | `active` | Owner unread, Admin unread |
| T3 | 84% | tetap `near_limit` | Tidak buat episode baru; update metadata nilai aktual `A1` | `A1` | `active` | Tetap sesuai read state masing-masing user |
| T4 | 101% | `over_limit` | Resolve/close `A1` karena transisi bermakna; buat episode baru `A2` (`previous_alert_id=A1`) | `A2` | `active` | `A2` unread untuk Owner & Admin yang berhak; read state `A1` tetap tersimpan |
| T5 | 70% | Normal | Resolve `A2` | `A2` | `resolved` | Riwayat read `A1`,`A2` tetap ada |
| T6 | 85% | `near_limit` (reopened) | Buat episode baru `A3` (`previous_alert_id=A2`) | `A3` | `active` | `A3` unread baru bagi setiap user yang berhak; Admin baca `A1`/`A2` tidak mengubah unread Owner pada `A3` |

**Catatan:** Transisi turun (mis. over -> near) harus didefinisikan eksplisit per rule saat implementasi; P5.0 tidak mengasumsikan otomatis selain prinsip "transisi bermakna saja".

### 2.4 Dedup, Idempotency, dan Retry

- **Identitas episode:** Model A — setiap episode adalah alert record tersendiri (`alert_id` baru).
- **Episode group key:** `rule_key + entity_type + entity_id + period_key` (atau scope setara) mengelompokkan episode terkait.
- **Dedup key aktif:** `episode_group_key + condition_state` untuk episode yang masih `active/acknowledged` sesuai policy. Jika kondisi bermakna sama, evaluator tidak membuat alert record baru.
- **Condition signature:** hash deterministik dari **state/kondisi bermakna**, bukan setiap nilai aktual. Contoh: `{"state":"near_limit","threshold":80,"period":"2026-12"}`. **Jangan** memasukkan `usage_percent` mentah yang berubah kecil tanpa mengubah state.
- **Metadata nilai aktual:** simpan nilai aktual terbaru (mis. `current_usage_percent`, `current_difference_amount`, `current_status`, `observed_at`) pada metadata episode aktif; pembaruan metadata ini **tidak** membuat alert baru selama condition state tidak berubah.
- **Episode baru:** dibuat hanya saat transisi kondisi bermakna (Normal->Near, Near->Over, Over->Resolved, Resolved->Reopened, Pending->Revision Requested, dll.). Episode baru = alert record baru dengan `alert_id` baru, `previous_alert_id` terisi, read state per user baru (unread).
- **Idempotency evaluator:** menjalankan evaluator berulang tidak membuat duplikat episode aktif untuk dedup key aktif yang sama. Gunakan unique constraint/guard pada episode aktif per `episode_group_key + condition_state` (atau mekanisme setara yang atomik).
- **Retry:** job evaluator/scheduler boleh retry; penulisan alert/event/read model harus upsert-safe. Failure tidak boleh menyebabkan partial duplicate. Gunakan transaksi DB pendek.
- **Cooldown:** tahap awal default tanpa cooldown agresif; dedup by condition state sudah cukup. Cooldown dapat ditambah untuk rule noisy di fase berikutnya (Pending decision).

### 2.5 Recipient, Visibility, dan Action Responsibility

Pisahkan tiga konsep:

| Konsep | Makna | Mekanisme |
|---|---|---|
| **Visibility permission** | Siapa boleh melihat alert | Permission `bi.finance.alerts.view` + A8 |
| **Intended recipient / action owner** | Siapa yang seharusnya bertindak | Metadata rule/episode: `action_owner_role`, `action_owner_user_id` (opsional), `action_scope`; tidak memberi permission baru otomatis |
| **Action permission** | Siapa boleh melakukan aksi global | Permission granular: `acknowledge`, `dismiss`, `configure` |

**Contoh expense approval (selaras P4, tanpa mengubah permission P4):**

| Status approval P4 | Intended recipient / action owner | Visibility | Catatan |
|---|---|---|---|
| `pending` | Owner sebagai pengambil keputusan | Owner dan Admin dapat melihat sesuai A8 | Admin tetap punya hak lihat, tetapi **bukan otomatis penerima tindakan finansial** dan tidak otomatis mendapat permission approve/reject P4 |
| `revision_requested` | Pengaju/reviewer yang harus melakukan revisi sesuai alur P4 | Owner, Admin sesuai A8; pengaju sesuai akses P4 yang sudah ada | Alert P5 tidak mengubah siapa yang boleh edit/submit ulang di P4; hanya mengarahkan perhatian |

**Aturan:**
- Recipient/action owner adalah metadata routing in-app; tidak mengubah permission P4/P2/P3 yang sudah berjalan.
- Admin dapat melihat alert finansial sesuai A8, tetapi aksi finansial tetap mengikuti permission granular dan alur domain asal.
- Intended recipient tidak boleh dijadikan bypass permission.

### 2.6 Permission, Visibilitas, dan Audit

| Aksi | Permission usulan | Owner | Admin | Karyawan/Kurir |
|---|---|---:|---:|---:|
| Lihat alert center/detail | `bi.finance.alerts.view` | Ya | Ya (A8 view) | Tidak |
| Tandai read (per user) | `bi.finance.alerts.view` | Ya (untuk dirinya) | Ya (untuk dirinya) | Tidak |
| Acknowledge alert | `bi.finance.alerts.acknowledge` | Ya | Tidak default; hanya jika diberi granular eksplisit | Tidak |
| Dismiss alert terbatas | `bi.finance.alerts.dismiss` | Ya | Tidak default; hanya jika diberi granular eksplisit | Tidak |
| Ubah konfigurasi rule/threshold | `bi.finance.alerts.configure` | Ya | Tidak | Tidak |
| Lihat riwayat/config audit | `bi.audit.view` + `bi.finance.alerts.view` | Ya | Sesuai grant | Tidak |

**A8:** Admin dapat melihat alert finansial/BI yang setara laporan keuangan, tetapi tidak otomatis mendapat aksi konfigurasi/eskalasi/ack/dismiss.

**Audit wajib:** perubahan rule/config, dismiss/acknowledge manual, resolve manual (jika diizinkan), perubahan prioritas/threshold, regenerate summary terkait P5. Audit memakai `bi_audit_trails` dengan `entity_type` sesuai domain (`finance_alert_rule`, `finance_alert`, `finance_summary_snapshot`, dll.).

### 2.7 UI/Navigasi Usulan
- Menu baru P5: `Pusat Alert` di bawah grup BI/Keuangan, route UI `/bi/v2/finance/alerts`.
- Badge jumlah `active/unread` dihitung **per user**.
- List filter: kategori, prioritas, status kondisi, status baca (saya), periode, rule, entity type.
- Detail alert: ringkasan kondisi, nilai aktual terbaru, timestamp deteksi, riwayat transisi, intended recipient/action owner, riwayat, link sumber (`/bi/v2/finance/...`, order/refund/reconciliation/approval).
- Aksi: mark read (per user), acknowledge, dismiss, buka sumber, filter. Config hanya Owner/permission.

### 2.8 Di Luar Tahap Awal (Pending)
| Item | Status | Keputusan tambahan dibutuhkan |
|---|---|---|
| Saldo kas rendah | Pending | Threshold nominal/persen per akun atau total; horizon; cooldown; prioritas. |
| Pengeluaran tidak biasa | Pending | Definisi “tidak biasa”: >X% dari rata-rata kategori, nominal absolut, z-score, atau rule manual. |
| Target tertinggal | Pending | Definisi pace: harian/mingguan/bulanan, toleransi, cutoff periode. |
| Email/Telegram/WhatsApp | Pending | Kanal, kredensial, opt-in, template, rate limit, audit delivery. |

## 3. Kontrak A6 — Service Performance

### 3.1 Tujuan dan Batas
A6 memberikan analisis performa layanan yang konsisten dengan semantik keuangan P2/P3. A6 tidak boleh membuat sumber pendapatan baru yang bertentangan dengan revenue recognition order-level.

### 3.2 Metrik Tahap Awal

| Metrik | Ditampilkan | Sumber | Catatan |
|---|---|---|---|
| Jumlah pesanan per layanan | Ya | `detail_pesanan` + `pesanan` selesai/valid | Distinct order count per layanan dalam periode atribusi. |
| Pendapatan layanan | Ya | Alokasi proporsional dari revenue recognition order-level | Lihat §3.3; bukan line raw vs order revenue dijumlahkan. |
| Tren permintaan | Ya | Agregasi periodik jumlah/volume/pendapatan | Period compare. |
| AOV | Ya | `allocated_service_revenue / distinct_orders_with_service` | **Definisi AOV:** `Rata-rata pendapatan teratribusi per pesanan yang mengandung layanan tersebut`. |
| Pembatalan | Ya | `pesanan.status_pesanan='dibatalkan'` | Pesanan batal dihitung terpisah; tidak masuk revenue diakui normal. |
| Void | Ya, terpisah | `pesanan.void_at IS NOT NULL` / aturan void P1-P2 | Void bukan kinerja operasional normal; tidak dijumlahkan ke pembatalan biasa tanpa label. |
| Perbandingan periode | Ya | `BiPeriodService` current vs previous | Gunakan window sama. |
| Volume kg | Ya, terpisah | `detail_pesanan.jumlah` dimana `satuan` dinormalisasi ke kg | Satuan non-kg ditampilkan terpisah, tidak dijumlahkan ke kg. |
| Laba/margin per layanan | **Tidak** | - | Diblokir sampai biaya langsung/alokasi biaya bersama valid dan disetujui Owner. |

### 3.3 Formula Atribusi Pendapatan Layanan dan Rekonsiliasi Adjustment

**Anchor kebenaran:** `RR_order` = recognized revenue P2/P3 untuk order (nilai yang sama dengan P&L/P3 untuk kontrak/period yang berlaku). `RR_order` adalah anchor rekonsiliasi. A6 tidak membuat sumber revenue baru dan tidak boleh double-count adjustment.

#### A. Komponen dan Hubungan

| Komponen | Definisi | Bagian dari `RR_order`? | Boleh dialokasikan ke layanan? | Perlakuan |
|---|---|---:|---:|---|
| `RR_order` | Recognized revenue order menurut P2/P3 | Anchor | Hanya bagian yang eligible | Wajib dapat direkonsiliasi |
| `R_allocatable` | Bagian `RR_order` yang memiliki basis atribusi layanan valid dan eligible | Ya | Ya | Dialokasikan proporsional ke `A_i` |
| `R_excluded_dq` | Bagian `RR_order` yang **tidak eligible** dialokasikan ke layanan karena basis layanan invalid/data quality (detail hilang, `T_netto<=0`, dsb.) | Ya | Tidak | Exclude dari service allocation; laporkan data-quality issue |
| `R_unallocated_adj` | Bagian `RR_order` yang terdampak adjustment tetapi **tidak memiliki dasar atribusi layanan valid** yang dapat dibuktikan secara deterministik | Ya | Tidak | Exclude dari service allocation; laporkan sebagai `unallocated_adjustment`; **tidak disebar proporsional** |
| `Adj_disclosure` | Angka disclosure adjustment untuk informasi/audit | Tidak selalu | Tidak | **Bukan add-back** ke `RR_order`; tidak boleh membuat total melebihi/berbeda dari `RR_order` tanpa dasar P2 |

**Aturan wajib:**
- Jangan mengasumsikan seluruh `RR_order` otomatis eligible untuk dialokasikan ke layanan jika ada adjustment tanpa dasar atribusi valid.
- Adjustment yang sudah tercermin dalam `RR_order` P2/P3 **tidak ditambahkan kembali**.
- Adjustment tanpa dasar atribusi valid **tidak disebarkan secara proporsional** ke layanan.
- Total komponen yang merupakan bagian `RR_order` harus direkonsiliasi **sama persis** dengan `RR_order`.
- Angka disclosure (jika ada) harus diberi label jelas sebagai disclosure, bukan komponen penjumlahan `RR_order`.
- Jangan mengarang struktur data, tanda, atau asumsi pemisahan adjustment. Jika kontrak P2 dan struktur aktual `finance_revenue_recognitions`/`finance_adjustments` belum cukup untuk menetapkan pemisahan deterministik `R_unallocated_adj` dari `R_allocatable`, maka **PD-P5-09 tetap Pending** dan implementasi atribusi adjustment harus **diblokir** sampai validasi tersedia.

#### B. Formula Rekonsiliasi (Eksplisit, Aritmetika Benar)

Untuk setiap order dalam scope A6:

1. `RR_order = R_allocatable + R_excluded_dq + R_unallocated_adj`
2. `Allocated_to_services = Σ A_i = R_allocatable`
3. `Recon_check = RR_order - (Allocated_to_services + R_excluded_dq + R_unallocated_adj) = 0`

Semua komponen pada persamaan (1)-(3) adalah **bagian dari `RR_order`**. Tidak ada add-back disclosure.

**Kelayakan alokasi layanan:**
- Pesanan selesai, revenue recognition terbentuk/posted, order tidak void.
- Detail layanan valid ada (`detail_pesanan` dengan `id_layanan`/nama layanan valid, `netto` numerik).
- `T_netto > 0`.
- Tidak ada bagian amount yang terdampak adjustment tanpa basis atribusi layanan valid yang belum dapat dipisahkan secara deterministik. Jika ada dan tidak dapat dipisahkan, order/amount terkait masuk `unallocated_adjustment`/data-quality dan **tidak dialokasikan paksa** (PD-P5-09).

#### C. Rumus Alokasi Layanan (untuk `R_allocatable`)

- `L_i` = `detail_pesanan.netto` baris layanan `i` valid.
- `T_netto` = Σ `L_i`.
- `A_i_raw = R_allocatable * (L_i / T_netto)`.
- Pembulatan deterministik: rupiah 2 desimal, `round_half_up`.
- `A_i = round_half_up(A_i_raw, 2)` untuk semua baris kecuali residual.
- Baris residual = `L_i` terbesar; tie-break `id_detail_pesanan` terkecil.
- `A_residual = R_allocatable - Σ A_i_non_residual`.
- Validasi: `Σ A_i = R_allocatable`.

#### D. Contoh Numerik Terverifikasi

**Contoh D1 — tanpa adjustment unallocated, ada data-quality exclusion:**

| Komponen | Nilai | Keterangan |
|---|---:|---|
| `RR_order` | 100.000 | Anchor P2/P3 |
| `R_unallocated_adj` | 0 | Tidak ada adjustment unallocated teridentifikasi |
| `R_excluded_dq` | 10.000 | Bagian RR_order yang tidak punya basis layanan valid |
| `R_allocatable` | 90.000 | `100.000 - 0 - 10.000` |

Alokasi `R_allocatable=90.000`:

| Baris | Netto (`L_i`) | A_raw | A_i final |
|---|---:|---:|---:|
| D1 | 60.000 | 54.000,00 | 54.000,00 |
| D2 | 40.000 | 36.000,00 | 36.000,00 |
| **Total** | 100.000 | 90.000,00 | **90.000,00** |

**Verifikasi:** `Allocated_to_services (90.000) + R_excluded_dq (10.000) + R_unallocated_adj (0) = 100.000 = RR_order`. Benar.

**Contoh D2 — adjustment unallocated dapat dipisahkan secara deterministik (hanya berlaku jika P2/data aktual mendukung; jika tidak, PD-P5-09):**

| Komponen | Nilai | Keterangan |
|---|---:|---|
| `RR_order` | 95.000 | Anchor P2/P3 final; adjustment sudah tercermin di RR_order |
| `R_unallocated_adj` | 5.000 | Bagian RR_order yang terdampak adjustment tanpa basis atribusi layanan valid; **bukan add-back** |
| `R_excluded_dq` | 0 | Tidak ada exclusion data-quality lain |
| `R_allocatable` | 90.000 | `95.000 - 0 - 5.000` |

Alokasi `R_allocatable=90.000`:

| Baris | Netto (`L_i`) | A_raw | A_i final |
|---|---:|---:|---:|
| D1 | 60.000 | 54.000,00 | 54.000,00 |
| D2 | 40.000 | 36.000,00 | 36.000,00 |
| **Total** | 100.000 | 90.000,00 | **90.000,00** |

**Verifikasi:** `Allocated_to_services (90.000) + R_excluded_dq (0) + R_unallocated_adj (5.000) = 95.000 = RR_order`. Benar.

**Catatan wajib PD-P5-09:** Contoh D2 hanya valid bila kontrak P2 dan struktur aktual `finance_revenue_recognitions`/`finance_adjustments` dapat membuktikan pemisahan `R_unallocated_adj` secara deterministik. Jika tidak dapat dibuktikan, amount terkait **tidak dialokasikan paksa** dan implementasi atribusi adjustment diblokir sampai validasi tersedia.

#### E. Contoh Pembulatan/Residual

| Baris | Layanan | Netto (`L_i`) | A_raw (R_allocatable=100.000) | A_i dibulatkan | Keterangan |
|---|---|---:|---:|---:|---|
| D1 | Cuci Setrika | 33.333,33 | 33.333,33 | 33.333,33 | non-residual |
| D2 | Cuci Kering | 33.333,33 | 33.333,33 | 33.333,33 | non-residual |
| D3 | Setrika | 33.333,34 | 33.333,34 | 33.333,34 | residual (netto terbesar/tie-break) |
| **Total** | | **100.000,00** | **100.000,00** | **100.000,00** | sama dengan R_allocatable |

Contoh residual karena pembulatan:

| Baris | Netto | A_raw (R_allocatable=10.000) | Pembulatan awal | Final |
|---|---:|---:|---:|---:|
| D1 | 1 | 3.333,333... | 3.333,33 | 3.333,33 |
| D2 | 1 | 3.333,333... | 3.333,33 | 3.333,33 |
| D3 | 1 | 3.333,333... | 3.333,33 | 3.333,34 (residual) |
| Total | 3 | 10.000,00 | 9.999,99 | 10.000,00 |

### 3.4 Aturan Periode, Pembatalan/Void, dan Normalisasi Satuan

**Periode atribusi:**
- Atribusi pendapatan layanan mengikuti periode recognized revenue yang sama dengan kontrak P2/P3/P&L, bukan tanggal order dibuat kecuali kontrak P2 menyatakan demikian.
- Perbandingan periode memakai window yang sama dari `BiPeriodService`.

**Pembatalan/void:**
- `dibatalkan`: dihitung dalam metrik pembatalan; tidak masuk pendapatan diakui normal.
- `void`: dihitung terpisah sebagai void; tidak dicampur dengan pembatalan biasa tanpa label. Void mengikuti kontrak P1-P2; tidak menjadi revenue layanan normal.
- Periode pembatalan/void harus jelas: gunakan timestamp/event yang relevan (`cancelled_at`/status transition/`void_at` sesuai data aktual) dan dokumentasikan di metadata; jika timestamp belum konsisten, tandai sebagai data-quality limitation (Pending per data aktual).

**Normalisasi satuan:**
- Volume kg hanya dijumlahkan dari baris dengan satuan yang dinormalisasi ke kilogram (`kg`, `kilogram`, varian yang didefinisikan secara eksplisit saat implementasi).
- Satuan lain (`pcs`, `load`, `m`, dll.) masuk `non_kg_volume` per grup satuan; **tidak dikonversi ke kg** tanpa aturan konversi resmi.
- Baris dengan satuan kosong/ambigu ditandai `unit_unmapped` dan masuk data-quality issue, bukan dipaksa ke kg.

### 3.5 Penanganan Data Tidak Lengkap A6
- Order selesai tanpa revenue recognition: tandai `missing_revenue_recognition`, exclude dari pendapatan layanan, tampilkan count di data quality.
- Order tanpa detail layanan valid: tandai `missing_service_detail`, exclude.
- `T_netto <= 0`: tandai `invalid_netto_basis`, exclude.
- Adjustment tanpa dasar atribusi layanan valid: tandai `unallocated_adjustment`, exclude dari A_i, tampilkan terpisah.
- Satuan tidak dapat dinormalisasi: tandai `unit_unmapped`, masukkan ke non-kg/unmapped bucket sesuai aturan.
- Void/dibatalkan: pisahkan bucket; tidak masuk revenue diakui normal.

### 3.6 UI/Navigasi Usulan
- Menu: `Performa Layanan` di `/bi/v2/finance/service-performance`.
- Filter: periode, layanan, satuan, status pembatalan/void.
- Tabel: layanan, jumlah pesanan, pendapatan dialokasikan, AOV (definisi ditampilkan), volume kg, volume non-kg, pembatalan, void, tren delta.
- Banner: “Laba per layanan belum tersedia sampai model biaya langsung/alokasi biaya bersama valid dan disetujui Owner.”
- Panel data quality: `missing_revenue_recognition`, `missing_service_detail`, `invalid_netto_basis`, `unallocated_adjustment`, `unit_unmapped`.
- Drilldown: order/line contributing to service metric.

## 4. Kontrak A7 — Periodic Summaries

### 4.1 Jenis Ringkasan dan Penerima

| Jenis | Pembuatan | Trigger | Catatan |
|---|---|---|---|
| Harian | Otomatis | Scheduler harian | Window hari bisnis Asia/Jakarta sebelumnya/sesuai config. |
| Mingguan | Otomatis | Scheduler mingguan | Window minggu ISO/bisnis; harus konsisten dengan BiPeriodService. |
| Bulanan | Otomatis | Scheduler bulanan | Window bulan kalender. |
| Khusus | Manual/on-demand | User berwenang request | Periode custom; tetap snapshot, bukan live mutable view. |

**Jadwal dan penerima:**
- Waktu scheduler exact dan recipient list **masih Pending** sampai diputuskan Owner.
- Usulan waktu di bawah ini adalah **proposal, bukan keputusan final**.
- Penerima notifikasi in-app awal diusulkan: Owner; Admin hanya jika diberi akses view summary sesuai A8 dan kebijakan penerima disetujui. Keputusan final penerima masih Pending.

| Ringkasan | Usulan waktu (proposal) | Usulan penerima (proposal) | Status |
|---|---|---|---|
| Harian | 01:15 Asia/Jakarta | Owner | Pending keputusan Owner |
| Mingguan | Senin 01:30 Asia/Jakarta | Owner | Pending keputusan Owner |
| Bulanan | Hari ke-1 02:00 Asia/Jakarta | Owner | Pending keputusan Owner |
| Khusus | On-demand | Peminta + Owner sesuai policy | Pending keputusan Owner |

### 4.2 Snapshot, Versi, dan Immutability

Snapshot historis tidak boleh berubah diam-diam saat sumber data berubah.

**Pemisahan identitas:**
- **Logical window identity** (identitas run/logical window): `summary_type + period_start + period_end + timezone + schema_version + source_version`. Ini mengidentifikasi window laporan yang sama.
- **`snapshot_version`**: versi snapshot dalam logical window yang sama. Ini **berbeda** dari `schema_version` dan `source_version`.
- **`schema_version`**: versi kontrak schema/payload snapshot P5.
- **`source_version`**: versi kontrak logika/kalkulasi sumber.
- **`trigger_type`**: metadata aktual (`scheduled`, `catch_up`, `manual_generate`, `regenerate`), bukan bagian logical window identity.

**Kebijakan:**
- Run biasa (scheduler/retry/catch-up/manual-generate biasa) dideduplikasi berdasarkan logical window identity.
- Setiap snapshot immutable berisi payload JSON ter-normalisasi, checksum/hash payload, `snapshot_version`, `schema_version`, `source_version`, source refs, generated_at, generated_by/system, period, data quality flags.
- Snapshot lama tetap dapat dibaca apa adanya.
- Regenerasi manual adalah **controlled versioning**, bukan run biasa: menghasilkan snapshot baru dengan `snapshot_version = previous_snapshot_version + 1` dan `supersedes_snapshot_id` menunjuk snapshot sebelumnya; tidak overwrite silent.
- Regenerasi manual harus menyimpan alasan, actor, waktu, permission check, audit trail, dan referensi snapshot lama.
- UI menampilkan snapshot current/latest untuk logical window sebagai default, tetapi riwayat versi tetap tersedia.

### 4.3 Status Run dan Lifecycle

| Run status | Makna |
|---|---|
| `queued` | Diterima, menunggu worker/scheduler. |
| `running` | Sedang mengumpulkan data. |
| `completed` | Snapshot tersimpan sukses. |
| `completed_with_warnings` | Sukses, tapi ada incomplete/unreconciled/OP pending/data quality issue. |
| `failed` | Gagal; error tercatat; retry boleh sesuai policy. |
| `cancelled` | Dibatalkan manual/sistem sebelum selesai. |

**Identitas logical summary window (canonical):** `summary_type + period_start + period_end + timezone + schema_version + source_version`.

- **Logical window identity** = window laporan yang sama; ini adalah dasar dedup.
- **`trigger_type` adalah metadata aktual**, bukan bagian canonical identity. Nilai contoh: `scheduled`, `catch_up`, `manual_generate`, `regenerate`.
- **`schema_version`** = versi kontrak schema/payload snapshot P5.
- **`source_version`** = versi kontrak logika sumber/kalkulasi (P3/A1-A5/A6 dan aturan summary).

**Aturan dedup run biasa vs controlled versioning:**
- **Run biasa** = `scheduled`, `catch_up`, `manual_generate` biasa. Run biasa dideduplikasi berdasarkan logical window identity.
- Jika snapshot current untuk logical window identity sudah ada, run biasa mengembalikan snapshot/run existing; **tidak** membuat snapshot baru.
- `scheduled` dan `catch_up` untuk logical window yang sama resolve ke identity yang sama (beda `trigger_type` metadata saja).
- **Regenerate** = controlled versioning action, bukan run biasa. Memerlukan permission `bi.finance.summaries.manage`, alasan wajib, audit trail. Regenerate membuat snapshot baru dengan `snapshot_version = previous_snapshot_version + 1` dan `supersedes_snapshot_id` menunjuk snapshot current sebelumnya. Regenerate **tidak** menimpa snapshot lama.
- Retry/catch-up yang berjalan bersamaan dengan regenerate tidak boleh membuat snapshot duplikat atau menimpa `snapshot_version`: dedup run biasa mengacu pada logical window identity + current snapshot; regenerate membuat `snapshot_version` baru hanya melalui jalur eksplisit yang diaudit dan dikunci transaksi.

### 4.4 Konten Snapshot Minimum
- Period: type, start, end, timezone, label.
- Generation: run_id, snapshot_id, `snapshot_version`, generated_at, actor/system, `trigger_type`.
- Contract versions: `schema_version`, `source_version` (bagian dari canonical logical window identity; `trigger_type` adalah metadata).
- Source: service versions/contracts, query window, included modules (P3, A1-A5, A6 if available).
- KPI summary: pendapatan jasa, refund dibayar, pendapatan bersih, beban usaha, laba bersih, saldo kas, piutang, kewajiban DP/refund.
- Control summary: budget alerts, target achievement, reconciliation open/diff, expense approvals pending.
- Data quality: incomplete, unreconciled, OP-01/OP-02 pending, missing refs, counts, drilldown refs.
- Links: ke menu P3/P4/P5 terkait.

### 4.5 Scheduler, Queue, Retry, Missed-Run, dan Controlled Versioning

**A. Identitas dan Versi**
- **Logical window identity:** `summary_type + period_start + period_end + timezone + schema_version + source_version`.
- **`trigger_type` metadata:** `scheduled`, `catch_up`, `manual_generate`, `regenerate` — bukan bagian logical window identity.
- **`snapshot_version`**: versi snapshot dalam logical window yang sama; berbeda dari `schema_version` dan `source_version`.

**B. Aturan Unique/Guard Konseptual (run & snapshot)**
- **Tabel `finance_summary_runs`:** menyimpan setiap eksekusi (queued/running/completed/failed/cancelled). Run biasa (`scheduled/catch_up/manual_generate`) harus melakukan guard dedup sebelum membuat snapshot baru: "apakah sudah ada snapshot current untuk logical window identity?" Jika ya, run tidak membuat snapshot baru; ia dapat dicatat sebagai no-op/deduped-return-existing sesuai implementasi, tetapi tidak menghasilkan snapshot duplikat.
- **Tabel `finance_summary_snapshots`:** menyimpan snapshot immutable. Untuk satu logical window identity, boleh ada banyak `snapshot_version` (v1, v2, ...) hanya melalui controlled regenerate. Namun hanya **satu snapshot current** yang aktif sebagai hasil terbaru logical window tersebut.
- **Current snapshot guarantee:** sistem harus menjamin hanya satu snapshot current per logical window identity. Mekanisme konseptual yang diterima saat implementasi: (1) unique partial/index/constraint pada logical window identity untuk baris `is_current=true`, atau (2) pointer current di tabel run/window state dengan transaksi atomik. Pilihan implementasi final harus menjaga invariant yang sama: satu current, snapshot lama immutable.
- **Unique/guard run biasa:** run biasa tidak boleh membuat snapshot jika current snapshot untuk logical window identity sudah ada. Guard harus atomik (transaksi/lock) untuk mencegah race antara scheduler/retry/catch-up paralel.
- **Regenerate:** tidak memakai jalur "return existing". Regenerate membuat snapshot baru `snapshot_version = previous_snapshot_version + 1`, `supersedes_snapshot_id = previous_current_snapshot_id`, set snapshot baru sebagai current, dan menandai snapshot lama bukan current. Semua langkah dalam transaksi atomik + audit.

**C. Scheduler/Retry/Catch-up**
- Queue pakai koneksi existing (`database`), job idempotent, `withoutOverlapping`/lock untuk window scheduler.
- Scheduler normal (`scheduled`) dan catch-up (`catch_up`) resolve ke logical window identity yang sama.
- Retry transient failure max N kali dengan backoff; tidak mengubah logical window identity.
- Missed-run: deteksi window tanpa snapshot sukses current dalam kebijakan catch-up; catch-up memakai metadata `trigger_type='catch_up'` tapi dedup ke identity yang sama; window di luar kebijakan ditandai `missed`/skipped dengan alasan/audit.
- Retry/catch-up yang berjalan bersamaan dengan regenerate: jika regenerate commit lebih dulu, run biasa melihat current snapshot baru dan return existing; jika run biasa memegang lock/guard dulu, regenerate menunggu/berjalan sesuai transaksi dan menghasilkan v+1 secara eksplisit. Tidak boleh ada overwrite atau duplikat v3 tidak sah.

**D. Regenerate (Controlled Versioning)**
- Permission: `bi.finance.summaries.manage`.
- Wajib: alasan, actor, waktu, audit trail, referensi snapshot lama.
- Hasil: snapshot baru `snapshot_version` bertambah, `supersedes_snapshot_id` terisi, snapshot lama tetap immutable.
- Regenerate eksplisit berikutnya baru boleh menghasilkan versi berikutnya.

### 4.6 Simulasi Idempotency A7

Logical window `W = daily + 2026-12-01 + 2026-12-01 + Asia/Jakarta + schema_version=v1 + source_version=v1`.

| Langkah | Aksi | Identity | Hasil |
|---|---|---|---|
| 1 | Scheduler normal | `W` | Membuat snapshot `v1` (current), `trigger_type=scheduled` |
| 2 | Retry job yang sama | `W` | Menemukan current `v1`, return existing; **tidak** membuat snapshot baru |
| 3 | Catch-up mendeteksi window sama | `W` | `trigger_type=catch_up` metadata, tetapi resolve ke `W`; return existing `v1`; **tidak** membuat duplikat |
| 4 | Manual-generate biasa untuk window sama | `W` | Return existing `v1`; **tidak** membuat duplikat |
| 5 | Owner regenerate dengan permission+alasan+audit | `W` | Controlled versioning: buat snapshot `v2`, `snapshot_version=2`, `supersedes_snapshot_id=v1`, `v2` menjadi current; `v1` tetap immutable |
| 6 | Retry/catch-up setelah regenerate | `W` | Menemukan current `v2`, return existing; **tidak** membuat `v3` |
| 7 | Regenerate eksplisit berikutnya (valid) | `W` | Buat snapshot `v3`, `supersedes_snapshot_id=v2`, `v3` current; `v1`,`v2` tetap immutable |

## 5. Arsitektur Bersama

### 5.1 Usulan Tabel/Relasi (Desain, belum dibuat)

| Tabel usulan | Tujuan | Relasi kunci | Catatan |
|---|---|---|---|
| `finance_alert_rules` | Konfigurasi rule/threshold/prioritas | created/updated by user | Tahap awal bisa seeded/default rules; config diaudit. |
| `finance_alerts` | Alert episode (Model A: 1 record = 1 episode) | rule_id, entity ref, period, `previous_alert_id` | Status kondisi global per episode; `episode_group_key`, `condition_state`, `condition_signature`, metadata nilai aktual terbaru. Episode baru = record baru. |
| `finance_alert_events` | Riwayat perubahan kondisi/aksi | alert_id, actor | transisi state, ack/dismiss/resolve/reopen/escalate, metadata. |
| `finance_alert_reads` (**wajib**) | Read state per user per episode | alert_id, user_id | Unique `(alert_id, user_id)` cukup karena setiap episode adalah alert record tersendiri; episode baru unread independen; riwayat baca episode lama tersimpan. |
| `finance_service_performance_allocations` (opsional/read model) | Hasil alokasi pendapatan per order-line | order_id, detail_id, revenue_recognition_id | Hanya jika perlu performa; harus rebuildable dan idempotent. |
| `finance_summary_runs` | Riwayat eksekusi ringkasan | actor/trigger | Status, error, timings, expected_window, `trigger_type` (metadata), `schema_version`, `source_version`, canonical logical window identity. |
| `finance_summary_snapshots` | Snapshot immutable | run_id, supersedes_snapshot_id | Payload JSON, checksum, `snapshot_version`, `schema_version`, `source_version`, `trigger_type` metadata, regenerate reason/audit ref, data quality. |
| `finance_summary_deliveries` (opsional) | Notifikasi in-app/delivery status | snapshot_id, user/role/channel | Tahap awal in-app saja; recipient final Pending. |

**Tabel existing yang dipakai ulang:** `finance_revenue_recognitions`, `finance_refund_records`, `finance_customer_advances`, `finance_adjustments`, `cash_ledger_entries`, `finance_budgets`, `finance_targets`, `finance_reconciliations`, `finance_expense_approvals`, `pengeluaran`, `pesanan`, `detail_pesanan`, `bi_audit_trails`, `payment_reconciliations`.

### 5.2 Model dan Service Reuse

| Komponen existing | Reuse di P5 |
|---|---|
| `P3FinanceReportService` | Sumber payload/summary P3 untuk A7; pola data quality alerts untuk A3. |
| `ProfitLossService`, `CashFlowService`, `ReceivableService` | KPI keuangan A3/A7. |
| `FinanceBudgetService`, `FinanceTargetService`, `FinanceReconciliationService`, `FinanceExpenseApprovalService` | Trigger dan summary A3/A7. |
| `RevenueRecognitionService` | Sumber `R_order` untuk A6; tidak diubah. |
| `BiAuditService`, `BiAccessService`, `BiClock`, `BiPeriodService`, `BiNumberService` | Audit, permission, waktu, periode, pembulatan. |
| `ReportDataset` RPT-07 | Referensi pola detail layanan; A6 baru harus tetap selaras dengan kontrak P2/P3 dan tidak reuse semantik lama secara buta. |

### 5.3 Kontrak API Usulan (belum dibuat)

Semua endpoint di bawah `/api/v2/finance/p5` atau namespace setara, auth sanctum, permission granular, response shape V2 `{success,message,data}`.

**Naming convention permission P5 (konsisten):** `bi.finance.alerts.view`, `bi.finance.alerts.acknowledge`, `bi.finance.alerts.dismiss`, `bi.finance.alerts.configure`, `bi.finance.summaries.view`, `bi.finance.summaries.manage`.

| Method | Endpoint | Permission | Tujuan |
|---|---|---|---|
| GET | `/alerts` | `bi.finance.alerts.view` | List alert dengan filter status kondisi/kategori/prioritas/periode/rule/read-state. |
| GET | `/alerts/{alert}` | `bi.finance.alerts.view` | Detail alert + riwayat + nilai aktual terbaru + link sumber. |
| POST | `/alerts/{alert}/read` | `bi.finance.alerts.view` | Mark read **per user** (idempotent); tidak mengubah status kondisi global. |
| POST | `/alerts/{alert}/acknowledge` | `bi.finance.alerts.acknowledge` | Acknowledge kondisi global dengan alasan; audit. |
| POST | `/alerts/{alert}/dismiss` | `bi.finance.alerts.dismiss` | Dismiss sesuai policy; audit. |
| GET | `/alerts/rules` | `bi.finance.alerts.view` | List rule/threshold. |
| PATCH | `/alerts/rules/{rule}` | `bi.finance.alerts.configure` | Ubah threshold/prioritas/enabled; audit. |
| GET | `/service-performance` | `bi.finance.reports.view` | Ringkasan performa layanan. |
| GET | `/service-performance/drilldown` | `bi.finance.reports.view` | Drilldown order/line layanan. |
| GET | `/summaries` | `bi.finance.summaries.view` | Riwayat snapshot/run (A8: Admin boleh lihat). |
| POST | `/summaries/generate` | `bi.finance.summaries.manage` | Manual/on-demand custom summary (Owner default; Admin tidak otomatis). |
| GET | `/summaries/{snapshot}` | `bi.finance.summaries.view` | Detail snapshot immutable (A8: Admin boleh lihat). |
| POST | `/summaries/{snapshot}/regenerate` | `bi.finance.summaries.manage` | Buat `snapshot_version` baru, bukan overwrite; audit. |

### 5.4 Kontrak Payload Minimum

**Alert list item:** `id, episode_group_key, previous_alert_id, rule_key, category, priority, condition_status, condition_state, title, message, entity_type, entity_id, period, detected_at, updated_at, condition_signature, current_values, action_owner, source_url, my_read_state, my_read_at`.

**Alert detail tambahan:** `episode_history, condition_history, events, intended_recipient, data_quality_flags, related_links`.

**Service performance row:** `service_id, service_name, unit_group, orders_count, allocated_revenue, aov, aov_definition, kg_volume, non_kg_volume, cancelled_orders, void_orders, previous_allocated_revenue, delta_percent, data_quality_flags`.

**Summary snapshot:** `snapshot_id, run_id, snapshot_version, schema_version, source_version, summary_type, period, generated_at, generator, trigger_type, status, data_quality, kpis, controls, sections, source_refs, checksum, supersedes_snapshot_id`.

### 5.5 Permission Usulan (Konsisten)

| Permission | Tujuan | Default Owner | Default Admin | Catatan A8/P1-P4 |
|---|---|---:|---:|---|
| `bi.finance.alerts.view` | Lihat alert center/detail | Ya | Ya | A8: Admin boleh melihat; tidak memberi aksi finansial. |
| `bi.finance.alerts.acknowledge` | Acknowledge kondisi global alert | Ya | Tidak default; hanya granular eksplisit | Tidak lebih luas dari P1/P4. |
| `bi.finance.alerts.dismiss` | Dismiss alert sesuai policy | Ya | Tidak default; hanya granular eksplisit | Tidak untuk menyembunyikan selisih kritis tanpa jejak. |
| `bi.finance.alerts.configure` | Ubah rule/threshold/prioritas | Ya | Tidak | Config Owner-only default. |
| `bi.finance.summaries.view` | Melihat summary/history/snapshot | Ya | Ya | **Mengikuti A8 dan hak melihat laporan keuangan**; Admin boleh lihat, tidak otomatis manage. |
| `bi.finance.summaries.manage` | Generate/regenerate manual summary | Ya | Tidak default | Permission terpisah; tidak lebih luas dari P1/P4. |

**Aturan konsistensi:**
- Naming convention dipilih dan konsisten: `bi.finance.alerts.*` dan `bi.finance.summaries.*`.
- Permission yang sama harus dipakai konsisten di API, tabel permission, UI gating, dan DoD.
- Admin view mengikuti A8 untuk data yang setara laporan keuangan; aksi manage/config/ack/dismiss tetap granular.
- Tidak ada permission P5 yang lebih luas daripada kontrak P1/P4.

## 6. Idempotency, Deduplication, Retry, dan Performa

### 6.1 Idempotency/Dedup
- Alert evaluator (Model A): setiap episode adalah alert record tersendiri. Unique dedup aktif berdasarkan `episode_group_key + condition_state` untuk episode `active/acknowledged`; perubahan angka aktual tanpa transisi kondisi tidak membuat alert record baru.
- Alert read: unique per `alert_id + user_id` (idempotent mark-read per episode); episode baru memiliki `alert_id` baru sehingga unread secara independen.
- Allocation A6: unique key `revenue_recognition_id + detail_pesanan_id` jika materialized.
- Summary canonical logical window identity: `summary_type + period_start + period_end + timezone + schema_version + source_version`. `trigger_type` metadata; `schema_version` dan `source_version` wajib; `snapshot_version` adalah versi snapshot dalam logical window.
- Run biasa (`scheduled/catch_up/manual_generate` biasa): dedup berdasarkan logical window identity; jika current snapshot ada, return existing; tidak membuat duplikat.
- Hanya satu snapshot current per logical window identity. Guard harus atomik untuk mencegah race scheduler/retry/catch-up/regenerate.
- Regenerate: controlled versioning eksplisit (permission, alasan, audit), membuat `snapshot_version` baru + `supersedes_snapshot_id`, set current baru secara atomik; snapshot lama immutable. Retry/catch-up setelah regenerate return current terbaru, tidak membuat versi baru.

### 6.2 Retry/Failure
- Retry hanya untuk transient error (DB deadlock, queue timeout, connection).
- Jangan retry otomatis untuk data contract invalid; tandai failed dan buat data quality issue.
- Semua job harus aman dijalankan ulang.
- Missed-run catch-up harus idempotent dan diaudit.

### 6.3 Performa/Index
- Index alert: `(condition_status, priority, detected_at)`, `(episode_group_key, detected_at)`, `(rule_key, entity_type, entity_id)`, unique dedup active episode `(episode_group_key, condition_state)` where status active/acknowledged.
- Index alert reads: unique `(alert_id, user_id)`, index `(user_id, read_at)`.
- Index allocation: `(id_pesanan)`, `(id_layanan)`, `(revenue_recognition_id)`, unique allocation key.
- Index summary: `(summary_type, period_start, period_end)`, `(run_status, created_at)`, `(supersedes_snapshot_id)`, unique `(logical_window_identity, snapshot_version)`, dan guard satu current per logical window identity (mis. unique partial pada current flag/pointer atomik). Run biasa dideduplikasi oleh logical window identity + current snapshot; regenerate menambah `snapshot_version` secara atomik/audit.
- Gunakan agregasi terbatasi periode, pagination drilldown, dan read model/materialized summary hanya jika perlu.

### 6.4 Retensi dan Regenerasi
- Alert: **retensi 12 bulan adalah usulan, masih Pending keputusan Owner**. Sebelum keputusan final, desain harus mendukung kebijakan retensi yang dapat dikonfigurasi; resolved/dismissed lama dapat diarsip.
- Summary snapshots: retain semua versi audit-critical secara default; kompresi payload opsional (kebijakan final Pending).
- Regenerasi: manual, beralasan, diaudit, menghasilkan `snapshot_version` baru dengan `supersedes_snapshot_id`; snapshot lama immutable; tidak dihapus otomatis tanpa kebijakan retensi.

## 7. Penanganan Data Tidak Lengkap / Belum Direkonsiliasi

| Kondisi | Perlakuan | Tampilan |
|---|---|---|
| OP-01/OP-02 Pending | Jangan klaim cutover/final operasional | Banner/info pada alert, A6, A7, P3. |
| Pesanan selesai tanpa `completed_at` | Data quality alert; exclude dari attribution sensitif waktu jika perlu | `incomplete` badge. |
| Rekonsiliasi terbuka tanpa selisih | Alert `reconciliation.open` | `open` badge + link. |
| Rekonsiliasi dengan selisih belum terselesaikan | Alert `reconciliation.unresolved_difference` | `unresolved_difference` badge + link. |
| Payment reconciliation belum seimbang (indikator data quality P3) | Flag data quality/alert sesuai rule; tidak digabung buta dengan finance reconciliation domain | `unreconciled` badge + link. |
| Order tanpa revenue recognition | A6 exclude dari pendapatan layanan | `missing_revenue_recognition`. |
| Detail layanan invalid/netto basis invalid | A6 exclude | `invalid_service_allocation_basis`. |
| Adjustment tanpa dasar atribusi layanan valid | A6 laporkan terpisah, jangan dipaksa ke layanan | `unallocated_adjustment`. |
| Refund approved unpaid | Alert `refund.approved_unpaid`; **tidak boleh duplikat** untuk refund yang sama selama kondisi sama | `open_liability`. |
| Scheduler/summary gagal | Run `failed`, tidak overwrite snapshot lama | status run + error metadata. |

Prinsip P0: ketidaksesuaian ditampilkan, bukan disembunyikan atau diperbaiki otomatis.

## 8. Strategi Pengujian

### 8.1 Unit
- Dedup key/condition signature berbasis state bermakna (bukan setiap perubahan angka).
- Lifecycle transition kondisi global valid/invalid; read state per user terpisah.
- Formula alokasi A6, pembulatan, residual, ΣA_i == R_order.
- Adjustment unallocated tidak didistribusikan ke layanan; tidak ada double-counting adjustment.
- Snapshot versioning/regeneration (no silent overwrite).
- Idempotency evaluator/summary run/missed-run catch-up.

### 8.2 Feature/API
- A3: 5 trigger awal; reconciliation open vs unresolved difference dibedakan; refund unpaid tidak duplikat; read per user tidak mengubah kondisi global; Admin read tidak menghapus unread Owner.
- A3 recipient: intended recipient/action owner untuk expense approval pending vs revision_requested; tidak mengubah permission P4.
- A6: allocated revenue parity dengan recognized revenue P2/P3; kg/non-kg separation; cancellation/void terpisah; period compare; AOV = rata-rata pendapatan teratribusi per pesanan yang mengandung layanan; no profit per layanan; `unallocated_adjustment` terpisah.
- A7: manual generate, scheduled idempotent run, missed-run catch-up tanpa duplikasi snapshot, snapshot history, completed_with_warnings, regenerate creates new `snapshot_version`.

### 8.3 Integration/Regression
- Regression penuh P1, P2, P2 Hardening, P3, P4 wajib hijau.
- Contract tests route/permission diperbarui saat implementasi dengan naming convention konsisten.
- Parity: dashboard/detail/report/export/summary tidak boleh mengubah angka P3.
- No double-counting: order revenue vs allocated service revenue; adjustment; alert rerun; scheduler rerun/catch-up.
- Audit trail untuk config/ack/dismiss/regenerate/read-policy yang relevan.

### 8.4 Security/Permission
- A8: Admin view alert/summary yang termasuk laporan keuangan; aksi config/manage/ack/dismiss tetap granular.
- `bi.finance.summaries.view` untuk lihat (A8) dan `bi.finance.summaries.manage` untuk generate/regenerate (Owner default, Admin tidak otomatis).
- Karyawan/kurir tidak mendapat akses finansial P5.
- IDOR/object access tests pada alert/snapshot/detail; read-state isolation per user.

## 9. Risiko dan Keputusan Tambahan yang Masih Pending

| ID | Item | Dampak | Status |
|---|---|---|---|
| PD-P5-01 | Threshold saldo kas rendah | A3 rule belum bisa final | Pending |
| PD-P5-02 | Definisi pengeluaran tidak biasa | Risiko false positive/noise | Pending |
| PD-P5-03 | Formula target tertinggal/pace | A3 rule belum bisa final | Pending |
| PD-P5-04 | Kanal eksternal notifikasi | Integrasi/biaya/keamanan | Pending; tahap awal in-app saja |
| PD-P5-05 | Retensi alert/snapshot (usulan 12 bulan) | Storage/compliance | Pending; 12 bulan bukan keputusan final |
| PD-P5-06 | Waktu scheduler exact dan recipient ringkasan | Operasional | Pending; waktu di dokumen hanya proposal |
| PD-P5-07 | Kebijakan manual resolve/dismiss alert kritis | Governance | Pending; usulan default dismiss tidak untuk selisih finansial kritis |
| PD-P5-08 | Model biaya langsung/alokasi biaya bersama untuk laba per layanan | A6 profit/margin | Pending; wajib sebelum tampil laba per layanan |
| PD-P5-09 | Atribusi adjustment P2 ke layanan | Konsistensi A6/P&L | Pending. Revenue source tetap recognized revenue P2/P3; tidak ada double-counting adjustment; adjustment tanpa dasar atribusi layanan valid masuk `unallocated_adjustment`/data-quality issue; tidak dipaksa ke layanan; formula final harus konsisten dengan kontrak P2. |
| PD-P5-10 | Aturan periode pembatalan/void saat timestamp belum konsisten | Akurasi metrik A6 | Pending sampai konfirmasi data/timestamp aktual |

## 10. Definition of Done per Subfase P5

### P5.0 — Design Contract (fase ini)
- [x] Dokumen `docs/bi/P5_DESIGN_CONTRACT_v1.0.md` dibuat dan direvisi sesuai evaluasi Owner.
- [x] Mencakup keputusan final Owner, kontrak A3/A6/A7, arsitektur, skema usulan, API/permission, lifecycle, formula A6+contoh, data quality, idempotency/dedup/retry, testing, risiko/pending, DoD.
- [x] A3: status kondisi global dipisah dari read state per user; `finance_alert_reads` wajib/setara; dedup berbasis kondisi bermakna; recipient/action owner dipisah dari visibility/action permission.
- [x] A6: PD-P5-09 diperjelas (no double-count adjustment, unallocated adjustment/data-quality issue); AOV didefinisikan; aturan periode pembatalan/void dan normalisasi satuan ditambah.
- [x] A7: permission summary konsisten (`bi.finance.summaries.view` A8, `bi.finance.summaries.manage` terpisah); jadwal/recipient Pending; missed-run handling idempotent.
- [x] Tidak ada implementasi kode P5.

### P5.1 — Alert/Summary Foundation (implementasi nanti, butuh approval Owner)
- Schema alert/summary dibuat additive, termasuk `finance_alert_reads` wajib.
- Permission granular + A8 view diterapkan dengan naming convention konsisten.
- Audit untuk config/action/regenerate tersedia.
- Idempotency keys/dedup constraints diuji (termasuk read per user dan summary run).
- Regression P1–P4 hijau.

### P5.2 — A3 MVP
- 5 trigger awal aktif.
- Alert center in-app list/detail/filter/read/acknowledge/dismiss sesuai policy.
- Status kondisi global terpisah dari read state per user; Admin read tidak menghapus unread Owner.
- Dedup/lifecycle berbasis kondisi bermakna mencegah spam; refund unpaid tidak duplikat; reconciliation open vs unresolved difference dibedakan.
- Evaluator read-only, tidak mengubah transaksi/saldo.
- Expense approval P4 terintegrasi; intended recipient/action owner jelas; permission P4 tidak berubah.
- Tests permission, dedup, lifecycle, read isolation, regression lulus.

### P5.3 — A6 MVP
- Atribusi proporsional `detail_pesanan.netto` terhadap komponen recognized revenue P2/P3 yang **eligible** dialokasikan ke layanan (`R_allocatable`).
- `RR_order = Σ A_i + R_excluded_dq + R_unallocated_adj` dapat direkonsiliasi (Recon_check = 0); Σ alokasi == `R_allocatable`; residual deterministik.
- Adjustment tanpa dasar atribusi layanan valid masuk `unallocated_adjustment`/data-quality issue; tidak disebar proporsional; tidak ada double-counting adjustment.
- Kg/non-kg terpisah; normalisasi satuan eksplisit.
- AOV = rata-rata pendapatan teratribusi per pesanan yang mengandung layanan; tren/pembatalan/void/perbandingan periode tampil.
- Tidak ada laba/margin per layanan.
- Data bermasalah ditandai, bukan dipaksakan.
- Parity tests lulus.

### P5.4 — A7 MVP
- Ringkasan harian/mingguan/bulanan otomatis; custom manual.
- Snapshot immutable, versioned, checksum, data quality flags.
- Run history/status tersedia.
- Scheduler/queue idempotent, retry/failure handling, missed-run catch-up tanpa duplikasi snapshot.
- OP-01/OP-02 pending, incomplete, unreconciled terlihat jelas.
- Regenerate membuat `snapshot_version` baru dengan audit.
- Permission: `bi.finance.summaries.view` mengikuti A8; `bi.finance.summaries.manage` terpisah, Admin tidak otomatis.

### P5.5 — Hardening & Go-Live Readiness P5
- Notification delivery in-app matang; kanal eksternal hanya jika diputuskan Owner.
- Threshold/config UI Owner selesai.
- Performa indeks/read model tervalidasi.
- Observability/logging/alert evaluator metrics tersedia.
- Regression P1–P4 dan UAT P5 lulus.