<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Payment\RetryPaymentAttemptRequest;
use App\Http\Resources\Api\V2\Payment\PaymentAttemptResource;
use App\Http\Resources\Api\V2\Payment\PaymentReconciliationResource;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\V2\PaymentReconciliation;
use App\Services\V2\Payment\PaymentAttemptService;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiClock;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PaymentAttemptController extends V2Controller
{
    public function __construct(
        private readonly PaymentAttemptService $attempts,
        private readonly BiAccessService $access,
        private readonly BiClock $clock,
    ) {
    }

    /**
     * All attempts for one order, including expired ones.
     */
    public function attempts(Pesanan $order, Request $request)
    {
        $this->access->allow($this->actor($request), 'bi.payments.view');

        $attempts = $this->attempts->history($order);
        $reconciliation = PaymentReconciliation::where('id_pesanan', $order->getKey())->first();

        return $this->success([
            'id_pesanan' => $order->getKey(),
            'kode_pesanan' => $order->kode_pesanan,
            'total_harga' => (float) $order->total_harga,
            'attempts' => PaymentAttemptResource::collection($attempts),
            'reconciliation' => $reconciliation !== null
                ? new PaymentReconciliationResource($reconciliation)
                : null,
        ], 'Riwayat percobaan pembayaran berhasil dimuat.');
    }

    /**
     * Full event trail for a single attempt.
     */
    public function history(Pembayaran $payment, Request $request)
    {
        $this->access->allow($this->actor($request), 'bi.payments.view');

        $order = Pesanan::withTrashed()->findOrFail((int) $payment->id_pesanan);
        $attempts = $this->attempts->history($order)
            ->where('id_pembayaran', $payment->getKey())
            ->values();

        return $this->success([
            'id_pembayaran' => $payment->getKey(),
            'kode_pembayaran' => $payment->kode_pembayaran,
            'attempts' => PaymentAttemptResource::collection($attempts),
        ], 'Riwayat pembayaran berhasil dimuat.');
    }

    /**
     * Retry on the same order: a fresh attempt with its own one-hour window.
     */
    public function retry(Pembayaran $payment, RetryPaymentAttemptRequest $request)
    {
        $actor = $this->actor($request);
        $this->access->allow($actor, 'bi.payments.create');

        if ((string) $payment->status_pembayaran === 'berhasil') {
            throw new ConflictHttpException('Pembayaran ini sudah berhasil; tidak perlu pembayaran ulang.');
        }

        if ((string) $payment->status_pembayaran === 'menunggu'
            && $payment->expires_at !== null
            && $payment->expires_at->greaterThan($this->clock->now())
        ) {
            throw new ConflictHttpException('Percobaan masih aktif; hanya percobaan kedaluwarsa atau ditolak yang dapat diulang.');
        }

        $order = Pesanan::withTrashed()->findOrFail((int) $payment->id_pesanan);

        if ($order->void_at !== null || (string) $order->status_pesanan === 'dibatalkan') {
            throw new ConflictHttpException('Pesanan batal atau void tidak dapat menerima pembayaran ulang.');
        }

        $data = $request->validated();
        $data['id_pesanan'] = $order->getKey();

        // The parent is an internal, server-side argument only. Its
        // eligibility is revalidated inside the service under the order lock.
        $attempt = $this->attempts->createAttempt($order, $data, $actor, $payment);
        $isNew = $attempt->wasRecentlyCreated;

        return $this->success(
            new PaymentAttemptResource($attempt),
            $isNew ? 'Pembayaran ulang berhasil dicatat.' : 'Pembayaran ulang sudah dicatat.',
            $isNew ? 201 : 200
        );
    }

    /**
     * System/operator sweep for expired transfer/QRIS attempts.
     */
    public function expireDue(Request $request)
    {
        $this->access->allow($this->actor($request), 'bi.payments.create');

        $count = $this->attempts->expireDueAttempts($this->actor($request));

        return $this->success(
            ['expired_count' => $count],
            'Pemeriksaan kedaluwarsa pembayaran selesai.'
        );
    }
}
