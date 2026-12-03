<?php

namespace App\Services\V2\Finance;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\CashReceipt;
use App\Models\V2\FinanceCustomerAdvance;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CustomerAdvanceService
{
    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAuditService $audit,
    ) {
    }

    public function recordFromCashReceipt(CashReceipt $receipt, ?User $actor = null): ?FinanceCustomerAdvance
    {
        return DB::transaction(function () use ($receipt, $actor): ?FinanceCustomerAdvance {
            $receipt->loadMissing('category');
            $category = $receipt->category;
            $isDp = $category && ((string) $category->kode_kategori === 'CIN-DP' || str_contains(strtolower((string) $category->nama_kategori), 'uang muka'));
            $orderId = $receipt->source_type === 'order' ? $receipt->source_id : ($receipt->metadata['id_pesanan'] ?? $receipt->metadata['order_id'] ?? null);
            if (! $isDp || ! $orderId) {
                return null;
            }

            $key = 'advance:cash_receipt:' . $receipt->id_cash_receipt;
            $existing = FinanceCustomerAdvance::query()->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $linkedPaymentId = $receipt->metadata['id_pembayaran'] ?? null;
            if ($linkedPaymentId) {
                $paymentAdvanceExists = FinanceCustomerAdvance::query()
                    ->where('id_pesanan', (int) $orderId)
                    ->where('source_type', 'payment_attempt')
                    ->where('source_id', (int) $linkedPaymentId)
                    ->exists();
                if ($paymentAdvanceExists) {
                    return null;
                }
            }

            $amount = $this->numbers->money($receipt->amount);
            $advance = FinanceCustomerAdvance::create([
                'id_pesanan' => (int) $orderId,
                'customer_id' => null,
                'cash_receipt_id' => $receipt->id_cash_receipt,
                'source_type' => 'cash_receipt',
                'source_id' => $receipt->id_cash_receipt,
                'amount_received' => $amount,
                'amount_allocated' => 0,
                'amount_refunded' => 0,
                'amount_remaining' => $amount,
                'status' => 'outstanding',
                'received_at' => $receipt->received_at ?? $this->clock->now(),
                'idempotency_key' => $key,
                'metadata' => ['kode_receipt' => $receipt->kode_receipt],
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?? 'system',
            ]);

            $this->audit->record('finance_customer_advance', $advance->id_customer_advance, 'record', $actor, 'DP diterima sebelum pesanan selesai', [], $advance->toArray());
            return $advance;
        });
    }

    public function recordFromPaymentAttempt(Pembayaran $payment, ?User $actor = null): ?FinanceCustomerAdvance
    {
        return DB::transaction(function () use ($payment, $actor): ?FinanceCustomerAdvance {
            $payment = Pembayaran::query()->with('pesanan')->whereKey($payment->id_pembayaran)->lockForUpdate()->firstOrFail();
            if ((string) $payment->status_pembayaran !== 'berhasil' || $payment->void_at !== null) {
                return null;
            }

            $order = $payment->pesanan;
            if (! $order || (string) $order->status_pesanan === 'selesai' || $order->void_at !== null) {
                return null;
            }

            $key = 'advance:payment:' . $payment->id_pembayaran;
            $existing = FinanceCustomerAdvance::query()->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            // Guard against double counting: if a CIN-DP cash receipt advance
            // already represents this same payment, do not create another advance.
            $duplicateReceiptAdvance = FinanceCustomerAdvance::query()
                ->where('id_pesanan', $payment->id_pesanan)
                ->where('source_type', 'cash_receipt')
                ->where(function ($q) use ($payment) {
                    $q->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.id_pembayaran')) = ?", [(string) $payment->id_pembayaran]);
                })
                ->exists();
            if ($duplicateReceiptAdvance) {
                return null;
            }

            $amount = $this->numbers->money($payment->amount_applied ?? $payment->jumlah_bayar ?? 0);
            if ($amount <= 0) {
                return null;
            }

            $advance = FinanceCustomerAdvance::create([
                'id_pesanan' => (int) $payment->id_pesanan,
                'customer_id' => $order->customer_id,
                'cash_receipt_id' => null,
                'id_pembayaran' => $payment->id_pembayaran,
                'source_type' => 'payment_attempt',
                'source_id' => $payment->id_pembayaran,
                'amount_received' => $amount,
                'amount_allocated' => 0,
                'amount_refunded' => 0,
                'amount_remaining' => $amount,
                'status' => 'outstanding',
                'received_at' => $payment->tanggal_pembayaran ?? $this->clock->now(),
                'idempotency_key' => $key,
                'metadata' => ['kode_pembayaran' => $payment->kode_pembayaran, 'id_percobaan' => $payment->id_percobaan],
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?? 'system',
            ]);

            $this->audit->record('finance_customer_advance', $advance->id_customer_advance, 'record', $actor, 'Pembayaran order sebelum selesai dicatat sebagai uang muka', [], $advance->toArray());
            return $advance;
        });
    }

    public function allocateForCompletedOrder(Pesanan $order, ?User $actor = null): float
    {
        return DB::transaction(function () use ($order, $actor): float {
            $order = Pesanan::query()->whereKey($order->id_pesanan)->lockForUpdate()->firstOrFail();
            if ((string) $order->status_pesanan !== 'selesai') {
                return 0.0;
            }

            $advances = FinanceCustomerAdvance::query()
                ->where('id_pesanan', $order->id_pesanan)
                ->whereIn('status', ['outstanding', 'partially_allocated'])
                ->lockForUpdate()
                ->orderBy('received_at')
                ->get();

            $allocatedTotal = 0.0;
            foreach ($advances as $advance) {
                $remaining = $this->numbers->money($advance->amount_remaining);
                if ($remaining <= 0) {
                    continue;
                }
                $before = $advance->toArray();
                $advance->amount_allocated = $this->numbers->money($advance->amount_allocated + $remaining);
                $advance->amount_remaining = 0.0;
                $advance->status = 'allocated';
                $advance->allocated_at = $this->clock->nowForDatabase();
                $advance->save();
                $allocatedTotal += $remaining;
                $this->audit->record('finance_customer_advance', $advance->id_customer_advance, 'allocate', $actor, 'Alokasi DP saat pesanan selesai', $before, $advance->toArray());
            }

            return $this->numbers->money($allocatedTotal);
        });
    }

    public function totalOutstanding(): float
    {
        return $this->numbers->money(FinanceCustomerAdvance::query()->whereIn('status', ['outstanding', 'partially_allocated'])->sum('amount_remaining'));
    }
}
