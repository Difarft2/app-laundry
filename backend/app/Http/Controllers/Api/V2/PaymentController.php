<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Payment\IndexPaymentRequest;
use App\Http\Requests\Api\V2\Payment\RejectPaymentAttemptRequest;
use App\Http\Requests\Api\V2\Payment\ReopenPaymentAttemptRequest;
use App\Http\Requests\Api\V2\Payment\StorePaymentAttemptRequest;
use App\Http\Requests\Api\V2\Payment\VerifyPaymentAttemptRequest;
use App\Http\Resources\Api\V2\Payment\PaymentAttemptResource;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Services\V2\Payment\PaymentAttemptService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\Request;

class PaymentController extends V2Controller
{
    public function __construct(
        private readonly PaymentAttemptService $attempts,
        private readonly BiAccessService $access,
    ) {
    }

    public function index(IndexPaymentRequest $request)
    {
        $this->access->allow($this->actor($request), 'bi.payments.view');

        $query = Pembayaran::query()->with([
            'pesanan',
            'metodePembayaran',
            'user',
        ]);

        $query->when($request->filled('status_pembayaran'), function ($query) use ($request): void {
            $query->where('status_pembayaran', (string) $request->input('status_pembayaran'));
        });

        $query->when($request->filled('kode_metode'), function ($query) use ($request): void {
            $query->where('kode_metode', (string) $request->input('kode_metode'));
        });

        $query->when($request->filled('jenis_pembayaran'), function ($query) use ($request): void {
            $query->where('jenis_pembayaran', (string) $request->input('jenis_pembayaran'));
        });

        $query->when($request->filled('id_pesanan'), function ($query) use ($request): void {
            $query->where('id_pesanan', (int) $request->input('id_pesanan'));
        });

        $query->when($request->has('is_latest_attempt'), function ($query) use ($request): void {
            $query->where('is_latest_attempt', (bool) $request->boolean('is_latest_attempt'));
        });

        $query->when($request->filled('tanggal_mulai'), function ($query) use ($request): void {
            $query->whereDate('tanggal_pembayaran', '>=', (string) $request->input('tanggal_mulai'));
        });

        $query->when($request->filled('tanggal_selesai'), function ($query) use ($request): void {
            $query->whereDate('tanggal_pembayaran', '<=', (string) $request->input('tanggal_selesai'));
        });

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $payments = $query
            ->orderByDesc('tanggal_pembayaran')
            ->orderByDesc('id_pembayaran')
            ->paginate($perPage)
            ->withQueryString();

        return $this->success(
            PaymentAttemptResource::collection($payments),
            'Daftar pembayaran berhasil dimuat.'
        );
    }

    public function store(StorePaymentAttemptRequest $request)
    {
        $actor = $this->actor($request);
        $this->access->allow($actor, 'bi.payments.create');

        $data = $request->validated();
        $order = Pesanan::findOrFail((int) $data['id_pesanan']);

        $attempt = $this->attempts->createAttempt($order, $data, $actor);
        $isNew = $attempt->wasRecentlyCreated;

        return $this->success(
            new PaymentAttemptResource($attempt),
            $isNew ? 'Pembayaran berhasil dicatat.' : 'Pembayaran sudah dicatat.',
            $isNew ? 201 : 200
        );
    }

    public function verify(Pembayaran $payment, VerifyPaymentAttemptRequest $request)
    {
        $attempt = $this->attempts->verify(
            $payment,
            $this->actor($request),
            $request->input('catatan')
        );

        return $this->success(
            new PaymentAttemptResource($attempt),
            'Pembayaran berhasil diverifikasi.'
        );
    }

    public function reject(Pembayaran $payment, RejectPaymentAttemptRequest $request)
    {
        $attempt = $this->attempts->reject(
            $payment,
            $this->actor($request),
            (string) $request->input('reason')
        );

        return $this->success(
            new PaymentAttemptResource($attempt),
            'Pembayaran ditolak.'
        );
    }

    public function expire(Pembayaran $payment, Request $request)
    {
        $this->access->allow($this->actor($request), 'bi.payments.create');

        $attempt = $this->attempts->expire($payment, $this->actor($request));

        return $this->success(
            new PaymentAttemptResource($attempt),
            'Status pembayaran diperbarui.'
        );
    }

    public function reopen(Pembayaran $payment, ReopenPaymentAttemptRequest $request)
    {
        $attempt = $this->attempts->reopen(
            $payment,
            $this->actor($request),
            (string) $request->input('reason')
        );

        return $this->success(
            new PaymentAttemptResource($attempt),
            'Pembayaran kedaluwarsa dibuka kembali oleh Owner.'
        );
    }
}
