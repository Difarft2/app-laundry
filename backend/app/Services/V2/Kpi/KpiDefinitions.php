<?php

namespace App\Services\V2\Kpi;

use App\Services\V2\Shared\BiClock;

/**
 * Single source of truth for the V2 KPI catalogue (O-01..O-13, F-01..F-22,
 * C-01..C-09, S-01..S-09, L-01..L-12, D-01..D-07, R-01..R-03, QD-01..QD-20).
 */
final class KpiDefinitions
{
    public const GROUP_ORDERS = 'orders';
    public const GROUP_FINANCE = 'finance';
    public const GROUP_CUSTOMERS = 'customers';
    public const GROUP_SERVICES = 'services';
    public const GROUP_LOGISTICS = 'logistics';
    public const GROUP_DISCOUNTS = 'discounts';
    public const GROUP_REFUNDS = 'refunds';
    public const GROUP_DATA_QUALITY = 'data_quality';

    public const GROUPS = [
        self::GROUP_ORDERS,
        self::GROUP_FINANCE,
        self::GROUP_CUSTOMERS,
        self::GROUP_SERVICES,
        self::GROUP_LOGISTICS,
        self::GROUP_DISCOUNTS,
        self::GROUP_REFUNDS,
        self::GROUP_DATA_QUALITY,
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $definitions = [];

        $add = static function (
            string $code,
            string $group,
            string $label,
            string $unit,
            string $formula,
            string $source,
            string $grain,
            string $readiness,
            array $filters = []
        ) use (&$definitions): void {
            $definitions[$code] = [
                'code' => $code,
                'label' => $label,
                'group' => $group,
                'unit' => $unit,
                'formula' => $formula,
                'source' => $source,
                'grain' => $grain,
                'filters' => array_values(array_unique(array_merge(['period', 'from', 'to', 'compare'], $filters))),
                'timezone' => BiClock::TIMEZONE,
                'readiness' => $readiness,
                'basis' => $group === self::GROUP_FINANCE ? 'amount_applied' : null,
            ];
        };

        // O — Pesanan dan operasional.
        $add('O-01', self::GROUP_ORDERS, 'Jumlah pesanan masuk', 'count', 'COUNT(id_pesanan) berdasarkan tanggal_masuk; termasuk yang kemudian batal, tidak termasuk void/soft delete', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('O-02', self::GROUP_ORDERS, 'Jumlah pesanan selesai', 'count', 'COUNT(id_pesanan) dengan status_pesanan = selesai berdasarkan tanggal_selesai', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('O-03', self::GROUP_ORDERS, 'Jumlah pesanan batal', 'count', 'COUNT transisi status_selanjutnya = dibatalkan berdasarkan tanggal_perubahan', 'riwayat_status_pesanan + pesanan', '1 baris per transisi status', 'Siap');
        $add('O-04', self::GROUP_ORDERS, 'Pesanan aktif', 'count', 'COUNT pesanan dengan status menunggu/diproses/finishing (siap_diambil diagregasi ke finishing)', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('O-05', self::GROUP_ORDERS, 'Distribusi status', 'count', 'COUNT pesanan per status; siap_diambil diagregasi ke finishing pada grup utama', 'pesanan', '1 baris per pesanan', 'Sebagian');
        $add('O-06', self::GROUP_ORDERS, 'Rata-rata nilai pesanan', 'rupiah', 'SUM(total_harga) / COUNT(id_pesanan) pesanan tidak batal dan tidak void', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('O-07', self::GROUP_ORDERS, 'Lead time pesanan', 'jam', 'AVG(tanggal_selesai - tanggal_masuk) pada pesanan selesai yang memiliki kedua tanggal', 'pesanan', '1 baris per pesanan selesai', 'Sebagian');
        $add('O-08', self::GROUP_ORDERS, 'Ketepatan waktu', 'count', 'COUNT pesanan selesai dengan tanggal_selesai <= estimasi_selesai', 'pesanan', '1 baris per pesanan selesai', 'Sebagian');
        $add('O-09', self::GROUP_ORDERS, 'Tingkat tepat waktu', 'percent', 'COUNT(tepat waktu) / COUNT(pesanan selesai dengan estimasi dan tanggal selesai)', 'pesanan', '1 baris per pesanan selesai', 'Sebagian');
        $add('O-10', self::GROUP_ORDERS, 'Pesanan tidak dapat dinilai', 'count', 'COUNT pesanan selesai tanpa estimasi_selesai atau tanggal_selesai', 'pesanan', '1 baris per pesanan selesai', 'Siap');
        $add('O-11', self::GROUP_ORDERS, 'Antrean per status', 'count', 'COUNT pesanan aktif per status menunggu/diproses/finishing', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('O-12', self::GROUP_ORDERS, 'WIP', 'count', 'COUNT pesanan dengan status diproses atau finishing (termasuk siap_diambil)', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('O-13', self::GROUP_ORDERS, 'Pesanan siap diserahkan', 'count', 'COUNT pesanan finishing dengan sub_status = siap_diambil atau status = siap_diambil', 'pesanan', '1 baris per pesanan', 'Sebagian');

        // F — Keuangan (semua penerimaan memakai amount_applied).
        $add('F-01', self::GROUP_FINANCE, 'Nilai pesanan bruto', 'rupiah', 'SUM(subtotal) detail pesanan pada pesanan tidak batal dan tidak void', 'pesanan + detail_pesanan', '1 baris per pesanan', 'Siap');
        $add('F-02', self::GROUP_FINANCE, 'Total diskon', 'rupiah', 'SUM(diskon) pesanan tidak batal dan tidak void', 'pesanan', '1 baris per pesanan', 'Sebagian');
        $add('F-03', self::GROUP_FINANCE, 'Nilai pesanan neto', 'rupiah', 'SUM(total_harga) pesanan tidak batal dan tidak void', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('F-04', self::GROUP_FINANCE, 'Penerimaan bruto', 'rupiah', 'SUM(amount_applied) pembayaran berhasil tidak void pada pesanan yang tidak dibatalkan; tanggal = COALESCE(verified_at, tanggal_pembayaran)', 'pembayaran + pesanan', '1 baris per percobaan berhasil', 'Siap');
        $add('F-05', self::GROUP_FINANCE, 'Uang diterima', 'rupiah', 'SUM(amount_received) semua pembayaran berhasil tidak void, termasuk pesanan dibatalkan; kas masuk, bukan pendapatan', 'pembayaran + pesanan', '1 baris per percobaan berhasil', 'Siap');
        $add('F-06', self::GROUP_FINANCE, 'Kembalian tunai', 'rupiah', 'SUM(change_amount) pembayaran tunai berhasil tidak void; bukan pendapatan', 'pembayaran', '1 baris per percobaan tunai', 'Sebagian');
        $add('F-07', self::GROUP_FINANCE, 'Pembayaran per metode', 'rupiah', 'SUM(amount_applied) per kode/id metode pada pembayaran berhasil tidak void', 'pembayaran + metode_pembayaran', '1 baris per percobaan berhasil', 'Sebagian', ['metode']);
        $add('F-08', self::GROUP_FINANCE, 'Pembayaran pending', 'rupiah', 'COUNT dan SUM(jumlah_bayar) percobaan menunggu yang belum melewati jendela 1 jam; jumlah_bayar hanya untuk tampilan', 'pembayaran + pesanan', '1 baris per percobaan pending', 'Sebagian', ['metode']);
        $add('F-09', self::GROUP_FINANCE, 'Total piutang', 'rupiah', 'SUM(max(0, total_harga - SUM(amount_applied) pembayaran berhasil sampai akhir periode))', 'pesanan + pembayaran', '1 baris per pesanan aktif', 'Sebagian');
        $add('F-10', self::GROUP_FINANCE, 'Jumlah pesanan belum lunas', 'count', 'COUNT pesanan aktif dengan piutang > 0', 'pesanan + pembayaran', '1 baris per pesanan aktif', 'Sebagian');
        $add('F-11', self::GROUP_FINANCE, 'Refund', 'rupiah', 'SUM(nominal) semua refund status dibayarkan tidak void berdasarkan paid_at, termasuk expired_funds dan refund pesanan dibatalkan; kas keluar, bukan penurun F-04', 'refunds', '1 baris per refund dibayarkan', 'Siap');
        $add('F-12', self::GROUP_FINANCE, 'Pendapatan aktual', 'rupiah', 'F-04 - refund dibayarkan pada paid_at untuk pesanan tidak dibatalkan; refund pesanan dibatalkan tidak mengurangi F-04 dua kali; boleh negatif', 'pembayaran + refunds + pesanan', 'periode yang sama', 'Siap');
        $add('F-13', self::GROUP_FINANCE, 'Total pengeluaran', 'rupiah', 'SUM(jumlah) pengeluaran status_pengeluaran = berlaku, tidak void, otomatis dan manual; termasuk biaya tidak dapat dikembalikan dari transaksi batal', 'pengeluaran', '1 baris per pengeluaran berlaku', 'Sebagian', ['kategori']);
        $add('F-14', self::GROUP_FINANCE, 'Selisih Pendapatan dan Pengeluaran', 'rupiah', 'F-12 - F-13; F-12 memakai refund recognized pada paid_at, bukan refund pesanan dibatalkan; bukan laba bersih akuntansi', 'pembayaran + refunds + pengeluaran + pesanan', 'periode yang sama', 'Siap');
        $add('F-15', self::GROUP_FINANCE, 'Collection rate', 'percent', 'F-04 / F-03', 'pembayaran + pesanan', 'periode yang sama', 'Sebagian');
        $add('F-16', self::GROUP_FINANCE, 'Rata-rata pembayaran per pesanan', 'rupiah', 'F-04 / COUNT(DISTINCT id_pesanan) pembayaran berhasil', 'pembayaran', '1 baris per pesanan berbayar', 'Sebagian');
        $add('F-17', self::GROUP_FINANCE, 'Rasio refund', 'percent', 'F-11 / F-04', 'refunds + pembayaran', 'periode yang sama', 'Sebagian');
        $add('F-18', self::GROUP_FINANCE, 'Percobaan kedaluwarsa', 'rupiah', 'COUNT dan SUM(jumlah_bayar) percobaan transfer/QRIS yang melewati 1 jam tanpa verifikasi; bukan pendapatan', 'pembayaran', '1 baris per percobaan kedaluwarsa', 'Sebagian', ['metode']);
        $add('F-19', self::GROUP_FINANCE, 'Pembukaan kembali pembayaran', 'count', 'COUNT percobaan kedaluwarsa yang reopened_at/is_latest oleh Owner', 'pembayaran + payment_attempt_events', '1 baris per percobaan', 'Sebagian');
        $add('F-20', self::GROUP_FINANCE, 'Percobaan pembayaran ulang', 'count', 'COUNT percobaan dengan parent_attempt_id tidak null; COUNT(DISTINCT id_pesanan) sebagai pesanan dengan pembayaran ulang', 'pembayaran', '1 baris per percobaan ulang', 'Sebagian');
        $add('F-21', self::GROUP_FINANCE, 'Biaya aktual dari transaksi batal', 'rupiah', 'SUM(jumlah) pengeluaran berlaku dengan sumber transaksi dibatalkan dan tidak_dapat_dikembalikan = true; bagian dari F-13', 'pengeluaran + transaksi sumber', '1 baris per pengeluaran berlaku', 'Sebagian');
        $add('F-22', self::GROUP_FINANCE, 'Kewajiban refund', 'rupiah', 'SUM(nominal) refund tidak void berstatus diajukan/disetujui yang diajukan pada atau sebelum akhir periode dan belum dibayarkan pada akhir periode; bukan kas keluar periode berjalan', 'refunds', '1 baris per refund belum dibayar', 'Siap');

        // C — Pelanggan dan kohort.
        $add('C-01', self::GROUP_CUSTOMERS, 'Pelanggan aktif', 'count', 'COUNT(DISTINCT customer_id) dengan minimal satu pesanan tidak batal dan tidak void pada periode', 'pesanan + customers', '1 baris per pelanggan per periode', 'Belum siap');
        $add('C-02', self::GROUP_CUSTOMERS, 'Pelanggan baru', 'count', 'COUNT customer_id dengan pesanan pertama valid seumur hidup pada periode', 'pesanan + customers', '1 baris per pelanggan', 'Belum siap');
        $add('C-03', self::GROUP_CUSTOMERS, 'Pelanggan berulang', 'count', 'C-01 - C-02; pelanggan aktif yang memiliki pesanan valid sebelum periode', 'pesanan + customers', '1 baris per pelanggan per periode', 'Belum siap');
        $add('C-04', self::GROUP_CUSTOMERS, 'Repeat rate', 'percent', 'C-03 / C-01', 'pesanan + customers', '1 baris per pelanggan per periode', 'Belum siap');
        $add('C-05', self::GROUP_CUSTOMERS, 'Retensi kohort', 'percent', 'COUNT(pelanggan kohort dengan pesanan valid pada M+1) / COUNT(pelanggan kohort bulan M); kohort bulanan berdasarkan pesanan pertama valid', 'pesanan + customers', '1 baris per kohort bulan', 'Siap', ['kohort']);
        $add('C-06', self::GROUP_CUSTOMERS, 'Frekuensi pesanan', 'ratio', 'COUNT(pesanan valid) / COUNT(DISTINCT customer_id) pada periode', 'pesanan', '1 baris per pelanggan per periode', 'Belum siap');
        $add('C-07', self::GROUP_CUSTOMERS, 'Nilai pesanan pelanggan seumur hidup', 'rupiah', 'SUM(total_harga) kumulatif per customer_id sampai akhir periode; nilai pesanan neto, bukan kas', 'pesanan + customers', '1 baris per pelanggan', 'Belum siap');
        $add('C-08', self::GROUP_CUSTOMERS, 'Pelanggan tanpa customer_id', 'count', 'COUNT pesanan dengan customer_id null pada periode', 'pesanan', '1 baris per pesanan', 'Belum siap');
        $add('C-09', self::GROUP_CUSTOMERS, 'Ukuran kohort', 'count', 'COUNT(DISTINCT customer_id) per kohort pesanan pertama valid pada periode', 'pesanan + customers', '1 baris per kohort bulan', 'Siap', ['kohort']);

        // S — Layanan.
        $add('S-01', self::GROUP_SERVICES, 'Jumlah baris layanan', 'count', 'COUNT(id_detail_pesanan) pada pesanan tidak void dalam periode', 'detail_pesanan + pesanan', '1 baris per layanan', 'Siap', ['layanan']);
        $add('S-02', self::GROUP_SERVICES, 'Jumlah pesanan per layanan', 'count', 'COUNT(DISTINCT id_pesanan) per layanan', 'detail_pesanan + pesanan', '1 baris per layanan', 'Siap', ['layanan']);
        $add('S-03', self::GROUP_SERVICES, 'Total kuantitas', 'quantity', 'SUM(jumlah) per satuan dan layanan; satuan berbeda tidak digabung', 'detail_pesanan + pesanan', '1 baris per layanan per satuan', 'Siap', ['layanan', 'satuan']);
        $add('S-04', self::GROUP_SERVICES, 'Nilai bruto layanan', 'rupiah', 'SUM(subtotal) per layanan memakai snapshot detail_pesanan', 'detail_pesanan + pesanan', '1 baris per layanan', 'Siap', ['layanan']);
        $add('S-05', self::GROUP_SERVICES, 'Diskon dialokasikan', 'rupiah', 'SUM(alokasi_diskon) dengan alokasi proporsional presisi penuh dan sisa pembulatan deterministik (Q-29)', 'pesanan + detail_pesanan + discount_allocations', '1 baris per layanan', 'Sebagian', ['layanan']);
        $add('S-06', self::GROUP_SERVICES, 'Nilai neto layanan', 'rupiah', 'S-04 - S-05 per layanan', 'detail_pesanan + pesanan', '1 baris per layanan', 'Sebagian', ['layanan']);
        $add('S-07', self::GROUP_SERVICES, 'Layanan populer', 'count', 'Peringkat layanan berdasarkan metrik eksplisit: pesanan/baris/kuantitas/nilai (default kuantitas)', 'detail_pesanan + pesanan', '1 baris per layanan', 'Sebagian', ['layanan', 'metrik']);
        $add('S-08', self::GROUP_SERVICES, 'Tren layanan', 'rupiah', 'SUM(subtotal) dan SUM(jumlah) layanan per periode', 'detail_pesanan + pesanan', '1 baris per layanan per periode', 'Siap', ['layanan']);
        $add('S-09', self::GROUP_SERVICES, 'Selisih alokasi diskon', 'rupiah', 'SUM(SUM(alokasi baris) - diskon pesanan) per pesanan; harus 0', 'pesanan + detail_pesanan + discount_allocations', '1 baris per pesanan', 'Belum siap');

        // L — Logistik.
        $add('L-01', self::GROUP_LOGISTICS, 'Permintaan pickup', 'count', 'COUNT tugas penjemputan dengan sumber = landing', 'antar_jemput', '1 baris per tugas', 'Siap');
        $add('L-02', self::GROUP_LOGISTICS, 'Pickup terverifikasi', 'count', 'COUNT tugas landing dengan status bukan menunggu_verifikasi dan bukan gagal', 'antar_jemput', '1 baris per tugas', 'Siap');
        $add('L-03', self::GROUP_LOGISTICS, 'Pickup ditolak', 'count', 'COUNT tugas landing status gagal sebelum penugasan (id_kurir null)', 'antar_jemput', '1 baris per tugas', 'Siap');
        $add('L-04', self::GROUP_LOGISTICS, 'Tugas pickup selesai', 'count', 'COUNT tugas penjemputan status selesai berdasarkan tanggal_selesai', 'antar_jemput', '1 baris per tugas', 'Siap');
        $add('L-05', self::GROUP_LOGISTICS, 'Tugas pengantaran selesai', 'count', 'COUNT tugas pengantaran status selesai berdasarkan tanggal_selesai', 'antar_jemput', '1 baris per tugas', 'Siap');
        $add('L-06', self::GROUP_LOGISTICS, 'Rata-rata durasi pickup', 'jam', 'AVG(tanggal_selesai - jadwal) pada penjemputan selesai', 'antar_jemput', '1 baris per tugas', 'Sebagian');
        $add('L-07', self::GROUP_LOGISTICS, 'Rata-rata durasi pengantaran', 'jam', 'AVG(tanggal_selesai - jadwal) pada pengantaran selesai', 'antar_jemput', '1 baris per tugas', 'Sebagian');
        $add('L-08', self::GROUP_LOGISTICS, 'Konversi pickup ke pesanan', 'percent', 'COUNT(pickup terverifikasi dengan id_pesanan) / COUNT(pickup terverifikasi)', 'antar_jemput', '1 baris per tugas', 'Sebagian');
        $add('L-09', self::GROUP_LOGISTICS, 'Distribusi wilayah', 'count', 'COUNT tugas per kecamatan/kota_kabupaten dari master wilayah', 'antar_jemput + regions', '1 baris per tugas', 'Sebagian', ['wilayah']);
        $add('L-10', self::GROUP_LOGISTICS, 'Biaya logistik', 'rupiah', 'SUM(jumlah) pengeluaran otomatis berlaku bersumber dari tugas; fallback biaya_aktual tugas tanpa pengeluaran', 'antar_jemput + pengeluaran', '1 baris per tugas', 'Sebagian');
        $add('L-11', self::GROUP_LOGISTICS, 'Aktivitas kurir', 'count', 'COUNT tugas per id_kurir sebagai jejak audit, bukan ranking', 'antar_jemput + users', '1 baris per tugas', 'Siap', ['kurir']);
        $add('L-12', self::GROUP_LOGISTICS, 'Tugas gagal', 'count', 'COUNT status_antar_jemput = gagal per jenis', 'antar_jemput', '1 baris per tugas', 'Siap', ['jenis']);

        // D — Diskon.
        $add('D-01', self::GROUP_DISCOUNTS, 'Jumlah pesanan diskon', 'count', 'COUNT pesanan dengan diskon > 0', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('D-02', self::GROUP_DISCOUNTS, 'Total diskon', 'rupiah', 'SUM(diskon) pesanan tidak batal dan tidak void', 'pesanan', '1 baris per pesanan', 'Sebagian');
        $add('D-03', self::GROUP_DISCOUNTS, 'Diskon persentase', 'count', 'COUNT dan SUM(nilai_diskon) pesanan dengan tipe_diskon = persen', 'pesanan', '1 baris per pesanan', 'Sebagian', ['tipe_diskon']);
        $add('D-04', self::GROUP_DISCOUNTS, 'Diskon nominal', 'count', 'COUNT dan SUM(diskon) pesanan dengan tipe_diskon = nominal', 'pesanan', '1 baris per pesanan', 'Sebagian', ['tipe_diskon']);
        $add('D-05', self::GROUP_DISCOUNTS, 'Rata-rata diskon', 'rupiah', 'D-02 / D-01', 'pesanan', '1 baris per pesanan berdiskon', 'Siap');
        $add('D-06', self::GROUP_DISCOUNTS, 'Rasio diskon', 'percent', 'D-02 / F-01', 'pesanan', 'periode yang sama', 'Siap');
        $add('D-07', self::GROUP_DISCOUNTS, 'Ketepatan alokasi diskon', 'count', 'COUNT pesanan dengan SUM(alokasi baris) <> diskon pesanan; harus 0', 'pesanan + detail_pesanan + discount_allocations', '1 baris per pesanan', 'Sebagian');

        // R — Refund.
        $add('R-01', self::GROUP_REFUNDS, 'Jumlah refund', 'count', 'COUNT refund tidak void (komitmen ditampilkan terpisah; kas memakai dibayarkan)', 'refunds', '1 baris per refund', 'Sebagian');
        $add('R-02', self::GROUP_REFUNDS, 'Total refund', 'rupiah', 'SUM(nominal) refund status dibayarkan tidak void berdasarkan paid_at', 'refunds', '1 baris per refund dibayarkan', 'Sebagian');
        $add('R-03', self::GROUP_REFUNDS, 'Refund per metode', 'rupiah', 'SUM(nominal) refund dibayarkan per metode pengembalian', 'refunds', '1 baris per refund dibayarkan', 'Sebagian', ['metode']);

        // QD — Kualitas data.
        $add('QD-01', self::GROUP_DATA_QUALITY, 'Pembayaran berhasil tanpa amount_applied', 'count', 'COUNT pembayaran berhasil dengan amount_applied = 0 atau null', 'pembayaran', '1 baris per percobaan berhasil', 'Siap');
        $add('QD-02', self::GROUP_DATA_QUALITY, 'amount_applied berbeda dari jumlah_bayar', 'count', 'COUNT pembayaran berhasil dengan amount_applied <> jumlah_bayar (bisa wajar karena kembalian)', 'pembayaran', '1 baris per percobaan berhasil', 'Siap');
        $add('QD-03', self::GROUP_DATA_QUALITY, 'Pesanan tanpa customer_id', 'count', 'COUNT pesanan dengan customer_id null', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('QD-04', self::GROUP_DATA_QUALITY, 'Pengeluaran tanpa kategori master', 'count', 'COUNT pengeluaran berlaku tanpa kategori_id', 'pengeluaran + expense_categories', '1 baris per pengeluaran', 'Siap');
        $add('QD-05', self::GROUP_DATA_QUALITY, 'Pengeluaran tanpa sumber', 'count', 'COUNT pengeluaran otomatis tanpa source_type/source_id', 'pengeluaran', '1 baris per pengeluaran', 'Siap');
        $add('QD-06', self::GROUP_DATA_QUALITY, 'Tugas antar-jemput tanpa pesanan', 'count', 'COUNT tugas internal dengan id_pesanan null', 'antar_jemput', '1 baris per tugas', 'Siap');
        $add('QD-07', self::GROUP_DATA_QUALITY, 'Pesanan selesai tanpa tanggal selesai', 'count', 'COUNT pesanan status selesai dengan tanggal_selesai null', 'pesanan', '1 baris per pesanan', 'Siap');
        $add('QD-08', self::GROUP_DATA_QUALITY, 'Pembayaran pesanan batal tanpa refund', 'count', 'COUNT pesanan batal yang memiliki pembayaran berhasil tetapi tidak ada refund tidak void', 'pesanan + pembayaran + refunds', '1 baris per pesanan', 'Sebagian');
        $add('QD-09', self::GROUP_DATA_QUALITY, 'Duplikasi pengeluaran sumber', 'count', 'COUNT grup source_type + source_id + komponen dengan lebih dari satu pengeluaran berlaku', 'pengeluaran', '1 baris per grup sumber', 'Siap');
        $add('QD-10', self::GROUP_DATA_QUALITY, 'Refund melebihi pembayaran', 'count', 'COUNT pesanan dengan total refund dibayarkan > total amount_applied berhasil', 'refunds + pembayaran', '1 baris per pesanan', 'Sebagian');
        $add('QD-11', self::GROUP_DATA_QUALITY, 'Rekonsiliasi tunai', 'count', 'COUNT pembayaran tunai berhasil dengan amount_received - amount_applied - change_amount <> 0', 'pembayaran', '1 baris per percobaan tunai', 'Siap');
        $add('QD-12', self::GROUP_DATA_QUALITY, 'Kedaluwarsa diverifikasi tanpa pembukaan kembali', 'count', 'COUNT percobaan dengan jejak verifikasi kedaluwarsa tanpa reopened_at/event reopened', 'pembayaran + payment_attempt_events', '1 baris per percobaan', 'Sebagian');
        $add('QD-13', self::GROUP_DATA_QUALITY, 'Data void masuk KPI', 'count', 'COUNT baris pada register void (VoidRegisterService) dalam jendela snapshot dan filter jenis_data aktif; dipakai untuk rekonsiliasi RPT-12', 'pesanan + pembayaran + refunds + pengeluaran + antar_jemput', '1 baris per transaksi void', 'Siap', ['jenis_data']);
        $add('QD-14', self::GROUP_DATA_QUALITY, 'Pemetaan pelanggan belum ditinjau', 'count', 'COUNT customer_mapping_reviews dengan status perlu_ditinjau', 'customer_mapping_reviews', '1 baris per kandidat', 'Siap');
        $add('QD-15', self::GROUP_DATA_QUALITY, 'Wilayah tidak terpetakan', 'count', 'COUNT tugas/alamat tanpa provinsi_code, kota_kabupaten_code, atau kecamatan_code', 'antar_jemput + pesanan + regions', '1 baris per tugas/pesanan', 'Sebagian');
        $add('QD-16', self::GROUP_DATA_QUALITY, 'Pengeluaran otomatis tanpa nominal aktual', 'count', 'COUNT pengeluaran otomatis berlaku dengan jumlah = 0 atau tanpa bukti_biaya', 'pengeluaran', '1 baris per pengeluaran', 'Siap');
        $add('QD-17', self::GROUP_DATA_QUALITY, 'Double counting percobaan pembayaran', 'count', 'COUNT pesanan dengan SUM(amount_applied) percobaan berhasil > total_harga', 'pembayaran + pesanan', '1 baris per pesanan', 'Sebagian');
        $add('QD-18', self::GROUP_DATA_QUALITY, 'Percobaan tanpa identitas/tautan', 'count', 'COUNT percobaan ulang tanpa id_percobaan, parent_attempt_id, atau expires_at', 'pembayaran', '1 baris per percobaan ulang', 'Sebagian');
        $add('QD-19', self::GROUP_DATA_QUALITY, 'Status pengeluaran mengikuti sumber', 'count', 'COUNT pengeluaran/status history dibatalkan hanya karena sumber batal tanpa biaya_benar_dikeluarkan', 'pengeluaran + expense_status_histories', '1 baris per pengeluaran', 'Sebagian');
        $add('QD-20', self::GROUP_DATA_QUALITY, 'Biaya aktual transaksi batal hilang', 'count', 'COUNT pengeluaran dengan sumber transaksi batal, biaya dikeluarkan, tetapi status_pengeluaran bukan berlaku', 'pengeluaran + transaksi sumber', '1 baris per pengeluaran', 'Sebagian');

        return $definitions;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return list<string>
     */
    public static function codesForGroup(string $group): array
    {
        return array_values(array_filter(
            self::codes(),
            static fn (string $code): bool => self::all()[$code]['group'] === $group
        ));
    }
}
