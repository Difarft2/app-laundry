<?php

namespace App\Services\V2\Report;

use InvalidArgumentException;

/**
 * Katalog definitif RPT-01 s.d. RPT-14.
 *
 * Filter di sini adalah filter wajib/opsional sesuai Bagian 11 spesifikasi BI V2.
 * Semua laporan memakai definisi KPI yang sama dengan KpiService.
 */
final class ReportDefinitionCatalog
{
    private const OPERATIONAL_PERMISSIONS = ['bi.reports.operational.view'];

    private const FINANCIAL_PERMISSIONS = ['bi.reports.view', 'bi.finance.view'];

    private const AUDIT_PERMISSIONS = ['bi.reports.view', 'bi.audit.view'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        $period = [
            'period' => ['label' => 'Periode', 'type' => 'period', 'required' => true, 'default' => 'monthly',
                'options' => ['daily', 'weekly', 'monthly', 'yearly', 'custom']],
            'from' => ['label' => 'Dari', 'type' => 'date', 'required' => false, 'used_when' => 'custom'],
            'to' => ['label' => 'Sampai', 'type' => 'date', 'required' => false, 'used_when' => 'custom'],
        ];

        $definitions = [
            'RPT-01' => [
                'id' => 'RPT-01',
                'name' => 'Laporan Uang Aktual',
                'description' => 'Penerimaan bruto, tunai, transfer, QRIS, DP, pelunasan, refund, dan penerimaan neto.',
                'kind' => 'financial',
                'filters' => $period + [
                    'metode' => ['label' => 'Metode pembayaran', 'type' => 'string', 'required' => true,
                        'note' => 'Kode, nama, atau id metode pembayaran.'],
                ],
                'kpis' => ['F-04', 'F-05', 'F-06', 'F-07', 'F-11', 'F-12'],
                'drilldown_targets' => ['pembayaran', 'refund'],
                'definitions' => [
                    'Periode pembayaran memakai COALESCE(verified_at, tanggal_pembayaran), sama seperti KpiService.',
                    'Pendapatan menggunakan SUM(amount_applied) pembayaran berhasil non-void.',
                    'Refund dihitung pada tanggal paid_at dan tidak termasuk pembayaran yang dibatalkan/kedaluwarsa.',
                    'jumlah_bayar hanya ditampilkan sebagai informasi, bukan dasar pendapatan.',
                ],
            ],
            'RPT-02' => [
                'id' => 'RPT-02',
                'name' => 'Laporan Nilai Pesanan',
                'description' => 'Nilai bruto, diskon, nilai neto, pembayaran diterima, DP, sisa tagihan, dan status lunas.',
                'kind' => 'financial',
                'filters' => $period + [
                    'status' => ['label' => 'Status pesanan', 'type' => 'string', 'required' => true,
                        'note' => 'Status pesanan V2, misalnya menunggu/diproses/selesai.'],
                ],
                'kpis' => ['F-01', 'F-02', 'F-03', 'F-04', 'F-09'],
                'drilldown_targets' => ['pesanan'],
                'definitions' => [
                    'Pembayaran pada periode memakai COALESCE(verified_at, tanggal_pembayaran); nilai pesanan memakai tanggal_masuk.',
                    'Nilai pesanan memakai subtotal dan total_harga, bukan uang yang diterima.',
                    'Sisa tagihan = maks(0, total_harga − SUM(amount_applied) pembayaran berhasil pada periode yang sama).',
                ],
            ],
            'RPT-03' => [
                'id' => 'RPT-03',
                'name' => 'Laporan Piutang',
                'description' => 'Total piutang, jumlah pesanan belum lunas, dan sisa tagihan per pesanan.',
                'kind' => 'financial',
                'filters' => $period + [
                    'status' => ['label' => 'Status piutang', 'type' => 'string', 'required' => true,
                        'options' => ['belum_lunas', 'lunas'], 'note' => 'Status turunan dari sisa tagihan.'],
                ],
                'kpis' => ['F-09', 'F-10'],
                'drilldown_targets' => ['pesanan', 'pembayaran'],
                'definitions' => [
                    'Refund tidak menambah piutang.',
                    'Pembayaran menunggu, dibatalkan, dan kedaluwarsa tidak mengurangi piutang.',
                ],
            ],
            'RPT-04' => [
                'id' => 'RPT-04',
                'name' => 'Laporan Pengeluaran',
                'description' => 'Total pengeluaran per kategori, tanggal, jenis, sumber, dan status pengeluaran.',
                'kind' => 'financial',
                'filters' => $period + [
                    'kategori' => ['label' => 'Kategori', 'type' => 'string', 'required' => true],
                    'jenis' => ['label' => 'Jenis pengeluaran', 'type' => 'string', 'required' => true,
                        'options' => ['otomatis', 'manual']],
                    'status_pengeluaran' => ['label' => 'Status pengeluaran', 'type' => 'string', 'required' => true,
                        'options' => ['berlaku', 'dibatalkan']],
                ],
                'kpis' => ['F-13', 'F-21'],
                'drilldown_targets' => ['pengeluaran', 'transaksi_sumber'],
                'definitions' => [
                    'Hanya pengeluaran berlaku yang masuk total pengeluaran; yang dibatalkan tetap tampil sebagai audit.',
                    'Biaya aktual dari transaksi batal adalah bagian dari total, bukan pengurang.',
                ],
            ],
            'RPT-05' => [
                'id' => 'RPT-05',
                'name' => 'Laporan Diskon',
                'description' => 'Jumlah pesanan diskon, total diskon, jenis, sebelum/sesudah, dan alokasi per baris.',
                'kind' => 'financial',
                'filters' => $period + [
                    'jenis' => ['label' => 'Jenis diskon', 'type' => 'string', 'required' => true,
                        'options' => ['persen', 'nominal']],
                ],
                'kpis' => ['D-01', 'D-02', 'D-03', 'D-04', 'D-05', 'S-05'],
                'drilldown_targets' => ['pesanan', 'baris_layanan'],
                'definitions' => [
                    'Total alokasi diskon seluruh baris harus sama persis dengan diskon pesanan.',
                ],
            ],
            'RPT-06' => [
                'id' => 'RPT-06',
                'name' => 'Laporan Refund',
                'description' => 'Jumlah, nominal, metode, tanggal paid_at, dan pesanan terkait.',
                'kind' => 'financial',
                'filters' => $period + [
                    'metode' => ['label' => 'Metode refund', 'type' => 'string', 'required' => true],
                ],
                'kpis' => ['R-01', 'R-02', 'R-03', 'F-11', 'F-22'],
                'drilldown_targets' => ['refund'],
                'definitions' => [
                    'Refund dihitung ketika paid_at berada pada periode laporan.',
                    'Semua refund dibayarkan, termasuk refund pesanan dibatalkan, tetap masuk F-11/R-02.',
                    'Refund jenis expired_funds tetap masuk laporan dan mengurangi pendapatan aktual.',
                    'Kewajiban refund (F-22) adalah komitmen belum dibayar pada akhir periode, bukan kas keluar periode berjalan.',
                ],
            ],
            'RPT-07' => [
                'id' => 'RPT-07',
                'name' => 'Laporan Layanan',
                'description' => 'Jumlah pesanan, baris, kuantitas, nilai bruto/neto, dan tren per layanan.',
                'kind' => 'operational',
                'filters' => $period + [
                    'layanan' => ['label' => 'Layanan', 'type' => 'string', 'required' => true],
                    'satuan' => ['label' => 'Satuan', 'type' => 'string', 'required' => true],
                ],
                'kpis' => ['O-01', 'S-01', 'S-03', 'S-04', 'S-05', 'S-06'],
                'drilldown_targets' => ['baris_layanan'],
                'definitions' => [
                    'Satuan yang berbeda tidak digabung dalam satu kuantitas.',
                ],
            ],
            'RPT-08' => [
                'id' => 'RPT-08',
                'name' => 'Laporan Pelanggan',
                'description' => 'Pelanggan aktif, baru, berulang, frekuensi, nilai pelanggan, dan retensi kohort.',
                'kind' => 'customer',
                'filters' => $period + [
                    'kohort' => ['label' => 'Kohort (YYYY-MM)', 'type' => 'month', 'required' => true,
                        'note' => 'Bulan pesanan pertama valid.'],
                ],
                'kpis' => ['C-01', 'C-02', 'C-03', 'C-04', 'C-05', 'C-06', 'C-07'],
                'drilldown_targets' => ['pelanggan', 'pesanan'],
                'definitions' => [
                    'Kohort memakai customer_id dan pesanan pertama yang tidak batal serta tidak void.',
                    'Jendela observasi retensi adalah M+1; jika belum lengkap, statusnya Belum final.',
                ],
            ],
            'RPT-09' => [
                'id' => 'RPT-09',
                'name' => 'Laporan Logistik',
                'description' => 'Pickup, pengantaran, status, durasi, wilayah, konversi, dan biaya tugas.',
                'kind' => 'operational',
                'filters' => $period + [
                    'jenis' => ['label' => 'Jenis tugas', 'type' => 'string', 'required' => true,
                        'options' => ['penjemputan', 'pengantaran']],
                    'wilayah' => ['label' => 'Kode wilayah', 'type' => 'string', 'required' => true],
                ],
                'kpis' => ['L-04', 'L-05', 'L-06', 'L-07', 'L-08', 'L-10', 'L-12'],
                'drilldown_targets' => ['tugas'],
                'definitions' => [
                    'Biaya logistik berasal dari pengeluaran otomatis berlaku yang terhubung ke tugas.',
                    'Aktivitas kurir adalah jejak audit, bukan peringkat individu.',
                ],
            ],
            'RPT-10' => [
                'id' => 'RPT-10',
                'name' => 'Laporan Operasional',
                'description' => 'Pesanan masuk, selesai, batal, antrean, WIP, dan ketepatan waktu.',
                'kind' => 'operational',
                'filters' => $period + [
                    'status' => ['label' => 'Status pesanan', 'type' => 'string', 'required' => true],
                ],
                'kpis' => ['O-01', 'O-02', 'O-03', 'O-04', 'O-08', 'O-09', 'O-11', 'O-12'],
                'drilldown_targets' => ['pesanan'],
                'definitions' => [
                    'Antrean memakai status pesanan, bukan proses_laundry yang statis.',
                    'siap_diambil ditampilkan sebagai sub-status Finishing.',
                ],
            ],
            'RPT-11' => [
                'id' => 'RPT-11',
                'name' => 'Laporan Selisih',
                'description' => 'Pendapatan aktual, refund, pengeluaran, dan Selisih Pendapatan dan Pengeluaran.',
                'kind' => 'financial',
                'filters' => $period,
                'kpis' => ['F-04', 'F-11', 'F-12', 'F-13', 'F-14', 'F-22'],
                'drilldown_targets' => ['komponen'],
                'definitions' => [
                    'Penerimaan bruto (F-04) mengecualikan pembayaran pesanan dibatalkan; uang diterima (F-05) tetap mencatat kas masuk.',
                    'Pendapatan aktual = F-04 − refund recognized pada paid_at; refund pesanan dibatalkan tidak mengurangi F-04 dua kali.',
                    'Selisih Pendapatan dan Pengeluaran = pendapatan aktual − total pengeluaran berlaku.',
                    'Angka ini merupakan selisih operasional, bukan metrik akuntansi lain.',
                    'Kewajiban refund (F-22) ditampilkan terpisah dan tidak mengurangi pendapatan aktual.',
                ],
            ],
            'RPT-12' => [
                'id' => 'RPT-12',
                'name' => 'Laporan Audit Data Void',
                'description' => 'Daftar pesanan, pembayaran, pengeluaran, refund, dan tugas yang di-void.',
                'kind' => 'audit',
                'filters' => $period + [
                    'jenis_data' => ['label' => 'Jenis data', 'type' => 'string', 'required' => true,
                        'options' => ['pesanan', 'pembayaran', 'pengeluaran', 'refund', 'tugas']],
                ],
                'kpis' => ['QD-13'],
                'drilldown_targets' => ['data_void'],
                'definitions' => [
                    'Data void tidak dihitung pada KPI aktif maupun pendapatan.',
                    'Waktu void memakai kolom void_at dalam zona waktu Asia/Jakarta.',
                ],
            ],
            'RPT-13' => [
                'id' => 'RPT-13',
                'name' => 'Laporan Percobaan Pembayaran',
                'description' => 'Percobaan pending, sisa waktu, kedaluwarsa, pembayaran ulang, dan pembukaan kembali.',
                'kind' => 'financial',
                'filters' => $period + [
                    'status' => ['label' => 'Status percobaan', 'type' => 'string', 'required' => true,
                        'options' => ['menunggu', 'berhasil', 'kedaluwarsa', 'dibatalkan']],
                    'metode' => ['label' => 'Metode pembayaran', 'type' => 'string', 'required' => true],
                    'pesanan' => ['label' => 'Pesanan', 'type' => 'string', 'required' => true,
                        'note' => 'Kode atau id pesanan.'],
                ],
                'kpis' => ['F-08', 'F-18', 'F-19', 'F-20', 'F-04'],
                'drilldown_targets' => ['percobaan', 'riwayat_percobaan', 'audit'],
                'definitions' => [
                    'Percobaan dimasukkan saat tanggal pembayaran, pembuatan, kedaluwarsa, verifikasi, atau pembukaan kembali jatuh pada periode.',
                    'Percobaan kedaluwarsa bukan pendapatan dan tidak mengurangi piutang.',
                    'Jumlah percobaan pending/kedaluwarsa adalah count; nominal tampilannya adalah rupiah terpisah dan tidak saling menggantikan.',
                    'Nominal tampilan pada percobaan pending/kedaluwarsa memakai jumlah_bayar hanya untuk informasi.',
                    'F-08/F-18 hanya referensi display-only dan tidak menggantikan angka count ringkasan.',
                    'Pendapatan tetap dihitung dari amount_applied percobaan berhasil.',
                ],
            ],
            'RPT-14' => [
                'id' => 'RPT-14',
                'name' => 'Laporan Status Pengeluaran',
                'description' => 'Pengeluaran berlaku/dibatalkan, penanda biaya benar-benar dikeluarkan, dan status sumber.',
                'kind' => 'financial',
                'filters' => $period + [
                    'status_pengeluaran' => ['label' => 'Status pengeluaran', 'type' => 'string', 'required' => true,
                        'options' => ['berlaku', 'dibatalkan']],
                    'sumber' => ['label' => 'Sumber transaksi', 'type' => 'string', 'required' => true,
                        'note' => 'source_type pengeluaran.'],
                ],
                'kpis' => ['F-13', 'F-21'],
                'drilldown_targets' => ['pengeluaran', 'transaksi_sumber'],
                'definitions' => [
                    'Status pengeluaran independen dari status transaksi sumber.',
                    'Biaya yang sudah benar-benar dikeluarkan dan tidak dapat dikembalikan tetap berlaku.',
                ],
            ],
        ];

        foreach ($definitions as $id => &$definition) {
            $permissions = match ($definition['kind']) {
                'operational' => self::OPERATIONAL_PERMISSIONS,
                'audit' => self::AUDIT_PERMISSIONS,
                default => self::FINANCIAL_PERMISSIONS,
            };

            $definition['access'] = [
                'permissions' => $permissions,
                'roles' => $definition['kind'] === 'operational'
                    ? ['owner', 'admin', 'karyawan']
                    : ['owner', 'admin'],
                'export_permissions' => ['bi.export'],
                'export_roles' => ['owner', 'admin'],
            ];
            $definition['drilldown'] = [
                'route' => '/api/v2/reports/'.$id.'/drilldown',
                'targets' => $definition['drilldown_targets'],
            ];
        }
        unset($definition);

        return $definitions;
    }

    /**
     * @return array<string, mixed>
     */
    public function find(string $id): array
    {
        $definitions = $this->all();

        if (! isset($definitions[$id])) {
            throw new InvalidArgumentException("Laporan {$id} tidak dikenal.");
        }

        return $definitions[$id];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->all());
    }
}
