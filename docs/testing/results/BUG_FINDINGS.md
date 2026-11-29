# Daftar Temuan Pengujian

**Status:** Temuan statis Phase 0 + hasil eksekusi Phase 1. **Tidak ada bug baru dari eksekusi Phase 1** (79/79 automated Core PASS, 0 FAIL/ERROR). Temuan statis F-001..F-008 tetap Open, tidak otomatis berstatus FAIL, dan tidak mengubah expected result mana pun.

| Atribut | Nilai |
|---|---|
| Phase | 0 — Testing Readiness Audit |
| Sumber | Inspeksi kode/dokumen pada `a3fabce`; lihat `OWNER_TESTING_DECISION_SHEET.md` Bagian 4 |
| Aturan | Blocker/Critical → hentikan fase; High/Major → butuh keputusan Owner sebelum sign-off; Medium/Low → dicatat dalam berita acara |
| Rahasia | Tidak ada password, token, API key, atau nilai sensitif yang dicatat di sini |

---

## 1. Temuan statis

| ID temuan | Severity | Judul | Skenario terkait | Bukti statis | Dampak pengujian | Status | Keputusan Owner |
|---|---|---|---|---|---|---|---|
| F-001 | Medium | Menu **Proses Laundry** menuju rute yang tidak ada | CORE-09 | `sidebar/data.ts:39-40` vs `router/index.ts:339-345` | Klik menu menghasilkan 404; proses tetap diuji lewat detail pesanan | Open — menunggu Q-C2 | Belum dijawab |
| F-002 | Low | Selector format ekspor tidak memengaruhi tombol unduh | BI2-32, BI2-35 | `Exports/Index.vue:27,137-157` | Eksekusi 140 ekspor memakai tombol PDF/XLSX eksplisit | Open — menunggu Q-O5 | Belum dijawab |
| F-003 | Low | Tidak ada kontrol pagination pada Pelanggan & Wilayah | BI2-29, BI2-30, BI2-35 | `Customers/Index.vue:28,99,104`; `Regions/Index.vue:29,64` | Hanya halaman pertama yang dapat diverifikasi lewat UI; API dapat melengkapi bukti | Open — menunggu Q-O6 | Belum dijawab |
| F-004 | Low | Pencarian pembayaran mengabaikan teks non-numerik | BI2-25, BI2-35 | `Payments/Index.vue:94` | Uji pencarian numerik; keterbatasan teks dicatat | Open — menunggu Q-O7 | Belum dijawab |
| F-005 | Medium | Konflik dokumentasi scheduler expiry | CORE-21, CORE-22, BI2-26, Q-C6, Q-O18 | `bootstrap/app.php:26-31` vs `api-docs/v2/README.md:59` dan `BI_V2_PRODUCTION_READINESS_2026-11-29.md:123-126,251` | Ekspektasi otomatis vs manual belum sah; gunakan `expire-due` manual hanya setelah Q-C6/Q-O18 dijawab | Open | Belum dijawab |
| F-006 | Medium | Konflik dokumen jendela expiry per-attempt vs implementasi per-order | CORE-21, CORE-22, BI2-26 | `PaymentAttemptService.php:657-669` vs dokumen API/production readiness | Bukti harus memakai `expires_at` dan `test_clock`, bukan interpretasi dokumen usang | Open | Belum dijawab |
| F-007 | Low | Filter audit lanjutan hanya tersedia di API | BI2-31 | `Audit/Index.vue:14,26-28` vs parameter backend `entity_type`, `action`, `actor_id`, status | Cakupan UI lebih sempit; API dapat dipakai setelah Q-O16 dijawab | Open | Belum dijawab |
| F-008 | Medium | Matriks role V1 pada `docs/test-accounts.md` usang | CORE-01/04/19/24, BI2-07/25-28 | `docs/test-accounts.md:31-79` vs `RolePermissionSeeder.php:67-141` dan migrasi `000006` | Ekspektasi permission harus ditetapkan via Q-C1/Q-O3 sebelum eksekusi | Open | Belum dijawab |

### 1.1 Hasil eksekusi Phase 1

| Phase | Suite | Hasil | Bug baru | Bukti |
|---|---|---|---:|---|
| 1 — Core Automated | 8 file / 79 metode | 79 PASS, 0 FAIL, 0 ERROR, 1216 assertions | 0 | `evidence/core/PHASE_1_core_backend.log`, `PHASE_1_AUTOMATED_RESULT.md` |

---

## 2. Petunjuk pengisian saat eksekusi

Salin baris berikut untuk temuan baru. Jangan menghapus temuan lama yang belum selesai.

| ID temuan | Severity | Judul | Test ID | Actual result | Bukti | Status | Keputusan Owner |
|---|---|---|---|---|---|---|---|
| F-009 |  |  |  |  |  | Open |  |

Severity pada baris baru wajib salah satu: `Critical`, `High`, `Medium`, `Low`. `generate_summary.py` menghitung jumlah dari kolom ini.
