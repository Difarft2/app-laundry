<?php

namespace App\Services\V2\Payment;

use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\PaymentAttemptEvent;
use App\Models\V2\PaymentReconciliation;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Owns the V2 payment-attempt lifecycle: allocation, verification, rejection,
 * expiry, owner reopen and per-attempt history.
 */
class PaymentAttemptService
{
    public const METHOD_TUNAI = 'tunai';
    public const METHOD_TRANSFER_BANK = 'transfer_bank';
    public const METHOD_QRIS = 'qris';

    public const STATUS_BERHASIL = 'berhasil';
    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DIBATALKAN = 'dibatalkan';
    public const STATUS_KEDALUWARSA = 'kedaluwarsa';

    public const SUMBER_V2 = 'v2';

    /** @var list<string> */
    private const METHOD_CODES = [
        self::METHOD_TUNAI,
        self::METHOD_TRANSFER_BANK,
        self::METHOD_QRIS,
    ];

    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAuditService $audit,
        private readonly BiAccessService $access,
    ) {
    }

    /**
     * Create a payment attempt on an existing order. Retries create a new
     * attempt on the same order and never overwrite prior attempts. The retry
     * parent is an internal argument supplied by the dedicated retry endpoint;
     * callers of the generic endpoint can never choose it.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAttempt(
        Pesanan $order,
        array $data,
        User $actor,
        ?Pembayaran $retryParent = null,
    ): Pembayaran {
        return DB::transaction(function () use ($order, $data, $actor, $retryParent): Pembayaran {
            $lockedOrder = $this->lockOrder($order->getKey());

            if ($lockedOrder->void_at !== null) {
                throw ValidationException::withMessages([
                    'id_pesanan' => 'Pesanan yang di-void tidak dapat menerima pembayaran.',
                ]);
            }

            if ((string) $lockedOrder->status_pesanan === 'dibatalkan') {
                throw ValidationException::withMessages([
                    'id_pesanan' => 'Pesanan yang dibatalkan tidak dapat menerima pembayaran.',
                ]);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

            if ($idempotencyKey === '' || ! Str::isUuid($idempotencyKey)) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'Idempotency key berupa UUID wajib diisi.',
                ]);
            }

            $priorAttempts = $this->priorAttempts($lockedOrder);
            $parentAttemptId = $retryParent !== null ? (int) $retryParent->getKey() : null;

            // The internally supplied parent is part of the payload so two
            // retries of different attempts never share an idempotency record.
            $payloadHash = $this->payloadHash($lockedOrder, $data, $parentAttemptId);

            // Idempotency is checked while the order row is locked so that two
            // concurrent requests can never allocate the same outstanding amount.
            $existing = Pembayaran::withTrashed()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if (hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    return $this->loadAttempt($existing);
                }

                throw new ConflictHttpException(
                    'Idempotency key sudah digunakan dengan payload yang berbeda.'
                );
            }

            if ($parentAttemptId !== null) {
                $this->assertRetryParentEligible($lockedOrder, $parentAttemptId);
            }

            $method = MetodePembayaran::whereKey((int) ($data['id_metode_pembayaran'] ?? 0))->first();

            if ($method === null || ! (bool) $method->is_active) {
                throw ValidationException::withMessages([
                    'id_metode_pembayaran' => 'Metode pembayaran tidak aktif atau tidak ditemukan.',
                ]);
            }

            $kodeMetode = (string) $method->kode;

            if (! in_array($kodeMetode, self::METHOD_CODES, true)) {
                throw ValidationException::withMessages([
                    'id_metode_pembayaran' => 'Kode metode tidak didukung.',
                ]);
            }

            $hasPriorAttempts = $priorAttempts->isNotEmpty();
            // Only the dedicated retry endpoint supplies a parent. Generic
            // additional attempts may reset the window, but they are not
            // "retries" in the audit trail (Owner decision #5/#19).
            $isRetry = $parentAttemptId !== null;
            $attemptNo = ((int) ($priorAttempts->max('attempt_no') ?? 0)) + 1;

            $totalApplied = $this->totalApplied($lockedOrder);
            $totalHarga = $this->numbers->money($lockedOrder->total_harga);
            $outstanding = $this->numbers->money($totalHarga - $totalApplied);

            if ($outstanding <= 0.0) {
                throw ValidationException::withMessages([
                    'id_pesanan' => 'Tagihan pesanan ini sudah lunas.',
                ]);
            }

            $amountReceived = $this->numbers->money(
                $data['amount_received'] ?? $data['jumlah_bayar'] ?? 0
            );
            $requestedApplied = $this->numbers->money(
                $data['jumlah_bayar'] ?? $amountReceived
            );

            if ($amountReceived <= 0.0 || $requestedApplied <= 0.0) {
                throw ValidationException::withMessages([
                    'amount_received' => 'Nominal pembayaran harus lebih dari nol.',
                ]);
            }

            $changeAmount = 0.0;

            if ($kodeMetode === self::METHOD_TUNAI) {
                if ($amountReceived < $requestedApplied) {
                    throw ValidationException::withMessages([
                        'amount_received' => 'Nominal diterima kurang dari jumlah yang akan dibayarkan.',
                    ]);
                }

                // jumlah_bayar is the amount applied; amount_received is the
                // cash tendered. Both are capped by the outstanding bill and
                // the change is always computed here, never trusted from input.
                $amountApplied = min($requestedApplied, $outstanding);
                $changeAmount = $this->numbers->money($amountReceived - $amountApplied);
                $status = self::STATUS_BERHASIL;
                $expiresAt = null;
            } else {
                if ($amountReceived > $outstanding) {
                    throw ValidationException::withMessages([
                        'amount_received' => 'Jumlah pembayaran melebihi sisa tagihan.',
                    ]);
                }

                if ($requestedApplied > $amountReceived) {
                    throw ValidationException::withMessages([
                        'jumlah_bayar' => 'Jumlah yang dibayarkan tidak boleh melebihi nominal diterima.',
                    ]);
                }

                $amountApplied = $requestedApplied;
                $status = self::STATUS_MENUNGGU;
                $expiresAt = $this->clock->toDatabase(
                    $this->clock->oneHourFrom($this->windowStart($lockedOrder, $hasPriorAttempts || $isRetry))
                );
            }

            if ($hasPriorAttempts) {
                Pembayaran::where('id_pesanan', $lockedOrder->getKey())
                    ->update(['is_latest_attempt' => false]);
            }

            $catatan = isset($data['catatan']) ? trim((string) $data['catatan']) : null;
            $idPercobaan = (string) Str::uuid();

            $payment = $lockedOrder->pembayaran()->create([
                'id_metode_pembayaran' => (int) $method->getKey(),
                'id_user' => $actor->id,
                'kode_pembayaran' => $this->generatePaymentCode(),
                'jumlah_bayar' => $amountApplied,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'jenis_pembayaran' => (string) $data['jenis_pembayaran'],
                'status_pembayaran' => $status,
                'tanggal_pembayaran' => $this->clock->nowForDatabase(),
                'catatan' => $catatan !== '' ? $catatan : null,
                'amount_received' => $amountReceived,
                'amount_applied' => $amountApplied,
                'change_amount' => $changeAmount,
                'kode_metode' => $kodeMetode,
                'id_percobaan' => $idPercobaan,
                'parent_attempt_id' => $parentAttemptId,
                'attempt_no' => $attemptNo,
                'is_latest_attempt' => true,
                'sumber' => self::SUMBER_V2,
                'expires_at' => $expiresAt,
            ]);

            $this->recordAttemptEvent(
                $payment,
                'created',
                null,
                $status,
                $actor,
                null,
                [
                    'attempt_no' => $attemptNo,
                    'id_percobaan' => $idPercobaan,
                    'parent_attempt_id' => $parentAttemptId,
                    'kode_metode' => $kodeMetode,
                    'idempotency_key' => $idempotencyKey,
                ]
            );

            if ($isRetry) {
                $this->recordAttemptEvent(
                    $payment,
                    'retried',
                    null,
                    $status,
                    $actor,
                    null,
                    [
                        'parent_attempt_id' => $parentAttemptId,
                        'attempt_no' => $attemptNo,
                    ]
                );
            }

            $this->audit->record(
                'pembayaran',
                $payment->getKey(),
                $isRetry ? 'retry_attempt' : 'create_attempt',
                $actor,
                null,
                [],
                $this->snapshot($payment)
            );

            $this->syncReconciliation($lockedOrder, [
                'last_attempt_id' => $payment->getKey(),
                'id_percobaan' => $idPercobaan,
                'action' => $isRetry ? 'retried' : 'created',
            ]);

            if ($status === self::STATUS_BERHASIL) {
                app(\App\Services\V2\Finance\CustomerAdvanceService::class)->recordFromPaymentAttempt($payment, $actor);
            }

            return $this->loadAttempt($payment);
        }, 3);
    }

    /**
     * Owner/Admin verification of a non-cash attempt. Expired attempts are
     * rejected here; only an Owner reopen makes them verifiable again.
     */
    public function verify(Pembayaran $attempt, User $actor, ?string $catatan = null): Pembayaran
    {
        $this->assertVerifier($actor);

        // A conflict is returned from the transaction and thrown only after it
        // commits. This preserves the expiry transition, events, audit trail and
        // reconciliation when normal verification meets an expired attempt.
        $result = DB::transaction(function () use ($attempt, $actor, $catatan): array {
            $payment = $this->lockAttempt($attempt);
            $order = $this->lockOrder((int) $payment->id_pesanan);

            if ((string) $payment->status_pembayaran !== self::STATUS_MENUNGGU) {
                return ['error' => 'Hanya pembayaran menunggu yang dapat diverifikasi.'];
            }

            if ($this->isExpired($payment)) {
                $this->markExpired($payment, $actor, $order);

                return [
                    'error' => 'Pembayaran sudah kedaluwarsa dan tidak dapat diverifikasi secara normal.',
                ];
            }

            $before = $this->snapshot($payment);

            // Recompute against the locked order so a later retry cannot push
            // total amount_applied above the order total.
            $alreadyApplied = $this->totalApplied($order, $payment->getKey());
            $outstanding = $this->numbers->money(
                $this->numbers->money($order->total_harga) - $alreadyApplied
            );
            $applied = min($this->numbers->money($payment->amount_applied), $outstanding);

            if ($applied <= 0.0) {
                throw ValidationException::withMessages([
                    'jumlah_bayar' => 'Tidak ada sisa tagihan yang dapat diverifikasi.',
                ]);
            }

            $payment->amount_applied = $applied;
            $payment->change_amount = 0.0;
            $payment->status_pembayaran = self::STATUS_BERHASIL;
            $payment->verified_at = $this->clock->nowForDatabase();
            $payment->verified_by = $actor->id;

            if ($catatan !== null && trim($catatan) !== '') {
                $catatanBaru = trim($catatan);
                $payment->catatan = $payment->catatan
                    ? $payment->catatan."\n".$catatanBaru
                    : $catatanBaru;
            }

            $payment->save();

            $this->recordAttemptEvent(
                $payment,
                'verified',
                self::STATUS_MENUNGGU,
                self::STATUS_BERHASIL,
                $actor,
                $catatan,
                ['amount_applied' => $this->numbers->money($payment->amount_applied)]
            );

            $this->audit->record(
                'pembayaran',
                $payment->getKey(),
                'verify',
                $actor,
                $catatan,
                $before,
                $this->snapshot($payment)
            );

            $this->syncReconciliation($order, [
                'last_attempt_id' => $payment->getKey(),
                'action' => 'verified',
            ]);

            app(\App\Services\V2\Finance\CustomerAdvanceService::class)->recordFromPaymentAttempt($payment, $actor);

            return ['payment' => $this->loadAttempt($payment)];
        }, 3);

        if (isset($result['error'])) {
            throw new ConflictHttpException((string) $result['error']);
        }

        /** @var Pembayaran $payment */
        $payment = $result['payment'];

        return $payment;
    }

    /**
     * Owner/Admin rejection of a pending attempt, with actor and reason trail.
     */
    public function reject(Pembayaran $attempt, User $actor, string $reason): Pembayaran
    {
        $this->assertVerifier($actor);
        $reason = $this->normalizeReason($reason);

        // Commit the expiry trail before surfacing the conflict to the caller.
        $result = DB::transaction(function () use ($attempt, $actor, $reason): array {
            $payment = $this->lockAttempt($attempt);
            $order = $this->lockOrder((int) $payment->id_pesanan);

            if ((string) $payment->status_pembayaran !== self::STATUS_MENUNGGU) {
                return ['error' => 'Hanya pembayaran menunggu yang dapat ditolak.'];
            }

            if ($this->isExpired($payment)) {
                $this->markExpired($payment, $actor, $order);

                return [
                    'error' => 'Pembayaran sudah kedaluwarsa; gunakan pembukaan kembali Owner.',
                ];
            }

            $before = $this->snapshot($payment);

            $payment->status_pembayaran = self::STATUS_DIBATALKAN;
            $payment->rejected_at = $this->clock->nowForDatabase();
            $payment->rejected_by = $actor->id;
            $payment->rejection_reason = $reason;
            $payment->save();

            $this->recordAttemptEvent(
                $payment,
                'rejected',
                self::STATUS_MENUNGGU,
                self::STATUS_DIBATALKAN,
                $actor,
                $reason
            );

            $this->audit->record(
                'pembayaran',
                $payment->getKey(),
                'reject',
                $actor,
                $reason,
                $before,
                $this->snapshot($payment)
            );

            $this->syncReconciliation($order, [
                'last_attempt_id' => $payment->getKey(),
                'action' => 'rejected',
            ]);

            return ['payment' => $this->loadAttempt($payment)];
        }, 3);

        if (isset($result['error'])) {
            throw new ConflictHttpException((string) $result['error']);
        }

        /** @var Pembayaran $payment */
        $payment = $result['payment'];

        return $payment;
    }

    /**
     * Mark one pending non-cash attempt as expired. Null actor means the
     * system/expiry job performed the transition.
     */
    public function expire(Pembayaran $attempt, ?User $actor): Pembayaran
    {
        if ((string) $attempt->status_pembayaran === self::STATUS_MENUNGGU
            && $attempt->expires_at !== null
            && CarbonImmutable::instance($attempt->expires_at)->greaterThan($this->clock->now())
        ) {
            throw new ConflictHttpException(
                'Percobaan belum mencapai batas waktu 1 jam dan tidak dapat di-expire lebih awal.'
            );
        }

        return DB::transaction(
            fn (): Pembayaran => $this->markExpired($this->lockAttempt($attempt), $actor),
            3
        );
    }

    /**
     * Expire all pending non-cash attempts whose window has elapsed.
     */
    public function expireDueAttempts(?User $actor): int
    {
        $now = $this->clock->nowForDatabase();

        $due = Pembayaran::query()
            ->where('status_pembayaran', self::STATUS_MENUNGGU)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->orderBy('expires_at')
            ->get();

        $expired = 0;

        DB::transaction(function () use ($due, $actor, &$expired): void {
            foreach ($due as $candidate) {
                $payment = $this->lockAttempt($candidate);

                if ($payment->status_pembayaran !== self::STATUS_MENUNGGU || ! $this->isExpired($payment)) {
                    continue;
                }

                $this->markExpired($payment, $actor);
                $expired++;
            }
        }, 3);

        return $expired;
    }

    /**
     * Owner-only exception for an expired attempt: mandatory reason, actor and
     * time are recorded and a fresh one-hour window is granted.
     */
    public function reopen(Pembayaran $attempt, User $actor, string $reason): Pembayaran
    {
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.payments.reopen');
        $reason = $this->normalizeReason($reason);

        return DB::transaction(function () use ($attempt, $actor, $reason): Pembayaran {
            $payment = $this->lockAttempt($attempt);
            $order = $this->lockOrder((int) $payment->id_pesanan);

            if ((string) $payment->status_pembayaran !== self::STATUS_KEDALUWARSA) {
                throw new ConflictHttpException('Hanya pembayaran kedaluwarsa yang dapat dibuka kembali.');
            }

            $before = $this->snapshot($payment);
            $previousExpiresAt = $payment->expires_at?->toDateTimeString();
            $newExpiresAt = $this->clock->oneHourFrom($this->clock->now());

            $payment->status_pembayaran = self::STATUS_MENUNGGU;
            $payment->reopened_at = $this->clock->nowForDatabase();
            $payment->reopened_by = $actor->id;
            $payment->reopen_reason = $reason;
            $payment->reopen_count = (int) $payment->reopen_count + 1;
            $payment->expires_at = $this->clock->toDatabase($newExpiresAt);
            $payment->save();

            $this->recordAttemptEvent(
                $payment,
                'reopened',
                self::STATUS_KEDALUWARSA,
                self::STATUS_MENUNGGU,
                $actor,
                $reason,
                [
                    'previous_expires_at' => $previousExpiresAt,
                    'new_expires_at' => $payment->expires_at?->toDateTimeString(),
                    'reopen_count' => (int) $payment->reopen_count,
                ]
            );

            $this->audit->record(
                'pembayaran',
                $payment->getKey(),
                'reopen',
                $actor,
                $reason,
                $before,
                $this->snapshot($payment)
            );

            $this->syncReconciliation($order, [
                'last_attempt_id' => $payment->getKey(),
                'action' => 'reopened',
            ]);

            return $this->loadAttempt($payment);
        }, 3);
    }

    /**
     * Complete per-order attempt history, including expired and voided rows,
     * with each attempt's event trail.
     *
     * @return Collection<int, Pembayaran>
     */
    public function history(Pesanan $order): Collection
    {
        return Pembayaran::withTrashed()
            ->where('id_pesanan', $order->getKey())
            ->with([
                'metodePembayaran',
                'user',
                'attemptEvents' => fn ($query) => $query
                    ->orderBy('occurred_at')
                    ->orderBy('id_attempt_event'),
            ])
            ->orderBy('attempt_no')
            ->orderBy('id_pembayaran')
            ->get();
    }

    private function markExpired(Pembayaran $payment, ?User $actor, ?Pesanan $order = null): Pembayaran
    {
        if ((string) $payment->status_pembayaran === self::STATUS_KEDALUWARSA) {
            return $payment;
        }

        if ((string) $payment->status_pembayaran !== self::STATUS_MENUNGGU || $payment->expires_at === null) {
            return $payment;
        }

        $before = $this->snapshot($payment);

        $payment->status_pembayaran = self::STATUS_KEDALUWARSA;
        $payment->expired_at = $this->clock->nowForDatabase();
        $payment->expired_by = $actor?->id;
        $payment->save();

        $this->recordAttemptEvent(
            $payment,
            'expired',
            self::STATUS_MENUNGGU,
            self::STATUS_KEDALUWARSA,
            $actor,
            'Batas waktu pembayaran terlampaui.',
            ['expires_at' => $payment->expires_at?->toDateTimeString()]
        );

        $this->audit->record(
            'pembayaran',
            $payment->getKey(),
            'expire',
            $actor,
            'Batas waktu pembayaran terlampaui.',
            $before,
            $this->snapshot($payment)
        );

        $this->syncReconciliation(
            $order ?? $this->lockOrder((int) $payment->id_pesanan),
            ['last_attempt_id' => $payment->getKey(), 'action' => 'expired']
        );

        return $payment;
    }

    private function assertVerifier(User $actor): void
    {
        $this->access->allow($actor, 'bi.payments.verify');

        abort_unless(
            $actor->hasRole('owner') || $actor->hasRole('admin'),
            403,
            'Verifikasi pembayaran hanya untuk Owner atau Admin.'
        );
    }

    private function isExpired(Pembayaran $payment): bool
    {
        if ((string) $payment->status_pembayaran === self::STATUS_KEDALUWARSA) {
            return true;
        }

        if ($payment->expires_at === null) {
            return false;
        }

        return CarbonImmutable::instance($payment->expires_at)
            ->lessThanOrEqualTo($this->clock->now());
    }

    private function windowStart(Pesanan $order, bool $isRetry): CarbonImmutable
    {
        if ($isRetry || $order->created_at === null) {
            return $this->clock->now();
        }

        $createdAt = $order->created_at;

        return ($createdAt instanceof CarbonInterface
            ? CarbonImmutable::instance($createdAt)
            : CarbonImmutable::parse((string) $createdAt, (string) config('app.timezone')))
            ->setTimezone(BiClock::TIMEZONE);
    }

    private function totalApplied(Pesanan $order, ?int $excludeAttemptId = null): float
    {
        $query = Pembayaran::query()
            ->where('id_pesanan', $order->getKey())
            ->where('status_pembayaran', self::STATUS_BERHASIL)
            ->whereNull('void_at');

        if ($excludeAttemptId !== null) {
            $query->whereKeyNot($excludeAttemptId);
        }

        return $this->numbers->money((float) $query->sum('amount_applied'));
    }

    /**
     * Validate a retry parent supplied internally by the retry endpoint.
     * Clients cannot reach this path from the generic endpoint.
     */
    private function assertRetryParentEligible(Pesanan $order, int $parentAttemptId): void
    {
        $parent = Pembayaran::withTrashed()->find($parentAttemptId);

        if ($parent === null || (int) $parent->id_pesanan !== (int) $order->getKey()) {
            throw new ConflictHttpException('Percobaan induk harus berada pada pesanan yang sama.');
        }

        if ((string) $parent->status_pembayaran === self::STATUS_BERHASIL) {
            throw new ConflictHttpException('Pembayaran ini sudah berhasil; tidak perlu pembayaran ulang.');
        }

        if ((string) $parent->status_pembayaran === self::STATUS_MENUNGGU && ! $this->isExpired($parent)) {
            throw new ConflictHttpException('Percobaan masih aktif; hanya percobaan kedaluwarsa atau ditolak yang dapat diulang.');
        }

        if (Pembayaran::withTrashed()->where('parent_attempt_id', $parentAttemptId)->exists()) {
            throw new ConflictHttpException('Percobaan ini sudah memiliki pembayaran ulang.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function payloadHash(Pesanan $order, array $data, ?int $parentAttemptId): string
    {
        $payload = [
            'id_pesanan' => $order->getKey(),
            'id_metode_pembayaran' => (int) ($data['id_metode_pembayaran'] ?? 0),
            'jumlah_bayar' => $this->numbers->money($data['jumlah_bayar'] ?? 0),
            'amount_received' => $this->numbers->money($data['amount_received'] ?? 0),
            'jenis_pembayaran' => (string) ($data['jenis_pembayaran'] ?? ''),
            'catatan' => $data['catatan'] ?? null,
            'parent_attempt_id' => $parentAttemptId,
            'idempotency_key' => (string) ($data['idempotency_key'] ?? ''),
        ];

        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return Collection<int, Pembayaran>
     */
    private function priorAttempts(Pesanan $order): Collection
    {
        return Pembayaran::withTrashed()
            ->where('id_pesanan', $order->getKey())
            ->orderByDesc('attempt_no')
            ->orderByDesc('id_pembayaran')
            ->get();
    }

    private function lockOrder(int|string $orderId): Pesanan
    {
        return Pesanan::whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    private function lockAttempt(Pembayaran $attempt): Pembayaran
    {
        return Pembayaran::whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();
    }

    private function loadAttempt(Pembayaran $payment): Pembayaran
    {
        return $payment->load([
            'pesanan',
            'metodePembayaran',
            'user',
            'attemptEvents' => fn ($query) => $query
                ->orderBy('occurred_at')
                ->orderBy('id_attempt_event'),
        ]);
    }

    private function generatePaymentCode(): string
    {
        do {
            $code = 'PAY-'.$this->clock->now()->format('Ymd').'-'.Str::upper(Str::random(10));
        } while (Pembayaran::withTrashed()->where('kode_pembayaran', $code)->exists());

        return $code;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordAttemptEvent(
        Pembayaran $payment,
        string $action,
        ?string $statusSebelumnya,
        ?string $statusSelanjutnya,
        ?User $actor,
        ?string $reason,
        array $metadata = [],
    ): PaymentAttemptEvent {
        return PaymentAttemptEvent::create([
            'id_pembayaran' => $payment->getKey(),
            'id_pesanan' => $payment->id_pesanan,
            'action' => $action,
            'status_sebelumnya' => $statusSebelumnya,
            'status_selanjutnya' => $statusSelanjutnya,
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'system',
            'reason' => $reason,
            'metadata' => $metadata !== [] ? $metadata : null,
            'occurred_at' => $this->clock->nowForDatabase(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function syncReconciliation(Pesanan $order, array $metadata = []): PaymentReconciliation
    {
        $totalHarga = $this->numbers->money($order->total_harga);
        $totalApplied = $this->totalApplied($order);
        $piutang = $this->numbers->money(max(0.0, $totalHarga - $totalApplied));

        $status = match (true) {
            $totalApplied > $totalHarga => 'lebih',
            $piutang === 0.0 => 'seimbang',
            default => 'kurang',
        };

        return PaymentReconciliation::updateOrCreate(
            ['id_pesanan' => $order->getKey()],
            [
                'total_harga' => $totalHarga,
                'total_applied' => $totalApplied,
                'piutang' => $piutang,
                'status' => $status,
                'calculated_at' => $this->clock->nowForDatabase(),
                'metadata' => $metadata !== [] ? $metadata : null,
            ]
        );
    }

    private function normalizeReason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        return $reason;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Pembayaran $payment): array
    {
        return [
            'id_pembayaran' => $payment->getKey(),
            'kode_pembayaran' => $payment->kode_pembayaran,
            'id_percobaan' => $payment->id_percobaan,
            'parent_attempt_id' => $payment->parent_attempt_id,
            'attempt_no' => (int) $payment->attempt_no,
            'is_latest_attempt' => (bool) $payment->is_latest_attempt,
            'kode_metode' => $payment->kode_metode,
            'status_pembayaran' => (string) $payment->status_pembayaran,
            'amount_received' => $this->numbers->money($payment->amount_received),
            'amount_applied' => $this->numbers->money($payment->amount_applied),
            'change_amount' => $this->numbers->money($payment->change_amount),
            'expires_at' => $payment->expires_at?->toDateTimeString(),
            'expired_at' => $payment->expired_at?->toDateTimeString(),
            'verified_at' => $payment->verified_at?->toDateTimeString(),
            'verified_by' => $payment->verified_by,
            'rejected_at' => $payment->rejected_at?->toDateTimeString(),
            'rejected_by' => $payment->rejected_by,
            'rejection_reason' => $payment->rejection_reason,
            'reopened_at' => $payment->reopened_at?->toDateTimeString(),
            'reopened_by' => $payment->reopened_by,
            'reopen_reason' => $payment->reopen_reason,
            'reopen_count' => (int) $payment->reopen_count,
            'void_at' => $payment->void_at?->toDateTimeString(),
        ];
    }
}
