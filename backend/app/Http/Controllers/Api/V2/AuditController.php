<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Order\AuditQueryRequest;
use App\Http\Resources\Api\V2\Order\AuditTrailResource;
use App\Http\Resources\Api\V2\Order\ExpenseStatusAuditResource;
use App\Http\Resources\Api\V2\Order\PaymentAttemptAuditResource;
use App\Http\Resources\Api\V2\Order\RefundAuditResource;
use App\Models\AntarJemput;
use App\Models\Pembayaran;
use App\Models\Pengeluaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\BiAuditTrail;
use App\Models\V2\Refund;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiPeriodService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Traceability endpoints. Voided records are deliberately included here even
 * though they are excluded from active KPI queries (Q-21/Q-28).
 */
class AuditController extends V2Controller
{
    public function __construct(
        private readonly BiPeriodService $periods,
        private readonly BiAccessService $access,
    ) {
    }

    public function index(AuditQueryRequest $request)
    {
        $this->authorize($request);
        $period = $this->period($request);
        $filters = $request->validated();

        $query = BiAuditTrail::query()
            ->when(! empty($filters['entity_type'] ?? null), fn ($q) => $q->where('entity_type', $filters['entity_type']))
            ->when(! empty($filters['entity_id'] ?? null), fn ($q) => $q->where('entity_id', $filters['entity_id']))
            ->when(! empty($filters['action'] ?? null), fn ($q) => $q->where('action', $filters['action']))
            ->when(! empty($filters['actor_id'] ?? null), fn ($q) => $q->where('actor_id', $filters['actor_id']))
            ->whereBetween('occurred_at', [$period['start_db'], $period['end_db']]);

        $paginator = $query->latest('occurred_at')->paginate($this->perPage($filters))->withQueryString();

        return $this->success(
            $this->payload($request, $paginator, AuditTrailResource::class, $period),
            'Jejak audit berhasil dimuat.'
        );
    }

    public function paymentAttempts(AuditQueryRequest $request)
    {
        $this->authorize($request);
        $period = $this->period($request);
        $filters = $request->validated();

        $query = Pembayaran::withTrashed()
            ->with(['pesanan', 'metodePembayaran', 'user', 'attemptEvents'])
            ->where(function ($query) use ($period): void {
                $query->whereBetween('tanggal_pembayaran', [$period['start_db'], $period['end_db']])
                    ->orWhereBetween('created_at', [$period['start_db'], $period['end_db']]);
            });

        if (! empty($filters['status_pembayaran'] ?? null)) {
            $query->where('status_pembayaran', $filters['status_pembayaran']);
        }

        if (! empty($filters['id_pesanan'] ?? null)) {
            $query->where('id_pesanan', $filters['id_pesanan']);
        }

        $paginator = $query->latest('tanggal_pembayaran')->paginate($this->perPage($filters))->withQueryString();

        return $this->success(
            $this->payload($request, $paginator, PaymentAttemptAuditResource::class, $period),
            'Audit percobaan pembayaran berhasil dimuat.'
        );
    }

    public function expenseStatus(AuditQueryRequest $request)
    {
        $this->authorize($request);
        $period = $this->period($request);
        $filters = $request->validated();

        $query = Pengeluaran::withTrashed()
            ->with(['user', 'kategoriBi', 'statusHistories'])
            ->where(function ($query) use ($period): void {
                $query->whereBetween('created_at', [$period['start_db'], $period['end_db']])
                    ->orWhereBetween('status_changed_at', [$period['start_db'], $period['end_db']])
                    ->orWhereHas('statusHistories', fn ($q) => $q->whereBetween('occurred_at', [$period['start_db'], $period['end_db']]));
            });

        if (! empty($filters['status_pengeluaran'] ?? null)) {
            $query->where('status_pengeluaran', $filters['status_pengeluaran']);
        }

        $paginator = $query->latest('created_at')->paginate($this->perPage($filters))->withQueryString();

        return $this->success(
            $this->payload($request, $paginator, ExpenseStatusAuditResource::class, $period),
            'Audit status pengeluaran berhasil dimuat.'
        );
    }

    public function refunds(AuditQueryRequest $request)
    {
        $this->authorize($request);
        $period = $this->period($request);
        $filters = $request->validated();

        $query = Refund::query()
            ->with(['pesanan', 'pembayaran', 'events'])
            ->where(function ($query) use ($period): void {
                $query->whereBetween('created_at', [$period['start_db'], $period['end_db']])
                    ->orWhereBetween('paid_at', [$period['start_db'], $period['end_db']])
                    ->orWhereBetween('void_at', [$period['start_db'], $period['end_db']]);
            });

        if (! empty($filters['status_refund'] ?? null)) {
            $query->where('status', $filters['status_refund']);
        }

        if (! empty($filters['jenis_refund'] ?? null)) {
            $query->where('jenis_refund', $filters['jenis_refund']);
        }

        $paginator = $query->latest('created_at')->paginate($this->perPage($filters))->withQueryString();

        return $this->success(
            $this->payload($request, $paginator, RefundAuditResource::class, $period),
            'Audit refund berhasil dimuat.'
        );
    }

    /**
     * Void register (Q-21/Q-28): actor, time, reason and the original value
     * stay queryable even though voided rows are excluded from KPI.
     */
    public function void(AuditQueryRequest $request): JsonResponse
    {
        $this->authorize($request);
        $period = $this->period($request);
        $filters = $request->validated();
        $rows = $this->voidRows($this->voidSpecs(), $period);
        $rows = $this->withVoidActorNames($rows);
        $perPage = $this->perPage($filters);
        $page = max((int) ($filters['page'] ?? 1), 1);
        $total = $rows->count();

        return $this->success([
            'items' => $rows->slice(($page - 1) * $perPage, $perPage)->values()->all(),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
            'filters' => $this->filterMeta($period),
        ], 'Audit void berhasil dimuat.');
    }

    /**
     * @return array<int, array{
     *     entity_type: string,
     *     query: \Illuminate\Database\Eloquent\Builder,
     *     reference: ?string,
     *     reference_prefix?: string,
     *     amount: string,
     *     status: string,
     * }>
     */
    private function voidSpecs(): array
    {
        return [
            [
                'entity_type' => 'pesanan',
                'query' => Pesanan::withTrashed()->whereNotNull('void_at'),
                'reference' => 'kode_pesanan',
                'amount' => 'total_harga',
                'status' => 'status_pesanan',
            ],
            [
                'entity_type' => 'pembayaran',
                'query' => Pembayaran::withTrashed()->whereNotNull('void_at'),
                'reference' => 'kode_pembayaran',
                'amount' => 'amount_applied',
                'status' => 'status_pembayaran',
            ],
            [
                'entity_type' => 'pengeluaran',
                'query' => Pengeluaran::withTrashed()->whereNotNull('void_at'),
                'reference' => 'kode_pengeluaran',
                'amount' => 'jumlah',
                'status' => 'status_pengeluaran',
            ],
            [
                'entity_type' => 'refund',
                'query' => Refund::query()->whereNotNull('void_at'),
                'reference' => 'kode_refund',
                'amount' => 'nominal',
                'status' => 'status',
            ],
            [
                'entity_type' => 'antar_jemput',
                'query' => AntarJemput::withTrashed()->whereNotNull('void_at'),
                'reference' => null,
                'reference_prefix' => 'AJ-',
                'amount' => 'biaya_aktual',
                'status' => 'status_antar_jemput',
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $specs
     * @param  array<string, mixed>  $period
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function voidRows(array $specs, array $period): \Illuminate\Support\Collection
    {
        $rows = collect();

        foreach ($specs as $spec) {
            $spec['query']
                ->whereBetween('void_at', [$period['start_db'], $period['end_db']])
                ->get()
                ->each(function (Model $model) use (&$rows, $spec): void {
                    $reference = $spec['reference'] !== null
                        ? $model->getAttribute($spec['reference'])
                        : ($spec['reference_prefix'] ?? '').$model->getKey();

                    $rows->push([
                        'entity_type' => $spec['entity_type'],
                        'entity_id' => $model->getKey(),
                        'reference' => $reference ?? $model->getKey(),
                        'original_amount' => round((float) $model->getAttribute($spec['amount']), 2),
                        'status' => $model->getAttribute($spec['status']),
                        'void' => [
                            'void_at' => $model->void_at?->toDateTimeString(),
                            'void_by' => $model->void_by,
                            'void_by_name' => null,
                            'void_reason' => $model->void_reason,
                            'deleted_at' => $model->deleted_at?->toDateTimeString(),
                        ],
                        'source_reference' => [
                            'entity_type' => $spec['entity_type'],
                            'entity_id' => $model->getKey(),
                            'id_pesanan' => $model->getAttribute('id_pesanan'),
                            'id_pembayaran' => $model->getAttribute('id_pembayaran'),
                            'id_antar_jemput' => $model->getAttribute('id_antar_jemput'),
                        ],
                    ]);
                });
        }

        return $rows;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function withVoidActorNames(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        // Resolve every actor in one query instead of one lookup per void row.
        $actorIds = $rows->pluck('void.void_by')->filter()->unique()->all();
        $actors = $actorIds === []
            ? collect()
            : User::withTrashed()->whereIn('id', $actorIds)->get()->keyBy('id');

        return $rows
            ->map(function (array $row) use ($actors): array {
                if ($row['void']['void_by'] !== null) {
                    $row['void']['void_by_name'] = $actors->get((int) $row['void']['void_by'])?->name;
                }

                return $row;
            })
            ->sortByDesc('void.void_at')
            ->values();
    }

    private function authorize(Request $request): void
    {
        $this->access->allow($this->actor($request), 'bi.audit.view');
    }

    /**
     * @return array<string, mixed>
     */
    private function period(AuditQueryRequest $request): array
    {
        try {
            return $this->periods->resolve($request->validated());
        } catch (InvalidArgumentException $exception) {
            abort(422, $exception->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function perPage(array $filters): int
    {
        return min(max((int) ($filters['per_page'] ?? 15), 1), 100);
    }

    /**
     * @param  class-string<\Illuminate\Http\Resources\Json\JsonResource>  $resourceClass
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    private function payload(
        Request $request,
        LengthAwarePaginator $paginator,
        string $resourceClass,
        array $period,
    ): array {
        return [
            'items' => $resourceClass::collection($paginator->items())->toArray($request),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'filters' => $this->filterMeta($period),
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    private function filterMeta(array $period): array
    {
        return [
            'period' => $period['period'],
            'timezone' => BiClock::TIMEZONE,
            'start' => $period['start']->toIso8601String(),
            'end' => $period['end']->toIso8601String(),
            'start_db' => $period['start_db'],
            'end_db' => $period['end_db'],
        ];
    }
}
