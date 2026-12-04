# BI V2 — Production Readiness Checklist (BELUM DIEKSEKUSI) — 29 November 2026

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

| Informasi | Nilai |
|---|---|
| Versi dokumen | v1.0.0 — checklist bertanggal |
| Tanggal | 29 November 2026 |
| Status | **CONDITIONAL CHECKLIST COMPLETE — DEPLOYMENT NOT AUTHORIZED** |
| Branch / HEAD | `develop`, `6802acee463344999ea7e1b8f91272016f9f85b8` (tidak berubah) |
| Lingkungan terverifikasi | `APP_ENV=testing`, `mysql/laundry_phase1_test` (koneksi aktif juga `laundry_phase1_test`) |
| Hubungan dokumen | Addendum hasil: `BI_V2_REMEDIATION_ADDENDUM_2026-11-29.md`; backfill: `BI_V2_BACKFILL_PREPARATION_2026-11-29.md`; penutupan gap operasional: `BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md` (Bagian 17) |
| Batas | Dokumentasi saja. Tidak ada perintah produksi, git, migrasi, seeder, backfill, deploy, atau test yang dijalankan oleh penyusun checklist ini. |

> **Production execution gate — BACA DULU:** berhenti sebelum **migrasi produksi**, **backfill**, dan **deployment produksi**. Masing-masing memerlukan **persetujuan Owner eksplisit dan terpisah** (Bagian 2). Checklist yang "siap" di bawah **bukan** otorisasi. Status akhir: `Production Deployed = No`, `Operationally Verified = No`. Frontend type-check/build sudah diverifikasi pada integrasi akhir (Bagian 13).

---

## 1. Ringkasan status

| Aspek | Status | Catatan |
|---|---|---|
| Implementation Complete (backend gap) | **Ya** | 15 gap tertutup; bukti di addendum Bagian 1 |
| Test Verified (uji) | **Ya** | 125/125, 2.159 assertions pada `testing`/`mysql`/`laundry_phase1_test` (angka addendum, dipertahankan); hasil terbaru **127/127, 2.164 assertions** setelah 2 test cleanup XLSX — lihat Bagian 17 |
| Frontend build | **Lulus / Test Verified** | `npm run type-check` dan `npm run build` lulus pada integrasi akhir; lihat Bagian 13 |
| Historical Data Ready | **NOT READY** | Lihat dokumen persiapan backfill; tidak ada backfill |
| Production Ready | **Bersyarat** | Checklist tersusun dan frontend terverifikasi; menunggu gate Owner |
| Production Deployed | **Tidak** | — |
| Operationally Verified | **Tidak** | Phase H belum dijalankan |

---

## 2. Production execution gate (tiga izin terpisah)

| # | Aktivitas | Dijalankan? | Persetujuan Owner | Pembatasan |
|---:|---|---|---|---|
| 1 | Migrasi produksi (`migrate`) | **TIDAK** | ☐ **BELUM** | Hanya setelah backup terverifikasi + rollback drill; jangan `migrate:fresh` pada produksi |
| 2 | Backfill historis | **TIDAK** | ☐ **BELUM** | 7-item gate di `BI_V2_BACKFILL_PREPARATION_2026-11-29.md` Bagian 9 wajib lengkap |
| 3 | Deployment produksi (backend + dashboard) | **TIDAK** | ☐ **BELUM** | Hanya setelah butir 1 & 2 (bila berlaku) dan frontend verification selesai |

Aturan: satu baris masih berstatus `BELUM` ⇒ seluruh proses **berhenti**. Tidak ada "implisit setuju" dari UAT sign-off 29 November 2026 (`BI_UAT_RESULT.md:17,166`). Tidak ada commit/push/merge/rebase/reset/checkout/stash/clean/deploy yang dilakukan. Dua stash existing tetap utuh; perubahan masih uncommitted.

---

## 3. Production env vars — nama saja, TANPA nilai rahasia

Verifikasi sebelum deploy: variabel hadir, nilai diisi oleh operator produksi melalui secret manager, tidak dicatat di dokumentasi atau repository.

| Variabel | Tujuan | Status |
|---|---|---|
| `APP_ENV` | `production` | ☐ Verify |
| `APP_DEBUG` | `false` | ☐ Verify |
| `APP_KEY` | Enkripsi (rahasia; **jangan dicatat**) | ☐ Verify |
| `APP_URL` | URL kanonik | ☐ Verify |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL` | Logging produksi | ☐ Verify |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Koneksi produksi (kredensial **jangan dicatat**) | ☐ Verify |
| `CACHE_STORE`, `SESSION_DRIVER`, `FILESYSTEM_DISK` | Cache/session/file | ☐ Verify |
| `QUEUE_CONNECTION` | Default scaffold `database` (`backend/.env.example:38`); **tidak ada job BI yang di-dispatch** — lihat Bagian 10 | ☐ Verify |
| `MAIL_*` | Notifikasi (jika dipakai) | ☐ Verify |
| `VITE_APP_NAME` | Frontend build-time | ☐ Verify |

Larangan: `.env.testing` tidak boleh dikirim (`BI_PHASE1_TEST_ENVIRONMENT.md:25`); jangan menyalin kredensial uji ke produksi; jangan menaruh secret di `docs/`.

---

## 4. Database config & migration plan

| Item | Verifikasi / tindakan | Status |
|---|---|---|
| Target DB produksi | Nama/koneksi ditetapkan Owner; **belum diverifikasi** oleh checklist ini | ☐ Pending |
| Guard uji | `backend/tests/TestCase.php` + `BiTestDatabaseGuardProvider` menolak DB selain `mysql/laundry_phase1_test`; jangan dijalankan dengan `.env` produksi | ☐ Verify |
| Migrasi V2 | `2026_11_29_000001` … `2026_11_29_000008` (lihat `backend/database/migrations/`). Di uji: `migrate:fresh --seed --env=testing --force` berhasil; rollback/reapply `000008` berhasil | ☐ Production run **TIDAK** |
| Urutan migrasi | Jalankan `migrate` (inkremental), **bukan** `migrate:fresh` di produksi | ☐ Pending |
| Seed master | `DatabaseSeeder`: `RolePermission`, `AppSetting`, `MetodePembayaran`, `WaktuLayanan`, `Layanan`, `AdminUser`. Di produksi: evaluasi apakah data master sudah ada; jangan menimpa data Owner | ☐ Pending |
| Permission additive | `RolePermissionSeeder` wajib `givePermissionTo()`, bukan `syncPermissions()` (#4/#21/#22); `bi.*` tidak dikelola via V1 | ☐ Verify |
| Nullability `layanan.id_waktu_layanan` | Dijaga migrasi `000008:27-38`; FK `RESTRICT` V1 tidak diubah | ☐ Verify |
| Post-migration | `migrate:status` + hitungan tabel/kolom dibanding baseline | ☐ Pending |

---

## 5. Backup, rollback & recovery

| Item | Status |
|---|---|
| Snapshot logical penuh produksi sebelum perubahan + checksum | ☐ Pending (lihat template `BI_V2_BACKFILL_PREPARATION_2026-11-29.md` Bagian 8) |
| Restore drill ke DB uji terpisah, bukan produksi | ☐ Pending |
| Change log per baris untuk backfill | ☐ Pending |
| Rollback per batch + titik restore | ☐ Pending |
| Larangan `migrate:fresh`/`db:wipe` pada produksi | ☐ Wajib dipatuhi |
| Verifikasi pasca-rollback (KPI/RPT kembali ke baseline) | ☐ Pending |

Kontrak rollback migrasi: `2026_11_29_000008` `down()` hanya menghapus objek yang dibuatnya sendiri (`:63-80`, `addedByThisMigration():82-94`) dan sengaja **tidak** mengembalikan `NOT NULL` karena itu destruktif.

---

## 6. API auth & permissions

| Item | Bukti / tindakan | Status |
|---|---|---|
| Semua endpoint BI di `/api/v2`, `auth:sanctum` | `backend/routes/api/v2/*.php`; 62 rute terverifikasi | ☐ Verify produksi |
| Tidak ada endpoint BI di `/api/v1` | `BI_V2_FINAL_REPORT.md:145`; UAT-20/22 | ☐ Verify |
| Role matrix | Owner semua; Admin kecuali `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, `bi.expense-categories.manage`; Karyawan operasional; Kurir hanya dashboard + logistics (`BI_V2_INTERNAL_CONTRACT.md:54-61`) | ☐ Verify |
| KPI scope selaras route | `routes/api/v2/kpi.php:8-30` + `KpiController.php:39,57,80,88` | ☐ Verify |
| `bi.*` tidak dikelola V1 | request + controller guard menolak prefiks `bi.` (`BI_OWNER_REVIEW.md:425`) | ☐ Verify |
| Token Sanctum produksi | Konfigurasi token/expiry oleh operator; **tidak dicatat** | ☐ Pending |

---

## 7. Export storage & perilaku ekspor

| Item | Fakta dari source | Status |
|---|---|---|
| Pengiriman file | `backend/app/Http/Controllers/Api/V2/ExportController.php:32-38` — stream sebagai binary `Content-Disposition: attachment; filename="..."`, header `X-Report-ID` | ☐ Verify produksi |
| Penamaan | `ExportService::filename()` `:48` — `{report}-{period}-{timestamp}.pdf\|xlsx` | ☐ Verify |
| XLSX temporary file | `backend/app/Services/V2/Export/XlsxWriter.php:32` — `tempnam(sys_get_temp_dir(), 'bi-xlsx-')` | ☐ Pastikan izin tulis/cleanup tmp di host produksi |
| Persistent archive | **Tidak ada** konfigurasi storage arsip ekspor V2 di source; bukti UAT (`backend/storage/app/bi-v2-uat-evidence/`) hanya untuk pengujian | ☐ Keputusan operasional: tentukan arsip/retensi bila diperlukan |
| Format & cakupan | PDF + XLSX untuk RPT-01–RPT-14; 140 permintaan UAT `failed_count=0` | ☐ Verify produksi |

---

## 8. Queue & scheduler — fakta aktual dari source

| Pemeriksaan | Fakta |
|---|---|
| Scheduler | `backend/routes/console.php` hanya berisi perintah `inspire`; **tidak ada** `Schedule::`/`->daily()`/task terjadwal lain di source. Tidak ada dependency cron untuk BI. |
| Queued job | Tidak ada `ShouldQueue`, `dispatch(...)`, atau job backfill di source. `backend/database/migrations/0001_01_01_000002_create_jobs_table.php` dan `backend/config/queue.php` adalah scaffold Laravel. `QUEUE_CONNECTION=database` di `.env.example:38` tidak dipakai oleh alur BI saat ini. |
| Expiry pembayaran | Dipicu eksplisit lewat `POST /api/v2/payments/expire-due` (`backend/routes/api/v2/payments.php:15`; `PaymentAttemptController.php:109-113`; `PaymentAttemptService::expireDueAttempts()` `:473`). Ekspiry 1 jam dihitung per attempt; expiry manual sebelum jendela ditolak 409 (`CompletionRemediationTest:65-93`). |
| Implikasi operasional | Tanpa scheduler, expired attempt tidak berubah status otomatis sampai endpoint `expire-due` dipanggil. Menambahkan cron/queue adalah **keputusan baru** yang belum diambil Owner — **jangan** diasumsikan atau dipasang saat deploy. |

Status: **verified dari source; tidak ada perubahan yang diusulkan dalam checklist ini.**

---

## 9. Logging, monitoring, error handling

| Item | Status |
|---|---|
| Error envelope V2 seragam: 422/401/403/404/HTTP exception/500 fallback (`bootstrap/app.php:35-94`); bukti uji `CompletionRemediationTest::test_v2_validation_not_found_and_timestamps_follow_contract_envelope` (422/403/404) dan `::test_unauthenticated_v2_request_uses_contract_error_envelope` (401) | ☐ Verify produksi |
| Timestamp ISO 8601 UTC `Z` via `NormalizeV2Timestamps` (global, no-op di luar V2) | ☐ Verify produksi |
| `LOG_CHANNEL`/`LOG_LEVEL` produksi; `APP_DEBUG=false` | ☐ Pending |
| Pencatatan `bi_audit_trails` untuk aksi sensitif (actor, waktu, alasan) | ☐ Verify |
| Monitoring: tidak ada konfigurasi monitoring aplikatif di source untuk V2; tentukan metrik/alert (error rate 5xx, 401/403, latency export, failed login) sebelum go-live | ☐ **Belum disiapkan** |
| Error 500 fallback jangan membocorkan detail internal | ☐ Verify |

---

## 10. Performance & security

| Item | Status |
|---|---|
| QD-08 memakai preloaded cancelled-order map (`KpiSnapshot.php:57,286-321`, `:1225`) | ☐ Verify beban produksi |
| Void actor names di-resolve satu query (bukti test `CompletionRemediationTest:223-242`) | ☐ Verify |
| Export XLSX memakai file temporer; pastikan cleanup/tmp quota | ☐ Pending |
| Uji beban/performansi dengan volume produksi **belum dilakukan** (uji hanya data sintetis UAT) | ☐ **Belum** |
| Rate limiting / WAF / HTTPS / secret rotation | ☐ Pending (operator) |
| Input validation: nested `parent_attempt_id` dan `change_amount` dari klien ditolak; region chain divalidasi server (`CompletionRemediationTest:158-192`) | ☐ Verify |
| Q-36 Accepted Risk: status legacy dapat ditulis langsung di DB di luar aplikasi; **tidak ada constraint DB** | ☐ Risiko diterima Owner, bukan blocker deploy |

---

## 11. Deployment config

| Item | Status |
|---|---|
| Artifact backend via deployment pipeline yang disetujui (bukan manual copy) | ☐ Pending |
| Cache/route/config clear setelah deploy (oleh operator) | ☐ Pending |
| Frontend build artifact | **Terverifikasi** (`type-check` + `build` lulus); deploy masih ☐ Pending izin Owner |
| Rollback artifact version sebelumnya tersedia | ☐ Pending |
| Tidak ada commit/push/merge pada pekerjaan ini; perubahan masih uncommitted | ☐ Perlu keputusan Owner terpisah |

---

## 12. Operational handover (belum dilakukan)

| Item | Status |
|---|---|
| Runbook: siapa yang boleh menjalankan `expire-due`, approve refund, reopen, correct expense, import region | ☐ Pending |
| Dokumentasi kontrak API V2 (`docs/api-docs/v2/README.md`, `BI_V2_INTERNAL_CONTRACT.md`) sudah mutakhir | ☐ Siap |
| Kontak/escalation Owner dan jadwal review | ☐ Pending |
| Prosedur backup/restore dan drill | ☐ Pending |
| Pernyataan Q-36 Accepted Risk disampaikan ke operator | ☐ Pending |

---

## 13. Frontend build — **Lulus / Test Verified**

Verifikasi integrasi akhir dijalankan ulang oleh integrator pada `dashboard/` (29 November 2026) setelah worker frontend selesai. Hasilnya konsisten dengan hasil worker.

| Perintah | Hasil | Bukti ringkas |
|---|---|---|
| `npm run type-check` (di `dashboard/`) | **Lulus**, exit 0, tanpa error tipe | `vue-tsc --build` |
| `npm run build` (di `dashboard/`) | **Lulus**, exit 0 | `vite v6.4.3`, `✓ 1389 modules transformed`, `✓ built in 18.33s` |
| Verifikasi klien `dashboard/src/services/http-v2.ts` dipakai untuk V2 | **Terverifikasi** | Base URL `${VITE_API_BASE_URL}/v2`; semua panggilan BI V2 melalui klien ini |
| Cakupan perubahan frontend | **Terverifikasi** | Hanya `dashboard/src/views/BI/V2/**`, `dashboard/src/components/main/bi/v2/**`, `dashboard/src/services/{bi-v2,http-v2}.ts`, `dashboard/src/stores/biV2.ts`, `dashboard/src/types/bi-v2.ts`, `dashboard/src/router/index.ts`, dan `dashboard/src/components/layout/app-layout/sidebar/{data.ts,types.ts,AppSidebar.vue}`; tidak ada V1 UI yang diubah |

Catatan build: hanya advisory bawaan Vite `(!) Some chunks are larger than 500 kB after minification` (chunk `index-v9RBiG6b.js` 1.155 MB / gzip 352 kB dan `apexcharts.ssr.esm` 518 kB / gzip 140 kB). Advisory ini **bukan error** dan tidak memblokir build. Catatan historis (tidak diubah): `BI_V2_FINAL_REPORT.md:21` mencatat `npm run type-check` dan `npm run build` lulus pada periode laporan tersebut; angka/klaim itu tetap dipertahankan sebagai bukti historis.

---

## 14. Urutan deployment yang direkomendasikan — **SEMUA BELUM DIEKSEKUSI**

| Langkah | Aktivitas | Prasyarat | Eksekusi |
|---:|---|---|---|
| H-0 | Owner setujui secara terpisah: migrasi, backfill (7-item gate), deployment | Gate Bagian 2 | **TIDAK** |
| H-1 | Backup produksi + checksum + restore drill | H-0 | **TIDAK** |
| H-2 | Deploy backend artifact + konfigurasi env (tanpa secret di doc) | H-1 | **TIDAK** |
| H-3 | Jalankan migrasi inkremental (`migrate`), verifikasi `migrate:status` | H-1, izin migrasi | **TIDAK** |
| H-4 | Verifikasi seed master bersifat additive; jangan timpa data Owner | H-3 | **TIDAK** |
| H-5 | Backfill hanya jika 7-item gate lengkap; batch + log + rekonsiliasi | H-4, izin backfill | **TIDAK** |
| H-6 | Deploy frontend build yang sudah diverifikasi | H-2, Bagian 13 | **TIDAK** |
| H-7 | Verifikasi pasca-deploy (Phase H, Bagian 15) | H-6 | **TIDAK** |
| H-8 | Handover operasional + penerimaan Owner | H-7 | **TIDAK** |

---

## 15. Verifikasi pasca-deploy — Phase H, **BELUM DIJALANKAN**

| # | Pemeriksaan | Kriteria | Status |
|---:|---|---|---|
| 1 | Koneksi & env | `APP_ENV=production`, `APP_DEBUG=false`, DB produksi sesuai otorisasi | ☐ Not executed |
| 2 | Rute | 62 rute `/api/v2`, `auth:sanctum` aktif; tidak ada BI di `/api/v1` | ☐ Not executed |
| 3 | Auth/permission | 401 guest, 403 tanpa izin, matriks 4 role; `bi.*` tidak bisa lewat V1 | ☐ Not executed |
| 4 | Error envelope | 422/401/404/403/HTTP/500 sesuai kontrak; tidak ada HTML error | ☐ Not executed |
| 5 | Timestamp | Contoh response `expires_at`, `paid_at`, `period.start` berakhir `Z` | ☐ Not executed |
| 6 | Payment | Expiry manual <1 jam → 409; retry khusus dengan `parent_attempt_id` server-side; `change_amount` klien ditolak | ☐ Not executed |
| 7 | Refund & Q-16 | Refund `expired_funds` + bukti + `verified_amount`; F-04 tidak di-restate; F-11/F-12 pada `paid_at` | ☐ Not executed |
| 8 | KPI & laporan | 95 KPI, RPT-01–RPT-14, ringkasan = drill-down, RPT-13 unit terpisah, label RPT-11 | ☐ Not executed |
| 9 | Ekspor | PDF/XLSX 14 laporan, `X-Report-ID`, angka sama dengan ringkasan | ☐ Not executed |
| 10 | Backfill (jika diizinkan) | Rekonsiliasi sebelum/sesudah, anomaly report, audit trail per baris | ☐ Not executed |
| 11 | Log & monitoring | Error 5xx, latensi ekspor, audit trail terbaca | ☐ Not executed |
| 12 | Q-36 | Status legacy masih read-only di aplikasi; risk acknowledgment tercatat | ☐ Not executed |
| 13 | Rollback drill | Titik restore valid; prosedur diketahui operator | ☐ Not executed |

---

## 16. Pernyataan akhir

Checklist ini **lengkap sebagai dokumen persiapan**, tetapi **bukan otorisasi**. Bagian 13 (frontend) selesai terverifikasi; Gate Bagian 2 masih **BELUM** untuk ketiga izin produksi. Karena itu: migrasi produksi **tidak dijalankan**, backfill **tidak dijalankan**, deployment **tidak dijalankan**, Phase H **tidak diverifikasi**. Tidak ada produksi, git, test, atau DB command yang dijalankan oleh penyusun checklist; integrator menjalankan hanya perintah uji/type-check/build pada lingkungan lokal. PRD dan historical evidence files tetap tidak diubah.

---

## 17. Pembaruan 29 November 2026 — Penutupan Gap Operasional

Bagian ini hanya menambah status yang didukung bukti dari `BI_FINAL_OPERATIONAL_GAP_CLOSURE_2026-11-29.md`. Angka historis pada Bagian 1–16 tetap dipertahankan; UAT sign-off dan keputusan Owner Q-01–Q-36 tidak disunting.

| Item | Pembaruan berbasis bukti | Dampak pada checklist |
|---|---|---|
| Backend test terbaru | `APP_ENV=testing php artisan test --env=testing` → **127 passed / 127 total, 2.164 assertions** pada `mysql/laundry_phase1_test`. Selisih dari 125/125, 2.159: 2 test baru `tests/Unit/V2/XlsxWriterCleanupTest.php` (5 assertion). Tidak ada test lama yang dilemahkan; `PermissionAndCompatibilityTest` justru diperketat menjadi tepat 62 rute. | Baris "Test Verified" pada Bagian 1 diperbarui dengan angka terbaru; angka 125/125 tetap sebagai bukti addendum. |
| Frontend | `npm run type-check` **PASS**; `npm run build` **PASS**, `vite v6.4.3`, 1389 modul, `✓ built in 11.25s`. Advisory chunk >500 kB bukan error. | Status Bagian 13 tetap **Lulus / Test Verified**. |
| Ekspor XLSX | `backend/app/Services/V2/Export/XlsxWriter.php` kini memakai `try/finally` + `@unlink($path)` pada semua jalur; konstruktor menerima `?string $temporaryDirectory = null` untuk pengujian. Tidak ada penyimpanan arsip permanen yang dibuat. | Bagian 7: risiko berkas tertinggal setelah request gagal **ditutup**; kebutuhan izin tulis/kuota tmp produksi tetap ☐ Verify. |
| Rute V2 | Tes sekarang mengassert tepat **62** rute dan menyertakan `POST /expenses/{expense}/correct`. | Bagian 6 tetap 62 rute; tidak ada endpoint baru. |
| Monitoring | Spesifikasi metrik/severity minimal disiapkan di dokumen penutupan Bagian 4.F, tetapi tidak ada layanan/alert yang dikonfigurasi. | Bagian 9 butir monitoring tetap **Belum disiapkan** untuk produksi. |
| Scheduler expiry | Tidak ada scheduler/cron yang dipasang; rekomendasi interval 5 menit + `withoutOverlapping()` menunggu Owner. | Bagian 8 tidak berubah; **jangan** mengaktifkan cron produksi. |
| **Konflik baru** | `backend/app/Providers/BiTestDatabaseGuardProvider.php:15-26,34-54` memblokir `migrate`/`migrate:status`/`db:seed` di luar `mysql/laundry_phase1_test` tanpa opt-out. Prosedur H-3 pada Bagian 14 tidak dapat dijalankan apa adanya. | Butir Bagian 4 dan H-3 ditandai **BLOCKED** sampai Owner menyetujui resolver (OPS-15 di dokumen penutupan). |
| Git & stash | `develop`, HEAD `6802ace`; 28 modified, 1 deleted, 40 untracked, 0 staged; 2 stash existing utuh; tidak ada commit/push/merge/reset/checkout/clean/stash baru. | Bagian 11 butir "Tidak ada commit..." tetap berlaku. |

**Kesimpulan pembaruan:** status **Production Deployed = No**, **Operationally Verified = No**, dan Gate Bagian 2 masih **BELUM** untuk ketiga izin. Pembaruan ini **bukan** otorisasi produksi.
