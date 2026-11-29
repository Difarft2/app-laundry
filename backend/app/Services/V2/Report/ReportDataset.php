<?php

namespace App\Services\V2\Report;

use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use App\Services\V2\Shared\BiPeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Satu kumpulan query/filter untuk ringkasan dan rincian.
 *
 * Ringkasan selalu diagregasi dari baris rincian yang sama, sehingga angka
 * laporan, drill-down, PDF, dan Excel tidak boleh berbeda.
 */
final class ReportDataset
{
    public function __construct(
        private readonly ReportDefinitionCatalog $catalog,
        private readonly BiPeriodService $periods,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly VoidRegisterService $voidRegister,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(string $reportId, array $filters): array
    {
        $this->catalog->find($reportId);
        $applied = $this->normalize($filters);
        $period = $this->periods->resolve($applied);
        $rows = $this->rows($reportId, $period, $applied);

        return [
            'report_id' => $reportId,
            'period' => $this->periodMeta($period),
            'filters' => $this->filterMeta($applied, $period),
            'rows' => $rows,
            'summary' => $this->summary($reportId, $rows, $period, $applied),
            'raw_period' => $period,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function normalize(array $filters): array
    {
        unset($filters['creator'], $filters['_token'], $filters['_method']);

        $normalized = [];

        foreach ($filters as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
            }

            if ($value === '' || $value === null || (is_array($value) && $value === [])) {
                continue;
            }

            $normalized[$key] = $value;
        }

        $normalized['period'] = (string) ($normalized['period'] ?? 'monthly');

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    private function periodMeta(array $period): array
    {
        /** @var CarbonImmutable $start */
        $start = $period['start'];
        /** @var CarbonImmutable $end */
        $end = $period['end'];
        /** @var CarbonImmutable $previousStart */
        $previousStart = $period['previous_start'];
        /** @var CarbonImmutable $previousEnd */
        $previousEnd = $period['previous_end'];

        return [
            'type' => $period['period'],
            'timezone' => $period['timezone'],
            'label' => $this->periodLabel($period),
            'inclusive' => $period['inclusive'],
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
            'start_iso' => $start->toIso8601String(),
            'end_iso' => $end->toIso8601String(),
            'previous_start' => $previousStart->format('Y-m-d H:i:s'),
            'previous_end' => $previousEnd->format('Y-m-d H:i:s'),
            'cohort_observation_complete' => (bool) $period['cohort_observation_complete'],
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     */
    private function periodLabel(array $period): string
    {
        /** @var CarbonImmutable $start */
        $start = $period['start'];
        /** @var CarbonImmutable $end */
        $end = $period['end'];

        return match ($period['period']) {
            'daily' => $start->format('d F Y'),
            'weekly' => $start->format('d F Y').' s.d. '.$end->format('d F Y'),
            'monthly' => $start->translatedFormat('F Y'),
            'yearly' => $start->format('Y'),
            'custom' => $start->format('d F Y').' s.d. '.$end->format('d F Y'),
            default => $start->format('d F Y').' s.d. '.$end->format('d F Y'),
        };
    }

    /**
     * @param  array<string, mixed>  $applied
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    private function filterMeta(array $applied, array $period): array
    {
        $meta = [];

        foreach ($applied as $key => $value) {
            if ($key === 'period' || $key === 'from' || $key === 'to') {
                continue;
            }

            $meta[$key] = is_array($value) ? implode(', ', array_map('strval', $value)) : $value;
        }

        $meta['period'] = $applied['period'];

        if ($applied['period'] === 'custom') {
            $meta['from'] = (string) ($applied['from'] ?? '');
            $meta['to'] = (string) ($applied['to'] ?? '');
        }

        $meta['timezone'] = $period['timezone'];

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function rows(string $reportId, array $period, array $filters): array
    {
        return match ($reportId) {
            'RPT-01' => $this->actualMoneyRows($period, $filters),
            'RPT-02' => $this->orderRows($period, $filters),
            'RPT-03' => $this->receivableRows($period, $filters),
            'RPT-04', 'RPT-14' => $this->expenseRows($period, $filters),
            'RPT-05' => $this->discountRows($period, $filters),
            'RPT-06' => $this->refundRows($period, $filters),
            'RPT-07' => $this->serviceRows($period, $filters),
            'RPT-08' => $this->customerRows($period, $filters),
            'RPT-09' => $this->logisticsRows($period, $filters),
            'RPT-10' => $this->operationalRows($period, $filters),
            'RPT-11' => $this->differenceRows($period, $filters),
            'RPT-12' => $this->voidRows($period, $filters),
            'RPT-13' => $this->attemptRows($period, $filters),
            default => throw new InvalidArgumentException("Laporan {$reportId} tidak dikenal."),
        };
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function actualMoneyRows(array $period, array $filters): array
    {
        $rows = [];

        $q = DB::table('pembayaran as p')
            ->leftJoin('metode_pembayaran as m', 'p.id_metode_pembayaran', '=', 'm.id_metode_pembayaran')
            ->leftJoin('pesanan as o', 'p.id_pesanan', '=', 'o.id_pesanan')
            ->select([
                'p.id_pembayaran',
                'p.id_pesanan',
                'o.kode_pesanan',
                'p.kode_pembayaran',
                'p.tanggal_pembayaran',
                'p.jenis_pembayaran',
                'p.status_pembayaran',
                'p.kode_metode',
                'm.kode as metode_kode',
                'm.nama_metode as metode_nama',
                'p.amount_applied',
                'p.amount_received',
                'p.change_amount',
                'p.jumlah_bayar',
                'p.catatan',
            ])
            ->where('p.status_pembayaran', 'berhasil')
            ->whereNull('p.void_at')
            ->whereNull('p.deleted_at')
            ->whereRaw('COALESCE(p.verified_at, p.tanggal_pembayaran) BETWEEN ? AND ?', [
                $period['start_db'], $period['end_db'],
            ]);

        $this->applyPaymentMethod($q, $filters, 'p', 'm');

        foreach ($q->orderBy('p.tanggal_pembayaran')->get() as $row) {
            $method = $this->methodLabel($row);
            $rows[] = [
                'jenis_data' => 'pembayaran',
                'tanggal' => $this->dateValue($row->tanggal_pembayaran),
                'kode_transaksi' => (string) $row->kode_pembayaran,
                'kode_pesanan' => (string) $row->kode_pesanan,
                'metode' => $method,
                'kategori_metode' => $this->methodGroup($method),
                'jenis' => (string) $row->jenis_pembayaran,
                'status' => (string) $row->status_pembayaran,
                'amount_applied' => $this->money($row->amount_applied),
                'amount_received' => $this->money($row->amount_received),
                'change_amount' => $this->money($row->change_amount),
                'nominal_refund' => 0.0,
                'nominal_tampilan' => $this->money($row->jumlah_bayar),
                'keterangan' => (string) ($row->catatan ?? ''),
            ];
        }

        foreach ($this->refundRows($period, $filters) as $refund) {
            $rows[] = [
                'jenis_data' => 'refund',
                'tanggal' => $refund['paid_at'],
                'kode_transaksi' => $refund['kode_refund'],
                'kode_pesanan' => $refund['kode_pesanan'],
                'metode' => $refund['metode'],
                'kategori_metode' => $this->methodGroup($refund['metode']),
                'jenis' => $refund['jenis_refund'],
                'status' => $refund['status'],
                'amount_applied' => 0.0,
                'amount_received' => 0.0,
                'change_amount' => 0.0,
                'nominal_refund' => $refund['nominal'],
                'nominal_tampilan' => $refund['nominal'],
                'keterangan' => $refund['alasan'],
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['tanggal'], (string) $b['tanggal']));

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function refundRows(array $period, array $filters): array
    {
        $q = DB::table('refunds as r')
            ->leftJoin('pesanan as o', 'r.id_pesanan', '=', 'o.id_pesanan')
            ->select([
                'r.id_refund',
                'r.kode_refund',
                'r.id_pesanan',
                'o.kode_pesanan',
                'r.jenis_refund',
                'r.nominal',
                'r.metode',
                'r.status',
                'r.alasan',
                'r.paid_at',
                'r.reference_number',
            ])
            ->where('r.status', 'dibayarkan')
            ->whereNotNull('r.paid_at')
            ->whereNull('r.void_at')
            ->whereBetween('r.paid_at', [$period['start_db'], $period['end_db']]);

        $this->applyTextFilter($q, 'r.metode', $filters['metode'] ?? null);

        $rows = [];

        foreach ($q->orderBy('r.paid_at')->get() as $row) {
            $rows[] = [
                'id_refund' => (int) $row->id_refund,
                'kode_refund' => (string) $row->kode_refund,
                'kode_pesanan' => (string) $row->kode_pesanan,
                'jenis_refund' => (string) $row->jenis_refund,
                'nominal' => $this->money($row->nominal),
                'metode' => (string) $row->metode,
                'status' => (string) $row->status,
                'paid_at' => $this->dateValue($row->paid_at),
                'reference_number' => (string) ($row->reference_number ?? ''),
                'alasan' => (string) $row->alasan,
            ];
        }

        return $rows;
    }

    /**
     * Komitmen refund yang masih terbuka pada akhir periode (F-22).
     * Dipakai RPT-06/RPT-11 agar angka laporan tidak bergantung pada
     * ketersediaan KpiService saat filter laporan tidak bisa dibagikan.
     *
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     */
    private function unpaidRefundTotal(array $period, array $filters): float
    {
        $query = DB::table('refunds')
            ->whereNull('void_at')
            ->whereIn('status', ['diajukan', 'disetujui'])
            ->where('created_at', '<=', $period['end_db'])
            ->where(function ($query) use ($period): void {
                $query->whereNull('paid_at')
                    ->orWhere('paid_at', '>', $period['end_db']);
            });

        $this->applyTextFilter($query, 'metode', $filters['metode'] ?? null);

        return $this->money((float) $query->sum('nominal'));
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function orderRows(array $period, array $filters, bool $includeCancel = false): array
    {
        $applied = $this->appliedByOrder($period, $filters);

        $q = DB::table('pesanan as o')
            ->leftJoin('customers as c', 'o.customer_id', '=', 'c.id_customer')
            ->select([
                'o.id_pesanan',
                'o.kode_pesanan',
                'o.customer_id',
                'o.nama_pelanggan',
                'c.nama_customer',
                'o.tanggal_masuk',
                'o.tanggal_selesai',
                'o.estimasi_selesai',
                'o.status_pesanan',
                'o.sub_status',
                'o.subtotal',
                'o.diskon',
                'o.total_harga',
                'o.tipe_diskon',
                'o.nilai_diskon',
            ])
            ->whereNull('o.void_at')
            ->whereNull('o.deleted_at')
            ->whereBetween('o.tanggal_masuk', [$period['start_db'], $period['end_db']]);

        $statuses = $this->toList($filters['status'] ?? null);
        $derivedStatuses = array_values(array_intersect($statuses, ['belum_lunas', 'lunas']));
        $orderStatuses = array_values(array_diff($statuses, $derivedStatuses));

        if ($orderStatuses !== []) {
            $q->whereIn('o.status_pesanan', $orderStatuses);
        } elseif (! $includeCancel) {
            $q->where('o.status_pesanan', '<>', 'dibatalkan');
        }

        $rows = [];

        foreach ($q->orderBy('o.tanggal_masuk')->get() as $row) {
            $total = $this->money($row->total_harga);
            $paid = $this->money($applied[(int) $row->id_pesanan] ?? 0);
            $remaining = $this->money(max(0, $total - $paid));

            $rows[] = [
                'id_pesanan' => (int) $row->id_pesanan,
                'kode_pesanan' => (string) $row->kode_pesanan,
                'pelanggan' => (string) ($row->nama_customer ?: $row->nama_pelanggan),
                'tanggal_masuk' => $this->dateValue($row->tanggal_masuk),
                'tanggal_selesai' => $this->dateValue($row->tanggal_selesai),
                'status_pesanan' => (string) $row->status_pesanan,
                'sub_status' => (string) ($row->sub_status ?? ''),
                'nilai_bruto' => $this->money($row->subtotal),
                'diskon' => $this->money($row->diskon),
                'nilai_neto' => $total,
                'pembayaran_diterima' => $paid,
                'sisa_tagihan' => $remaining,
                'status_lunas' => $remaining <= 0.0 ? 'lunas' : 'belum_lunas',
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function receivableRows(array $period, array $filters): array
    {
        $rows = $this->orderRows($period, $filters);
        $status = strtolower((string) ($filters['status'] ?? ''));

        if ($status !== '') {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => $row['status_lunas'] === $status
            ));
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return array<int, float>
     */
    private function appliedByOrder(array $period, array $filters): array
    {
        $q = DB::table('pembayaran as p')
            ->leftJoin('metode_pembayaran as m', 'p.id_metode_pembayaran', '=', 'm.id_metode_pembayaran')
            ->select([
                'p.id_pesanan',
                DB::raw('SUM(p.amount_applied) as total_applied'),
            ])
            ->where('p.status_pembayaran', 'berhasil')
            ->whereNull('p.void_at')
            ->whereNull('p.deleted_at')
            ->whereRaw('COALESCE(p.verified_at, p.tanggal_pembayaran) BETWEEN ? AND ?', [
                $period['start_db'], $period['end_db'],
            ])
            ->groupBy('p.id_pesanan');

        $this->applyPaymentMethod($q, $filters, 'p', 'm');

        $result = [];

        foreach ($q->get() as $row) {
            $result[(int) $row->id_pesanan] = $this->money($row->total_applied);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function expenseRows(array $period, array $filters): array
    {
        $q = DB::table('pengeluaran as e')
            ->leftJoin('expense_categories as ec', 'e.kategori_id', '=', 'ec.id_kategori')
            ->select([
                'e.id_pengeluaran',
                'e.kode_pengeluaran',
                'e.kategori',
                'ec.nama_kategori',
                'ec.kode_kategori',
                'e.deskripsi',
                'e.jumlah',
                'e.tanggal',
                'e.is_automatic',
                'e.source_type',
                'e.source_id',
                'e.source_component',
                'e.status_pengeluaran',
                'e.biaya_benar_dikeluarkan',
                'e.tidak_dapat_dikembalikan',
                'e.bukti_biaya',
                'e.status_reason',
                'e.void_reason',
            ])
            ->whereNull('e.void_at')
            ->whereNull('e.deleted_at')
            ->whereBetween('e.tanggal', [$period['start_db'], $period['end_db']]);

        $this->applyTextFilter($q, 'e.kategori', $filters['kategori'] ?? null, [
            'ec.kode_kategori', 'ec.nama_kategori', 'e.kategori_id',
        ]);

        $jenis = strtolower((string) ($filters['jenis'] ?? ''));

        if (in_array($jenis, ['otomatis', 'manual'], true)) {
            $q->where('e.is_automatic', $jenis === 'otomatis');
        }

        $status = strtolower((string) ($filters['status_pengeluaran'] ?? ''));

        if (in_array($status, ['berlaku', 'dibatalkan'], true)) {
            $q->where('e.status_pengeluaran', $status);
        }

        $this->applyTextFilter($q, 'e.source_type', $filters['sumber'] ?? null);

        $rows = [];

        foreach ($q->orderBy('e.tanggal')->get() as $row) {
            $rows[] = [
                'id_pengeluaran' => (int) $row->id_pengeluaran,
                'kode_pengeluaran' => (string) $row->kode_pengeluaran,
                'tanggal' => $this->dateValue($row->tanggal),
                'kategori' => (string) ($row->nama_kategori ?: $row->kategori),
                'deskripsi' => (string) $row->deskripsi,
                'jumlah' => $this->money($row->jumlah),
                'jenis' => $row->is_automatic ? 'otomatis' : 'manual',
                'status_pengeluaran' => (string) $row->status_pengeluaran,
                'source_type' => (string) ($row->source_type ?? ''),
                'source_id' => $row->source_id === null ? null : (int) $row->source_id,
                'source_component' => (string) ($row->source_component ?? ''),
                'biaya_benar_dikeluarkan' => (bool) $row->biaya_benar_dikeluarkan,
                'tidak_dapat_dikembalikan' => (bool) $row->tidak_dapat_dikembalikan,
                'bukti_biaya' => (string) ($row->bukti_biaya ?? ''),
                'status_reason' => (string) ($row->status_reason ?? ''),
                'status_transaksi_sumber' => null,
                'transaksi_sumber_batal' => false,
            ];
        }

        foreach ($this->sourceStatuses($rows) as $id => $status) {
            foreach ($rows as &$row) {
                if ((int) $row['id_pengeluaran'] === (int) $id) {
                    $row['status_transaksi_sumber'] = $status;
                    $row['transaksi_sumber_batal'] = in_array(
                        strtolower((string) $status),
                        ['dibatalkan', 'batal', 'gagal'],
                        true
                    );
                }
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Status sumber biaya dikembalikan per id_pengeluaran, bukan per source_id.
     * Satu sumber bisa dipakai beberapa pengeluaran, dan id antar_jemput bisa
     * bertabrakan dengan id_pesanan, sehingga kunci sumber tidak aman.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function sourceStatuses(array $rows): array
    {
        $taskIds = [];
        $orderIds = [];

        foreach ($rows as $row) {
            $source = strtolower((string) $row['source_type']);
            $sourceId = $row['source_id'];

            if ($sourceId === null) {
                continue;
            }

            if ($this->isLogisticsSource($source)) {
                $taskIds[(int) $sourceId] = true;
            } elseif ($this->isOrderSource($source)) {
                $orderIds[(int) $sourceId] = true;
            }
        }

        $taskStatuses = [];

        if ($taskIds !== []) {
            foreach (DB::table('antar_jemput')
                ->whereIn('id_antar_jemput', array_keys($taskIds))
                ->pluck('status_antar_jemput', 'id_antar_jemput') as $id => $status) {
                $taskStatuses[(int) $id] = (string) $status;
            }
        }

        $orderStatuses = [];

        if ($orderIds !== []) {
            foreach (DB::table('pesanan')
                ->whereIn('id_pesanan', array_keys($orderIds))
                ->pluck('status_pesanan', 'id_pesanan') as $id => $status) {
                $orderStatuses[(int) $id] = (string) $status;
            }
        }

        $result = [];

        foreach ($rows as $row) {
            $source = strtolower((string) $row['source_type']);
            $sourceId = $row['source_id'];

            if ($sourceId === null) {
                continue;
            }

            $expenseId = (int) $row['id_pengeluaran'];
            $status = null;

            if ($this->isLogisticsSource($source)) {
                $status = $taskStatuses[(int) $sourceId] ?? null;
            } elseif ($this->isOrderSource($source)) {
                $status = $orderStatuses[(int) $sourceId] ?? null;
            }

            if ($status !== null) {
                $result[$expenseId] = $status;
            }
        }

        return $result;
    }

    private function isLogisticsSource(string $source): bool
    {
        return str_contains($source, 'antar') || str_contains($source, 'jemput')
            || str_contains($source, 'delivery') || str_contains($source, 'logistik');
    }

    private function isOrderSource(string $source): bool
    {
        return str_contains($source, 'pesanan') || str_contains($source, 'order');
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function discountRows(array $period, array $filters): array
    {
        $rows = $this->orderRows($period, $filters);
        $tipe = strtolower((string) ($filters['jenis'] ?? ''));
        $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['diskon'] > 0));

        $ids = array_column($rows, 'id_pesanan');
        $allocations = [];

        if ($ids !== []) {
            $q = DB::table('detail_pesanan as d')
                ->select([
                    'd.id_pesanan',
                    'd.id_detail_pesanan',
                    'd.nama_layanan',
                    'd.subtotal',
                    'd.alokasi_diskon',
                    'd.netto',
                ])
                ->whereIn('d.id_pesanan', $ids)
                ->orderBy('d.id_detail_pesanan');

            foreach ($q->get() as $line) {
                $allocations[(int) $line->id_pesanan][] = [
                    'id_detail' => (int) $line->id_detail_pesanan,
                    'layanan' => (string) $line->nama_layanan,
                    'subtotal' => $this->money($line->subtotal),
                    'alokasi_diskon' => $this->money($line->alokasi_diskon),
                    'netto' => $this->money($line->netto),
                ];
            }
        }

        $types = [];

        if ($ids !== []) {
            foreach (DB::table('pesanan')->whereIn('id_pesanan', $ids)
                ->select('id_pesanan', 'tipe_diskon', 'nilai_diskon')->get() as $row) {
                $types[(int) $row->id_pesanan] = $row;
            }
        }

        $result = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_pesanan'];
            $type = strtolower((string) ($types[$id]->tipe_diskon ?? ''));

            if ($tipe !== '' && $type !== $tipe) {
                continue;
            }

            $row['jenis_diskon'] = $type === '' ? 'tidak_tercatat' : $type;
            $row['nilai_diskon'] = $this->money($types[$id]->nilai_diskon ?? 0);
            $row['sebelum'] = $row['nilai_bruto'];
            $row['sesudah'] = $row['nilai_neto'];
            $row['alokasi_per_baris'] = $allocations[$id] ?? [];
            $row['selisih_alokasi'] = $this->money(
                array_sum(array_column($allocations[$id] ?? [], 'alokasi_diskon')) - $row['diskon']
            );
            $result[] = $row;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function serviceRows(array $period, array $filters): array
    {
        $q = DB::table('detail_pesanan as d')
            ->join('pesanan as o', 'd.id_pesanan', '=', 'o.id_pesanan')
            ->select([
                'd.id_detail_pesanan',
                'd.id_pesanan',
                'o.kode_pesanan',
                'o.tanggal_masuk',
                'd.id_layanan',
                'd.nama_layanan',
                'd.harga_satuan',
                'd.jumlah',
                'd.satuan',
                'd.subtotal',
                'd.alokasi_diskon',
                'd.netto',
            ])
            ->whereNull('o.void_at')
            ->whereNull('o.deleted_at')
            ->where('o.status_pesanan', '<>', 'dibatalkan')
            ->whereBetween('o.tanggal_masuk', [$period['start_db'], $period['end_db']]);

        $this->applyTextFilter($q, 'd.nama_layanan', $filters['layanan'] ?? null, ['d.id_layanan']);
        $this->applyTextFilter($q, 'd.satuan', $filters['satuan'] ?? null);

        $rows = [];

        foreach ($q->orderBy('o.tanggal_masuk')->get() as $row) {
            $rows[] = [
                'id_detail' => (int) $row->id_detail_pesanan,
                'kode_pesanan' => (string) $row->kode_pesanan,
                'tanggal' => $this->dateValue($row->tanggal_masuk),
                'layanan' => (string) $row->nama_layanan,
                'satuan' => (string) $row->satuan,
                'harga_satuan' => $this->money($row->harga_satuan),
                'kuantitas' => $this->money($row->jumlah),
                'nilai_bruto' => $this->money($row->subtotal),
                'alokasi_diskon' => $this->money($row->alokasi_diskon),
                'nilai_neto' => $this->money($row->netto),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function customerRows(array $period, array $filters): array
    {
        $orders = DB::table('pesanan as o')
            ->leftJoin('customers as c', 'o.customer_id', '=', 'c.id_customer')
            ->select([
                'o.customer_id',
                'c.kode_customer',
                'c.nama_customer',
                'o.nama_pelanggan',
                'o.no_hp',
                DB::raw('COUNT(*) as jumlah_pesanan'),
                DB::raw('SUM(o.total_harga) as nilai_periode'),
            ])
            ->whereNotNull('o.customer_id')
            ->whereNull('o.void_at')
            ->whereNull('o.deleted_at')
            ->where('o.status_pesanan', '<>', 'dibatalkan')
            ->whereBetween('o.tanggal_masuk', [$period['start_db'], $period['end_db']])
            ->groupBy([
                'o.customer_id', 'c.kode_customer', 'c.nama_customer', 'o.nama_pelanggan', 'o.no_hp',
            ])
            ->get();

        $validOrders = DB::table('pesanan')
            ->select([
                'customer_id',
                DB::raw('MIN(tanggal_masuk) as first_at'),
                DB::raw('SUM(total_harga) as lifetime_value'),
            ])
            ->whereNotNull('customer_id')
            ->whereNull('void_at')
            ->whereNull('deleted_at')
            ->where('status_pesanan', '<>', 'dibatalkan')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $cohortFilter = trim((string) ($filters['kohort'] ?? ''));

        $customersByCohort = [];

        foreach ($orders as $order) {
            $id = (int) $order->customer_id;
            $first = $validOrders->get($id);
            $firstAt = $first?->first_at ? CarbonImmutable::parse((string) $first->first_at, BiClock::TIMEZONE) : null;
            $cohort = $firstAt?->format('Y-m') ?? '';

            if ($cohortFilter !== '' && $cohort !== $cohortFilter) {
                continue;
            }

            $customersByCohort[$cohort][$id] = true;
        }

        $returningIds = [];

        foreach ($customersByCohort as $cohort => $ids) {
            $observationStart = CarbonImmutable::parse($cohort.'-01', BiClock::TIMEZONE)->addMonth()->startOfMonth();
            $observationEnd = $observationStart->endOfMonth();

            foreach (DB::table('pesanan')
                ->whereIn('customer_id', array_keys($ids))
                ->whereNull('void_at')
                ->whereNull('deleted_at')
                ->where('status_pesanan', '<>', 'dibatalkan')
                ->whereBetween('tanggal_masuk', [
                    $this->clock->toDatabase($observationStart),
                    $this->clock->toDatabase($observationEnd),
                ])
                ->pluck('customer_id') as $customerId) {
                $returningIds[(int) $customerId] = true;
            }
        }

        $rows = [];

        foreach ($orders as $order) {
            $id = (int) $order->customer_id;
            $first = $validOrders->get($id);
            $firstAt = $first?->first_at ? CarbonImmutable::parse((string) $first->first_at, BiClock::TIMEZONE) : null;
            $cohort = $firstAt?->format('Y-m') ?? '';
            $isNew = $firstAt !== null && $firstAt->between($period['start']->copy(), $period['end']->copy());

            if ($cohortFilter !== '' && $cohort !== $cohortFilter) {
                continue;
            }

            $rows[] = [
                'id_customer' => $id,
                'kode_customer' => (string) ($order->kode_customer ?? ''),
                'nama_customer' => (string) ($order->nama_customer ?: $order->nama_pelanggan),
                'no_hp' => (string) $order->no_hp,
                'kohort' => $cohort,
                'pesanan_pertama_valid' => $firstAt?->format('Y-m-d H:i:s'),
                'jumlah_pesanan' => (int) $order->jumlah_pesanan,
                'nilai_periode' => $this->money($order->nilai_periode),
                'nilai_seumur_hidup' => $this->money($first?->lifetime_value ?? 0),
                'status_customer' => $isNew ? 'baru' : 'berulang',
                'retensi_m1' => isset($returningIds[$id]),
                'status_data' => $period['cohort_observation_complete'] ? 'final' : 'Belum final',
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['nama_customer'], (string) $b['nama_customer']));

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function logisticsRows(array $period, array $filters): array
    {
        $q = DB::table('antar_jemput as a')
            ->leftJoin('pesanan as o', 'a.id_pesanan', '=', 'o.id_pesanan')
            ->select([
                'a.id_antar_jemput',
                'a.id_pesanan',
                'o.kode_pesanan',
                'a.sumber',
                'a.landing_reference',
                'a.jenis_antar_jemput',
                'a.status_antar_jemput',
                'a.jadwal',
                'a.tanggal_selesai',
                'a.provinsi_code',
                'a.kota_kabupaten_code',
                'a.kecamatan_code',
                'a.biaya_aktual',
                'a.verified_at',
                'a.id_kurir',
            ])
            ->whereNull('a.void_at')
            ->whereNull('a.deleted_at')
            ->where(static function (Builder $query) use ($period): void {
                foreach (['a.jadwal', 'a.tanggal_selesai', 'a.created_at'] as $index => $column) {
                    $query->whereBetween($column, [$period['start_db'], $period['end_db']], $index === 0 ? 'and' : 'or');
                }
            });

        $jenis = strtolower((string) ($filters['jenis'] ?? ''));

        if (in_array($jenis, ['penjemputan', 'pengantaran'], true)) {
            $q->where('a.jenis_antar_jemput', $jenis);
        }

        $this->applyTextFilter($q, 'a.kecamatan_code', $filters['wilayah'] ?? null, [
            'a.kota_kabupaten_code', 'a.provinsi_code',
        ]);

        $this->applyTextFilter($q, 'a.sumber', $filters['sumber'] ?? null);

        $rows = [];

        foreach ($q->orderBy('a.jadwal')->get() as $row) {
            $duration = null;

            if ($row->jadwal && $row->tanggal_selesai) {
                $duration = round(
                    CarbonImmutable::parse((string) $row->jadwal)->diffInMinutes(
                        CarbonImmutable::parse((string) $row->tanggal_selesai)
                    ),
                    2
                );
            }

            $rows[] = [
                'id_tugas' => (int) $row->id_antar_jemput,
                'kode_pesanan' => (string) ($row->kode_pesanan ?? ''),
                'jenis' => (string) $row->jenis_antar_jemput,
                'status' => (string) $row->status_antar_jemput,
                'sumber' => (string) ($row->sumber ?? ''),
                'landing_reference' => (string) ($row->landing_reference ?? ''),
                'jadwal' => $this->dateValue($row->jadwal),
                'tanggal_selesai' => $this->dateValue($row->tanggal_selesai),
                'durasi_menit' => $duration,
                'wilayah' => (string) ($row->kecamatan_code ?: $row->kota_kabupaten_code ?: $row->provinsi_code ?: ''),
                'biaya_aktual' => $this->money($row->biaya_aktual),
                'verified' => $row->verified_at !== null,
                'terkonversi' => $row->id_pesanan !== null,
                'id_kurir' => $row->id_kurir === null ? null : (int) $row->id_kurir,
            ];
        }

        $expenseTotals = DB::table('pengeluaran')
            ->select([
                'source_id',
                DB::raw('SUM(jumlah) as total'),
            ])
            ->where('status_pengeluaran', 'berlaku')
            ->whereNull('void_at')
            ->whereNull('deleted_at')
            ->where('source_type', 'like', '%antar%')
            ->groupBy('source_id')
            ->pluck('total', 'source_id');

        foreach ($rows as &$row) {
            $row['biaya_logistik'] = $this->money($expenseTotals[(int) $row['id_tugas']] ?? 0);
        }
        unset($row);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function operationalRows(array $period, array $filters): array
    {
        $rows = $this->orderRows($period, $filters, true);
        $details = [];

        foreach (DB::table('pesanan as o')
            ->select('o.id_pesanan', 'o.estimasi_selesai', 'o.tanggal_selesai', 'o.sub_status')
            ->whereNull('o.void_at')
            ->whereNull('o.deleted_at')
            ->whereBetween('o.tanggal_masuk', [$period['start_db'], $period['end_db']])
            ->get() as $row) {
            $details[(int) $row->id_pesanan] = $row;
        }

        $result = [];

        foreach ($rows as $row) {
            $detail = $details[(int) $row['id_pesanan']] ?? null;
            $estimasi = $detail?->estimasi_selesai;
            $selesai = $detail?->tanggal_selesai;
            $status = (string) $row['status_pesanan'];
            $finishing = $status === 'diproses' || $status === 'finishing' || $status === 'siap_diambil';

            $result[] = $row + [
                'estimasi_selesai' => $this->dateValue($estimasi),
                'antrean' => in_array($status, ['menunggu', 'diproses', 'siap_diambil', 'finishing'], true),
                'wip' => $finishing,
                'tepat_waktu' => $estimasi && $selesai
                    ? CarbonImmutable::parse((string) $selesai)->lte(CarbonImmutable::parse((string) $estimasi))
                    : null,
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function differenceRows(array $period, array $filters): array
    {
        $payments = $this->actualMoneyRows($period, $filters);
        $gross = 0.0;
        $refund = 0.0;

        foreach ($payments as $row) {
            if ($row['jenis_data'] === 'pembayaran') {
                $gross += (float) $row['amount_applied'];
            } else {
                $refund += (float) $row['nominal_refund'];
            }
        }

        $expenses = $this->expenseRows($period, $filters);
        $totalExpense = 0.0;
        $cancelledExpense = 0.0;

        foreach ($expenses as $row) {
            if ($row['status_pengeluaran'] === 'berlaku') {
                $totalExpense += (float) $row['jumlah'];

                if ($row['tidak_dapat_dikembalikan'] && $row['transaksi_sumber_batal']) {
                    $cancelledExpense += (float) $row['jumlah'];
                }
            }
        }

        $net = $this->money($gross - $refund);
        $difference = $this->money($net - $totalExpense);

        return [
            [
                'komponen' => 'Penerimaan bruto',
                'nominal' => $this->money($gross),
                'basis' => 'SUM(amount_applied) pembayaran berhasil non-void',
            ],
            [
                'komponen' => 'Refund dibayarkan',
                'nominal' => $this->money($refund),
                'basis' => 'SUM(nominal) refund dengan paid_at pada periode',
            ],
            [
                'komponen' => 'Pendapatan aktual',
                'nominal' => $net,
                'basis' => 'Penerimaan bruto dikurangi refund',
            ],
            [
                'komponen' => 'Total pengeluaran berlaku',
                'nominal' => $this->money($totalExpense),
                'basis' => 'SUM(jumlah) pengeluaran berlaku (termasuk biaya transaksi batal: '.$this->money($cancelledExpense).')',
            ],
            [
                'komponen' => 'Selisih Pendapatan dan Pengeluaran',
                'nominal' => $difference,
                'basis' => 'Pendapatan aktual dikurangi total pengeluaran berlaku',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function voidRows(array $period, array $filters): array
    {
        // Q-28: the register keeps soft-deleted void rows; the same query now
        // lives in VoidRegisterService so QD-13 and RPT-12 cannot diverge.
        return $this->voidRegister->rows($period, $filters);
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function attemptRows(array $period, array $filters): array
    {
        $q = DB::table('pembayaran as p')
            ->leftJoin('metode_pembayaran as m', 'p.id_metode_pembayaran', '=', 'm.id_metode_pembayaran')
            ->leftJoin('pesanan as o', 'p.id_pesanan', '=', 'o.id_pesanan')
            ->select([
                'p.id_pembayaran',
                'p.id_pesanan',
                'o.kode_pesanan',
                'p.id_percobaan',
                'p.parent_attempt_id',
                'p.attempt_no',
                'p.is_latest_attempt',
                'p.status_pembayaran',
                'p.tanggal_pembayaran',
                'p.expires_at',
                'p.expired_at',
                'p.reopened_at',
                'p.reopen_count',
                'p.kode_metode',
                'm.kode as metode_kode',
                'm.nama_metode as metode_nama',
                'p.jumlah_bayar',
                'p.amount_applied',
            ])
            ->whereNull('p.void_at')
            ->whereNull('p.deleted_at')
            ->where(static function (Builder $query) use ($period): void {
                foreach ([
                    'p.tanggal_pembayaran', 'p.created_at', 'p.expires_at',
                    'p.expired_at', 'p.verified_at', 'p.reopened_at',
                ] as $index => $column) {
                    $query->whereBetween($column, [$period['start_db'], $period['end_db']], $index === 0 ? 'and' : 'or');
                }
            });

        $status = strtolower((string) ($filters['status'] ?? ''));

        if (in_array($status, ['menunggu', 'berhasil', 'kedaluwarsa', 'dibatalkan'], true)) {
            $q->where('p.status_pembayaran', $status);
        }

        $this->applyPaymentMethod($q, $filters, 'p', 'm');
        $this->applyTextFilter($q, 'o.kode_pesanan', $filters['pesanan'] ?? null, ['p.id_pesanan']);

        $now = $this->clock->now();
        $rows = [];

        foreach ($q->orderBy('p.tanggal_pembayaran')->get() as $row) {
            $statusAttempt = (string) $row->status_pembayaran;
            $effective = $statusAttempt;

            if ($statusAttempt === 'menunggu' && $row->expires_at &&
                CarbonImmutable::parse((string) $row->expires_at, BiClock::TIMEZONE)->lt($now)) {
                $effective = 'menunggu_melewati_batas';
            }

            if ($row->reopened_at !== null) {
                $effective .= '+dibuka_kembali';
            }

            if ($row->parent_attempt_id !== null) {
                $effective .= '+pembayaran_ulang';
            }

            $remaining = null;

            if ($statusAttempt === 'menunggu' && $row->expires_at) {
                $remaining = max(0, (int) CarbonImmutable::parse((string) $row->expires_at, BiClock::TIMEZONE)
                    ->diffInSeconds($now, false));
            }

            $method = $this->methodLabel($row);

            $rows[] = [
                'id_pembayaran' => (int) $row->id_pembayaran,
                'id_pesanan' => (int) $row->id_pesanan,
                'kode_pesanan' => (string) $row->kode_pesanan,
                'id_percobaan' => (string) ($row->id_percobaan ?? ''),
                'attempt_no' => (int) $row->attempt_no,
                'parent_attempt_id' => $row->parent_attempt_id === null ? null : (int) $row->parent_attempt_id,
                'is_latest_attempt' => (bool) $row->is_latest_attempt,
                'status' => $statusAttempt,
                'status_efektif' => $effective,
                'metode' => $method,
                'tanggal' => $this->dateValue($row->tanggal_pembayaran),
                'expires_at' => $this->dateValue($row->expires_at),
                'expired_at' => $this->dateValue($row->expired_at),
                'reopened_at' => $this->dateValue($row->reopened_at),
                'reopen_count' => (int) $row->reopen_count,
                'sisa_waktu_detik' => $remaining,
                'amount_applied' => $statusAttempt === 'berhasil' ? $this->money($row->amount_applied) : 0.0,
                'nominal_tampilan' => $this->money($row->jumlah_bayar),
                'nominal_tampilan_bukan_pendapatan' => true,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return array<string, array<string, mixed>>
     */
    private function summary(string $reportId, array $rows, array $period, array $filters): array
    {
        $result = [];
        $payments = null;
        $expenses = null;
        $refunds = null;

        switch ($reportId) {
            case 'RPT-01':
                $gross = $this->sum($rows, 'amount_applied');
                $refund = $this->sum($rows, 'nominal_refund');
                $result['penerimaan_bruto'] = $this->entry('Penerimaan bruto', $gross, 'rupiah', 'F-04');
                $result['tunai'] = $this->entry('Tunai', $this->sumGroup($rows, 'kategori_metode', 'tunai', 'amount_applied'), 'rupiah', 'F-07');
                $result['transfer'] = $this->entry('Transfer', $this->sumGroup($rows, 'kategori_metode', 'transfer', 'amount_applied'), 'rupiah', 'F-07');
                $result['qris'] = $this->entry('QRIS', $this->sumGroup($rows, 'kategori_metode', 'qris', 'amount_applied'), 'rupiah', 'F-07');
                $result['dp'] = $this->entry('DP', $this->sumGroup($rows, 'jenis', 'dp', 'amount_applied'), 'rupiah');
                $result['pelunasan'] = $this->entry('Pelunasan', $this->sumGroup($rows, 'jenis', 'pelunasan', 'amount_applied'), 'rupiah');
                $result['refund'] = $this->entry('Refund dibayarkan', $refund, 'rupiah', 'F-11', 'Berdasarkan paid_at.');
                $result['penerimaan_neto'] = $this->entry('Penerimaan neto', $this->money($gross - $refund), 'rupiah', 'F-12');
                break;

            case 'RPT-02':
                $result['jumlah_pesanan'] = $this->entry('Jumlah pesanan', count($rows), 'count', 'O-01');
                $result['nilai_bruto'] = $this->entry('Nilai pesanan bruto', $this->sum($rows, 'nilai_bruto'), 'rupiah', 'F-01');
                $result['total_diskon'] = $this->entry('Total diskon', $this->sum($rows, 'diskon'), 'rupiah', 'F-02');
                $result['nilai_neto'] = $this->entry('Nilai pesanan neto', $this->sum($rows, 'nilai_neto'), 'rupiah', 'F-03');
                $result['pembayaran_diterima'] = $this->entry('Pembayaran diterima', $this->sum($rows, 'pembayaran_diterima'), 'rupiah', 'F-04');
                $dpRows = array_values(array_filter(
                    $this->actualMoneyRows($period, $filters),
                    static fn (array $row): bool => $row['jenis_data'] === 'pembayaran' && $row['jenis'] === 'dp'
                ));
                $result['dp'] = $this->entry('DP', $this->sum($dpRows, 'amount_applied'), 'rupiah', null, 'Pembayaran bertujuan DP pada periode yang sama.');
                $result['sisa_tagihan'] = $this->entry('Sisa tagihan', $this->sum($rows, 'sisa_tagihan'), 'rupiah', 'F-09');
                $result['lunas'] = $this->entry('Pesanan lunas', $this->countGroup($rows, 'status_lunas', 'lunas'), 'count');
                $result['belum_lunas'] = $this->entry('Pesanan belum lunas', $this->countGroup($rows, 'status_lunas', 'belum_lunas'), 'count', 'F-10');
                break;

            case 'RPT-03':
                $result['total_piutang'] = $this->entry('Total piutang', $this->sum($rows, 'sisa_tagihan'), 'rupiah', 'F-09');
                $result['jumlah_pesanan_belum_lunas'] = $this->entry('Jumlah pesanan belum lunas', $this->countGroup($rows, 'status_lunas', 'belum_lunas'), 'count', 'F-10');
                $result['jumlah_pesanan_lunas'] = $this->entry('Jumlah pesanan lunas', $this->countGroup($rows, 'status_lunas', 'lunas'), 'count');
                $result['pembayaran_diterima'] = $this->entry('Pembayaran diterima', $this->sum($rows, 'pembayaran_diterima'), 'rupiah', 'F-04');
                break;

            case 'RPT-04':
            case 'RPT-14':
                $berlaku = $this->sumGroup($rows, 'status_pengeluaran', 'berlaku', 'jumlah');
                $dibatalkan = $this->sumGroup($rows, 'status_pengeluaran', 'dibatalkan', 'jumlah');
                $batal = 0.0;

                foreach ($rows as $row) {
                    if ($row['status_pengeluaran'] === 'berlaku' &&
                        $row['tidak_dapat_dikembalikan'] && $row['transaksi_sumber_batal']) {
                        $batal += (float) $row['jumlah'];
                    }
                }

                $result['total_pengeluaran'] = $this->entry('Total pengeluaran berlaku', $berlaku, 'rupiah', 'F-13');
                $result['berlaku'] = $this->entry('Pengeluaran berlaku', $berlaku, 'rupiah');
                $result['dibatalkan'] = $this->entry('Pengeluaran dibatalkan', $dibatalkan, 'rupiah', null, 'Tidak masuk total, tetap tersedia sebagai audit.');
                $result['otomatis'] = $this->entry('Pengeluaran otomatis', $this->sumGroup($rows, 'jenis', 'otomatis', 'jumlah'), 'rupiah');
                $result['manual'] = $this->entry('Pengeluaran manual', $this->sumGroup($rows, 'jenis', 'manual', 'jumlah'), 'rupiah');
                $result['biaya_aktual_transaksi_batal'] = $this->entry(
                    'Biaya aktual dari transaksi batal',
                    $this->money($batal),
                    'rupiah',
                    'F-21',
                    'Bagian dari total pengeluaran berlaku, bukan pengurang.'
                );
                break;

            case 'RPT-05':
                $result['jumlah_pesanan_diskon'] = $this->entry('Jumlah pesanan diskon', count($rows), 'count', 'D-01');
                $result['total_diskon'] = $this->entry('Total diskon', $this->sum($rows, 'diskon'), 'rupiah', 'D-02');
                $result['diskon_persen'] = $this->entry('Diskon persentase', $this->sumGroup($rows, 'jenis_diskon', 'persen', 'diskon'), 'rupiah', 'D-03');
                $result['diskon_nominal'] = $this->entry('Diskon nominal', $this->sumGroup($rows, 'jenis_diskon', 'nominal', 'diskon'), 'rupiah', 'D-04');
                $result['rata_rata_diskon'] = $this->entry('Rata-rata diskon', $this->average($rows, 'diskon'), 'rupiah', 'D-05');
                $result['nilai_sebelum'] = $this->entry('Nilai sebelum diskon', $this->sum($rows, 'sebelum'), 'rupiah', 'F-01');
                $result['nilai_sesudah'] = $this->entry('Nilai sesudah diskon', $this->sum($rows, 'sesudah'), 'rupiah', 'F-03');
                $result['selisih_alokasi'] = $this->entry('Selisih alokasi diskon', $this->sum($rows, 'selisih_alokasi'), 'rupiah', 'S-09', 'Harus 0.');
                break;

            case 'RPT-06':
                $result['jumlah_refund'] = $this->entry('Jumlah refund', count($rows), 'count', 'R-01');
                $result['total_refund'] = $this->entry('Total refund', $this->sum($rows, 'nominal'), 'rupiah', 'R-02');
                $result['refund_expired_funds'] = $this->entry('Refund dana attempt expired', $this->sumGroup($rows, 'jenis_refund', 'expired_funds', 'nominal'), 'rupiah', null, 'Tetap mengurangi pendapatan aktual.');
                $result['kewajiban_refund'] = $this->entry(
                    'Kewajiban refund',
                    $this->unpaidRefundTotal($period, $filters),
                    'rupiah',
                    'F-22',
                    'Refund diajukan/disetujui yang belum dibayar pada akhir periode; bukan kas keluar periode berjalan.'
                );
                foreach ($this->groupSum($rows, 'metode', 'nominal') as $method => $nominal) {
                    $result['metode_'.$this->slug((string) $method)] = $this->entry('Refund '.$method, $nominal, 'rupiah', 'R-03');
                }
                break;

            case 'RPT-07':
                $result['jumlah_pesanan'] = $this->entry('Jumlah pesanan', count(array_unique(array_column($rows, 'kode_pesanan'))), 'count', 'O-01');
                $result['jumlah_baris'] = $this->entry('Jumlah baris layanan', count($rows), 'count', 'S-01');
                $result['total_kuantitas'] = $this->entry('Total kuantitas', $this->sum($rows, 'kuantitas'), 'kuantitas', 'S-03');
                $result['nilai_bruto'] = $this->entry('Nilai bruto layanan', $this->sum($rows, 'nilai_bruto'), 'rupiah', 'S-04');
                $result['alokasi_diskon'] = $this->entry('Diskon dialokasikan', $this->sum($rows, 'alokasi_diskon'), 'rupiah', 'S-05');
                $result['nilai_neto'] = $this->entry('Nilai neto layanan', $this->sum($rows, 'nilai_neto'), 'rupiah', 'S-06');
                break;

            case 'RPT-08':
                $active = count($rows);
                $new = $this->countGroup($rows, 'status_customer', 'baru');
                $returning = $this->countGroup($rows, 'status_customer', 'berulang');
                $cohortSize = count(array_unique(array_column($rows, 'id_customer')));
                $retained = count(array_filter($rows, static fn (array $row): bool => (bool) $row['retensi_m1']));

                $result['pelanggan_aktif'] = $this->entry('Pelanggan aktif', $active, 'count', 'C-01');
                $result['pelanggan_baru'] = $this->entry('Pelanggan baru', $new, 'count', 'C-02');
                $result['pelanggan_berulang'] = $this->entry('Pelanggan berulang', $returning, 'count', 'C-03');
                $result['repeat_rate'] = $this->rateEntry('Repeat rate', $returning, $active, 'C-04');
                $result['retensi_kohort'] = $this->rateEntry(
                    'Retensi kohort',
                    $retained,
                    $cohortSize,
                    'C-05',
                    $period['cohort_observation_complete'] ? null : 'Belum final'
                );
                $result['frekuensi_pesanan'] = $this->entry(
                    'Frekuensi pesanan',
                    $active === 0 ? null : $this->numbers->rate($active, max(1, $cohortSize)),
                    'rasio',
                    'C-06'
                );
                $result['nilai_seumur_hidup'] = $this->entry('Nilai pesanan seumur hidup', $this->sum($rows, 'nilai_seumur_hidup'), 'rupiah', 'C-07');
                break;

            case 'RPT-09':
                $pickup = $this->countGroup($rows, 'jenis', 'penjemputan');
                $delivery = $this->countGroup($rows, 'jenis', 'pengantaran');
                $verifiedPickup = count(array_filter($rows, static fn (array $row): bool =>
                    $row['jenis'] === 'penjemputan' && $row['verified']));
                $converted = count(array_filter($rows, static fn (array $row): bool => $row['terkonversi']));
                $result['jumlah_tugas'] = $this->entry('Jumlah tugas', count($rows), 'count');
                $result['pickup'] = $this->entry('Pickup', $pickup, 'count', 'L-04');
                $result['pengantaran'] = $this->entry('Pengantaran', $delivery, 'count', 'L-05');
                $result['tugas_gagal'] = $this->entry('Tugas gagal', $this->countGroup($rows, 'status', 'gagal'), 'count', 'L-12');
                $result['rata_rata_durasi_pickup'] = $this->entry('Rata-rata durasi pickup (menit)', $this->averageGroup($rows, 'jenis', 'penjemputan', 'durasi_menit'), 'menit', 'L-06');
                $result['rata_rata_durasi_pengantaran'] = $this->entry('Rata-rata durasi pengantaran (menit)', $this->averageGroup($rows, 'jenis', 'pengantaran', 'durasi_menit'), 'menit', 'L-07');
                $result['konversi_pickup'] = $this->rateEntry('Konversi pickup ke pesanan', $converted, max(1, $verifiedPickup), 'L-08');
                $result['biaya_logistik'] = $this->entry('Biaya logistik', $this->sum($rows, 'biaya_logistik'), 'rupiah', 'L-10');
                break;

            case 'RPT-10':
                $assessable = count(array_filter($rows, static fn (array $row): bool => $row['tepat_waktu'] !== null));
                $onTime = count(array_filter($rows, static fn (array $row): bool => $row['tepat_waktu'] === true));
                $result['pesanan_masuk'] = $this->entry('Pesanan masuk', count($rows), 'count', 'O-01');
                $result['pesanan_selesai'] = $this->entry('Pesanan selesai', $this->countGroup($rows, 'status_pesanan', 'selesai'), 'count', 'O-02');
                $result['pesanan_batal'] = $this->entry('Pesanan batal', $this->countGroup($rows, 'status_pesanan', 'dibatalkan'), 'count', 'O-03');
                $result['pesanan_aktif'] = $this->entry('Pesanan aktif', count(array_filter($rows, static fn (array $row): bool => (bool) $row['antrean'])), 'count', 'O-04');
                $result['wip'] = $this->entry('WIP', count(array_filter($rows, static fn (array $row): bool => (bool) $row['wip'])), 'count', 'O-12');
                $result['tepat_waktu'] = $this->entry('Tepat waktu', $onTime, 'count', 'O-08');
                $result['tingkat_tepat_waktu'] = $this->rateEntry('Tingkat tepat waktu', $onTime, $assessable, 'O-09');
                $result['tidak_dapat_dinilai'] = $this->entry(
                    'Tidak dapat dinilai',
                    count($rows) - $assessable,
                    'count',
                    'O-10',
                    'Pesanan selesai tanpa kedua tanggal yang dibutuhkan.'
                );
                break;

            case 'RPT-11':
                $payments = $payments ?? $this->actualMoneyRows($period, $filters);
                $expenses = $expenses ?? $this->expenseRows($period, $filters);
                $gross = 0.0;
                $refund = 0.0;

                foreach ($payments as $row) {
                    if ($row['jenis_data'] === 'pembayaran') {
                        $gross += (float) $row['amount_applied'];
                    } else {
                        $refund += (float) $row['nominal_refund'];
                    }
                }

                $totalExpense = 0.0;

                foreach ($expenses as $row) {
                    if ($row['status_pengeluaran'] === 'berlaku') {
                        $totalExpense += (float) $row['jumlah'];
                    }
                }

                $net = $this->money($gross - $refund);
                $result['penerimaan_bruto'] = $this->entry('Penerimaan bruto', $gross, 'rupiah', 'F-04');
                $result['refund'] = $this->entry('Refund dibayarkan', $refund, 'rupiah', 'F-11', 'Berdasarkan paid_at.');
                $result['pendapatan_aktual'] = $this->entry('Pendapatan aktual', $net, 'rupiah', 'F-12');
                $result['total_pengeluaran'] = $this->entry('Total pengeluaran berlaku', $totalExpense, 'rupiah', 'F-13');
                $result['kewajiban_refund'] = $this->entry(
                    'Kewajiban refund',
                    $this->unpaidRefundTotal($period, $filters),
                    'rupiah',
                    'F-22',
                    'Komitmen refund belum dibayar; tidak mengurangi pendapatan aktual periode berjalan.'
                );
                $result['selisih_pendapatan_dan_pengeluaran'] = $this->entry(
                    'Selisih Pendapatan dan Pengeluaran',
                    $this->money($net - $totalExpense),
                    'rupiah',
                    'F-14',
                    'Pendapatan aktual dikurangi pengeluaran berlaku; F-12 boleh negatif setelah penyesuaian refund.'
                );
                break;

            case 'RPT-12':
                $result['total_data_void'] = $this->entry('Total data void', count($rows), 'count', 'QD-13');
                $result['total_nilai_asal'] = $this->entry('Total nilai asal', $this->sum($rows, 'nilai_asal'), 'rupiah');

                foreach ($this->groupCount($rows, 'jenis_data') as $type => $count) {
                    $result['void_'.$this->slug((string) $type)] = $this->entry('Void '.$type, $count, 'count');
                }
                break;

            case 'RPT-13':
                $status = static fn (string $value): int => count(array_filter(
                    $rows,
                    static fn (array $row): bool => str_starts_with((string) $row['status'], $value)
                ));

                $result['total_percobaan'] = $this->entry('Total percobaan', count($rows), 'count');
                $result['pending'] = $this->entry('Percobaan menunggu', $status('menunggu'), 'count', 'F-08');
                $result['kedaluwarsa'] = $this->entry('Percobaan kedaluwarsa', $status('kedaluwarsa'), 'count', 'F-18');
                $result['pembayaran_ulang'] = $this->entry('Pembayaran ulang', count(array_filter($rows, static fn (array $row): bool => $row['parent_attempt_id'] !== null)), 'count', 'F-20');
                $result['dibuka_kembali'] = $this->entry('Pembukaan kembali', count(array_filter($rows, static fn (array $row): bool => (string) $row['reopened_at'] !== '')), 'count', 'F-19');
                $result['berhasil'] = $this->entry('Percobaan berhasil', $status('berhasil'), 'count');
                // Count entries and display-only rupiah entries are intentionally
                // separate: a rupiah KPI must never replace a count summary.
                $result['nominal_pending'] = $this->entry(
                    'Nominal tampilan pending',
                    $this->sumDisplay($rows, ['menunggu', 'menunggu_melewati_batas']),
                    'rupiah',
                    null,
                    'Display saja (jumlah_bayar); bukan pendapatan dan bukan pelunasan.'
                );
                $result['nominal_kedaluwarsa'] = $this->entry(
                    'Nominal tampilan kedaluwarsa',
                    $this->sumDisplay($rows, ['kedaluwarsa']),
                    'rupiah',
                    null,
                    'Display saja (jumlah_bayar); bukan pendapatan dan bukan pelunasan.'
                );
                // Legacy combined field retained for existing consumers.
                $result['nominal_tampilan_pending'] = $this->entry(
                    'Nominal tampilan pending/kedaluwarsa',
                    $this->money(
                        $this->sumDisplay($rows, ['menunggu', 'menunggu_melewati_batas'])
                        + $this->sumDisplay($rows, ['kedaluwarsa'])
                    ),
                    'rupiah',
                    null,
                    'Display saja (jumlah_bayar); bukan pendapatan dan bukan pelunasan.'
                );
                $result['amount_applied'] = $this->entry('Amount applied (pendapatan)', $this->sum($rows, 'amount_applied'), 'rupiah', 'F-04');
                break;

            default:
                throw new InvalidArgumentException("Laporan {$reportId} tidak dikenal.");
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function entry(string $label, float|int|null $value, string $unit, ?string $kpi = null, ?string $note = null): array
    {
        $entry = [
            'label' => $label,
            'value' => is_null($value) ? null : ($unit === 'rupiah' ? $this->money($value) : round((float) $value, 6)),
            'unit' => $unit,
        ];

        if ($kpi !== null) {
            $entry['kpi'] = $kpi;
        }

        if ($note !== null) {
            $entry['note'] = $note;
        }

        return $entry;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function rateEntry(string $label, float|int $numerator, float|int $denominator, string $kpi, ?string $note = null): array
    {
        $entry = $this->entry($label, $this->numbers->rate((float) $numerator, (float) $denominator), 'rasio', $kpi, $note);
        $entry['numerator'] = (float) $numerator;
        $entry['denominator'] = (float) $denominator;

        if ($denominator == 0.0) {
            $entry['note'] = 'Tidak dapat dihitung (penyebut 0).';
        }

        return $entry;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function sum(array $rows, string $key): float
    {
        $total = 0.0;

        foreach ($rows as $row) {
            $total += (float) ($row[$key] ?? 0);
        }

        return $this->money($total);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function sumGroup(array $rows, string $groupKey, string $groupValue, string $valueKey): float
    {
        return $this->sum(array_values(array_filter(
            $rows,
            static fn (array $row): bool => (string) ($row[$groupKey] ?? '') === $groupValue
        )), $valueKey);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, float>
     */
    private function groupSum(array $rows, string $groupKey, string $valueKey): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $key = (string) ($row[$groupKey] ?? '');
            $groups[$key] = ($groups[$key] ?? 0.0) + (float) ($row[$valueKey] ?? 0);
        }

        foreach ($groups as &$value) {
            $value = $this->money($value);
        }
        unset($value);

        return $groups;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function groupCount(array $rows, string $groupKey): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $key = (string) ($row[$groupKey] ?? '');
            $groups[$key] = ($groups[$key] ?? 0) + 1;
        }

        return $groups;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function countGroup(array $rows, string $groupKey, string $groupValue): int
    {
        return count(array_filter($rows, static fn (array $row): bool => (string) ($row[$groupKey] ?? '') === $groupValue));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function average(array $rows, string $key): ?float
    {
        if ($rows === []) {
            return null;
        }

        return $this->money($this->sum($rows, $key) / count($rows));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function averageGroup(array $rows, string $groupKey, string $groupValue, string $valueKey): ?float
    {
        $grouped = array_values(array_filter(
            $rows,
            static fn (array $row): bool => (string) ($row[$groupKey] ?? '') === $groupValue
        ));

        return $this->average($grouped, $valueKey);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $statuses
     */
    private function sumDisplay(array $rows, array $statuses): float
    {
        $total = 0.0;

        foreach ($rows as $row) {
            if (in_array((string) $row['status'], $statuses, true)) {
                $total += (float) $row['nominal_tampilan'];
            }
        }

        return $this->money($total);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function methodLabel(object $row): string
    {
        return trim((string) ($row->kode_metode ?: $row->metode_kode ?: $row->metode_nama ?: ''));
    }

    private function methodGroup(string $method): string
    {
        $method = strtolower($method);

        if (str_contains($method, 'qris')) {
            return 'qris';
        }

        if (str_contains($method, 'transfer') || str_contains($method, 'bank')) {
            return 'transfer';
        }

        if (str_contains($method, 'tunai') || str_contains($method, 'cash')) {
            return 'tunai';
        }

        return 'lainnya';
    }

    /**
     * @param  Builder  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyPaymentMethod(Builder $query, array $filters, string $paymentAlias, string $methodAlias): void
    {
        $this->applyTextFilter($query, $paymentAlias.'.kode_metode', $filters['metode'] ?? null, [
            $methodAlias.'.kode', $methodAlias.'.nama_metode', $paymentAlias.'.id_metode_pembayaran',
        ]);
    }

    /**
     * @param  list<string>  $columns
     */
    private function applyTextFilter(Builder $query, string $column, mixed $value, array $columns = []): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $values = $this->toList($value);

        $query->where(static function (Builder $query) use ($column, $columns, $values): void {
            $first = true;

            foreach ($values as $item) {
                foreach (array_merge([$column], $columns) as $candidate) {
                    $query->where($candidate, 'like', '%'.$item.'%', $first ? 'and' : 'or');
                    $first = false;
                }
            }
        });
    }

    /**
     * @return list<string>
     */
    private function toList(mixed $value): array
    {
        if (is_array($value)) {
            $items = $value;
        } else {
            $items = explode(',', (string) $value);
        }

        $result = [];

        foreach ($items as $item) {
            $item = trim((string) $item);

            if ($item !== '') {
                $result[] = $item;
            }
        }

        return $result;
    }

    private function dateValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value instanceof CarbonImmutable) {
            return $value->setTimezone(BiClock::TIMEZONE)->format('Y-m-d H:i:s');
        }

        return CarbonImmutable::parse((string) $value, (string) config('app.timezone'))
            ->setTimezone(BiClock::TIMEZONE)
            ->format('Y-m-d H:i:s');
    }

    private function money(mixed $value): float
    {
        return $this->numbers->money($value);
    }

    private function slug(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? '';

        return trim($value, '_');
    }
}
