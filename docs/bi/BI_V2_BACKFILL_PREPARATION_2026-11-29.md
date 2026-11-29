# BI V2 — Persiapan Backfill (TEMPLATE, BELUM DIEKSEKUSI) — 29 November 2026

| Informasi | Nilai |
|---|---|
| Versi dokumen | v1.0.0 — persiapan bertanggal |
| Tanggal | 29 November 2026 |
| Status | **PREPARATION ONLY — NOT EXECUTED** |
| Otorisasi | **Belum ada.** Backfill tidak boleh dimulai tanpa persetujuan Owner atas ketujuh butir Gate di Bagian 9. |
| Lingkungan yang diizinkan saat ini | `APP_ENV=testing`, `mysql/laundry_phase1_test` untuk verifikasi persiapan. **Produksi tidak disentuh.** |
| Dokumen acuan | `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md` §14 (`899-965`), `BI_IMPLEMENTATION_READINESS.md` §6 (`185-313`), `BI_AUDIT_DECISION_LOG.md` Q-10 `:60`, Q-26 `:208`, Q-36 `BI_V2_OWNER_DECISIONS.md:12`, `BI_V2_INTERNAL_CONTRACT.md:26,67-78` |

> **Pernyataan tegas:** **Tidak ada backfill yang dijalankan. Tidak ada data historis yang dimutasi.** Dokumen ini hanya menyusun sources, checklist kualitas, kontrak mapping, template dry-run, strategi batch, rekonsiliasi, anomaly report, backup/recovery, dan gate persetujuan. Verifikasi `migrate:fresh --seed --env=testing --force` yang sudah dilakukan worker lain adalah **persiapan lingkungan uji**, bukan backfill historis, dan tidak mengubah data produksi maupun data historis.

---

## 1. Sumber data — batas yang diizinkan

| Sumber | Status | Keterangan |
|---|---|---|
| Tabel transaksional V2 ternormalisasi yang sudah ada (`pesanan`, `detail_pesanan`, `pembayaran` dengan kolom V2 `amount_applied`/`amount_received`/`change_amount`/`id_percobaan`/`parent_attempt_id`/`expires_at`, `refunds`, `pengeluaran` dengan `source_type`/`source_id`/`status_pengeluaran`, `antar_jemput`, `customers`, `regions`, `discount_allocations`, `payment_attempt_events`, `expense_status_histories`, `bi_audit_trails`, `payment_reconciliations`, `customer_mapping_reviews`, `expense_categories`, `region_imports`, `refund_events`) | **CALON SUMBER SATU-SATUNYA** | Hanya kolom/ID yang **sudah ada** di skema V2. Kandidat backfill = mengisi kolom V2 yang kosong/null dari bukti pendukung, bukan menambah definisi baru. |
| `proses_laundry` dan status legacy (`dicuci`, `dikeringkan`, `dilipat`, `disetrika`, dll.) | **READ-ONLY — DILARANG DITULIS / DIPETAKAN OTOMATIS** | Q-36: "V2 hanya memakai status baru untuk transaksi baru. Status lama dan `proses_laundry` dibiarkan read-only tanpa backfill atau auto-mapping." Penegakan hanya otorisasi aplikasi V2; **Accepted Risk** — tidak ada constraint/check/trigger DB (disetujui Owner). |
| Mapping status lama → status baru | **DILARANG** | Tidak ada auto-mapping. Tidak boleh merekonstruksi `riwayat_status_pesanan` dari `proses_laundry`. |
| Data external / API Kemendagri-BIG saat runtime | **DILARANG untuk runtime** | Master wilayah lokal di database, sumber resmi tercatat, pembaruan terkontrol (Q-27 / `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md:950-957`). |
| Database produksi | **TERKUNCI** | Tidak ada koneksi, query tulis, migrasi, seeder, atau backfill produksi tanpa gate Bagian 9. |

Aturan turunan (dari `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md:903-910`): periksa dulu; jangan mengisi `amount_applied` membabi buta; jangan mengasumsikan `jumlah_bayar = amount_applied`; jangan mengubah nominal tanpa bukti; setiap perubahan wajib audit trail; wajib dry-run → rekonsiliasi → persetujuan → validasi pasca-backfill.

---

## 2. Checklist audit kualitas data (belum dijalankan)

Semua butir di bawah **masih TODO**. Tidak ada angka yang diisi karena tidak ada eksekusi audit data historis pada pekerjaan ini.

| # | Pemeriksaan | Kriteria / yang dicari | Status | Output |
|---:|---|---|---|---|
| 1 | Duplikasi pembayaran | Lebih dari satu attempt berhasil/terpakai untuk `id_pesanan` yang sama; `SUM(amount_applied)` > `total_harga`; `duplicate_key` pengeluaran bentrok dengan `source_type:source_id:komponen` | TODO | Daftar ID + pasangan duplikat |
| 2 | Duplikasi pengeluaran | Grup `source_type + source_id + source_component` dengan >1 baris `status_pengeluaran=berlaku`; fingerprint manual `kategori + nominal + tanggal + deskripsi` | TODO | Daftar `duplicate_key` |
| 3 | Data tidak lengkap | `amount_applied` null/0 pada pembayaran berhasil; `change_amount` null pada tunai; `kategori_id` null; `source_type/source_id` null pada expense otomatis; `bukti_serah_terima`/`nama_penerima` kosong pada order selesai | TODO | Daftar field kosong per ID |
| 4 | Rentang tanggal | `tanggal_masuk`, `tanggal_selesai`, `verified_at`, `paid_at`, `expires_at` di luar jendela yang disetujui; timezone `Asia/Jakarta` vs UTC; `from > to`; batas inklusif | TODO | Histogram tanggal + baris di luar jendela |
| 5 | Financial null / tidak konsisten | `amount_applied = 0` saat `status_pembayaran=berhasil`; `amount_received ≠ amount_applied + change_amount` (tunai); `change_amount ≠ 0` (non-tunai); refund tanpa `id_pembayaran` untuk `expired_funds`; `verified_amount` kosong saat `pay()` | TODO | Daftar anomali finansial |
| 6 | Void / soft-deleted | Baris dengan `void_at != null` atau `deleted_at != null` yang tetap masuk agregasi aktif; register void vs RPT-12/QD-13 tidak sama; soft-deleted tetap tampil di audit | TODO | Rekonsiliasi register void |
| 7 | Nomor HP pelanggan ambigu | `no_hp` sama dengan nama berbeda; nama sama dengan HP berbeda; `customer_mapping_reviews`.status `perlu_ditinjau`; **jangan gabung otomatis** (Q-26) | TODO | Daftar kandidat review |
| 8 | Validitas rantai wilayah | `provinsi_code → kota_kabupaten_code → kecamatan_code` konsisten dengan master `regions`; desa/kelurahan opsional; baris `hasUnmappedOrders` / `unmapped` ditandai, bukan ditebak (Q-35) | TODO | Daftar rantai invalid/unmapped |
| 9 | Bukti pendukung | Struk, mutasi bank/QRIS, catatan order, riwayat attempt tersedia untuk setiap perubahan (§14.2 butir 2) | TODO | Matriks bukti per ID |
| 10 | Status pembatalan & refund | Order batal dengan pembayaran berhasil tanpa rencana refund (QD-08); refund belum dibayar → F-22; refund dibayar → F-11/F-12 pada `paid_at` (Q-16) | TODO | Daftar pesanan batal |
| 11 | Q-12.5 expense | Status expense mengikuti sumber tanpa `biaya_benar_dikeluarkan`; biaya batal tidak dapat dikembalikan tidak berstatus `berlaku` | TODO | Daftar pengeluaran batal |

Interpretasi hasil: baris yang gagal butir 1–11 **tidak diubah**; dimasukkan ke anomaly report Bagian 7 untuk keputusan Owner. Tidak ada "auto-fix".

---

## 3. Kontrak mapping yang disetujui

1. **Gunakan kolom dan ID yang sudah ada.** Perubahan terbatas pada pengisian nilai kolom V2 yang kosong/null pada tabel transaksional V2. Tidak ada tabel baru, kolom baru, atau ID buatan untuk entity yang tidak punya bukti.
2. **Tidak ada legacy mapping.** Status lama/`proses_laundry` tidak dipetakan ke status baru; tidak ada backfill status lama (Q-36).
3. **Tidak ada perubahan formula.** Semua perhitungan tetap mengikuti `KpiDefinitions.php`, `BI_KPI_METADATA_AUDIT.md`, dan `BI_V2_INTERNAL_CONTRACT.md:130-141`: pendapatan `amount_applied`, refund pada `paid_at`, expense `status_pengeluaran=berlaku`, kohort M+1, diskon proporsional presisi penuh.
4. **Tidak ada KPI definisi baru.** 95 KPI tetap sebagaimana `BI_KPI_METADATA_AUDIT.md`; tidak ada penambahan code, unit, atau readiness baru.
5. **Identitas attempt tidak direkonstruksi tanpa bukti** (Q-09.5 / `BI_REQUIREMENTS_SPECIFICATION_v2.0.0.md:935`). `parent_attempt_id` hanya berasal dari endpoint retry; tidak diisi dari klien atau ditebak dari urutan waktu.
6. **`customer_id` tidak digabung otomatis** (Q-26); kandidat ambigu menjadi `customer_mapping_reviews` `perlu_ditinjau` untuk review Owner/Admin.
7. **Bukti wajib** untuk setiap perubahan: ID, nilai lama, nilai baru, alasan, pelaku, waktu, dan referensi bukti → `bi_audit_trails`.
8. **Console-based dry-run only**: tidak ada penulisan saat dry-run; eksekusi akhir hanya setelah gate Bagian 9, dalam transaksi, dengan log per baris.

---

## 4. Rentang tanggal — WAJIB disetujui Owner

**Tidak ada rentang tanggal yang ditetapkan dalam dokumen ini.** Sebelum eksekusi, Owner harus menandatangani nilai konkret untuk placeholder di bawah. Zona waktu bisnis `Asia/Jakarta`; batas periode inklusif; timestamp API ISO 8601 UTC `Z`.

| Placeholder | Nilai contoh (BUKAN persetujuan) | Persetujuan Owner |
|---|---|---|
| `{{BACKFILL_FROM}}` | `YYYY-MM-DD` | ☐ Belum |
| `{{BACKFILL_TO}}` | `YYYY-MM-DD` | ☐ Belum |
| `{{COHORT_MONTHS}}` | `YYYY-MM` … `YYYY-MM` (M+1 harus lengkap untuk status `final`) | ☐ Belum |
| `{{EXCLUDED_PERIODS}}` | daftar tanggal/RPT yang dikecualikan | ☐ Belum |
| `{{TIMEZONE_DECLARATION}}` | `Asia/Jakarta` (tetap), UTC untuk `Z` | ☐ Belum |

Dilarang menjalankan dry-run "window bebas" atau eksekusi dengan `from`/`to` kosong. Jika `{{BACKFILL_FROM}}`/`{{BACKFILL_TO}}` masih placeholder, **proses berhenti**.

---

## 5. Template dry-run — TIDAK DIEKSEKUSI

Perintah berikut adalah **template bertempat**, bukan perintah yang dijalankan. Tidak ada output aktual yang dicatat.

```text
# TEMPLATE — JANGAN DIJALANKAN SEBELUM GATE BAGIAN 9 LENGKAP
# Mode: DRY_RUN (baca saja, tidak ada transaksi tulis, tidak ada seeder)

MODE=DRY_RUN
ENV=testing                      # placeholder; produksi hanya setelah otorisasi terpisah
DB_CONNECTION=mysql
DB_DATABASE={{APPROVED_DB}}      # placeholder — harus diverifikasi aktif sebelum eksekusi
FROM={{BACKFILL_FROM}}           # WAJIB disetujui Owner
TO={{BACKFILL_TO}}               # WAJIB disetujui Owner
BATCH_SIZE={{APPROVED_BATCH}}    # placeholder, mis. 500 baris/batch
TABLES={{APPROVED_V2_TABLES}}    # hanya tabel V2 ternormalisasi
EXCLUDE_STATUS=void,soft_deleted
LEGACY_TABLES=proses_laundry     # READ-ONLY — tidak dibaca untuk mapping, hanya audit keberadaan

# Urutan kering:
# 1. inventory: hitung baris & total amount_applied / amount_received / change_amount
# 2. detect: duplikat, null finansial, rentang, void, HP ambigu, rantai wilayah
# 3. propose: nilai yang akan ditulis (tanpa INSERT/UPDATE)
# 4. reconcile_before: simpan baseline KPI/RPT-01..RPT-14
# 5. reconcile_projected: bandingkan baseline vs proyeksi per KPI/RPT
# 6. emit: {{DRY_RUN_REPORT_PATH}} + anomaly report Bagian 7
# 7. STOP — menunggu persetujuan Owner
```

Format laporan dry-run (placeholder, tidak diisi):

| Field | Nilai |
|---|---|
| `dry_run_id` | `{{DRY_RUN_ID}}` |
| `window` | `{{BACKFILL_FROM}}` … `{{BACKFILL_TO}}` (`Asia/Jakarta`) |
| `rows_scanned` | `{{N}}` |
| `rows_proposed_change` | `{{N}}` |
| `rows_flagged_anomaly` | `{{N}}` |
| `sum_amount_applied_before` / `_projected` | `{{Rp}}` / `{{Rp}}` |
| `kpi_ids_compared` | 95 KPI (tanpa definition change) |
| `reports_compared` | RPT-01–RPT-14 |
| `write_operations` | **0** (dry-run) |
| `owner_decision` | `PENDING` |

---

## 6. Strategi batch, idempotency, retry, rekonsiliasi

### 6.1 Batch strategy

- Baca dalam batch `{{APPROVED_BATCH}}` baris, diurutkan deterministik oleh `id` + waktu.
- Setiap batch: (1) validasi kualitas Bagian 2, (2) hitung perubahan, (3) tulis dalam satu transaksi, (4) log per baris, (5) rekonsiliasi batch.
- Jika satu batch gagal, batch lain tidak dilanjutkan sampai kegagalan dipahami (fail-fast).
- Tidak ada parallel write; urutan harus dapat direplay persis.

### 6.2 Idempotency keys

| Operasi | Kunci idempotensi | Aturan |
|---|---|---|
| Payment attempt | `idempotency_key` yang sudah ada pada `pembayaran` | Replay dengan key sama + payload sama → hasil sama; payload beda dengan key sama → 409. |
| Expense automatic | `source_type:source_id:source_component` (`duplicate_key`) | Duplikat ditolak; tidak ada baris kedua. |
| Expense manual | fingerprint `kategori + nominal + tanggal + deskripsi` | Duplikat ditolak 409; override hanya Owner dengan `override_reason` + audit. |
| Backfill change log | `{{BACKFILL_ID}}:{{TABLE}}:{{ROW_ID}}:{{FIELD}}` | Satu baris log per perubahan; replay tidak menambah entri duplikat. |
| Customer review | `customer_mapping_reviews` per `no_hp + id_pesanan` | Satu review terbuka; tidak dibuat dua (bukti `CompletionRemediationTest:195-221`). |

### 6.3 Retry handling

- Retry aman hanya untuk operasi yang **belum ter-commit** atau yang kuncinya belum tercatat di log; gunakan kunci Bagian 6.2.
- Baris yang sudah berubah dan terekam di log **tidak ditulis ulang**; verifikasi nilai akhir, lalu lanjut.
- Kegagalan validasi (bukan transient) → baris masuk anomaly report, bukan di-retry otomatis.
- Retry tidak boleh menciptakan attempt pembayaran baru; `parent_attempt_id` hanya dari `POST /payments/{payment}/retry` (Q-09.5, #5/#19).
- Setiap retry dicatat: `attempt`, `reason`, `actor`, `waktu`, `before`, `after`.

### 6.4 Rekonsiliasi sebelum / sesudah

**Sebelum (baseline):** simpan total per tabel, `SUM(amount_applied)` per `id_pesanan`, total F-04/F-05/F-11/F-12/F-13/F-14, ringkasan RPT-01–RPT-14, QD-01–QD-20, register void.

**Sesudah (ulang):**

1. `SUM(amount_applied)` per pesanan ≤ `total_harga`; tidak ada piutang negatif.
2. Tunai: `amount_received = amount_applied + change_amount`; non-tunai `change_amount = 0`.
3. Hanya attempt berhasil, tidak void, yang dihitung; expired tidak menjadi penerimaan; tidak ada double count.
4. Refund: `paid_at` dipakai untuk F-11/R-02/F-12; F-04 periode asal tidak di-restate; `expired_funds` punya bukti + `verified_amount`.
5. Expense: hanya `berlaku`; Q-12.5 terpisah dari status sumber; tidak ada duplikat `duplicate_key`.
6. Void/soft-deleted tidak masuk KPI aktif, tetap di `/audit/void` dan RPT-12/QD-13.
7. 95 KPI dan 14 laporan: ringkasan = drill-down; PDF = XLSX angka; label RPT-11 `Selisih Pendapatan dan Pengeluaran`; RPT-13 unit terpisah.
8. Jika rekonsiliasi gagal → laporan tidak boleh ditandai final; eksekusi dihentikan dan dievaluasi.

---

## 7. Template anomaly report (placeholder, tidak diisi)

| `anomaly_id` | `table` | `row_id` | `field` | `kategori` | `nilai_saat_ini` | `nilai_diusulkan` | `bukti` | `mitigasi` | `keputusan Owner` |
|---|---|---|---|---|---|---|---|---|---|
| `{{A-001}}` | `{{TABLE}}` | `{{ID}}` | `{{FIELD}}` | duplikat / null financial / date / void / phone ambigu / region / legacy / other | `{{VALUE}}` | `{{VALUE}}` | `{{REF}}` | `leave_unchanged` | ☐ Pending |
| `{{A-002}}` | `{{TABLE}}` | `{{ID}}` | `{{FIELD}}` | `{{KATEGORI}}` | `{{VALUE}}` | `{{VALUE}}` | `{{REF}}` | `needs_owner_decision` | ☐ Pending |

Ringkasan: total anomali `{{N}}`; `leave_unchanged` `{{N}}`; `needs_owner_decision` `{{N}}`; `resolved_in_dry_run` `{{N}}`. **Tidak ada auto-resolution.**

---

## 8. Backup & recovery plan (belum dieksekusi)

| Langkah | Detail | Status |
|---|---|---|
| Pre-flight | Verifikasi koneksi aktif, `APP_ENV`, `DB_DATABASE`, daftar tabel; konfirmasi target bukan `laundry` lokal / `laundry_test` / `app_laundry_test` / produksi sampai otorisasi | ☐ Pending |
| Snapshot | Backup logical penuh target (`mysqldump` atau setara) ke lokasi `{{BACKUP_PATH}}` dengan checksum; nama file memuat tanggal + `{{BACKFILL_ID}}` | ☐ Pending |
| Backup verifikasi | `restore drill` ke database uji terpisah `{{RESTORE_TEST_DB}}` (bukan produksi); pastikan jumlah tabel/baris cocok | ☐ Pending |
| Change log | Simpan `{{CHANGELOG_PATH}}`: `backfill_id`, `table`, `row_id`, `field`, `before`, `after`, `reason`, `actor`, `timestamp`, `idempotency_key` | ☐ Pending |
| Recovery point | `{{BACKUP_TIMESTAMP}}` = titik sebelum.batch pertama; `{{BATCH_BOUNDARY}}` = titik per batch | ☐ Pending |
| Rollback | Restore dari snapshot atau reverse-change log per batch; **jangan** menjalankan `migrate:fresh` pada produksi sebagai "rollback" | ☐ Pending |
| Post-recovery | Ulangi rekonsiliasi Bagian 6.4; pastikan KPI/RPT kembali ke baseline; simpan hasil | ☐ Pending |
| Retensi | Backup dan changelog disimpan sesuai kebijakan `{{RETENTION_POLICY}}` yang disetujui Owner | ☐ Pending |

`backend/database/migrations/0001_01_01_000002_create_jobs_table.php` dan `backend/config/queue.php` adalah scaffold Laravel; tidak ada job backfill yang dibuat atau di-dispatch pada dokumen ini.

---

## 9. Gate persetujuan Owner — 7 butir ( WAJIB lengkap sebelum eksekusi )

Proses **berhenti** di sini. Tidak ada item yang ditandai disetujui pada dokumen ini.

| # | Butir persetujuan | Yang harus disetujui Owner | Status |
|---:|---|---|---|
| 1 | **Sumber** | Hanya tabel transaksional V2 ternormalisasi; `proses_laundry`/status legacy **READ-ONLY**, tanpa auto-mapping (Q-36) | ☐ **BELUM** |
| 2 | **Rentang tanggal** | Nilai konkret `{{BACKFILL_FROM}}`, `{{BACKFILL_TO}}`, `{{COHORT_MONTHS}}`, `{{EXCLUDED_PERIODS}}`, deklarasi timezone | ☐ **BELUM** |
| 3 | **Mapping** | Kontrak Bagian 3: kolom/ID existing, tanpa legacy mapping, tanpa formula change, tanpa KPI baru | ☐ **BELUM** |
| 4 | **Dry-run** | Hasil `{{DRY_RUN_ID}}`, daftar `rows_proposed_change`, `rows_flagged_anomaly`, dan konfirmasi `write_operations = 0` | ☐ **BELUM** |
| 5 | **Rekonsiliasi** | Baseline sebelum dan hasil proyeksi/aktual sesudah sesuai Bagian 6.4; 95 KPI + RPT-01–RPT-14 | ☐ **BELUM** |
| 6 | **Backup / recovery** | `{{BACKUP_PATH}}`, checksum, restore drill, change log, titik rollback, retensi (Bagian 8) | ☐ **BELUM** |
| 7 | **Eksekusi akhir** | Perintah eksekusi final, target DB, batch size, actor, jendela eksekusi, dan otorisasi terpisah untuk produksi | ☐ **BELUM** |

**Aturan gate:** ketujuh butir harus disetujui **secara eksplisit dan terpisah**. Satu butir kosong ⇒ tidak ada eksekusi. Persetujuan backfill **tidak** otomatis menyetujui migrasi produksi, deployment produksi, perubahan PRD, commit, push, merge, atau perubahan keputusan bisnis.

---

## 10. Pernyataan akhir

- **Backfill dieksekusi: TIDAK.**
- **Data historis dimutasi: TIDAK.**
- **Data produksi disentuh: TIDAK.**
- **Status historis: NOT READY** — preparation only, sejalan dengan `BI_V2_REMEDIATION_ADDENDUM_2026-11-29.md` Bagian 5 dan `BI_V2_FINAL_REPORT.md:37,177,219`.
- Dokumen ini tidak mengubah PRD, historical evidence files, backend, dashboard, atau tests.
