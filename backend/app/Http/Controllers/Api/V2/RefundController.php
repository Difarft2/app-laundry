<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Payment\Refund\ApproveRefundRequest;
use App\Http\Requests\Api\V2\Payment\Refund\IndexRefundRequest;
use App\Http\Requests\Api\V2\Payment\Refund\PayRefundRequest;
use App\Http\Requests\Api\V2\Payment\Refund\RejectRefundRequest;
use App\Http\Requests\Api\V2\Payment\Refund\RemainingRefundRequest;
use App\Http\Requests\Api\V2\Payment\Refund\StoreRefundRequest;
use App\Http\Requests\Api\V2\Payment\Refund\VoidRefundRequest;
use App\Http\Resources\Api\V2\Payment\RefundResource;
use App\Models\V2\CashAccount;
use App\Models\V2\Refund;
use App\Services\V2\Payment\RefundService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\Request;

class RefundController extends V2Controller
{
    public function __construct(
        private readonly RefundService $refunds,
        private readonly BiAccessService $access,
    ) {
    }

    public function index(IndexRefundRequest $request)
    {
        $this->access->allow($this->actor($request), 'bi.refunds.view');

        $query = Refund::query()->with([
            'pesanan',
            'pembayaran',
            'events' => fn ($query) => $query
                ->orderBy('occurred_at')
                ->orderBy('id_refund_event'),
        ]);

        $query->when($request->filled('status'), function ($query) use ($request): void {
            $query->where('status', (string) $request->input('status'));
        });

        $query->when($request->filled('jenis_refund'), function ($query) use ($request): void {
            $query->where('jenis_refund', (string) $request->input('jenis_refund'));
        });

        $query->when($request->filled('id_pesanan'), function ($query) use ($request): void {
            $query->where('id_pesanan', (int) $request->input('id_pesanan'));
        });

        $query->when($request->filled('metode'), function ($query) use ($request): void {
            $query->where('metode', (string) $request->input('metode'));
        });

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $refunds = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id_refund')
            ->paginate($perPage)
            ->withQueryString();

        return $this->success(
            RefundResource::collection($refunds),
            'Daftar refund berhasil dimuat.'
        );
    }

    public function remaining(RemainingRefundRequest $request)
    {
        $this->access->allow($this->actor($request), 'bi.refunds.view');

        return $this->success(
            $this->refunds->remaining($request->validated()),
            'Sisa nominal refund berhasil dimuat.'
        );
    }

    /**
     * Daftar akun kas aktif untuk pembayaran refund.
     *
     * Endpoint ini sengaja tidak memakai permission finance yang luas:
     * Owner hanya perlu `bi.refunds.pay` untuk memilih sumber kas refund.
     */
    public function cashAccounts(Request $request)
    {
        $actor = $this->actor($request);
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.refunds.pay');

        $accounts = CashAccount::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('nama_akun')
            ->get([
                'id_cash_account',
                'kode_akun',
                'nama_akun',
                'tipe_akun',
                'is_default',
                'is_active',
            ]);

        return $this->success($accounts, 'Akun kas refund berhasil dimuat.');
    }

    public function store(StoreRefundRequest $request)
    {
        $actor = $this->actor($request);
        $this->access->allow($actor, 'bi.refunds.request');

        $refund = $this->refunds->request($request->validated(), $actor);

        return $this->success(
            new RefundResource($refund),
            'Permintaan refund berhasil dicatat.',
            201
        );
    }

    public function approve(Refund $refund, ApproveRefundRequest $request)
    {
        $approved = $this->refunds->approve(
            $refund,
            $this->actor($request),
            $request->validated()
        );

        return $this->success(
            new RefundResource($approved),
            'Refund disetujui Owner.'
        );
    }

    public function reject(Refund $refund, RejectRefundRequest $request)
    {
        $rejected = $this->refunds->reject(
            $refund,
            $this->actor($request),
            (string) $request->input('reason')
        );

        return $this->success(
            new RefundResource($rejected),
            'Permintaan refund ditolak.'
        );
    }

    public function pay(Refund $refund, PayRefundRequest $request)
    {
        $paid = $this->refunds->pay(
            $refund,
            $this->actor($request),
            (string) $request->input('reference_number'),
            (int) $request->input('cash_account_id'),
            $request->input('idempotency_key') ? (string) $request->input('idempotency_key') : null
        );

        return $this->success(
            new RefundResource($paid),
            'Refund berhasil dibayarkan.'
        );
    }

    public function void(Refund $refund, VoidRefundRequest $request)
    {
        $voided = $this->refunds->void(
            $refund,
            $this->actor($request),
            (string) $request->input('reason')
        );

        return $this->success(
            new RefundResource($voided),
            'Refund di-void dan disimpan untuk audit.'
        );
    }
}
