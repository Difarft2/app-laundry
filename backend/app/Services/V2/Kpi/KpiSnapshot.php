<?php

namespace App\Services\V2\Kpi;

use App\Models\AntarJemput;
use App\Models\DetailPesanan;
use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pengeluaran;
use App\Models\Pesanan;
use App\Models\RiwayatStatusPesanan;
use App\Models\V2\CustomerMappingReview;
use App\Models\V2\ExpenseStatusHistory;
use App\Models\V2\PaymentAttemptEvent;
use App\Models\V2\Refund;
use App\Services\V2\Report\VoidRegisterService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use App\Services\V2\Shared\BiPeriodService;
use App\Services\V2\Shared\DiscountAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * One immutable read-model for a single reporting window. All KPI computations
 * read from this snapshot so summary and drill-down use identical filters.
 */
final class KpiSnapshot
{
    private const ACTIVE_STATUSES = ['menunggu', 'diproses', 'finishing', 'siap_diambil'];

    public EloquentCollection $orders;
    public EloquentCollection $completedOrders;
    public EloquentCollection $payments;
    public EloquentCollection $attempts;
    public EloquentCollection $paymentEvents;
    public EloquentCollection $refunds;
    public EloquentCollection $allRefunds;
    public EloquentCollection $unpaidRefunds;
    public EloquentCollection $expenses;
    public EloquentCollection $details;
    public EloquentCollection $tasks;
    public EloquentCollection $statusHistories;
    public EloquentCollection $expenseHistories;
    public EloquentCollection $sourceTasks;
    public EloquentCollection $sourceOrders;
    public EloquentCollection $validOrders;

    /** @var array<int|string, float> */
    public array $paidByOrder = [];
    /** @var array<int|string, array{expected: float, actual: float, discount: float, diff: float}> */
    public array $allocations = [];
    /** @var array<int, string> */
    public array $methodCodes = [];
    /** @var array<string, true> */
    private array $cancelledOrderIds = [];
    public int $pendingMappingReviews = 0;
    public bool $hasUnmappedOrders = false;

    private string $startDb;
    private string $endDb;
    private string $asOfDb;
    private string $startDate;
    private string $endDate;
    private CarbonImmutable $reference;

    /**
     * @param  array<string, mixed>  $window
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        private readonly array $window,
        private readonly array $filters,
        private readonly BiPeriodService $periods,
        private readonly BiNumberService $numbers,
        private readonly DiscountAllocator $allocator,
        private readonly VoidRegisterService $voidRegister
    ) {
        $this->startDb = (string) $window['start_db'];
        $this->endDb = (string) $window['end_db'];
        $this->asOfDb = (string) $window['end_db'];
        /** @var CarbonImmutable $start */
        $start = $window['start'];
        /** @var CarbonImmutable $end */
        $end = $window['end'];
        $this->startDate = $start->toDateString();
        $this->endDate = $end->toDateString();
        $this->reference = $window['reference_at'] instanceof CarbonImmutable
            ? $window['reference_at']
            : $end;

        $this->load();
    }

    /**
     * @return array{value: float|int|null, numerator: float|int, denominator: float|int, extra?: array<string, mixed>}
     */
    public function compute(string $code): array
    {
        return match (true) {
            str_starts_with($code, 'O-') => $this->orderMetric($code),
            str_starts_with($code, 'F-') => $this->financeMetric($code),
            str_starts_with($code, 'C-') => $this->customerMetric($code),
            str_starts_with($code, 'S-') => $this->serviceMetric($code),
            str_starts_with($code, 'L-') => $this->logisticsMetric($code),
            str_starts_with($code, 'D-') => $this->discountMetric($code),
            str_starts_with($code, 'R-') => $this->refundMetric($code),
            str_starts_with($code, 'QD-') => $this->qualityMetric($code),
            default => $this->countResult(0),
        };
    }

    // ---------------------------------------------------------------------
    // Loading
    // ---------------------------------------------------------------------

    private function load(): void
    {
        $this->orders = Pesanan::query()
            ->whereNull('void_at')
            ->whereBetween('tanggal_masuk', [$this->startDb, $this->endDb])
            ->get();

        $this->completedOrders = Pesanan::query()
            ->whereNull('void_at')
            ->where('status_pesanan', 'selesai')
            ->whereBetween('tanggal_selesai', [$this->startDb, $this->endDb])
            ->get();

        $orderIds = $this->orders->pluck('id_pesanan')->all();

        $this->payments = Pembayaran::query()
            ->whereNull('void_at')
            ->where('status_pembayaran', 'berhasil')
            ->whereRaw('COALESCE(verified_at, tanggal_pembayaran) BETWEEN ? AND ?', [$this->startDb, $this->endDb])
            ->get();

        $this->attempts = Pembayaran::query()
            ->whereNull('void_at')
            ->where(function ($query): void {
                $query->whereBetween('tanggal_pembayaran', [$this->startDb, $this->endDb])
                    ->orWhereBetween('created_at', [$this->startDb, $this->endDb])
                    ->orWhereBetween('expires_at', [$this->startDb, $this->endDb])
                    ->orWhereBetween('expired_at', [$this->startDb, $this->endDb])
                    ->orWhereBetween('verified_at', [$this->startDb, $this->endDb])
                    ->orWhereBetween('reopened_at', [$this->startDb, $this->endDb]);
            })
            ->get()
            ->unique('id_pembayaran')
            ->values();

        $attemptIds = $this->attempts->pluck('id_pembayaran')->all();

        $this->paymentEvents = $attemptIds === []
            ? new EloquentCollection()
            : PaymentAttemptEvent::query()
                ->whereIn('id_pembayaran', $attemptIds)
                ->whereBetween('occurred_at', [$this->startDb, $this->endDb])
                ->get();

        $this->refunds = Refund::query()
            ->where('status', 'dibayarkan')
            ->whereNull('void_at')
            ->whereBetween('paid_at', [$this->startDb, $this->endDb])
            ->get();

        $this->allRefunds = Refund::query()
            ->whereNull('void_at')
            ->where(function ($query): void {
                $query->whereBetween('paid_at', [$this->startDb, $this->endDb])
                    ->orWhereBetween('created_at', [$this->startDb, $this->endDb]);
            })
            ->get()
            ->unique('id_refund')
            ->values();

        // F-22: komitmen refund yang masih terbuka pada akhir periode. Requested
        // at memakai created_at karena tabel refunds tidak punya requested_at.
        $this->unpaidRefunds = Refund::query()
            ->whereIn('status', ['diajukan', 'disetujui'])
            ->whereNull('void_at')
            ->where('created_at', '<=', $this->endDb)
            ->where(function ($query): void {
                $query->whereNull('paid_at')
                    ->orWhere('paid_at', '>', $this->endDb);
            })
            ->get()
            ->unique('id_refund')
            ->values();

        $this->loadCancelledOrderIds($orderIds);

        $this->expenses = Pengeluaran::query()
            ->whereNull('void_at')
            ->whereBetween('tanggal', [$this->startDate, $this->endDate])
            ->get();

        $this->statusHistories = RiwayatStatusPesanan::query()
            ->whereBetween('tanggal_perubahan', [$this->startDb, $this->endDb])
            ->whereHas('pesanan', static function ($query): void {
                $query->whereNull('void_at');
            })
            ->get();

        $this->details = $orderIds === []
            ? new EloquentCollection()
            : DetailPesanan::query()->whereIn('id_pesanan', $orderIds)->get();

        $taskQuery = AntarJemput::query()->whereNull('void_at');

        if (! empty($this->filters['courier_id'])) {
            $taskQuery->where('id_kurir', (int) $this->filters['courier_id']);
        }

        $this->tasks = $taskQuery
            ->where(function ($query): void {
                $query->whereBetween('jadwal', [$this->startDb, $this->endDb])
                    ->orWhereBetween('tanggal_selesai', [$this->startDb, $this->endDb])
                    ->orWhereBetween('created_at', [$this->startDb, $this->endDb]);
            })
            ->get()
            ->unique('id_antar_jemput')
            ->values();

        $expenseTaskIds = $this->expenses
            ->filter(static fn (Pengeluaran $e): bool => self::isTaskSource($e))
            ->pluck('source_id')
            ->filter()
            ->unique()
            ->all();
        $expenseOrderIds = $this->expenses
            ->filter(static fn (Pengeluaran $e): bool => self::isOrderSource($e))
            ->pluck('source_id')
            ->filter()
            ->unique()
            ->all();

        $this->sourceTasks = $expenseTaskIds === []
            ? new EloquentCollection()
            : AntarJemput::withTrashed()->whereIn('id_antar_jemput', $expenseTaskIds)->get();
        $this->sourceOrders = $expenseOrderIds === []
            ? new EloquentCollection()
            : Pesanan::withTrashed()->whereIn('id_pesanan', $expenseOrderIds)->get();

        $this->expenseHistories = ExpenseStatusHistory::query()
            ->whereBetween('occurred_at', [$this->startDb, $this->endDb])
            ->get();

        $this->validOrders = Pesanan::query()
            ->whereNull('void_at')
            ->whereNotNull('customer_id')
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->where('tanggal_masuk', '<=', $this->asOfDb)
            ->get();

        $allPayments = $orderIds === []
            ? new EloquentCollection()
            : Pembayaran::query()
                ->whereNull('void_at')
                ->where('status_pembayaran', 'berhasil')
                ->whereIn('id_pesanan', $orderIds)
                ->whereRaw('COALESCE(verified_at, tanggal_pembayaran) <= ?', [$this->asOfDb])
                ->get();

        $this->paidByOrder = [];
        foreach ($allPayments as $payment) {
            $key = (string) $payment->id_pesanan;
            $this->paidByOrder[$key] = ($this->paidByOrder[$key] ?? 0.0)
                + (float) ($payment->amount_applied ?? 0);
        }
        foreach ($this->paidByOrder as $key => $amount) {
            $this->paidByOrder[$key] = $this->numbers->money($amount);
        }

        $this->buildAllocations();
        $this->methodCodes = MetodePembayaran::query()->pluck('kode', 'id_metode_pembayaran')->all();
        $this->pendingMappingReviews = (int) CustomerMappingReview::query()
            ->where('status', 'perlu_ditinjau')
            ->count();
        $this->hasUnmappedOrders = $this->orders->contains(static fn (Pesanan $o): bool => $o->customer_id === null);
    }

    /**
     * $this->orders covers the snapshot window; the withTrashed lookup also
     * catches cancelled orders whose payment/refund falls in the window while
     * the order itself was created earlier or has since been soft-deleted.
     *
     * @param  list<int|string>  $orderIds
     */
    private function loadCancelledOrderIds(array $orderIds): void
    {
        $this->cancelledOrderIds = [];

        foreach ($this->orders as $order) {
            if ($order->status_pesanan === 'dibatalkan') {
                $this->cancelledOrderIds[(string) $order->id_pesanan] = true;
            }
        }

        $relatedIds = array_values(array_unique(array_filter(array_merge(
            $orderIds,
            $this->payments->pluck('id_pesanan')->all(),
            $this->refunds->pluck('id_pesanan')->all(),
            $this->unpaidRefunds->pluck('id_pesanan')->all()
        ))));

        if ($relatedIds === []) {
            return;
        }

        foreach (Pesanan::withTrashed()->whereIn('id_pesanan', $relatedIds)->get() as $order) {
            if ($order->status_pesanan === 'dibatalkan') {
                $this->cancelledOrderIds[(string) $order->id_pesanan] = true;
            }
        }
    }

    private function isCancelledOrder(mixed $orderId): bool
    {
        return $orderId !== null && isset($this->cancelledOrderIds[(string) $orderId]);
    }

    private function buildAllocations(): void
    {
        $detailsByOrder = $this->details->groupBy('id_pesanan');

        foreach ($this->activeOrders() as $order) {
            $lines = $detailsByOrder->get($order->id_pesanan, new EloquentCollection());
            $lineSubtotals = [];

            foreach ($lines as $line) {
                $lineSubtotals[$line->id_detail_pesanan] = $line->subtotal;
            }

            $subtotal = (float) ($order->subtotal ?? 0);
            if ($subtotal <= 0 && $lines->isNotEmpty()) {
                $subtotal = (float) $lines->sum('subtotal');
            }

            $discount = $this->numbers->money($order->diskon ?? 0);
            $expected = $this->allocator->allocate($subtotal, $discount, $lineSubtotals);
            $expectedTotal = $this->numbers->money(array_sum($expected));

            $actual = $this->numbers->money($lines->sum('alokasi_diskon'));
            if ($discount > 0 && $actual == 0.0 && $expectedTotal > 0) {
                $actual = $expectedTotal;
            }

            $this->allocations[(string) $order->id_pesanan] = [
                'expected' => $expectedTotal,
                'actual' => $actual,
                'discount' => $discount,
                'diff' => $this->numbers->money($actual - $discount),
            ];
        }
    }

    // ---------------------------------------------------------------------
    // Orders
    // ---------------------------------------------------------------------

    private function orderMetric(string $code): array
    {
        $active = $this->activeOrders();

        return match ($code) {
            'O-01' => $this->countResult($this->orders->count()),
            'O-02' => $this->countResult($this->completedOrders->count()),
            'O-03' => $this->countResult($this->statusHistories
                ->where('status_selanjutnya', 'dibatalkan')
                ->count()),
            'O-04' => $this->countResult($this->queueOrders()->count()),
            'O-05' => $this->countResult($this->orders->count(), [
                'breakdown' => $this->statusBreakdown($this->orders, true),
                'raw_breakdown' => $this->statusBreakdown($this->orders, false),
            ]),
            'O-06' => $this->ratioResult(
                (float) $active->sum('total_harga'),
                $active->count(),
                'rupiah'
            ),
            'O-07' => $this->durationResult($this->completedOrders),
            'O-08' => $this->countResult($this->onTimeOrders()->count(), [
                'assessable' => $this->assessableOrders()->count(),
            ]),
            'O-09' => $this->ratioResult(
                $this->onTimeOrders()->count(),
                $this->assessableOrders()->count(),
                'percent'
            ),
            'O-10' => $this->countResult($this->unassessableOrders()->count()),
            'O-11' => $this->countResult($this->queueOrders()->count(), [
                'breakdown' => $this->statusBreakdown($this->queueOrders(), true),
            ]),
            'O-12' => $this->countResult($active
                ->filter(static fn (Pesanan $o): bool => in_array($o->status_pesanan, ['diproses', 'finishing', 'siap_diambil'], true))
                ->count()),
            'O-13' => $this->countResult($active
                ->filter(static fn (Pesanan $o): bool => in_array($o->status_pesanan, ['finishing', 'siap_diambil'], true)
                    && ($o->sub_status === 'siap_diambil' || $o->status_pesanan === 'siap_diambil'))
                ->count()),
            default => $this->countResult(0),
        };
    }

    private function activeOrders(): EloquentCollection
    {
        return $this->orders
            ->filter(static fn (Pesanan $o): bool => $o->status_pesanan !== 'dibatalkan')
            ->values();
    }

    private function queueOrders(): EloquentCollection
    {
        return $this->activeOrders()
            ->filter(static fn (Pesanan $o): bool => in_array($o->status_pesanan, self::ACTIVE_STATUSES, true))
            ->values();
    }

    /**
     * @return Collection<string, int>
     */
    private function statusBreakdown(EloquentCollection $orders, bool $aggregateReady): Collection
    {
        $breakdown = [];

        foreach ($orders as $order) {
            $status = (string) $order->status_pesanan;
            if ($aggregateReady && $status === 'siap_diambil') {
                $status = 'finishing';
            }

            $breakdown[$status] = ($breakdown[$status] ?? 0) + 1;
        }

        ksort($breakdown);

        return collect($breakdown);
    }

    private function assessableOrders(): EloquentCollection
    {
        return $this->completedOrders
            ->filter(static fn (Pesanan $o): bool => $o->estimasi_selesai !== null && $o->tanggal_selesai !== null)
            ->values();
    }

    private function onTimeOrders(): EloquentCollection
    {
        return $this->assessableOrders()
            ->filter(static fn (Pesanan $o): bool => $o->tanggal_selesai->lessThanOrEqualTo($o->estimasi_selesai))
            ->values();
    }

    private function unassessableOrders(): EloquentCollection
    {
        return $this->completedOrders
            ->concat($this->orders->where('status_pesanan', 'selesai'))
            ->unique('id_pesanan')
            ->filter(static fn (Pesanan $o): bool => $o->estimasi_selesai === null || $o->tanggal_selesai === null)
            ->values();
    }

    /**
     * @param  EloquentCollection<int, mixed>  $collection
     */
    private function durationResult(EloquentCollection $collection, string $startField = 'tanggal_masuk', string $endField = 'tanggal_selesai'): array
    {
        $seconds = 0.0;
        $count = 0;

        foreach ($collection as $item) {
            if ($item->{$startField} === null || $item->{$endField} === null) {
                continue;
            }

            $seconds += max(0, $item->{$endField}->getTimestamp() - $item->{$startField}->getTimestamp());
            $count++;
        }

        return [
            'value' => $count > 0 ? $this->numbers->money($seconds / 3600) : null,
            'numerator' => $this->numbers->money($seconds),
            'denominator' => $count,
            'extra' => ['unit_detail' => 'detik', 'sample' => $count],
        ];
    }

    // ---------------------------------------------------------------------
    // Finance
    // ---------------------------------------------------------------------

    private function financeMetric(string $code): array
    {
        $active = $this->activeOrders();
        $gross = $this->numbers->money($active->sum('subtotal'));
        $net = $this->numbers->money($active->sum('total_harga'));
        $discount = $this->numbers->money($active->sum('diskon'));
        $recognizedPayments = $this->payments->filter(
            fn (Pembayaran $p): bool => ! $this->isCancelledOrder($p->id_pesanan)
        );
        $cancelledPayments = $this->payments->filter(
            fn (Pembayaran $p): bool => $this->isCancelledOrder($p->id_pesanan)
        );
        $applied = $this->numbers->money($recognizedPayments->sum('amount_applied'));
        $cancelledApplied = $this->numbers->money($cancelledPayments->sum('amount_applied'));
        $received = $this->numbers->money($this->payments->sum('amount_received'));
        $cancelledReceived = $this->numbers->money($cancelledPayments->sum('amount_received'));
        $refund = $this->numbers->money($this->refunds->sum('nominal'));
        $recognizedRefunds = $this->refunds->filter(
            fn (Refund $r): bool => ! $this->isCancelledOrder($r->id_pesanan)
        );
        $cancelledRefunds = $this->refunds->filter(
            fn (Refund $r): bool => $this->isCancelledOrder($r->id_pesanan)
        );
        $recognizedRefund = $this->numbers->money($recognizedRefunds->sum('nominal'));
        $cancelledRefund = $this->numbers->money($cancelledRefunds->sum('nominal'));
        $unpaidRefund = $this->numbers->money($this->unpaidRefunds->sum('nominal'));
        $expense = $this->numbers->money($this->activeExpenses()->sum('jumlah'));
        $actualRevenue = $this->numbers->money($applied - $recognizedRefund);

        return match ($code) {
            'F-01' => $this->sumResult($gross),
            'F-02' => $this->sumResult($discount),
            'F-03' => $this->sumResult($net),
            'F-04' => $this->sumResult($applied, [
                'breakdown' => [
                    'recognized' => $applied,
                    'recognized_revenue' => $applied,
                    'cancelled' => $cancelledApplied,
                    'cancelled_orders' => $cancelledApplied,
                ],
            ]),
            'F-05' => $this->sumResult($received, [
                'breakdown' => [
                    'cash_received' => $received,
                    'all_cash_received' => $received,
                    'cancelled_order_cash_received' => $cancelledReceived,
                    'cancelled' => $cancelledReceived,
                ],
            ]),
            'F-06' => $this->sumResult($this->numbers->money($this->payments
                ->filter(fn (Pembayaran $p): bool => $this->isCash($p))
                ->sum('change_amount'))),
            'F-07' => $this->sumResult($applied, [
                'breakdown' => $this->paymentBreakdown(),
            ]),
            'F-08' => $this->pendingResult(),
            'F-09' => $this->sumResult($this->numbers->money(array_sum($this->receivables())), [
                'orders' => count($this->receivables()),
            ]),
            'F-10' => $this->countResult(count(array_filter($this->receivables(), static fn (float $v): bool => $v > 0))),
            'F-11' => $this->sumResult($refund, [
                'expired_funds' => $this->numbers->money($this->refunds
                    ->where('jenis_refund', 'expired_funds')
                    ->sum('nominal')),
                'breakdown' => [
                    'all_paid' => $refund,
                    'all' => $refund,
                    'recognized' => $recognizedRefund,
                    'cancelled_order' => $cancelledRefund,
                ],
            ]),
            'F-12' => $this->sumResult($actualRevenue, [
                'gross_receipt' => $applied,
                'refund' => $recognizedRefund,
                'breakdown' => [
                    'recognized' => $applied,
                    'recognized_refund' => $recognizedRefund,
                    'cancelled_order_refund_excluded' => $cancelledRefund,
                ],
            ]),
            'F-13' => $this->sumResult($expense, [
                'automatic' => $this->numbers->money($this->activeExpenses()->where('is_automatic', true)->sum('jumlah')),
                'manual' => $this->numbers->money($this->activeExpenses()->where('is_automatic', false)->sum('jumlah')),
            ]),
            'F-14' => $this->sumResult($this->numbers->money($actualRevenue - $expense), [
                'actual_revenue' => $actualRevenue,
                'expense' => $expense,
                'breakdown' => [
                    'recognized_revenue' => $actualRevenue,
                    'expense' => $expense,
                    'cancelled_order_refund_excluded' => $cancelledRefund,
                ],
            ]),
            'F-15' => $this->ratioResult($applied, $net, 'percent'),
            'F-16' => $this->ratioResult($applied, $this->payments->pluck('id_pesanan')->unique()->count(), 'rupiah'),
            'F-17' => $this->ratioResult($refund, $applied, 'percent'),
            'F-18' => $this->expiredResult(),
            'F-19' => $this->countResult($this->attempts
                ->filter(fn (Pembayaran $p): bool => $p->reopened_at !== null
                    || $this->paymentEvents->contains(static fn ($e): bool => $e->id_pembayaran === $p->id_pembayaran && $e->action === 'reopened'))
                ->count()),
            'F-20' => $this->countResult($this->retryAttempts()->count(), [
                'orders_with_retry' => $this->retryAttempts()->pluck('id_pesanan')->unique()->count(),
            ]),
            'F-21' => $this->sumResult($this->numbers->money($this->activeExpenses()
                ->filter(fn (Pengeluaran $e): bool => (bool) $e->tidak_dapat_dikembalikan && $this->sourceCancelled($e))
                ->sum('jumlah'))),
            'F-22' => $this->sumResult($unpaidRefund, [
                'breakdown' => [
                    'unpaid_refund' => $unpaidRefund,
                    'count' => $this->unpaidRefunds->count(),
                    'basis' => 'created_at <= end AND (paid_at IS NULL OR paid_at > end)',
                ],
            ]),
            default => $this->countResult(0),
        };
    }

    private function activeExpenses(): EloquentCollection
    {
        return $this->expenses
            ->where('status_pengeluaran', 'berlaku')
            ->values();
    }

    /**
     * @return array<int|string, float>
     */
    private function receivables(): array
    {
        $result = [];

        foreach ($this->activeOrders() as $order) {
            $key = (string) $order->id_pesanan;
            $result[$key] = $this->numbers->money(max(
                0,
                (float) ($order->total_harga ?? 0) - (float) ($this->paidByOrder[$key] ?? 0)
            ));
        }

        return $result;
    }

    /**
     * @return Collection<string, float>
     */
    private function paymentBreakdown(): Collection
    {
        $breakdown = [];

        foreach ($this->payments as $payment) {
            $key = $this->methodLabel($payment);
            $breakdown[$key] = ($breakdown[$key] ?? 0.0) + (float) ($payment->amount_applied ?? 0);
        }

        foreach ($breakdown as $key => $amount) {
            $breakdown[$key] = $this->numbers->money($amount);
        }

        ksort($breakdown);

        return collect($breakdown);
    }

    private function pendingResult(): array
    {
        $pending = $this->attempts->filter(function (Pembayaran $p): bool {
            if ($p->status_pembayaran !== 'menunggu') {
                return false;
            }

            $deadline = $this->attemptDeadline($p);

            return $deadline !== null && $deadline->greaterThan($this->reference)
                && $this->inPeriod($this->attemptMoment($p));
        });

        return $this->sumResult(
            $this->numbers->money($pending->sum('jumlah_bayar')),
            [
                'count' => $pending->count(),
                'display_only_basis' => 'jumlah_bayar',
            ]
        );
    }

    private function expiredResult(): array
    {
        $expired = $this->attempts->filter(function (Pembayaran $p): bool {
            if (! $this->inPeriod($this->expiredMoment($p)) || $this->isCash($p)) {
                return false;
            }

            if ($p->status_pembayaran === 'kedaluwarsa') {
                return true;
            }

            if ($p->status_pembayaran !== 'menunggu') {
                return false;
            }

            $deadline = $this->attemptDeadline($p);

            return $deadline !== null && $deadline->lessThanOrEqualTo($this->reference);
        });

        return $this->sumResult(
            $this->numbers->money($expired->sum('jumlah_bayar')),
            [
                'count' => $expired->count(),
                'display_only_basis' => 'jumlah_bayar',
            ]
        );
    }

    private function retryAttempts(): EloquentCollection
    {
        return $this->attempts
            ->filter(function (Pembayaran $p): bool {
                return $p->parent_attempt_id !== null && $this->inPeriod($this->attemptMoment($p));
            })
            ->values();
    }

    private function inPeriod(?CarbonImmutable $moment): bool
    {
        if ($moment === null) {
            return false;
        }

        return $moment->greaterThanOrEqualTo($this->windowStart()) && $moment->lessThanOrEqualTo($this->windowEnd());
    }

    private function windowStart(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->window['start'])->setTimezone(BiClock::TIMEZONE);
    }

    private function windowEnd(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->window['end'])->setTimezone(BiClock::TIMEZONE);
    }

    private function attemptMoment(Pembayaran $payment): ?CarbonImmutable
    {
        $value = $payment->tanggal_pembayaran ?? $payment->created_at;

        return $value === null ? null : CarbonImmutable::parse((string) $value, (string) config('app.timezone'))
            ->setTimezone(BiClock::TIMEZONE);
    }

    private function expiredMoment(Pembayaran $payment): ?CarbonImmutable
    {
        $value = $payment->expired_at ?? $payment->expires_at ?? $payment->tanggal_pembayaran ?? $payment->created_at;

        return $value === null ? null : CarbonImmutable::parse((string) $value, (string) config('app.timezone'))
            ->setTimezone(BiClock::TIMEZONE);
    }

    private function attemptDeadline(Pembayaran $payment): ?CarbonImmutable
    {
        if ($payment->expires_at !== null) {
            return CarbonImmutable::parse((string) $payment->expires_at, (string) config('app.timezone'))
                ->setTimezone(BiClock::TIMEZONE);
        }

        $order = $payment->id_pesanan !== null
            ? $this->orders->firstWhere('id_pesanan', $payment->id_pesanan)
            : null;

        $base = $order?->tanggal_masuk ?? $payment->created_at;

        return $base === null ? null : CarbonImmutable::parse((string) $base, (string) config('app.timezone'))
            ->setTimezone(BiClock::TIMEZONE)
            ->addHour();
    }

    private function isCash(Pembayaran $payment): bool
    {
        $code = strtolower($this->methodLabel($payment));

        return $code === 'tunai' || str_contains(strtolower((string) $payment->jenis_pembayaran), 'tunai');
    }

    private function methodLabel(Pembayaran $payment): string
    {
        if ($payment->kode_metode !== null && $payment->kode_metode !== '') {
            return (string) $payment->kode_metode;
        }

        if ($payment->id_metode_pembayaran !== null && isset($this->methodCodes[$payment->id_metode_pembayaran])) {
            return (string) $this->methodCodes[$payment->id_metode_pembayaran];
        }

        return (string) ($payment->jenis_pembayaran ?: 'metode-' . $payment->id_metode_pembayaran);
    }

    // ---------------------------------------------------------------------
    // Customers
    // ---------------------------------------------------------------------

    private function customerMetric(string $code): array
    {
        $activeOrders = $this->activeOrders()->filter(static fn (Pesanan $o): bool => $o->customer_id !== null);
        $activeCustomers = $activeOrders->pluck('customer_id')->unique();
        $firstByCustomer = $this->firstValidOrders();

        $newCustomers = $firstByCustomer->filter(function (CarbonImmutable $first): bool {
            return $first->greaterThanOrEqualTo($this->windowStart())
                && $first->lessThanOrEqualTo($this->windowEnd());
        });

        $repeatCustomers = $activeCustomers->filter(
            fn ($id): bool => isset($firstByCustomer[$id])
                && $firstByCustomer[$id]->lessThan($this->windowStart())
        );

        $cohorts = $this->cohorts($firstByCustomer);

        return match ($code) {
            'C-01' => $this->countResult($activeCustomers->count()),
            'C-02' => $this->countResult($newCustomers->count()),
            'C-03' => $this->countResult($repeatCustomers->count()),
            'C-04' => $this->ratioResult($repeatCustomers->count(), $activeCustomers->count(), 'percent'),
            'C-05' => $this->ratioResult($cohorts['returning'], $cohorts['size'], 'percent', [
                'breakdown' => $cohorts['breakdown'],
                'observation_complete' => (bool) $this->window['cohort_observation_complete'],
            ]),
            'C-06' => $this->ratioResult($activeOrders->count(), $activeCustomers->count(), 'ratio'),
            'C-07' => $this->lifetimeValueResult($firstByCustomer),
            'C-08' => $this->countResult($this->orders->where('customer_id', null)->count()),
            'C-09' => $this->countResult($cohorts['size'], [
                'breakdown' => $cohorts['breakdown'],
            ]),
            default => $this->countResult(0),
        };
    }

    /**
     * @return Collection<int|string, CarbonImmutable>
     */
    private function firstValidOrders(): Collection
    {
        $first = [];

        foreach ($this->validOrders as $order) {
            $id = (string) $order->customer_id;
            $moment = CarbonImmutable::parse((string) $order->tanggal_masuk, (string) config('app.timezone'))
                ->setTimezone(BiClock::TIMEZONE);

            if (! isset($first[$id]) || $moment->lessThan($first[$id])) {
                $first[$id] = $moment;
            }
        }

        return collect($first);
    }

    /**
     * Monthly M+1 cohort: cohort month comes from the first valid order,
     * returning means another valid order in the following calendar month.
     *
     * @param  Collection<int|string, CarbonImmutable>  $firstByCustomer
     * @return array{size: int, returning: int, breakdown: array<string, array<string, mixed>>}
     */
    private function cohorts(Collection $firstByCustomer): array
    {
        $breakdown = [];
        $size = 0;
        $returning = 0;

        $validByCustomer = $this->validOrders->groupBy('customer_id');

        foreach ($firstByCustomer as $customerId => $first) {
            if (! $first->greaterThanOrEqualTo($this->windowStart()) || ! $first->lessThanOrEqualTo($this->windowEnd())) {
                continue;
            }

            $month = $first->format('Y-m');
            $observationStart = $first->copy()->startOfMonth()->addMonth();
            $observationEnd = $observationStart->copy()->endOfMonth();
            $startDb = $this->periods->toDatabase($observationStart);
            $endDb = $this->periods->toDatabase($observationEnd);

            $isReturning = $validByCustomer
                ->get($customerId, new EloquentCollection())
                ->contains(function (Pesanan $order) use ($startDb, $endDb): bool {
                    $moment = CarbonImmutable::parse((string) $order->tanggal_masuk, (string) config('app.timezone'))
                        ->setTimezone(BiClock::TIMEZONE)
                        ->format('Y-m-d H:i:s');
                    $db = CarbonImmutable::parse($moment, BiClock::TIMEZONE)
                        ->setTimezone((string) config('app.timezone'))
                        ->format('Y-m-d H:i:s');

                    return $db >= $startDb && $db <= $endDb;
                });

            $breakdown[$month] ??= [
                'cohort' => $month,
                'size' => 0,
                'returning' => 0,
                'observation_start' => $observationStart->toDateString(),
                'observation_end' => $observationEnd->toDateString(),
                'observation_complete' => (bool) $this->window['cohort_observation_complete'],
            ];
            $breakdown[$month]['size']++;
            $size++;

            if ($isReturning) {
                $breakdown[$month]['returning']++;
                $returning++;
            }
        }

        ksort($breakdown);

        return ['size' => $size, 'returning' => $returning, 'breakdown' => $breakdown];
    }

    /**
     * @param  Collection<int|string, CarbonImmutable>  $firstByCustomer
     */
    private function lifetimeValueResult(Collection $firstByCustomer): array
    {
        $total = 0.0;

        foreach ($this->validOrders as $order) {
            $total += (float) ($order->total_harga ?? 0);
        }

        $total = $this->numbers->money($total);

        return $this->ratioResult($total, $firstByCustomer->count(), 'rupiah', [
            'average_per_customer' => $firstByCustomer->count() > 0
                ? $this->numbers->money($total / $firstByCustomer->count())
                : null,
            'cumulative_through' => $this->windowEnd()->toDateString(),
        ]);
    }

    // ---------------------------------------------------------------------
    // Services
    // ---------------------------------------------------------------------

    private function serviceMetric(string $code): array
    {
        $activeOrderIds = $this->activeOrders()->pluck('id_pesanan')->all();
        $details = $this->details->filter(
            static fn (DetailPesanan $d): bool => in_array($d->id_pesanan, $activeOrderIds, true)
        )->values();

        $byService = $details->groupBy('nama_layanan');
        $gross = $this->numbers->money($details->sum('subtotal'));
        $allocated = $this->numbers->money(array_sum(array_column($this->allocations, 'actual')));
        $allocationGap = $this->numbers->money(array_sum(array_column($this->allocations, 'diff')));

        $quantityByUnit = [];
        foreach ($details as $line) {
            $unit = (string) ($line->satuan ?: '-');
            $quantityByUnit[$unit] = ($quantityByUnit[$unit] ?? 0.0) + (float) ($line->jumlah ?? 0);
        }
        foreach ($quantityByUnit as $unit => $amount) {
            $quantityByUnit[$unit] = $this->numbers->money($amount);
        }
        ksort($quantityByUnit);

        $dominantUnit = $details->groupBy('satuan')
            ->map(static fn ($group): int => $group->count())
            ->sortDesc()
            ->keys()
            ->first();
        $dominantQuantity = $dominantUnit === null ? 0.0 : ($quantityByUnit[(string) $dominantUnit] ?? 0.0);

        $metric = strtolower((string) ($this->filters['metrik'] ?? 'kuantitas'));
        $popularity = $byService->map(function (EloquentCollection $lines, string $name) use ($metric): float|int {
            return match ($metric) {
                'pesanan' => $lines->pluck('id_pesanan')->unique()->count(),
                'baris' => $lines->count(),
                'nilai' => $this->numbers->money($lines->sum('subtotal')),
                default => $this->numbers->money($lines->sum('jumlah')),
            };
        })->sortDesc();

        return match ($code) {
            'S-01' => $this->countResult($details->count()),
            'S-02' => $this->countResult($details->pluck('id_pesanan')->unique()->count(), [
                'breakdown' => $byService->map(static fn ($lines): int => $lines->pluck('id_pesanan')->unique()->count()),
            ]),
            'S-03' => $this->sumResult($dominantQuantity, [
                'satuan' => $dominantUnit,
                'breakdown' => $quantityByUnit,
                'total_all_units' => $this->numbers->money(array_sum($quantityByUnit)),
            ]),
            'S-04' => $this->sumResult($gross, [
                'breakdown' => $byService->map(static fn ($lines): float => (float) $lines->sum('subtotal')),
            ]),
            'S-05' => $this->sumResult($allocated, [
                'expected' => $this->numbers->money(array_sum(array_column($this->allocations, 'expected'))),
                'order_discount' => $this->numbers->money(array_sum(array_column($this->allocations, 'discount'))),
            ]),
            'S-06' => $this->sumResult($this->numbers->money($gross - $allocated)),
            'S-07' => $this->countResult($byService->count(), [
                'metric' => $metric,
                'breakdown' => $popularity,
            ]),
            'S-08' => $this->sumResult($gross, [
                'quantity' => $this->numbers->money($details->sum('jumlah')),
                'lines' => $details->count(),
            ]),
            'S-09' => $this->sumResult($allocationGap),
            default => $this->countResult(0),
        };
    }

    // ---------------------------------------------------------------------
    // Logistics
    // ---------------------------------------------------------------------

    private function logisticsMetric(string $code): array
    {
        $landing = $this->tasks->filter(static fn (AntarJemput $t): bool => $t->sumber === 'landing');
        $verifiedPickups = $landing->filter(function (AntarJemput $t): bool {
            return $t->jenis_antar_jemput === 'penjemputan'
                && ! in_array($t->status_antar_jemput, ['menunggu_verifikasi', 'gagal'], true);
        });
        $completedPickups = $this->completedTasks('penjemputan');
        $completedDeliveries = $this->completedTasks('pengantaran');

        return match ($code) {
            'L-01' => $this->countResult($landing
                ->filter(static fn (AntarJemput $t): bool => $t->jenis_antar_jemput === 'penjemputan')
                ->count()),
            'L-02' => $this->countResult($verifiedPickups->count()),
            'L-03' => $this->countResult($this->tasks
                ->filter(static fn (AntarJemput $t): bool => $t->jenis_antar_jemput === 'penjemputan'
                    && $t->status_antar_jemput === 'gagal'
                    && $t->id_kurir === null)
                ->count()),
            'L-04' => $this->countResult($completedPickups->count()),
            'L-05' => $this->countResult($completedDeliveries->count()),
            'L-06' => $this->durationResult($completedPickups, 'jadwal', 'tanggal_selesai'),
            'L-07' => $this->durationResult($completedDeliveries, 'jadwal', 'tanggal_selesai'),
            'L-08' => $this->ratioResult(
                $verifiedPickups->filter(static fn (AntarJemput $t): bool => $t->id_pesanan !== null)->count(),
                $verifiedPickups->count(),
                'percent'
            ),
            'L-09' => $this->countResult($this->tasks->count(), [
                'breakdown' => $this->regionBreakdown(),
            ]),
            'L-10' => $this->sumResult($this->logisticsCost()),
            'L-11' => $this->countResult($this->tasks->count(), [
                'breakdown' => $this->tasks->groupBy('id_kurir')->map(static fn ($group): int => $group->count()),
                'is_audit_trail' => true,
            ]),
            'L-12' => $this->countResult($this->tasks->where('status_antar_jemput', 'gagal')->count(), [
                'breakdown' => $this->tasks
                    ->where('status_antar_jemput', 'gagal')
                    ->groupBy('jenis_antar_jemput')
                    ->map(static fn ($group): int => $group->count()),
            ]),
            default => $this->countResult(0),
        };
    }

    private function completedTasks(string $type): EloquentCollection
    {
        return $this->tasks
            ->filter(fn (AntarJemput $t): bool => $t->jenis_antar_jemput === $type
                && $t->status_antar_jemput === 'selesai'
                && $t->tanggal_selesai !== null
                && $t->tanggal_selesai->between(
                    CarbonImmutable::instance($this->window['start'])->setTimezone(BiClock::TIMEZONE),
                    CarbonImmutable::instance($this->window['end'])->setTimezone(BiClock::TIMEZONE)
                ))
            ->values();
    }

    /**
     * @return Collection<string, int>
     */
    private function regionBreakdown(): Collection
    {
        $breakdown = [];

        foreach ($this->tasks as $task) {
            $key = trim((string) $task->kota_kabupaten_code . '|' . (string) $task->kecamatan_code, '|');
            $key = $key === '' ? 'tidak_terpetakan' : $key;
            $breakdown[$key] = ($breakdown[$key] ?? 0) + 1;
        }

        ksort($breakdown);

        return collect($breakdown);
    }

    private function logisticsCost(): float
    {
        $cost = 0.0;
        $expensesByTask = $this->activeExpenses()
            ->filter(static fn (Pengeluaran $e): bool => self::isTaskSource($e))
            ->groupBy('source_id');

        foreach ($this->tasks as $task) {
            $expenses = $expensesByTask->get($task->id_antar_jemput, new EloquentCollection());

            if ($expenses->isNotEmpty()) {
                $cost += (float) $expenses->sum('jumlah');
                continue;
            }

            if ($task->status_antar_jemput === 'selesai') {
                $cost += (float) ($task->biaya_aktual ?? 0);
            }
        }

        return $this->numbers->money($cost);
    }

    // ---------------------------------------------------------------------
    // Discounts
    // ---------------------------------------------------------------------

    private function discountMetric(string $code): array
    {
        $active = $this->activeOrders();
        $discounted = $active->filter(static fn (Pesanan $o): bool => (float) ($o->diskon ?? 0) > 0);
        $percent = $active->filter(static fn (Pesanan $o): bool => $o->tipe_diskon === 'persen');
        $nominal = $active->filter(static fn (Pesanan $o): bool => $o->tipe_diskon === 'nominal');

        return match ($code) {
            'D-01' => $this->countResult($discounted->count()),
            'D-02' => $this->sumResult($this->numbers->money($active->sum('diskon'))),
            'D-03' => $this->countResult($percent->count(), [
                'total_nilai_diskon' => $this->numbers->money($percent->sum('nilai_diskon')),
            ]),
            'D-04' => $this->countResult($nominal->count(), [
                'total_nilai_diskon' => $this->numbers->money($nominal->sum('diskon')),
            ]),
            'D-05' => $this->ratioResult(
                $this->numbers->money($active->sum('diskon')),
                $discounted->count(),
                'rupiah'
            ),
            'D-06' => $this->ratioResult(
                $this->numbers->money($active->sum('diskon')),
                $this->numbers->money($active->sum('subtotal')),
                'percent'
            ),
            'D-07' => $this->countResult(count(array_filter(
                $this->allocations,
                static fn (array $a): bool => $a['diff'] != 0.0
            ))),
            default => $this->countResult(0),
        };
    }

    // ---------------------------------------------------------------------
    // Refunds
    // ---------------------------------------------------------------------

    private function refundMetric(string $code): array
    {
        return match ($code) {
            'R-01' => $this->countResult($this->refunds->count(), [
                'commitments' => $this->allRefunds->count() - $this->refunds->count(),
            ]),
            'R-02' => $this->sumResult($this->numbers->money($this->refunds->sum('nominal'))),
            'R-03' => $this->sumResult($this->numbers->money($this->refunds->sum('nominal')), [
                'breakdown' => $this->refunds->groupBy('metode')->map(
                    static fn ($group): float => (float) $group->sum('nominal')
                ),
            ]),
            default => $this->countResult(0),
        };
    }

    // ---------------------------------------------------------------------
    // Data quality
    // ---------------------------------------------------------------------

    private function qualityMetric(string $code): array
    {
        switch ($code) {
            case 'QD-01':
                return $this->countResult($this->payments
                    ->filter(static fn (Pembayaran $p): bool => $p->amount_applied === null || (float) $p->amount_applied === 0.0)
                    ->count());

            case 'QD-02':
                return $this->countResult($this->payments
                    ->filter(static fn (Pembayaran $p): bool => $p->amount_applied === null
                        || $p->jumlah_bayar === null
                        || $p->amount_applied != $p->jumlah_bayar)
                    ->count());

            case 'QD-03':
                return $this->countResult($this->orders->where('customer_id', null)->count());

            case 'QD-04':
                return $this->countResult($this->activeExpenses()
                    ->filter(static fn (Pengeluaran $e): bool => $e->kategori_id === null)
                    ->count());

            case 'QD-05':
                return $this->countResult($this->expenses
                    ->filter(static fn (Pengeluaran $e): bool => (bool) $e->is_automatic
                        && ($e->source_type === null || $e->source_id === null))
                    ->count());

            case 'QD-06':
                return $this->countResult($this->tasks
                    ->filter(static fn (AntarJemput $t): bool => $t->sumber === 'internal' && $t->id_pesanan === null)
                    ->count());

            case 'QD-07':
                return $this->countResult($this->unassessableOrders()
                    ->filter(static fn (Pesanan $o): bool => $o->tanggal_selesai === null)
                    ->count());

            case 'QD-08': {
                $paidByOrder = [];
                foreach ($this->payments as $payment) {
                    $paidByOrder[(string) $payment->id_pesanan] = true;
                }
                $refundedOrders = $this->allRefunds
                    ->pluck('id_pesanan')
                    ->map(static fn ($id): string => (string) $id)
                    ->flip();

                // Cancelled orders are already loaded in batches by
                // loadCancelledOrderIds(); avoid a per-order query here.
                return $this->countResult(collect(array_keys($paidByOrder))
                    ->filter(fn (string $orderId): bool => $this->isCancelledOrder($orderId)
                        && ! isset($refundedOrders[$orderId]))
                    ->count());
            }

            case 'QD-09': {
                $groups = $this->activeExpenses()
                    ->groupBy(static fn (Pengeluaran $e): string => (string) $e->source_type . ':' . (string) $e->source_id . ':' . (string) $e->source_component)
                    ->filter(static fn ($group): bool => $group->count() > 1);

                return $this->countResult($groups->count());
            }

            case 'QD-10': {
                $refundByOrder = [];
                foreach ($this->refunds as $refund) {
                    $key = (string) $refund->id_pesanan;
                    $refundByOrder[$key] = ($refundByOrder[$key] ?? 0.0) + (float) $refund->nominal;
                }

                return $this->countResult(collect(array_keys($refundByOrder))
                    ->filter(fn (string $orderId): bool => ($refundByOrder[$orderId] ?? 0)
                        > (float) ($this->paidByOrder[$orderId] ?? 0))
                    ->count());
            }

            case 'QD-11':
                return $this->countResult($this->payments
                    ->filter(function (Pembayaran $p): bool {
                        if (! $this->isCash($p)) {
                            return false;
                        }

                        return $this->numbers->cents(
                            (float) ($p->amount_received ?? 0)
                            - (float) ($p->amount_applied ?? 0)
                            - (float) ($p->change_amount ?? 0)
                        ) !== 0;
                    })
                    ->count());

            case 'QD-12': {
                $reopenedAttempts = $this->paymentEvents
                    ->where('action', 'reopened')
                    ->pluck('id_pembayaran')
                    ->unique()
                    ->all();

                $violations = $this->paymentEvents
                    ->filter(function ($event) use ($reopenedAttempts): bool {
                        if ($event->action !== 'verified' || in_array($event->id_pembayaran, $reopenedAttempts, true)) {
                            return false;
                        }

                        $payment = $this->attempts->firstWhere('id_pembayaran', $event->id_pembayaran);

                        if ($payment === null || $payment->reopened_at !== null) {
                            return false;
                        }

                        return $event->status_sebelumnya === 'kedaluwarsa'
                            || $payment->status_pembayaran === 'kedaluwarsa';
                    })
                    ->pluck('id_pembayaran')
                    ->unique()
                    ->count();

                return $this->countResult($violations);
            }

            case 'QD-13':
                // The audit register deliberately keeps void rows, including
                // soft-deleted ones, and must match RPT-12 exactly.
                return $this->countResult($this->voidRegister->count([
                    'start_db' => $this->startDb,
                    'end_db' => $this->endDb,
                ], $this->filters));

            case 'QD-14':
                return $this->countResult($this->pendingMappingReviews);

            case 'QD-15': {
                $tasks = $this->tasks
                    ->filter(static fn (AntarJemput $t): bool => $t->provinsi_code === null
                        || $t->kota_kabupaten_code === null
                        || $t->kecamatan_code === null)
                    ->count();
                $orders = $this->orders
                    ->filter(static fn (Pesanan $o): bool => $o->provinsi_code === null
                        || $o->kota_kabupaten_code === null
                        || $o->kecamatan_code === null)
                    ->count();

                return $this->countResult($tasks + $orders);
            }

            case 'QD-16':
                return $this->countResult($this->activeExpenses()
                    ->filter(static fn (Pengeluaran $e): bool => (bool) $e->is_automatic
                        && ((float) ($e->jumlah ?? 0) === 0.0 || empty($e->bukti_biaya)))
                    ->count());

            case 'QD-17':
                return $this->countResult(collect($this->paidByOrder)
                    ->filter(function (float $paid, string $orderId): bool {
                        $order = $this->orders->firstWhere('id_pesanan', $orderId);

                        return $order !== null && $paid > (float) ($order->total_harga ?? 0);
                    })
                    ->count());

            case 'QD-18':
                return $this->countResult($this->attempts
                    ->filter(static fn (Pembayaran $p): bool => $p->parent_attempt_id !== null
                        && ($p->id_percobaan === null || $p->expires_at === null))
                    ->count());

            case 'QD-19':
                return $this->countResult($this->expenseHistories
                    ->filter(static fn (ExpenseStatusHistory $h): bool => $h->status_selanjutnya === 'dibatalkan'
                        && ! (bool) $h->biaya_benar_dikeluarkan)
                    ->count());

            case 'QD-20':
                return $this->countResult($this->expenses
                    ->filter(function (Pengeluaran $e): bool {
                        return (bool) $e->biaya_benar_dikeluarkan
                            && $e->status_pengeluaran !== 'berlaku'
                            && $this->sourceCancelled($e);
                    })
                    ->count());

            default:
                return $this->countResult(0);
        }
    }

    // ---------------------------------------------------------------------
    // Expense source helpers
    // ---------------------------------------------------------------------

    private static function isTaskSource(Pengeluaran $expense): bool
    {
        $type = strtolower((string) $expense->source_type);

        return str_contains($type, 'antar') || in_array($type, ['task', 'delivery', 'logistics'], true);
    }

    private static function isOrderSource(Pengeluaran $expense): bool
    {
        $type = strtolower((string) $expense->source_type);

        return str_contains($type, 'pesanan') || in_array($type, ['order'], true);
    }

    private function sourceCancelled(Pengeluaran $expense): bool
    {
        if (self::isTaskSource($expense)) {
            $task = $this->sourceTasks->firstWhere('id_antar_jemput', $expense->source_id);

            return $task !== null
                && ($task->status_antar_jemput === 'gagal' || $task->void_at !== null || $task->deleted_at !== null);
        }

        if (self::isOrderSource($expense)) {
            $order = $this->sourceOrders->firstWhere('id_pesanan', $expense->source_id);

            return $order !== null
                && ($order->status_pesanan === 'dibatalkan' || $order->void_at !== null || $order->deleted_at !== null);
        }

        return false;
    }

    // ---------------------------------------------------------------------
    // Result primitives
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $extra
     * @return array{value: int, numerator: int, denominator: int, extra?: array<string, mixed>}
     */
    private function countResult(int $count, array $extra = []): array
    {
        return $this->withExtra([
            'value' => $count,
            'numerator' => $count,
            'denominator' => 1,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{value: float, numerator: float, denominator: int, extra?: array<string, mixed>}
     */
    private function sumResult(float $amount, array $extra = []): array
    {
        return $this->withExtra([
            'value' => $this->numbers->money($amount),
            'numerator' => $this->numbers->money($amount),
            'denominator' => 1,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{value: float|null, numerator: float, denominator: float|int, extra?: array<string, mixed>}
     */
    private function ratioResult(float $numerator, float|int $denominator, string $unit, array $extra = []): array
    {
        $denominator = (float) $denominator;
        $value = $denominator == 0.0
            ? null
            : ($unit === 'percent'
                ? $this->numbers->money($numerator / $denominator * 100)
                : round($numerator / $denominator, 6));

        return $this->withExtra([
            'value' => $value,
            'numerator' => $this->numbers->money($numerator),
            'denominator' => $this->numbers->money($denominator),
            'extra' => ['ratio' => $denominator == 0.0
                ? null
                : round($numerator / $denominator, 6)],
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function withExtra(array $result, array $extra): array
    {
        if ($extra !== []) {
            $result['extra'] = array_merge($result['extra'] ?? [], $extra);
        }

        return $result;
    }
}
