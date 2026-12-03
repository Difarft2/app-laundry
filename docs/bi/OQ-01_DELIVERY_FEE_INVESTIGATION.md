# OQ-01 — Investigasi Teknis Sumber Data Pendapatan Pengantaran

| Informasi | Detail |
|---|---|
| Tanggal | 1 Desember 2026 |
| Mode | Read-only (tidak ada perubahan source code, migration, database, API, UI) |
| Terkait | OOD-11 (Pendapatan Pengantaran terpisah dari Pendapatan Laundry) |
| Keputusan Owner | **OQ-01 (1 Des 2026, Final):** Antar-jemput gratis bagi pelanggan; tidak ada biaya penjemputan/pengantaran ditambahkan ke tagihan. `antar_jemput.biaya_aktual` adalah biaya operasional, bukan pendapatan pelanggan. FD-01B=0 selama kebijakan berlaku. OOD-11 bersyarat untuk masa depan. Jangan tambah field biaya pelanggan untuk kondisi saat ini. |
| Git status sebelum | `?? docs/bi/BI_FINANCIAL_REDESIGN_SPECIFICATION.md` |

## 1. Ringkasan Eksekutif

**Temuan utama:** Saat ini **tidak ditemukan data terpisah biaya antar-jemput yang dibebankan kepada pelanggan**. PRD v2.0.0 secara eksplisit menyatakan layanan antar-jemput gratis bagi pelanggan dan tidak ada biaya antar-jemput tambahan dibebankan ke tagihan pelanggan. Skema database, model, request validasi, service perhitungan pesanan, dan API saat ini tidak memiliki field biaya antar-jemput pelanggan. Yang ada adalah `antar_jemput.biaya_aktual`, yaitu **biaya aktual operasional/logistik** (biaya yang dikeluarkan bisnis), bukan pendapatan yang dibebankan ke pelanggan.

**Implikasi OOD-11:** OOD-11 mengasumsikan biaya antar-jemput dibebankan kepada pelanggan dan dicatat terpisah sebagai Pendapatan Pengantaran. Kondisi codebase saat ini **belum mendukung** pemisahan ini karena sumber datanya belum ada. Ini adalah gap data/model, bukan hanya gap pelaporan.

## 2. Bukti Tabel, Kolom, Model, dan Relasi

### 2.1 `pesanan`

- **Migration:** `backend/database/migrations/2026_11_15_174624_create_pesanan_table.php`
- **Kolom harga terkait:** `subtotal` (decimal 12,2), `diskon` (decimal 12,2), `total_harga` (decimal 12,2).
- **Kolom fulfillment/logistik terkait:** tidak ada biaya delivery; ada `fulfillment_type` ditambah di BI v2 migration (`delivery|dropoff|pickup_outlet`) - `backend/database/migrations/2026_11_29_000002_add_bi_v2_fields_to_core_tables.php`.
- **Model:** `backend/app/Models/Pesanan.php` - fillable mencakup `subtotal,diskon,total_harga,tipe_diskon,nilai_diskon,fulfillment_type,...` **tidak ada field biaya antar/jemput/ongkir**.

### 2.2 `detail_pesanan`

- **Migration:** `backend/database/migrations/2026_11_15_174625_create_detail_pesanan_table.php`
- **Kolom:** `id_layanan`, `nama_layanan`, `harga_satuan`, `jumlah`, `satuan`, `subtotal`, `catatan`.
- **BI v2 additions:** `alokasi_diskon`, `netto` (`2026_11_29_000002_add_bi_v2_fields_to_core_tables.php`).
- **Model:** `backend/app/Models/DetailPesanan.php` - tidak ada field delivery fee.

### 2.3 `antar_jemput`

- **Migration:** `backend/database/migrations/2026_11_15_174630_create_antar_jemput_table.php`
- **Kolom:** `id_pesanan`, `id_kurir`, `jenis_antar_jemput` (`penjemputan|pengantaran`), `status_antar_jemput`, `alamat_tujuan`, `jadwal`, `tanggal_selesai`, `catatan`, dll.
- **BI v2 additions:** `biaya_aktual` decimal(15,2) nullable, `provinsi/kota/kecamatan_code`, `landing_reference`, audit/void fields (`2026_11_29_000002_add_bi_v2_fields_to_core_tables.php`).
- **Model:** `backend/app/Models/AntarJemput.php` - `biaya_aktual` cast decimal:2.
- **Arti `biaya_aktual`:** biaya operasional aktual tugas antar-jemput. Digunakan oleh `ExpenseService` untuk pengeluaran otomatis (`SOURCE_COMPONENT_TASK_COST = 'biaya_aktual'`), `KpiSnapshot` L-10 fallback, `LogisticsService`, `ReportDataset`, `VoidRegisterService`. Ini **biaya bisnis (expense)**, bukan biaya yang ditagihkan ke pelanggan.

### 2.4 `layanan` / `waktu_layanan`

- **Migrations:** `2026_11_15_174615_create_waktu_layanan_table.php`, `2026_11_15_174619_create_layanan_table.php`.
- **Layanan:** `jenis_layanan` (`kiloan|satuan`), `jenis_finishing`, `harga`, `is_active`. Tidak ada jenis layanan delivery/ongkir.
- **Seeders:** tidak ditemukan seeder layanan antar/jemput/ongkir.

## 3. Lokasi Kode yang Menghitung/Menyimpan Biaya

| Area | File | Temuan |
|---|---|---|
| Perhitungan total pesanan | `backend/app/Services/V2/Order/OrderService.php` | `lineSubtotals` dari `harga_layanan * jumlah`; `subtotal=sum(lineSubtotals)`; diskon dihitung; `total_harga = subtotal-diskon`. **Tidak ada biaya antar/jemput/delivery fee.** |
| Validasi create order | `backend/app/Http/Requests/Api/V2/Order/StoreOrderRequest.php` | Memvalidasi `detail_pesanan`, diskon, pembayaran. **Tidak ada field delivery fee.** |
| Biaya aktual logistik | `backend/app/Services/V2/Logistics/LogisticsService.php` | Menerima/menyimpan `biaya_aktual` pada task; dipakai untuk expense otomatis. |
| Pengeluaran otomatis logistik | `backend/app/Services/V2/Expense/ExpenseService.php` | `SOURCE_COMPONENT_TASK_COST='biaya_aktual'`; membuat expense otomatis dari `task->biaya_aktual`. |
| KPI logistik | `backend/app/Services/V2/Kpi/KpiDefinitions.php`, `KpiSnapshot.php` | L-10 "Biaya logistik" = SUM pengeluaran otomatis dari tugas; fallback `biaya_aktual` tugas. |
| Reporting | `backend/app/Services/V2/Report/ReportDataset.php` | Menampilkan `biaya_aktual` tugas; bukan customer charge. |

## 4. Alur Data (Saat Ini)

1. **Order dibuat** via V2 endpoint dengan `detail_pesanan[]` (layanan laundry) + diskon opsional.
2. `StoreOrderRequest` memvalidasi line layanan, jumlah > 0, diskon.
3. `OrderService::create()` menghitung subtotal dari line layanan, diskon, total_harga = subtotal-diskon, menyimpan `pesanan` dan `detail_pesanan`.
4. `fulfillment_type` dapat `delivery/dropoff/pickup_outlet`, tetapi **tidak memengaruhi harga**.
5. Tugas antar-jemput dibuat di `antar_jemput` (penjemputan/pengantaran). Kurir dapat mencatat `biaya_aktual` operasional.
6. Saat task selesai, `ExpenseService` dapat membuat pengeluaran otomatis dari `biaya_aktual` (biaya bisnis), bukan pendapatan pelanggan.

**Tidak ada langkah** di mana biaya antar-jemput dibebankan ke pelanggan atau disimpan sebagai komponen harga pesanan.

## 5. Jawaban Pertanyaan Investigasi

| Pertanyaan | Jawaban | Bukti |
|---|---|---|
| Apakah pelanggan saat ini dikenakan biaya antar-jemput? | **Tidak, berdasarkan PRD dan implementasi saat ini.** | PRD 7.1: "Layanan antar-jemput diberikan secara gratis kepada pelanggan... Tidak ada biaya antar-jemput tambahan yang dibebankan ke tagihan pelanggan." Tidak ada field/request/calculation di codebase. |
| Jika iya, nominal dan di mana disimpan? | **Tidak ada nominal customer delivery fee.** Ada `antar_jemput.biaya_aktual` tapi itu biaya operasional bisnis. | Model/migration antar_jemput; ExpenseService/KpiSnapshot. |
| Apakah biaya penjemputan dan pengantaran dipisahkan? | **Untuk biaya operasional:** bisa dipisah berdasarkan `jenis_antar_jemput` (`penjemputan|pengantaran`) di `antar_jemput`. **Untuk biaya yang dibebankan ke pelanggan:** tidak ada. | `antar_jemput.jenis_antar_jemput`. |
| Apakah satu pesanan dapat memiliki penjemputan dan pengantaran dengan biaya berbeda? | **Biaya operasional:** secara data dimungkinkan karena task terpisah per jenis; `biaya_aktual` ada per task. **Biaya pelanggan:** tidak ada. | skema antar_jemput, relasi hasMany. |
| Apakah biaya masuk `total_harga`, subtotal, atau field lain? | **Tidak ada biaya customer delivery.** `total_harga` saat ini = subtotal line laundry - diskon. | OrderService V2. |
| Apakah dapat diidentifikasi terpisah dari pendapatan layanan laundry? | **Tidak untuk pendapatan pelanggan saat ini, karena datanya tidak ada.** | Tidak ada field/line item. |
| Apakah ada kondisi pengantaran gratis atau biaya hanya pada salah satu tahap? | **PRD menyatakan gratis.** Implementasi tidak punya logika biaya kondisional. | PRD 7.1. |
| Apakah data historis dapat membedakan biaya laundry dan biaya pengantaran? | **Tidak.** Tidak ada field historis customer delivery fee di pesanan/detail_pesanan/pembayaran. `biaya_aktual` historis hanya mencatat biaya operasional, bukan pendapatan. | pemeriksaan skema/model. |

## 6. Gap yang Ditemukan

1. **Tidak ada sumber data Pendapatan Pengantaran pelanggan.** OOD-11 membutuhkan pemisahan, tetapi data tidak tersimpan.
2. **`biaya_aktual` ambigu jika dibaca tanpa konteks.** Ini biaya operasional, bukan pendapatan. Penamaan di laporan internal harus tetap jelas.
3. **`total_harga` saat ini hanya laundry-diskon.** Jika delivery fee dibebankan ke pelanggan, perlu keputusan apakah masuk `total_harga` dan bagaimana komponen dipisah.
4. **Tidak ada model line item non-laundry.** `detail_pesanan` saat ini berasumsi baris layanan laundry (`id_layanan` wajib).
5. **Data historis tidak dapat direkonstruksi** untuk memisahkan pendapatan laundry vs pengantaran pelanggan, karena fee pelanggan tidak pernah dicatat.
6. **Konflik kebijakan bisnis:** PRD menyatakan antar-jemput gratis. OOD-11 menyatakan biaya antar-jemput dibebankan ke pelanggan dicatat terpisah. Ini keputusan Owner baru yang mengubah asumsi PRD; perlu dicatat sebagai perubahan kebijakan, bukan diasumsikan sudah berlaku historis.

## 7. Rekomendasi Desain Minimal (Tanpa Migration)

> Rekomendasi desain saja. **Tidak ada migration/implementasi dilakukan.**

### Opsi A — Field terpisah di `pesanan` (minimal)

Tambahkan kolom pada `pesanan` (desain masa depan):
- `biaya_pengantaran` decimal(12,2) default 0
- `biaya_penjemputan` decimal(12,2) default 0 (jika diperlukan pemisahan)
- atau satu `delivery_fee` + `delivery_fee_type`/`pickup_fee`

Aturan:
- `subtotal` tetap subtotal layanan laundry.
- `total_harga` = `subtotal - diskon + biaya_pengantaran + biaya_penjemputan` (perlu keputusan Owner).
- FD-01A = nilai jasa laundry final; FD-01B = biaya antar-jemput dibebankan pelanggan; FD-01 = A+B.
- Piutang/kas mengikuti `total_harga` final yang dibayar pelanggan.

**Pro:** sederhana. **Kontra:** kurang fleksibel jika ada banyak komponen; perlu keputusan apakah pickup dan delivery dipisah.

### Opsi B — Line item komponen di `detail_pesanan` / tabel komponen harga

Tambahkan tipe baris, mis. `line_type` (`laundry_service|delivery_fee|pickup_fee|other_fee`) atau tabel `order_charges`.

**Pro:** fleksibel, auditable. **Kontra:** perubahan lebih besar pada kalkulasi, UI, dan laporan.

### Opsi C — Layanan khusus "Antar/Jemput" di master layanan

Membuat layanan dengan jenis khusus. **Tidak disarankan** karena mencampur konsep jasa laundry dengan biaya logistik dan berisiko merusak KPI layanan/laundry.

### Rekomendasi minimal

**Opsi A** untuk MVP, dengan dua field terpisah `biaya_penjemputan` dan `biaya_pengantaran` (keduanya default 0), karena:
- menjawab OOD-11 langsung;
- memisahkan penjemputan/pengantaran;
- tidak mengganggu detail layanan laundry;
- memudahkan FD-01A/FD-01B.

Keputusan Owner yang tetap diperlukan sebelum desain final:
1. Apakah biaya dikenakan pada penjemputan, pengantaran, atau keduanya?
2. Apakah nominal tetap, per jarak, per zona, atau manual?
3. Apakah masuk `total_harga` yang sama dengan tagihan laundry?
4. Bagaimana perlakuan diskon: diskon tidak berlaku untuk biaya antar-jemput kecuali diputuskan lain.
5. Bagaimana data historis: periode sebelum fitur aktif = FD-01B 0, bukan NULL yang diasumsikan.
6. Apakah PRD 7.1 ("gratis") resmi diubah oleh keputusan Owner ini?

## 8. Konfirmasi Batasan

- Investigasi dilakukan read-only.
- Tidak ada source code, migration, database, API, atau UI yang diubah.
- Tidak ada commit/push.
- Tidak ada asumsi field tanpa bukti; field delivery fee pelanggan **tidak ditemukan**.

