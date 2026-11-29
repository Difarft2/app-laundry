<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Logistics\AssignTaskRequest;
use App\Http\Requests\Api\V2\Logistics\IndexTaskRequest;
use App\Http\Requests\Api\V2\Logistics\LinkOrderRequest;
use App\Http\Requests\Api\V2\Logistics\StoreTaskRequest;
use App\Http\Requests\Api\V2\Logistics\UpdateTaskStatusRequest;
use App\Http\Requests\Api\V2\Logistics\VerifyLandingRequest;
use App\Http\Requests\Api\V2\Logistics\VoidTaskRequest;
use App\Http\Resources\Api\V2\Logistics\TaskResource;
use App\Models\AntarJemput;
use App\Services\V2\Logistics\LogisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogisticsController extends V2Controller
{
    private const RELATIONS = ['pesanan', 'kurir', 'riwayatAntarJemput'];

    public function __construct(private readonly LogisticsService $logistics)
    {
    }

    public function index(IndexTaskRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $actor = $this->actor($request);
        $includeVoid = $request->boolean('include_void');

        $query = AntarJemput::query()
            ->with(self::RELATIONS)
            ->when(! $includeVoid, fn ($query) => $query->whereNull('void_at'));

        // Kurir only ever sees tasks assigned to them.
        if ($actor->hasRole('kurir')) {
            $query->where('id_kurir', $actor->id);
        }

        $query->when($request->filled('search'), function ($query) use ($request): void {
            $search = $request->string('search')->toString();
            $query->where(function ($query) use ($search): void {
                $query->where('alamat_tujuan', 'like', "%{$search}%")
                    ->orWhere('landing_reference', 'like', "%{$search}%")
                    ->orWhereHas('pesanan', fn ($query) => $query->where('kode_pesanan', 'like', "%{$search}%"));
            });
        })
            ->when($request->filled('status'), fn ($query) => $query->where('status_antar_jemput', $filters['status']))
            ->when($request->filled('sumber'), fn ($query) => $query->where('sumber', $filters['sumber']))
            ->when($request->filled('jenis'), fn ($query) => $query->where('jenis_antar_jemput', $filters['jenis']))
            ->when($request->filled('id_kurir'), fn ($query) => $query->where('id_kurir', $filters['id_kurir']))
            ->when($request->boolean('unassigned'), fn ($query) => $query->whereNull('id_kurir'))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('jadwal', '>=', $filters['from']))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('jadwal', '<=', $filters['to']));

        $paginator = $query->latest('id_antar_jemput')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();

        return $this->success([
            'items' => TaskResource::collection($paginator->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, AntarJemput $task): JsonResponse
    {
        $actor = $this->actor($request);

        abort_if(
            $actor->hasRole('kurir') && (int) $task->id_kurir !== (int) $actor->id,
            403,
            'Kurir hanya dapat melihat tugas miliknya.',
        );

        return $this->success(new TaskResource($task->load(self::RELATIONS)));
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->logistics->createTask($request->validated(), $this->actor($request));

        return $this->success(new TaskResource($task), 'Tugas antar-jemput berhasil dibuat.', 201);
    }

    public function verify(VerifyLandingRequest $request, AntarJemput $task): JsonResponse
    {
        $task = $this->logistics->verifyLanding($task, $request->validated(), $this->actor($request));

        return $this->success(new TaskResource($task), 'Permintaan landing berhasil diverifikasi outlet.');
    }

    public function assign(AssignTaskRequest $request, AntarJemput $task): JsonResponse
    {
        $task = $this->logistics->assign($task, $request->validated(), $this->actor($request));

        return $this->success(new TaskResource($task), 'Kurir berhasil ditugaskan.');
    }

    public function updateStatus(UpdateTaskStatusRequest $request, AntarJemput $task): JsonResponse
    {
        $task = $this->logistics->updateStatus(
            $task,
            (string) $request->validated('status_antar_jemput'),
            $request->validated(),
            $this->actor($request),
        );

        return $this->success(new TaskResource($task), 'Status tugas berhasil diperbarui.');
    }

    public function linkOrder(LinkOrderRequest $request, AntarJemput $task): JsonResponse
    {
        $task = $this->logistics->linkOrder(
            $task,
            (int) $request->validated('id_pesanan'),
            $this->actor($request),
        );

        return $this->success(new TaskResource($task), 'Tugas berhasil ditautkan ke pesanan.');
    }

    public function void(VoidTaskRequest $request, AntarJemput $task): JsonResponse
    {
        $task = $this->logistics->void(
            $task,
            $this->actor($request),
            (string) $request->validated('alasan'),
        );

        return $this->success(new TaskResource($task), 'Tugas berhasil di-void.');
    }
}
