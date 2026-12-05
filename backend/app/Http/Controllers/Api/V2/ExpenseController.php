<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Expense\CorrectExpenseRequest;
use App\Http\Requests\Api\V2\Expense\IndexExpenseRequest;
use App\Http\Requests\Api\V2\Expense\StoreExpenseRequest;
use App\Http\Requests\Api\V2\Expense\UpdateExpenseStatusRequest;
use App\Http\Requests\Api\V2\Expense\VoidExpenseRequest;
use App\Http\Resources\Api\V2\Expense\ExpenseResource;
use App\Http\Resources\Api\V2\Expense\ExpenseStatusHistoryResource;
use App\Models\Pengeluaran;
use App\Models\V2\BiAuditTrail;
use App\Services\V2\Expense\ExpenseService;
use Illuminate\Http\JsonResponse;

class ExpenseController extends V2Controller
{
    public function __construct(private readonly ExpenseService $expenses)
    {
    }

    public function index(IndexExpenseRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $includeVoid = $request->boolean('include_void');

        $query = Pengeluaran::query()
            ->with(['user', 'kategoriBi'])
            ->when(! $includeVoid, fn ($query) => $query->whereNull('void_at'))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($query) use ($search): void {
                    $query->where('kode_pengeluaran', 'like', "%{$search}%")
                        ->orWhere('kategori', 'like', "%{$search}%")
                        ->orWhere('deskripsi', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('kategori_id'), fn ($query) => $query->where('kategori_id', $filters['kategori_id']))
            ->when($request->filled('status'), fn ($query) => $query->where('status_pengeluaran', $filters['status']))
            ->when($request->filled('source_type'), fn ($query) => $query->where('source_type', $filters['source_type']))
            ->when($request->filled('is_automatic'), fn ($query) => $query->where('is_automatic', $request->boolean('is_automatic')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('tanggal', '>=', $filters['from']))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('tanggal', '<=', $filters['to']));

        $paginator = $query->latest('tanggal')->latest('id_pengeluaran')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();

        return $this->success([
            'items' => ExpenseResource::collection($paginator->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(StoreExpenseRequest $request): JsonResponse
    {
        $expense = $this->expenses->createManual($request->validated(), $this->actor($request));

        return $this->success(new ExpenseResource($expense), 'Pengeluaran manual berhasil dicatat.', 201);
    }

    public function history(Pengeluaran $expense): JsonResponse
    {
        $histories = $expense->statusHistories()->latest('occurred_at')->get();
        /** @var \Illuminate\Database\Eloquent\Collection<int, BiAuditTrail> $audits */
        $audits = BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('entity_id', $expense->getKey())
            ->latest('occurred_at')
            ->get();

        return $this->success([
            'expense' => new ExpenseResource($expense->load(['user', 'kategoriBi'])),
            'status_histories' => ExpenseStatusHistoryResource::collection($histories)->resolve(),
            'audit_trails' => $audits->map(fn (BiAuditTrail $audit): array => [
                'id_audit' => $audit->id_audit,
                'action' => $audit->action,
                'actor_id' => $audit->actor_id,
                'actor_name' => $audit->actor_name,
                'reason' => $audit->reason,
                'before' => $audit->before,
                'after' => $audit->after,
                'occurred_at' => $audit->occurred_at?->toDateTimeString(),
            ])->all(),
        ]);
    }

    public function changeStatus(
        UpdateExpenseStatusRequest $request,
        Pengeluaran $expense,
    ): JsonResponse {
        $data = $request->validated();
        $data['reason'] = $data['alasan'] ?? null;

        $expense = $this->expenses->changeStatus(
            $expense,
            (string) $data['status'],
            $data,
            $this->actor($request),
        );

        return $this->success(new ExpenseResource($expense), 'Status pengeluaran berhasil diperbarui.');
    }

    public function correct(CorrectExpenseRequest $request, Pengeluaran $expense): JsonResponse
    {
        $data = $request->validated();
        $data['reason'] = $data['reason'] ?? $data['alasan'] ?? null;

        $expense = $this->expenses->correct(
            $expense,
            $data,
            $this->actor($request)
        );

        return $this->success(new ExpenseResource($expense), 'Koreksi pengeluaran berhasil dicatat.');
    }

    public function void(VoidExpenseRequest $request, Pengeluaran $expense): JsonResponse
    {
        $expense = $this->expenses->void(
            $expense,
            $this->actor($request),
            (string) $request->validated('alasan'),
        );

        return $this->success(new ExpenseResource($expense), 'Pengeluaran berhasil di-void.');
    }
}
