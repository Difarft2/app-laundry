# BI V2 Internal Implementation Contract

> **ARCHIVED / SUPERSEDED (3 Dec 2026):** Dokumen historis. Kontrak akses di
> dokumen ini sudah tidak berlaku. Sumber kebenaran RBAC saat ini:
> `docs/audit/FEATURE_MATRIX.md`. Jangan gunakan dokumen ini untuk verifikasi
> izin/role terkini.

Dokumen ini adalah kontrak teknis internal untuk implementasi V2. V1 tetap stabil dan tidak diubah demi BI.

## 1. Aturan umum

- Semua endpoint BI berada di prefix `/api/v2`.
- Namespace backend: `App\Http\Controllers\Api\V2`, `App\Http\Requests\Api\V2`, `App\Http\Resources\Api\V2`, `App\Services\V2`.
- Model baru berada di `App\Models\V2`; model core di `App\Models` hanya menerima penambahan fillable/cast/relasi yang backward-compatible.
- Jangan mengubah file V1. **Tidak ada perubahan V1 yang diizinkan dalam kontrak ini.**
  - **Pengecualian yang disetujui Owner (remediasi 29 November 2026):** karena `SoftDeletes` ditambahkan pada lima model core untuk Q-20/Q-21/Q-28, controller V1 `OrderController`, `PengeluaranController`, dan `UserController` boleh memanggil `forceDelete()` agar kontrak hard-delete V1 dipulihkan. Ini bukan perubahan perilaku V1; ini restorasi perilaku `HEAD`. Guard pembayaran/owner dan generator kode V1 ikut disesuaikan agar tidak melemah.
  - Security fix V1 pada `RolePermissionController` dan dua request permission juga merupakan pengecualian yang disetujui: menolak semua `bi.*`, tanpa mengubah permission core V1.
- Jangan commit, push, merge, reset, checkout, atau stash.
- Database uji hanya `mysql/laundry_phase1_test`; gunakan `php artisan ... --env=testing`.
- Semua perhitungan uang memakai rupiah 2 desimal; basis pendapatan adalah `amount_applied`.
- Semua waktu bisnis memakai `Asia/Jakarta` melalui `BiClock`; penyimpanan tetap memakai timezone aplikasi.
- Representasi timestamp pada response API V2 memakai ISO 8601 UTC eksplisit berakhiran `Z` (mis. `2026-11-29T03:00:00Z`) melalui `FormatsUtcTimestamp`. Aturan expiry 1 jam tidak berubah.

## 2. Keputusan Owner tambahan

1. Refund dana attempt expired: kelas `jenis_refund = expired_funds`, dikecualikan dari plafon `amount_applied`, tetap approval Owner + `paid_at`, tetap masuk F-11/R-02 dan mengurangi F-12.
2. C-05: kohort bulanan, observation window M+1, returning = order valid pada M+1; jika window belum lengkap, status `Belum final`.
3. F-12: refund dipotong pada periode `paid_at`, F-12 boleh negatif, UI menyebut "sudah termasuk penyesuaian refund".
4. Completion: wajib bukti file/nomor referensi + nama penerima. Owner melakukan supervisi/koreksi; Admin/Karyawan menangani drop-off/pickup di outlet; Kurir hanya menangani pengantaran (delivery). Peran tidak pernah dipercaya dari body request—selalu berasal dari user terautentikasi/kebijakan server.
5. Region: provinsi → kota/kabupaten → kecamatan wajib; desa opsional.
6. Status legacy/proses_laundry: read-only, tanpa backfill/auto-mapping. **Penegakan hanya pada lapisan otorisasi/aplikasi V2** (transisi dan tulisan status lama ditolak). Owner tidak meminta constraint/check/trigger database; status lama masih dapat ditulis langsung ke database di luar aplikasi. Ini adalah risiko yang diterima, bukan jaminan database.

### 2.1 Keputusan remediasi UAT (29 November 2026)

- **Q-16:** pembayaran pesanan yang dibatalkan dikeluarkan dari F-04/Pendapatan bruto. `F-05` tetap mencatat uang diterima sebagai kas masuk. Refund belum dibayar menjadi kewajiban `F-22`; refund dibayar menjadi kas keluar pada `paid_at` (`F-11`, `F-12`). Refund pesanan batal tidak mengurangi F-04 dua kali.
- **#16:** Owner melakukan pengawasan/koreksi; Admin/Karyawan menangani drop-off dan pickup di outlet; Kurir hanya menangani delivery. Actor divalidasi backend dari user terautentikasi, bukan dari body request.
- **#14:** readiness KPI diaudit dan hanya diperbarui bila bisa dibuktikan; hasil audit ditulis di `BI_KPI_METADATA_AUDIT.md`.
- **#10:** penanda Q-12.5 bersifat satu arah. Penghapusan flag hanya lewat koreksi khusus Owner (`POST /expenses/{expense}/correct`) dengan alasan, bukti, actor, waktu, dan `bi_audit_trails`.
- **#9:** duplikasi expense manual dicegah backend dengan fingerprint deterministik server-side (`source_type:source_id:komponen` + deskripsi/nominal/tanggal); Owner dapat override dengan alasan dan audit.
- **#5/#19:** klien tidak boleh mengirim `change_amount` atau `parent_attempt_id`. Keduanya dihitung/ditentukan server; retry hanya lewat `POST /payments/{payment}/retry`.
- **#17:** semua timestamp API V2 memakai ISO 8601 UTC eksplisit berakhiran `Z`.
- **#11/#13:** RPT-13 memisahkan entri `count` dan rupiah. `mergeKpi()` menolak penggantian ringkasan bila keluarga satuan tidak sama.
- **#15:** label tetap `Selisih Pendapatan dan Pengeluaran` di backend, API V2, dashboard BI V2, laporan, PDF, Excel, dan dokumentasi. UI V1 lama tidak diubah.
- **#18:** refund `expired_funds` wajib membawa bukti (`evidence_type`, `evidence_reference`, `evidence_detail`) dan verifikasi Owner (`verified_amount`) sebelum dibayar. QD-13 memakai `VoidRegisterService` yang sama dengan RPT-12.
- **#4/#21/#22:** seeder permission V1 bersifat additive (`givePermissionTo()`), tidak `syncPermissions()`. `bi.*` tidak pernah dikelola lewat V1. `users.create` Admin dipertahankan; `RolePermissionTest` diselaraskan dengan seeder.

## 3. Shared services (sudah tersedia)

| Service | Method | Kontrak |
|---|---|---|
| `App\Services\V2\Shared\BiClock` | `now()`, `nowForDatabase()`, `toDatabase($moment)`, `oneHourFrom($moment)` | CarbonImmutable Asia/Jakarta, testable via `Carbon::setTestNow()`. |
| `App\Services\V2\Shared\BiPeriodService` | `resolve(array $input)` | Input `period=daily|weekly|monthly|yearly|custom`, `from`, `to`. Output `start`, `end`, `previous_start`, `previous_end`, versi `_db`, `cohort_observation_complete`. |
| `App\Services\V2\Shared\BiNumberService` | `money()`, `cents()`, `fromCents()`, `rate()` | Pembulatan 2 desimal; `rate()` null jika denominator 0. |
| `App\Services\V2\Shared\DiscountAllocator` | `allocate($subtotal, $discount, array $lineSubtotals)` | Return alokasi per line id, largest remainder, deterministik, jumlah tepat = diskon. |
| `App\Services\V2\Shared\BiAuditService` | `record($entityType, $entityId, $action, ?User $actor, ?string $reason, array $before, array $after)` | Menulis `bi_audit_trails`. |
| `App\Services\V2\Shared\BiAccessService` | `allow(User, string\|array)`, `has()`, `ownerOnly()` | Spatie + user overrides. |
| `App\Http\Controllers\Api\V2\V2Controller` | `success()`, `error()`, `actor()` | Response `{success,message,data}` / `{success,message,errors}`. |

## 4. Permission V2

Owner: semua permission.
Admin: semua kecuali `bi.payments.reopen`, `bi.refunds.approve`, `bi.regions.manage`, `bi.expense-categories.manage`.
Karyawan: `bi.dashboard.view`, `bi.reports.operational.view`, `bi.payments.view`, `bi.payments.create`, `bi.logistics.view`, `bi.logistics.update`, `bi.logistics.manage`, `bi.orders.view`, `bi.orders.manage`.
Kurir: `bi.dashboard.view`, `bi.logistics.view`, `bi.logistics.update`.

Daftar lengkap: `bi.dashboard.view`, `bi.finance.view`, `bi.reports.view`, `bi.reports.operational.view`, `bi.export`, `bi.payments.view`, `bi.payments.create`, `bi.payments.verify`, `bi.payments.reopen`, `bi.payments.audit`, `bi.refunds.request`, `bi.refunds.approve`, `bi.refunds.view`, `bi.expenses.view`, `bi.expenses.create`, `bi.expenses.manage`, `bi.expense-categories.manage`, `bi.customers.view`, `bi.customers.manage`, `bi.customers.review`, `bi.regions.view`, `bi.regions.manage`, `bi.logistics.view`, `bi.logistics.update`, `bi.logistics.manage`, `bi.orders.view`, `bi.orders.manage`, `bi.audit.view`, `bi.void.manage`.

`finance.manage` adalah permission V1 yang dipakai ulang oleh expense manual V2 (Q-12.5). Migrasi sinkron V2 memastikan Admin memilikinya seperti yang sudah ditetapkan `RolePermissionSeeder`, sementara Owner tetap memilikinya.

Permission `bi.*` **tidak dikelola melalui endpoint V1** `/role-permission` dan `/user-permission`. Kedua endpoint menolak nama berprefiks `bi.` pada validasi dan guard controller; daftar yang dikembalikan juga menyembunyikan `bi.*`. Matriks BI hanya diubah lewat migration/kontrak yang disetujui. Permission core V1 (36 nama dari `RolePermissionSeeder`) tetap dapat dikelola normal.

## 5. Kolom penting hasil migration

- `pembayaran`: `id_percobaan`, `parent_attempt_id`, `attempt_no`, `is_latest_attempt`, `expires_at`, `expired_at`, `verified_at/by`, `rejected_at/by/reason`, `reopened_at/by/reason`, `reopen_count`, `amount_received`, `amount_applied`, `change_amount`, `kode_metode`, `sumber`, `idempotency_key`, `payload_hash`, `void_*`, `deleted_at`. Status: `berhasil|menunggu|dibatalkan|kedaluwarsa`.
- `pesanan`: `customer_id`, `tipe_diskon`, `nilai_diskon`, `sub_status`, region codes, `fulfillment_type`, `nama_penerima`, `bukti_serah_terima`, `completed_at/by`, `void_*`, `deleted_at`.
- `detail_pesanan`: `alokasi_diskon`, `netto`.
- `pengeluaran`: `kategori_id`, `source_type`, `source_id`, `source_component`, `is_automatic`, `status_pengeluaran=berlaku|dibatalkan`, `biaya_benar_dikeluarkan`, `tidak_dapat_dikembalikan`, `bukti_biaya`, `duplicate_key` unique, `status_changed_*`, `void_*`, `deleted_at`.
- `antar_jemput`: `sumber=internal|landing`, `landing_reference`, region codes, `biaya_aktual`, `verified_at/by`, `void_*`, `deleted_at`.
- `users`: `deleted_at`.
- `waktu_layanan`: `estimasi_min_jam`, `estimasi_max_jam` (nullable; ditambahkan oleh migrasi V2 yang dijaga agar tidak duplikat jika migrasi historis dipulihkan).
- `refunds`: `jenis_refund=pembayaran|expired_funds`, `evidence_type`, `evidence_reference`, `evidence_detail`, `verified_amount`, `verified_at`, `verified_by` (migrasi `2026_11_29_000007`, additive/nullable).
- Tabel baru: `customers`, `customer_mapping_reviews`, `expense_categories`, `regions`, `region_imports`, `discount_allocations`, `payment_attempt_events`, `refunds`, `refund_events`, `expense_status_histories`, `bi_audit_trails`, `payment_reconciliations`.
- `customers.no_hp` sengaja **tidak unik** (index biasa) agar kandidat ambigu Q-26 dapat disimpan untuk tinjauan. Kode customer tetap unik.

## 6. Kontrak service per modul

### Payment (milik modul payment)
`App\Services\V2\Payment\PaymentAttemptService`
- `createAttempt(Pesanan $order, array $data, User $actor): Pembayaran`
  - `data`: `id_metode_pembayaran`, `jumlah_bayar`, `amount_received`, `jenis_pembayaran`, `catatan`, `idempotency_key` (UUID). `parent_attempt_id` dan `change_amount` dari klien ditolak; keduanya dikelola server.
  - Lock order (`lockForUpdate`), hitung outstanding dari `SUM(amount_applied)` payment berhasil non-void. `parent_attempt_id` internal hanya berasal dari endpoint retry.
  - Tunai: `berhasil`, `amount_received = applied + change`; non-tunai: `menunggu`, `change_amount = 0`, `expires_at = now + 1 jam` (initial dari create order, retry dari attempt baru).
  - Buat `id_percobaan` UUID, `attempt_no`, `is_latest_attempt`, `kode_metode`, event `created`, update `payment_reconciliations`.
- `verify(Pembayaran $attempt, User $actor, ?string $catatan = null): Pembayaran` — hanya owner/admin; tolak jika expired tanpa reopen. Transisi `kedaluwarsa` beserta event/audit/rekonsiliasi tetap di-commit sebelum konflik 409 dilempar (berlaku juga untuk `reject`).
- `reject(Pembayaran $attempt, User $actor, string $reason): Pembayaran`
- `expire(Pembayaran $attempt, ?User $actor): Pembayaran`
- `expireDueAttempts(?User $actor): int`
- `reopen(Pembayaran $attempt, User $actor, string $reason): Pembayaran` — owner only, perpanjang `expires_at` 1 jam, event `reopened`.
- `retry(Pembayaran $attempt, array $data, User $actor): Pembayaran` — satu-satunya jalur pembayaran ulang; menolak induk yang tidak memenuhi syarat; `parent_attempt_id` ditentukan server.
- `history(Pesanan $order)` — semua attempt + event, termasuk expired.

`App\Services\V2\Payment\RefundService`
- `request(array $data, User $actor): Refund`, `approve(Refund, User): Refund` (owner), `reject(...)`, `pay(Refund, User, string $referenceNumber): Refund`, `void(...)`.
- `jenis_refund=pembayaran` wajib nominal ≤ total applied sukses; `expired_funds` dikecualikan dari plafon.
- `expired_funds` wajib bukti (`evidence_type`, `evidence_reference`, `evidence_detail`) dan verifikasi Owner (`verified_amount` > 0, `verified_at/by`) sebelum `pay()`; approval tanpa verifikasi ditolak 422. `pay()` mencatat `paid_at` UTC eksplisit.

### Order & status (milik modul order)
`App\Services\V2\Order\OrderService`
- `create(array $data, User $actor): Pesanan` — multi-line, diskon persen/nominal, alokasi via `DiscountAllocator`, `customer_id` dari `CustomerService`, payment via `PaymentAttemptService::createAttempt`.
- `transition(Pesanan, string $status, User $actor, array $data = []): Pesanan` — hanya Menunggu→Diproses→Finishing→Selesai; batal hanya di Menunggu; `siap_diambil` sebagai `sub_status`.
- `complete(Pesanan, User $actor, array $data): Pesanan` — wajib `bukti_serah_terima` dan `nama_penerima`; actor sesuai fulfillment type.
- `void(Pesanan, User $actor, string $reason): Pesanan`.

### Customer & region
`App\Services\V2\Customer\CustomerService`
- `resolveOrCreateForOrder(array $data, ?Pesanan $order, User $actor): ?Customer` — cocokkan persis no_hp; ambigu → `customer_mapping_reviews` status `perlu_ditinjau`, tidak auto-merge.
- `review(int $reviewId, string $status, User $actor, ?string $reason)` — owner/admin.

`App\Services\V2\Region\RegionService`
- `import(array $rows, array $meta, User $actor): RegionImport` — owner only, source/version wajib.
- `validateChain(?string $provinsi, ?string $kota, ?string $kecamatan): bool`.

### Expense & logistics
`App\Services\V2\Expense\ExpenseService`
- `createManual(array $data, User $actor): Pengeluaran` — fingerprint server-side menolak duplikat 409; override Owner memakai `override_duplicate` + `override_reason` dan audit.
- `createAutomaticForTask(AntarJemput $task): ?Pengeluaran` — duplicate key `source_type:source_id:component`.
- `changeStatus(Pengeluaran, string $status, array $data, User $actor): Pengeluaran` — proof wajib saat menandai biaya benar terjadi; flag tidak dapat di-clear lewat jalur ini (422); history terpisah.
- `correct(Pengeluaran, array $data, User $actor): Pengeluaran` — owner only; satu-satunya jalur untuk menghapus flag Q-12.5; wajib alasan + `bukti_biaya`; audit trail.
- `void(Pengeluaran, User $actor, string $reason): Pengeluaran`.

`App\Services\V2\Logistics\LogisticsService`
- `createTask(array $data, User $actor): AntarJemput`; `verifyLanding(...)`, `assign(...)`, `updateStatus(...)`, `linkOrder(...)` (hanya setelah verified), `void(...)`.
- Saat task `selesai` dan `biaya_aktual > 0`, panggil `ExpenseService::createAutomaticForTask`.

### KPI & report
`App\Services\V2\Kpi\KpiService`
- `all(array $filters): array` mengembalikan semua O-01..O-13, F-01..F-21, C-01..C-09, S-01..S-09, L-01..L-12, D-01..D-07, R-01..R-03, QD-01..QD-20 dengan `value`, `unit`, `numerator`, `denominator`, `status`.
- `metric(string $code, array $filters): array`.
- Basis: `amount_applied`, Asia/Jakarta, exclude void/soft-deleted, refund `paid_at`, expense `status_pengeluaran=berlaku`.

`App\Services\V2\Report\ReportService`
- `definitions(): array` RPT-01..RPT-14.
- `data(string $reportId, array $filters): array` → `summary`, `details`, `metadata`, `filters`.
- RPT-11 memakai label tepat `Selisih Pendapatan dan Pengeluaran`. RPT-13 memisahkan `pending`/`kedaluwarsa` (count) dari `nominal_pending`/`nominal_kedaluwarsa` (rupiah, display-only); `nominal_tampilan_pending` dipertahankan untuk konsumen lama.
- `mergeKpi()` hanya menimpa ringkasan bila keluarga satuan sama; referensi KPI yang incompatible tetap dilampirkan sebagai `kpi_reference` tanpa mengubah nilai/detail. QD-13 dan RPT-12 memakai `VoidRegisterService` yang sama.
- Drill-down memakai query/filter yang sama dengan summary.

`App\Services\V2\Export\ExportService`
- `pdf(string $reportId, array $filters): string` (binary), `xlsx(...): string` (binary via ZipArchive, dua sheet).
- Nama file: `{report}-{period}-{timestamp}.pdf|xlsx`.

## 7. Route files (milik eksklusif tiap modul)

- `routes/api/v2/payments.php`, `refunds.php`, `expenses.php`, `customers.php`, `regions.php`, `orders.php`, `logistics.php`, `audit.php`, `kpi.php`, `reports.php`.
- File lain **jangan** mengubah `routes/api.php` (sudah me-require semua file di atas).
- Setiap route file membuka `Route::prefix('v2')->middleware('auth:sanctum')->group(...)` dan memakai middleware `permission:` yang sesuai.

## 8. Endpoint minimum

- Payments: `GET /payments`, `GET /payments/attempts/{order}`, `POST /payments`, `POST /payments/{payment}/verify`, `POST /payments/{payment}/reject`, `POST /payments/{payment}/expire`, `POST /payments/expire-due`, `POST /payments/{payment}/reopen`, `POST /payments/{payment}/retry`, `GET /payments/{payment}/history`.
- Refunds: `GET /refunds`, `POST /refunds`, `POST /refunds/{refund}/approve`, `POST /refunds/{refund}/reject`, `POST /refunds/{refund}/pay`, `POST /refunds/{refund}/void`.
- Expenses: `GET /expenses`, `POST /expenses`, `GET /expenses/{expense}/history`, `POST /expenses/{expense}/status`, `POST /expenses/{expense}/void`, `GET/POST /expense-categories`.
- Customers: `GET /customers`, `POST /customers`, `GET /customers/mapping-reviews`, `POST /customers/mapping-reviews/{review}/review`.
- Regions: `GET /regions`, `POST /regions/import`, `GET /regions/lookup`.
- Orders: `GET /orders`, `POST /orders`, `POST /orders/{order}/status`, `POST /orders/{order}/complete`, `POST /orders/{order}/void`.
- Logistics: `GET /tasks`, `POST /tasks`, `POST /tasks/{task}/verify`, `POST /tasks/{task}/assign`, `POST /tasks/{task}/status`, `POST /tasks/{task}/link-order`, `POST /tasks/{task}/void`.
- Audit: `GET /audit`, `GET /audit/payment-attempts`, `GET /audit/expense-status`, `GET /audit/refunds`, `GET /audit/void`.
- KPI: `GET /kpi/definitions`, `GET /kpi`, `GET /dashboard/owner`, `GET /dashboard/operational`, `GET /dashboard/courier`.
- Reports: `GET /reports`, `GET /reports/{report}`, `GET /reports/{report}/drilldown`, `GET /reports/{report}/export?format=pdf|xlsx`.

## 9. Testing

- Gunakan `RefreshDatabase`, seeder V1 + permission V2, controll clock `Carbon::setTestNow()`.
- `RolePermissionSeeder` wajib additive (`givePermissionTo()`), jangan `syncPermissions()`; jalankan ulang seeder setelah test suite karena `RefreshDatabase` mereset data seed.
- Nama test ditempatkan di `tests/Feature/V2` dan `tests/Unit/V2`.
- Testing wajib memeriksa database, nominal, relasi, dan audit trail — bukan hanya HTTP status.
