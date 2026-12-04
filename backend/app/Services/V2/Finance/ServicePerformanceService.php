<?php

namespace App\Services\V2\Finance;

use App\Models\Pesanan;
use App\Models\V2\FinanceAdjustment;
use App\Models\V2\FinanceRevenueRecognition;
use App\Services\V2\Shared\BiNumberService;
use App\Services\V2\Shared\BiPeriodService;
use Illuminate\Support\Collection;

final class ServicePerformanceService
{
    public function __construct(
        private readonly BiPeriodService $periods,
        private readonly BiNumberService $numbers,
    ) {}

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function report(array $filters): array
    {
        $period = $this->periods->resolve($filters);
        $from = $period['start']->toDateString();
        $to = $period['end']->toDateString();
        $prevFrom = $period['previous_start']->toDateString();
        $prevTo = $period['previous_end']->toDateString();

        $current = $this->aggregate($from, $to);
        $previous = $this->aggregate($prevFrom, $prevTo);

        $rows = [];
        $allServiceIds = collect(array_keys($current['services']))->merge(array_keys($previous['services']))->unique()->values();
        foreach ($allServiceIds as $sid) {
            $cur = $current['services'][$sid] ?? $this->emptyServiceRow($sid);
            $prev = $previous['services'][$sid] ?? null;
            $prevRev = $this->numbers->money($prev['allocated_revenue'] ?? 0);
            $curRev = $this->numbers->money($cur['allocated_revenue'] ?? 0);
            $rows[] = array_merge($cur, [
                'previous_allocated_revenue' => $prevRev,
                'delta_percent' => $prevRev == 0.0 ? null : $this->numbers->money((($curRev - $prevRev) / abs($prevRev)) * 100),
            ]);
        }
        usort($rows, fn ($a, $b) => $b['allocated_revenue'] <=> $a['allocated_revenue']);

        $dataQuality = $current['data_quality'];
        $dataQuality['alerts'] = $this->dataQualityAlerts($dataQuality, $current['unallocated_adjustments']);

        return [
            'period' => [
                'period' => $period['period'], 'from' => $from, 'to' => $to,
                'label' => $from . ' s.d. ' . $to, 'timezone' => 'Asia/Jakarta',
                'previous' => ['from' => $prevFrom, 'to' => $prevTo],
            ],
            'summary' => [
                'rr_order' => $current['totals']['rr_order'],
                'recognized_revenue_posted' => $current['totals']['recognized_revenue_posted'],
                'allocated_to_services' => $current['totals']['allocated_to_services'],
                'excluded_data_quality' => $current['totals']['excluded_data_quality'],
                'unallocated_adjustment_pd_p5_09' => $current['totals']['unallocated_adjustment_pd_p5_09'],
                'recon_check' => $current['totals']['recon_check'],
                'field_descriptions' => [
                    'rr_order' => 'Total pendapatan pesanan terkonsolidasi (RR_order = R_allocatable + R_excluded_dq + R_unallocated_adj).',
                    'recognized_revenue_posted' => 'Pendapatan diakui tercatat (posted) dari revenue recognitions.',
                    'allocated_to_services' => 'Total pendapatan yang dialokasikan proporsional ke layanan (R_allocatable = Σ A_i).',
                    'excluded_data_quality' => 'Bagian RR_order yang dikecualikan dari alokasi layanan karena masalah kualitas data (R_excluded_dq).',
                    'unallocated_adjustment_pd_p5_09' => 'Adjustment revenue yang belum dapat diatribusikan secara deterministik (R_unallocated_adj, PD-P5-09 blocked).',
                    'recon_check' => 'Pemeriksaan rekonsiliasi (RR_order - (Allocated_to_services + R_excluded_dq + R_unallocated_adj)), wajib bernilai 0.',
                ],
                'aov_definition' => 'Rata-rata pendapatan teratribusi per pesanan yang mengandung layanan tersebut.',
            ],
            'rows' => $rows,
            'data_quality' => $dataQuality,
            'unallocated_adjustments' => $current['unallocated_adjustments'],
            'metadata' => [
                'menu' => 'Performa Layanan',
                'anchor' => 'FinanceRevenueRecognition posted (period_date) selaras P2/P&L; revenue adjustment affects_revenue tidak dialokasikan ke layanan karena PD-P5-09 masih Pending.',
                'pd_p5_09_blocked' => true,
                'op_status' => ['OP-01' => 'Pending', 'OP-02' => 'Pending'],
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function aggregate(string $from, string $to): array
    {
        $recognitions = FinanceRevenueRecognition::query()
            ->with(['pesanan:id_pesanan,kode_pesanan,status_pesanan,void_at,completed_at,updated_at'])
            ->where('status', 'posted')
            ->whereDate('period_date', '>=', $from)
            ->whereDate('period_date', '<=', $to)
            ->get();

        $services = [];
        $dq = [
            'missing_revenue_recognition' => 0, // counted separately below
            'missing_service_detail' => 0,
            'invalid_netto_basis' => 0,
            'unallocated_adjustment' => 0,
            'unit_unmapped' => 0,
        ];
        $excludedDq = 0.0;
        $allocatedTotal = 0.0;
        $recognizedPosted = 0.0;

        $orderIdsWithPostedRecognition = $recognitions->pluck('id_pesanan')->filter()->unique()->all();

        foreach ($recognitions as $rr) {
            $rrAmount = $this->numbers->money($rr->net_amount);
            $recognizedPosted = $this->numbers->money($recognizedPosted + $rrAmount);
            $order = $rr->pesanan;
            if (!$order || $order->void_at !== null || $order->status_pesanan !== 'selesai') {
                $excludedDq = $this->numbers->money($excludedDq + $rrAmount);
                $dq['missing_service_detail']++;
                continue;
            }
            $details = $order->detailPesanan()->get();
            if ($details->isEmpty()) {
                $excludedDq = $this->numbers->money($excludedDq + $rrAmount);
                $dq['missing_service_detail']++;
                continue;
            }
            $validDetails = $details->filter(fn ($d) => $d->id_layanan || trim((string)$d->nama_layanan) !== '');
            $tNetto = $this->numbers->money($validDetails->sum(fn ($d) => (float)$d->netto));
            if ($validDetails->isEmpty() || $tNetto <= 0.0) {
                $excludedDq = $this->numbers->money($excludedDq + $rrAmount);
                $dq['invalid_netto_basis']++;
                continue;
            }

            // Allocate full RR amount to service lines (RR is allocatable). PD-P5-09: no adjustment inside RR row.
            $allocations = $this->allocate($rrAmount, $validDetails);
            foreach ($allocations as $alloc) {
                $d = $alloc['detail'];
                $sid = (string)($d->id_layanan ?: 'name:' . trim((string)$d->nama_layanan));
                if (!isset($services[$sid])) $services[$sid] = $this->emptyServiceRow($sid, $d);
                $services[$sid]['orders_set'][$order->id_pesanan] = true;
                $services[$sid]['allocated_revenue'] = $this->numbers->money($services[$sid]['allocated_revenue'] + $alloc['amount']);
                $allocatedTotal = $this->numbers->money($allocatedTotal + $alloc['amount']);
                $unit = $this->normalizeUnit((string)$d->satuan);
                $qty = (float)$d->jumlah;
                if ($unit === 'kg') {
                    $services[$sid]['kg_volume'] = $this->numbers->money($services[$sid]['kg_volume'] + $qty);
                } elseif ($unit === 'unmapped') {
                    $dq['unit_unmapped']++;
                    $services[$sid]['unit_unmapped_count']++;
                    $services[$sid]['non_kg_volume'][$d->satuan ?: 'unknown'] = $this->numbers->money(($services[$sid]['non_kg_volume'][$d->satuan ?: 'unknown'] ?? 0) + $qty);
                } else {
                    $services[$sid]['non_kg_volume'][$unit] = $this->numbers->money(($services[$sid]['non_kg_volume'][$unit] ?? 0) + $qty);
                }
            }
        }

        // Missing revenue recognition: completed non-void orders in period with no posted recognition.
        $missingRr = Pesanan::query()
            ->where('status_pesanan', 'selesai')->whereNull('void_at')
            ->whereDate('completed_at', '>=', $from)->whereDate('completed_at', '<=', $to)
            ->when(!empty($orderIdsWithPostedRecognition), fn ($q) => $q->whereNotIn('id_pesanan', $orderIdsWithPostedRecognition))
            ->count();
        $dq['missing_revenue_recognition'] = $missingRr;

        // Cancellations/voids in period (separate buckets, not revenue)
        $cancelled = Pesanan::query()->where('status_pesanan', 'dibatalkan')
            ->whereDate('updated_at', '>=', $from)->whereDate('updated_at', '<=', $to)->count();
        $voided = Pesanan::query()->whereNotNull('void_at')
            ->whereDate('void_at', '>=', $from)->whereDate('void_at', '<=', $to)->count();

        // PD-P5-09: revenue adjustments affecting revenue are not deterministically attributable to service lines.
        $revenueAdj = FinanceAdjustment::query()
            ->where('status', 'applied')->where('affects_revenue', true)
            ->whereDate('correction_period_date', '>=', $from)->whereDate('correction_period_date', '<=', $to)
            ->get(['id_adjustment','kode_adjustment','id_pesanan','delta_value','correction_period_date','reason']);
        $unallocatedAdjTotal = $this->numbers->money($revenueAdj->sum('delta_value'));
        if (abs($unallocatedAdjTotal) > 0.00001 || $revenueAdj->isNotEmpty()) {
            $dq['unallocated_adjustment'] = $revenueAdj->count();
        }

        // RR_order = R_allocatable + R_excluded_dq + R_unallocated_adj
        // Anchor RR_order is recognized revenue posted within the period.
        // Adjustment is already reflected in FinanceRevenueRecognition for order-level if P2/P3 rules apply,
        // but here we treat unallocated_adjustment_pd_p5_09 as a separate component of RR_order scope.
        $rrOrder = $this->numbers->money($recognizedPosted + $unallocatedAdjTotal);

        // Per-service cancellation/void counts (orders containing the service in the period window).
        $cancelledByService = $this->statusCountsByService('dibatalkan', $from, $to, 'updated_at');
        $voidByService = $this->voidCountsByService($from, $to);

        foreach ($services as $sid => &$s) {
            $s['orders_count'] = count($s['orders_set']);
            $rev = $this->numbers->money($s['allocated_revenue']);
            $s['aov'] = $s['orders_count'] > 0 ? $this->numbers->money($rev / $s['orders_count']) : 0.0;
            $s['aov_definition'] = 'Rata-rata pendapatan teratribusi per pesanan yang mengandung layanan tersebut.';
            $s['cancelled_orders'] = (int) ($cancelledByService[$sid] ?? 0);
            $s['void_orders'] = (int) ($voidByService[$sid] ?? 0);
            $s['non_kg_volume'] = $s['non_kg_volume'];
            unset($s['orders_set']);
        }
        unset($s);

        // Recon: for posted RR scope, allocated + excluded_dq == recognized_posted. 
        // Actual formula from P5: RR_order = R_allocatable + R_excluded_dq + R_unallocated_adj
        // Allocated_to_services = Σ A_i = R_allocatable
        // Recon_check = RR_order - (Allocated_to_services + R_excluded_dq + R_unallocated_adj) = 0
        $reconCheck = $this->numbers->money($rrOrder - ($allocatedTotal + $excludedDq + $unallocatedAdjTotal));

        return [
            'services' => $services,
            'totals' => [
                'rr_order' => $rrOrder,
                'recognized_revenue_posted' => $recognizedPosted,
                'allocated_to_services' => $allocatedTotal,
                'excluded_data_quality' => $excludedDq,
                'unallocated_adjustment_pd_p5_09' => $unallocatedAdjTotal,
                'recon_check' => $reconCheck,
            ],
            'data_quality' => $dq,
            'unallocated_adjustments' => $revenueAdj->map(fn ($a) => [
                'id_adjustment' => $a->id_adjustment,
                'kode_adjustment' => $a->kode_adjustment,
                'id_pesanan' => $a->id_pesanan,
                'delta_value' => $this->numbers->money($a->delta_value),
                'correction_period_date' => optional($a->correction_period_date)->toDateString(),
                'reason' => $a->reason,
                'status' => 'blocked_pd_p5_09',
                'note' => 'Tidak dialokasikan ke layanan karena pemisahan deterministik belum dapat dibuktikan (PD-P5-09).',
            ])->values()->all(),
        ];
    }

    /**
     * @param Collection<int,\App\Models\DetailPesanan> $details
     * @return list<array{detail:mixed,amount:float}>
     */
    private function allocate(float $rAllocatable, Collection $details): array
    {
        $rows = $details->values()->all();
        $tNetto = 0.0;
        foreach ($rows as $d) $tNetto = $this->numbers->money($tNetto + (float)$d->netto);
        if ($tNetto <= 0.0) return [];

        $allocated = [];
        $sumNonResidual = 0.0;
        // Determine residual: largest netto, tie-break smallest id_detail_pesanan
        $residualIdx = 0;
        foreach ($rows as $i => $d) {
            $best = $rows[$residualIdx];
            $dn = (float)$d->netto; $bn = (float)$best->netto;
            if ($dn > $bn || ($dn === $bn && (int)$d->id_detail_pesanan < (int)$best->id_detail_pesanan)) {
                $residualIdx = $i;
            }
        }
        foreach ($rows as $i => $d) {
            if ($i === $residualIdx) continue;
            $raw = $rAllocatable * ((float)$d->netto / $tNetto);
            $amt = $this->numbers->money($raw);
            $allocated[$i] = $amt;
            $sumNonResidual = $this->numbers->money($sumNonResidual + $amt);
        }
        $allocated[$residualIdx] = $this->numbers->money($rAllocatable - $sumNonResidual);

        $out = [];
        foreach ($rows as $i => $d) {
            $out[] = ['detail' => $d, 'amount' => $this->numbers->money($allocated[$i] ?? 0)];
        }
        $sum = $this->numbers->money(array_sum(array_map(fn ($x) => $x['amount'], $out)));
        // Safety: adjust residual for any floating residue
        if ($sum !== $this->numbers->money($rAllocatable)) {
            $diff = $this->numbers->money($rAllocatable - $sum);
            foreach ($out as $k => $x) {
                if ($x['detail']->id_detail_pesanan == $rows[$residualIdx]->id_detail_pesanan) {
                    $out[$k]['amount'] = $this->numbers->money($out[$k]['amount'] + $diff);
                    break;
                }
            }
        }
        return $out;
    }

    private function normalizeUnit(string $satuan): string
    {
        $s = strtolower(trim($satuan));
        if ($s === '') return 'unmapped';
        $kgAliases = ['kg', 'kilogram', 'kilo', 'kgs'];
        if (in_array($s, $kgAliases, true)) return 'kg';
        // Known non-kg units
        $known = ['pcs', 'pc', 'piece', 'pieces', 'load', 'loads', 'm', 'meter', 'pasang', 'set', 'lembar', 'satuan'];
        if (in_array($s, $known, true)) return $s === 'pc' || $s === 'piece' || $s === 'pieces' ? 'pcs' : ($s === 'loads' ? 'load' : $s);
        return 'unmapped';
    }

    /** @return array<string,mixed> */
    private function emptyServiceRow(string $serviceId, $detail = null): array
    {
        return [
            'service_id' => str_starts_with($serviceId, 'name:') ? null : (is_numeric($serviceId) ? (int)$serviceId : $serviceId),
            'service_name' => $detail ? (trim((string)$detail->nama_layanan) ?: ('Layanan #' . $detail->id_layanan)) : $serviceId,
            'unit_group' => 'mixed',
            'orders_count' => 0,
            'allocated_revenue' => 0.0,
            'aov' => 0.0,
            'aov_definition' => 'Rata-rata pendapatan teratribusi per pesanan yang mengandung layanan tersebut.',
            'kg_volume' => 0.0,
            'non_kg_volume' => [],
            'cancelled_orders' => 0,
            'void_orders' => 0,
            'unit_unmapped_count' => 0,
            'orders_set' => [],
        ];
    }

    /** @param array<string,mixed> $dq @param list<array<string,mixed>> $unallocated @return list<array<string,mixed>> */
    private function dataQualityAlerts(array $dq, array $unallocated): array
    {
        $alerts = [];
        $alerts[] = ['type' => 'pending', 'severity' => 'info', 'message' => 'PD-P5-09 masih Pending: adjustment revenue tidak dialokasikan ke layanan karena pemisahan deterministik belum dapat dibuktikan. OP-01/OP-02 tetap Pending.'];
        if (($dq['missing_revenue_recognition'] ?? 0) > 0) $alerts[] = ['type' => 'missing_revenue_recognition', 'severity' => 'warning', 'message' => $dq['missing_revenue_recognition'] . ' pesanan selesai tanpa revenue recognition; dikecualikan dari pendapatan layanan.'];
        if (($dq['missing_service_detail'] ?? 0) > 0) $alerts[] = ['type' => 'missing_service_detail', 'severity' => 'warning', 'message' => $dq['missing_service_detail'] . ' order/recognition tanpa detail layanan valid; dikecualikan.'];
        if (($dq['invalid_netto_basis'] ?? 0) > 0) $alerts[] = ['type' => 'invalid_netto_basis', 'severity' => 'warning', 'message' => $dq['invalid_netto_basis'] . ' order dengan T_netto <= 0; dikecualikan.'];
        if (($dq['unallocated_adjustment'] ?? 0) > 0) $alerts[] = ['type' => 'unallocated_adjustment', 'severity' => 'warning', 'message' => count($unallocated) . ' adjustment revenue tercatat sebagai unallocated_adjustment (PD-P5-09 blocked).'];
        if (($dq['unit_unmapped'] ?? 0) > 0) $alerts[] = ['type' => 'unit_unmapped', 'severity' => 'warning', 'message' => $dq['unit_unmapped'] . ' baris detail memiliki satuan tidak terpetakan; volume tidak dipaksa ke kg.'];
        return $alerts;
    }

    /** @return array<string,int> */
    private function statusCountsByService(string $status, string $from, string $to, string $dateColumn): array
    {
        $rows = \App\Models\DetailPesanan::query()
            ->join('pesanan', 'pesanan.id_pesanan', '=', 'detail_pesanan.id_pesanan')
            ->where('pesanan.status_pesanan', $status)
            ->whereDate('pesanan.' . $dateColumn, '>=', $from)
            ->whereDate('pesanan.' . $dateColumn, '<=', $to)
            ->selectRaw("COALESCE(NULLIF(detail_pesanan.id_layanan,0), CONCAT('name:', detail_pesanan.nama_layanan)) as sid")
            ->selectRaw('COUNT(DISTINCT pesanan.id_pesanan) as cnt')
            ->groupBy('sid')
            ->get();
        $out = [];
        foreach ($rows as $r) { $out[(string)$r->sid] = (int)$r->cnt; }
        return $out;
    }

    /** @return array<string,int> */
    private function voidCountsByService(string $from, string $to): array
    {
        $rows = \App\Models\DetailPesanan::query()
            ->join('pesanan', 'pesanan.id_pesanan', '=', 'detail_pesanan.id_pesanan')
            ->whereNotNull('pesanan.void_at')
            ->whereDate('pesanan.void_at', '>=', $from)
            ->whereDate('pesanan.void_at', '<=', $to)
            ->selectRaw("COALESCE(NULLIF(detail_pesanan.id_layanan,0), CONCAT('name:', detail_pesanan.nama_layanan)) as sid")
            ->selectRaw('COUNT(DISTINCT pesanan.id_pesanan) as cnt')
            ->groupBy('sid')
            ->get();
        $out = [];
        foreach ($rows as $r) { $out[(string)$r->sid] = (int)$r->cnt; }
        return $out;
    }
}
