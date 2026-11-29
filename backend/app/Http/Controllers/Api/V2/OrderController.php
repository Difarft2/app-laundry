<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Order\CompleteOrderRequest;
use App\Http\Requests\Api\V2\Order\ListOrdersRequest;
use App\Http\Requests\Api\V2\Order\ShowOrderRequest;
use App\Http\Requests\Api\V2\Order\StoreOrderRequest;
use App\Http\Requests\Api\V2\Order\UpdateOrderStatusRequest;
use App\Http\Requests\Api\V2\Order\VoidOrderRequest;
use App\Http\Resources\Api\V2\Order\OrderResource;
use App\Models\Pesanan;
use App\Services\V2\Order\OrderException;
use App\Services\V2\Order\OrderService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OrderController extends V2Controller
{
    private const WITH = [
        'detailPesanan',
        'discountAllocations',
        'customer',
        'riwayatStatus.user',
        'pembayaran.attemptEvents',
    ];

    public function __construct(
        private readonly OrderService $orders,
        private readonly BiAccessService $access,
    ) {
    }

    public function index(ListOrdersRequest $request)
    {
        $this->access->allow($this->actor($request), 'bi.orders.view');
        $filters = $request->validated();

        $query = Pesanan::with(self::WITH)
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('kode_pesanan', 'like', "%{$search}%")
                        ->orWhere('nama_pelanggan', 'like', "%{$search}%")
                        ->orWhere('no_hp', 'like', "%{$search}%");
                });
            })
            ->when($filters['status_pesanan'] ?? null, fn ($query, $value) => $query->where('status_pesanan', $value))
            ->when($filters['sub_status'] ?? null, fn ($query, $value) => $query->where('sub_status', $value))
            ->when($filters['fulfillment_type'] ?? null, fn ($query, $value) => $query->where('fulfillment_type', $value))
            ->when($filters['customer_id'] ?? null, fn ($query, $value) => $query->where('customer_id', $value))
            ->when($filters['from'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_masuk', '>=', $value))
            ->when($filters['to'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_masuk', '<=', $value));

        $paginator = $query
            ->latest('tanggal_masuk')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();

        return $this->success(
            $this->paginated($request, $paginator, OrderResource::class),
            'Daftar pesanan V2 berhasil dimuat.'
        );
    }

    public function show(ShowOrderRequest $request, Pesanan $order)
    {
        $this->access->allow($this->actor($request), 'bi.orders.view');

        return $this->success($this->resource($order), 'Detail pesanan V2 berhasil dimuat.');
    }

    public function store(StoreOrderRequest $request)
    {
        $actor = $this->actor($request);
        $this->access->allow($actor, 'bi.orders.manage');

        try {
            $order = $this->orders->create($request->validated(), $actor);
        } catch (OrderException $exception) {
            return $this->error($exception->getMessage(), $exception->status());
        } catch (ValidationException $exception) {
            return $this->error('Validasi pesanan gagal.', 422, $exception->errors());
        } catch (ConflictHttpException $exception) {
            return $this->error($exception->getMessage(), 409);
        }

        return $this->success($this->resource($order), 'Pesanan V2 berhasil dibuat.', 201);
    }

    public function transition(UpdateOrderStatusRequest $request, Pesanan $order)
    {
        $this->access->allow($this->actor($request), 'bi.orders.manage');
        $data = $request->orderData();

        try {
            $updated = $this->orders->transition(
                $order,
                (string) ($data['status'] ?? ''),
                $this->actor($request),
                $data
            );
        } catch (OrderException $exception) {
            return $this->error($exception->getMessage(), $exception->status());
        }

        return $this->success($this->resource($updated), 'Status pesanan V2 berhasil diperbarui.');
    }

    public function complete(CompleteOrderRequest $request, Pesanan $order)
    {
        $actor = $this->actor($request);

        // Kurir tidak memiliki bi.orders.manage, tetapi berwenang mengonfirmasi
        // pengantaran melalui izin logistik.
        $allowed = $this->access->has($actor, 'bi.orders.manage')
            || $this->access->has($actor, 'bi.logistics.update')
            || $actor->hasRole('kurir');

        abort_unless($allowed, 403, 'Izin untuk menyelesaikan pesanan tidak tersedia.');

        try {
            $completed = $this->orders->complete($order, $actor, $request->validated());
        } catch (OrderException $exception) {
            return $this->error($exception->getMessage(), $exception->status());
        }

        return $this->success($this->resource($completed), 'Pesanan V2 berhasil diselesaikan.');
    }

    public function void(VoidOrderRequest $request, Pesanan $order)
    {
        $actor = $this->actor($request);
        $this->access->allow($actor, 'bi.void.manage');

        try {
            $voided = $this->orders->void($order, $actor, $request->voidReason());
        } catch (OrderException $exception) {
            return $this->error($exception->getMessage(), $exception->status());
        }

        return $this->success($this->resource($voided), 'Pesanan V2 berhasil di-void.');
    }

    private function resource(Pesanan $order): OrderResource
    {
        return new OrderResource($order->load(self::WITH));
    }

    /**
     * @param  class-string<\Illuminate\Http\Resources\Json\JsonResource>  $resourceClass
     * @return array<string, mixed>
     */
    private function paginated(Request $request, LengthAwarePaginator $paginator, string $resourceClass): array
    {
        return [
            'items' => $resourceClass::collection($paginator->items())->toArray($request),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }
}
