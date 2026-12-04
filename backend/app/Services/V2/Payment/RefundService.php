<?php

namespace App\Services\V2\Payment;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\PaymentAttemptEvent;
use App\Models\V2\PaymentReconciliation;
use App\Models\V2\Refund;
use App\Models\V2\RefundEvent;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Owns the V2 refund lifecycle. Refunds are a separate cash outflow; they are
 * never recorded as negative payments or operational expenses.
 */
class RefundService
{
    public const JENIS_PEMBAYARAN = 'pembayaran';
    public const JENIS_EXPIRED_FUNDS = 'expired_funds';

    public const STATUS_DIAJUKAN = 'diajukan';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_DITOLAK = 'ditolak';
    public const STATUS_DIBAYARKAN = 'dibayarkan';
    public const STATUS_VOID = 'void';

    /** @var list<string> */
    private const JENIS_REFUND = [
        self::JENIS_PEMBAYARAN,
        self::JENIS_EXPIRED_FUNDS,
    ];

    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAuditService $audit,
        private readonly BiAccessService $access,
    ) {
    }

    /**
     * Request a refund. 'pembayaran' is capped by successful, non-void
     * amount_applied; 'expired_funds' is exempt from that cap but must point
     * to an expired attempt (Owner decision Q-09.5).
     *
     * @param  array<string, mixed>  $data
     */
    public function request(array $data, User $actor): Refund
    {
        $this->access->allow($actor, 'bi.refunds.request');

        // Kontrak RBAC: Owner hanya mengelola (approve/reject/pay/void),
        // tidak boleh mengajukan refund. Guard ini tetap berlaku walaupun
        // database lama masih menyimpan grant `bi.refunds.request` untuk Owner.
        if ($actor->hasRole('owner')) {
            abort(403, 'Owner tidak dapat mengajukan refund.');
        }

        return DB::transaction(function () use ($data, $actor): Refund {
            $order = $this->lockOrderByCode((string) ($data['kode_pesanan'] ?? ''));

            $jenisRefund = (string) ($data['jenis_refund'] ?? self::JENIS_PEMBAYARAN);

            if (! in_array($jenisRefund, self::JENIS_REFUND, true)) {
                throw ValidationException::withMessages([
                    'jenis_refund' => 'Jenis refund tidak dikenal.',
                ]);
            }

            $nominal = $this->numbers->money($data['nominal'] ?? 0);

            if ($nominal <= 0.0) {
                throw ValidationException::withMessages([
                    'nominal' => 'Nominal refund harus lebih dari nol.',
                ]);
            }

            $alasan = $this->normalizeReason((string) ($data['alasan'] ?? ''), 'alasan');
            $metode = trim((string) ($data['metode'] ?? ''));

            if ($metode === '') {
                throw ValidationException::withMessages([
                    'metode' => 'Metode refund wajib diisi.',
                ]);
            }

            $attempt = null;

            if (! empty($data['id_pembayaran'])) {
                $attempt = Pembayaran::withTrashed()->find((int) $data['id_pembayaran']);

                if ($attempt === null || (int) $attempt->id_pesanan !== (int) $order->getKey()) {
                    throw ValidationException::withMessages([
                        'id_pembayaran' => 'Pembayaran harus berada pada pesanan yang sama.',
                    ]);
                }
            }

            // Once an Owner has verified expired funds, later requests are
            // capped by that verified amount instead of the indicative
            // amount_received recorded on the attempt.
            $verifiedAmount = $attempt === null
                ? null
                : $this->verifiedAmountForAttempt($attempt);
            $plafon = $this->capFor($order, $jenisRefund, $attempt, $verifiedAmount);

            if ($nominal > $plafon) {
                throw ValidationException::withMessages([
                    'nominal' => 'Nominal refund melebihi batas yang diperbolehkan.',
                ]);
            }

            $refund = Refund::create([
                'kode_refund' => $this->generateRefundCode(),
                'id_pesanan' => $order->getKey(),
                'id_pembayaran' => $attempt?->getKey(),
                'jenis_refund' => $jenisRefund,
                'nominal' => $nominal,
                'metode' => $metode,
                'status' => self::STATUS_DIAJUKAN,
                'alasan' => $alasan,
                'evidence_type' => $this->nullableString($data['evidence_type'] ?? null),
                'evidence_reference' => $this->nullableString($data['evidence_reference'] ?? null),
                'evidence_detail' => $this->nullableString($data['evidence_detail'] ?? null),
                'requested_by' => $actor->id,
            ]);

            $this->recordEvent(
                $refund,
                'requested',
                null,
                self::STATUS_DIAJUKAN,
                $actor,
                $alasan,
                [
                    'nominal' => $nominal,
                    'jenis_refund' => $jenisRefund,
                    'id_pembayaran' => $attempt?->getKey(),
                    'evidence_type' => $refund->evidence_type,
                    'evidence_reference' => $refund->evidence_reference,
                    'evidence_detail' => $refund->evidence_detail,
                ]
            );

            $this->audit->record(
                'refund',
                $refund->getKey(),
                'request',
                $actor,
                $alasan,
                [],
                $this->snapshot($refund)
            );

            return $this->loadRefund($refund);
        }, 3);
    }

    /**
     * Owner approval. Expired-funds refunds additionally require Owner
     * verification of the evidence and of the amount actually recovered.
     *
     * @param  array<string, mixed>  $verification
     */
    public function approve(Refund $refund, User $actor, array $verification = []): Refund
    {
        $this->assertApprover($actor);

        return DB::transaction(function () use ($refund, $actor, $verification): Refund {
            $refund = $this->lockRefund($refund);
            $order = $this->lockOrder((int) $refund->id_pesanan);

            if ($refund->status !== self::STATUS_DIAJUKAN) {
                throw new ConflictHttpException('Hanya refund diajukan yang dapat disetujui.');
            }

            $isExpiredFunds = (string) $refund->jenis_refund === self::JENIS_EXPIRED_FUNDS;
            $verifiedAmount = null;
            $evidenceConfirmation = $verification['evidence_confirmation'] ?? null;

            if ($isExpiredFunds) {
                $verifiedAmount = $this->numbers->money($verification['verified_amount'] ?? 0);

                if ($verifiedAmount <= 0.0) {
                    throw ValidationException::withMessages([
                        'verified_amount' => 'Nominal terverifikasi harus lebih dari nol.',
                    ]);
                }

                if (
                    $refund->evidence_type === null
                    || $refund->evidence_reference === null
                    || $refund->evidence_detail === null
                ) {
                    throw ValidationException::withMessages([
                        'evidence_reference' => 'Bukti dana kedaluwarsa wajib diverifikasi Owner.',
                    ]);
                }

                if ($this->numbers->money($refund->nominal) > $verifiedAmount) {
                    throw ValidationException::withMessages([
                        'verified_amount' => 'Nominal refund melebihi nominal yang terverifikasi.',
                    ]);
                }

                $attempt = $refund->id_pembayaran !== null
                    ? Pembayaran::withTrashed()->find((int) $refund->id_pembayaran)
                    : null;
                $plafon = $this->capFor(
                    $order,
                    self::JENIS_EXPIRED_FUNDS,
                    $attempt,
                    $verifiedAmount,
                    (int) $refund->getKey()
                );

                if ($this->numbers->money($refund->nominal) > $plafon) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Nominal refund melebihi batas yang diperbolehkan.',
                    ]);
                }
            }

            $before = $this->snapshot($refund);

            $refund->status = self::STATUS_DISETUJUI;
            $refund->approved_at = $this->clock->nowForDatabase();
            $refund->approved_by = $actor->id;

            if ($isExpiredFunds) {
                $refund->verified_amount = $verifiedAmount;
                $refund->verified_at = $this->clock->nowForDatabase();
                $refund->verified_by = $actor->id;
            }

            $refund->save();

            $metadata = [
                'approved_at' => $refund->approved_at?->toDateTimeString(),
                'verified_amount' => $verifiedAmount,
                'verified_at' => $refund->verified_at?->toDateTimeString(),
                'verified_by' => $refund->verified_by,
                'evidence_type' => $refund->evidence_type,
                'evidence_reference' => $refund->evidence_reference,
                'evidence_detail' => $refund->evidence_detail,
                'evidence_confirmation' => $evidenceConfirmation,
            ];

            $this->recordEvent(
                $refund,
                'approved',
                self::STATUS_DIAJUKAN,
                self::STATUS_DISETUJUI,
                $actor,
                null,
                $metadata
            );

            $this->audit->record(
                'refund',
                $refund->getKey(),
                'approve',
                $actor,
                $isExpiredFunds
                    ? 'Verifikasi bukti dana kedaluwarsa: '.$refund->evidence_reference
                    : null,
                $before,
                $this->snapshot($refund)
            );

            app(\App\Services\V2\Finance\FinanceRefundService::class)->syncApproved($refund, $actor);

            return $this->loadRefund($refund);
        }, 3);
    }

    public function reject(Refund $refund, User $actor, string $reason): Refund
    {
        $this->assertApprover($actor);
        $reason = $this->normalizeReason($reason, 'reason');

        return DB::transaction(function () use ($refund, $actor, $reason): Refund {
            $refund = $this->lockRefund($refund);
            $this->lockOrder((int) $refund->id_pesanan);

            if (! in_array($refund->status, [self::STATUS_DIAJUKAN, self::STATUS_DISETUJUI], true)) {
                throw new ConflictHttpException('Refund ini tidak dapat ditolak.');
            }

            $before = $this->snapshot($refund);
            $statusSebelumnya = (string) $refund->status;

            $refund->status = self::STATUS_DITOLAK;
            $refund->rejected_at = $this->clock->nowForDatabase();
            $refund->rejected_by = $actor->id;
            $refund->save();

            $this->recordEvent(
                $refund,
                'rejected',
                $statusSebelumnya,
                self::STATUS_DITOLAK,
                $actor,
                $reason
            );

            $this->audit->record(
                'refund',
                $refund->getKey(),
                'reject',
                $actor,
                $reason,
                $before,
                $this->snapshot($refund)
            );

            app(\App\Services\V2\Finance\FinanceRefundService::class)->syncApproved($refund, $actor);

            return $this->loadRefund($refund);
        }, 3);
    }

    /**
     * Actual cash outflow. paid_at is mandatory here: only paid refunds are
     * counted in F-11/R-02 and deducted from F-12.
     */
    public function pay(Refund $refund, User $actor, string $referenceNumber, ?int $cashAccountId = null, ?string $idempotencyKey = null): Refund
    {
        $this->assertApprover($actor);
        $referenceNumber = trim($referenceNumber);

        if ($referenceNumber === '') {
            throw ValidationException::withMessages([
                'reference_number' => 'Nomor referensi pembayaran refund wajib diisi.',
            ]);
        }
        if ($cashAccountId === null || $cashAccountId <= 0) {
            throw ValidationException::withMessages([
                'cash_account_id' => 'Akun kas sumber refund wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($refund, $actor, $referenceNumber, $cashAccountId, $idempotencyKey): Refund {
            $refund = $this->lockRefund($refund);

            if ($refund->status !== self::STATUS_DISETUJUI) {
                throw new ConflictHttpException('Hanya refund disetujui yang dapat dibayarkan.');
            }

            if ((string) $refund->jenis_refund === self::JENIS_EXPIRED_FUNDS) {
                if (
                    $refund->verified_at === null
                    || $refund->verified_by === null
                    || $refund->verified_amount === null
                    || $refund->evidence_type === null
                    || $refund->evidence_reference === null
                    || $refund->evidence_detail === null
                ) {
                    throw ValidationException::withMessages([
                        'verified_amount' => 'Refund dana kedaluwarsa wajib diverifikasi Owner sebelum dibayarkan.',
                    ]);
                }

                if ($this->numbers->money($refund->nominal) > $this->numbers->money($refund->verified_amount)) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Nominal refund melebihi nominal yang terverifikasi.',
                    ]);
                }
            }

            $cashAccount = \App\Models\V2\CashAccount::query()->whereKey($cashAccountId)->lockForUpdate()->first();
            if (! $cashAccount) {
                throw ValidationException::withMessages(['cash_account_id' => 'Akun kas sumber tidak ditemukan.']);
            }
            if (! $cashAccount->is_active) {
                throw ValidationException::withMessages(['cash_account_id' => 'Akun kas sumber tidak aktif.']);
            }

            $before = $this->snapshot($refund);

            $refund->status = self::STATUS_DIBAYARKAN;
            $refund->paid_at = $this->clock->nowForDatabase();
            $refund->paid_by = $actor->id;
            $refund->reference_number = $referenceNumber;
            $refund->save();

            $cashOutKey = $idempotencyKey ?: ('refund_cash_out:refund:' . $refund->id_refund);
            $cashOut = app(\App\Services\V2\Finance\CashLedgerService::class)->post([
                'cash_account_id' => $cashAccount->id_cash_account,
                'direction' => 'out',
                'entry_type' => 'external_out',
                'source_type' => 'refund_payment',
                'source_id' => $refund->id_refund,
                'source_ref' => $refund->kode_refund,
                'amount' => $this->numbers->money($refund->nominal),
                'occurred_at' => $refund->paid_at,
                'idempotency_key' => $cashOutKey,
                'description' => 'Pembayaran refund ' . $refund->kode_refund,
                'metadata' => ['id_refund' => $refund->id_refund, 'reference_number' => $referenceNumber],
                'reason' => 'Refund dibayarkan',
            ], $actor);

            $this->recordEvent(
                $refund,
                'paid',
                self::STATUS_DISETUJUI,
                self::STATUS_DIBAYARKAN,
                $actor,
                null,
                [
                    'reference_number' => $referenceNumber,
                    'paid_at' => $refund->paid_at?->toDateTimeString(),
                    'paid_by' => $actor->id,
                    'evidence_reference' => $refund->evidence_reference,
                    'verified_amount' => $refund->verified_amount === null
                        ? null
                        : $this->numbers->money($refund->verified_amount),
                    'verified_by' => $refund->verified_by,
                ]
            );

            $this->audit->record(
                'refund',
                $refund->getKey(),
                'pay',
                $actor,
                null,
                $before,
                $this->snapshot($refund)
            );

            if ($refund->id_pembayaran !== null) {
                $attempt = Pembayaran::withTrashed()->find($refund->id_pembayaran);

                if ($attempt !== null) {
                    PaymentAttemptEvent::create([
                        'id_pembayaran' => $attempt->getKey(),
                        'id_pesanan' => $attempt->id_pesanan,
                        'action' => 'refunded',
                        'status_sebelumnya' => (string) $attempt->status_pembayaran,
                        'status_selanjutnya' => (string) $attempt->status_pembayaran,
                        'actor_id' => $actor->id,
                        'actor_name' => $actor->name ?? 'system',
                        'reason' => 'Refund dibayarkan: '.$refund->kode_refund,
                        'metadata' => [
                            'id_refund' => $refund->getKey(),
                            'kode_refund' => $refund->kode_refund,
                            'nominal' => $this->numbers->money($refund->nominal),
                            'jenis_refund' => (string) $refund->jenis_refund,
                        ],
                        'occurred_at' => $this->clock->nowForDatabase(),
                    ]);
                }
            }

            $this->syncRefundMetadata($refund);

            app(\App\Services\V2\Finance\FinanceRefundService::class)->markPaid($refund, $actor, $cashOut);

            return $this->loadRefund($refund);
        }, 3);
    }

    public function void(Refund $refund, User $actor, string $reason): Refund
    {
        $this->assertApprover($actor);
        $reason = $this->normalizeReason($reason, 'reason');

        return DB::transaction(function () use ($refund, $actor, $reason): Refund {
            $refund = $this->lockRefund($refund);
            $order = $this->lockOrder((int) $refund->id_pesanan);

            if (! in_array(
                $refund->status,
                [self::STATUS_DIAJUKAN, self::STATUS_DISETUJUI, self::STATUS_DIBAYARKAN],
                true
            )) {
                throw new ConflictHttpException('Refund ini tidak dapat di-void.');
            }

            $wasDibayarkan = $refund->status === self::STATUS_DIBAYARKAN;
            $before = $this->snapshot($refund);
            $statusSebelumnya = (string) $refund->status;

            $refund->status = self::STATUS_VOID;
            $refund->void_at = $this->clock->nowForDatabase();
            $refund->void_by = $actor->id;
            $refund->void_reason = $reason;
            $refund->save();

            $this->recordEvent(
                $refund,
                'voided',
                $statusSebelumnya,
                self::STATUS_VOID,
                $actor,
                $reason
            );

            $this->audit->record(
                'refund',
                $refund->getKey(),
                'void',
                $actor,
                $reason,
                $before,
                $this->snapshot($refund)
            );

            $this->syncRefundMetadata($refund);

            // Void refund yang sudah dibayar: batalkan mutasi kas sumber
            // (append-only void, tidak menghapus, tidak membuat kas/jurnal
            // fiktif) dan hapus pengakuan refund; total kas + pendapatan
            // konsisten. `ditolak`/`void` tidak mengurangi cap.
            if ($wasDibayarkan) {
                app(\App\Services\V2\Finance\CashLedgerService::class)
                    ->voidSource('refund_payment', (int) $refund->getKey(), $actor, $reason);
            }

            app(\App\Services\V2\Finance\FinanceRefundService::class)->syncApproved($refund, $actor);

            return $this->loadRefund($refund);
        }, 3);
    }

    private function capFor(
        Pesanan $order,
        string $jenisRefund,
        ?Pembayaran $attempt,
        ?float $verifiedAmount = null,
        ?int $excludeRefundId = null,
    ): float {
        $refundQuery = Refund::query()
            ->where('id_pesanan', $order->getKey())
            ->whereNotIn('status', [self::STATUS_DITOLAK, self::STATUS_VOID])
            ->when(
                $excludeRefundId !== null,
                fn ($query) => $query->whereKeyNot($excludeRefundId)
            );

        // Guard the order-wide cap (QD-10) even when a refund is tied to one
        // attempt, so several attempt-linked refunds cannot exceed the total.
        $sudahDirefundOrder = $this->numbers->money((float) (clone $refundQuery)->sum('nominal'));

        if ($jenisRefund === self::JENIS_PEMBAYARAN) {
            if ($attempt !== null) {
                // Dasar HANYA amount_applied, pembayaran berhasil & non-void &
                // tidak terhapus. Bukan jumlah_bayar/total_terbayar.
                $dasar = $attempt->status_pembayaran === 'berhasil'
                    && $attempt->void_at === null
                    && $attempt->deleted_at === null
                    ? $this->numbers->money($attempt->amount_applied)
                    : 0.0;
            } else {
                $dasar = $this->numbers->money((float) Pembayaran::query()
                    ->where('id_pesanan', $order->getKey())
                    ->where('status_pembayaran', 'berhasil')
                    ->whereNull('void_at')
                    ->whereNull('deleted_at')
                    ->sum('amount_applied'));
            }

            return $this->numbers->money(max(0.0, $dasar - $sudahDirefundOrder));
        }

        if ($attempt !== null) {
            $sudahDirefundAttempt = $this->numbers->money((float) (clone $refundQuery)
                ->where('id_pembayaran', $attempt->getKey())
                ->sum('nominal'));
        } else {
            $sudahDirefundAttempt = 0.0;
        }

        if ($attempt === null) {
            throw ValidationException::withMessages([
                'id_pembayaran' => 'Refund dana kedaluwarsa wajib menautkan percobaan pembayaran.',
            ]);
        }

        if (! $this->isExpiredAttempt($attempt)) {
            throw ValidationException::withMessages([
                'id_pembayaran' => 'Percobaan yang ditautkan bukan percobaan kedaluwarsa.',
            ]);
        }

        // Exempt from the amount_applied cap. Before Owner verification the
        // amount_received is indicative only; afterwards the verified amount
        // is the binding cap.
        $dasar = $verifiedAmount !== null
            ? $this->numbers->money($verifiedAmount)
            : $this->numbers->money($attempt->amount_received);

        return $this->numbers->money(max(0.0, $dasar - $sudahDirefundAttempt));
    }

    private function verifiedAmountForAttempt(Pembayaran $attempt): ?float
    {
        $verified = Refund::query()
            ->where('id_pembayaran', $attempt->getKey())
            ->whereNotIn('status', [self::STATUS_DITOLAK, self::STATUS_VOID])
            ->whereNotNull('verified_amount')
            ->orderByDesc('verified_at')
            ->value('verified_amount');

        return $verified === null ? null : $this->numbers->money($verified);
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function isExpiredAttempt(Pembayaran $attempt): bool
    {
        if ((string) $attempt->status_pembayaran === 'berhasil') {
            return false;
        }

        return (string) $attempt->status_pembayaran === 'kedaluwarsa' || $attempt->expired_at !== null;
    }

    private function assertApprover(User $actor): void
    {
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.refunds.approve');
    }

    private function lockOrderByCode(string $kodePesanan): Pesanan
    {
        $order = Pesanan::where('kode_pesanan', $kodePesanan)->lockForUpdate()->first();
        if ($order === null) {
            throw ValidationException::withMessages(['kode_pesanan' => 'Nomor nota tidak ditemukan.']);
        }
        return $order;
    }

    private function lockOrder(int|string $orderId): Pesanan
    {
        return Pesanan::whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    private function lockRefund(Refund $refund): Refund
    {
        return Refund::whereKey($refund->getKey())->lockForUpdate()->firstOrFail();
    }

    private function loadRefund(Refund $refund): Refund
    {
        return $refund->load([
            'pesanan',
            'pembayaran',
            'events' => fn ($query) => $query
                ->orderBy('occurred_at')
                ->orderBy('id_refund_event'),
        ]);
    }

    private function generateRefundCode(): string
    {
        do {
            $code = 'RF-'.$this->clock->now()->format('Ymd').'-'.Str::upper(Str::random(10));
        } while (Refund::where('kode_refund', $code)->exists());

        return $code;
    }

    private function normalizeReason(string $reason, string $field): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([$field => 'Alasan wajib diisi.']);
        }

        return $reason;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordEvent(
        Refund $refund,
        string $action,
        ?string $statusSebelumnya,
        ?string $statusSelanjutnya,
        User $actor,
        ?string $reason,
        array $metadata = [],
    ): RefundEvent {
        return RefundEvent::create([
            'id_refund' => $refund->getKey(),
            'action' => $action,
            'status_sebelumnya' => $statusSebelumnya,
            'status_selanjutnya' => $statusSelanjutnya,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name ?? 'system',
            'reason' => $reason,
            'metadata' => $metadata !== [] ? $metadata : null,
            'occurred_at' => $this->clock->nowForDatabase(),
        ]);
    }

    /**
     * Read-only sisa plafon refund. Tidak membuat refund; tidak mengubah data.
     * Dasar `amount_applied`, status aktif `diajukan/disetujui/dibayarkan`
     * mengurangi; `ditolak/void` tidak.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function remaining(array $data): array
    {
        $kodePesanan = Str::upper(trim((string) ($data['kode_pesanan'] ?? '')));
        $jenisRefund = (string) ($data['jenis_refund'] ?? self::JENIS_PEMBAYARAN);

        if (! in_array($jenisRefund, self::JENIS_REFUND, true)) {
            throw ValidationException::withMessages(['jenis_refund' => 'Jenis refund tidak dikenal.']);
        }

        $order = Pesanan::where('kode_pesanan', $kodePesanan)->first();
        if ($order === null) {
            throw ValidationException::withMessages(['kode_pesanan' => 'Nomor nota tidak ditemukan.']);
        }

        $attempt = null;
        if (! empty($data['id_pembayaran'])) {
            $attempt = Pembayaran::withTrashed()->find((int) $data['id_pembayaran']);
            if ($attempt === null || (int) $attempt->id_pesanan !== (int) $order->getKey()) {
                throw ValidationException::withMessages(['id_pembayaran' => 'Pembayaran harus berada pada pesanan yang sama.']);
            }
        }

        $verifiedAmount = $attempt === null ? null : $this->verifiedAmountForAttempt($attempt);
        $sisa = $this->capFor($order, $jenisRefund, $attempt, $verifiedAmount, null);

        $activeQuery = Refund::query()
            ->where('id_pesanan', $order->getKey())
            ->whereNotIn('status', [self::STATUS_DITOLAK, self::STATUS_VOID]);
        $totalRefundAktif = $this->numbers->money((float) (clone $activeQuery)->sum('nominal'));

        // Dasar pembayaran untuk penampilan. HANYA amount_applied.
        if ($jenisRefund === self::JENIS_PEMBAYARAN) {
            if ($attempt !== null) {
                $totalPembayaranApplied = $attempt->status_pembayaran === 'berhasil'
                    && $attempt->void_at === null
                    && $attempt->deleted_at === null
                    ? $this->numbers->money($attempt->amount_applied)
                    : 0.0;
            } else {
                $totalPembayaranApplied = $this->numbers->money((float) Pembayaran::query()
                    ->where('id_pesanan', $order->getKey())
                    ->where('status_pembayaran', 'berhasil')
                    ->whereNull('void_at')
                    ->whereNull('deleted_at')
                    ->sum('amount_applied'));
            }
        } else {
            $totalPembayaranApplied = $attempt !== null ? $this->numbers->money($attempt->amount_received) : 0.0;
        }

        $refundAktif = (clone $activeQuery)
            ->orderByDesc('created_at')
            ->orderByDesc('id_refund')
            ->get()
            ->map(fn (Refund $refund): array => [
                'id_refund' => $refund->getKey(),
                'kode_refund' => $refund->kode_refund,
                'id_pesanan' => $refund->id_pesanan,
                'id_pembayaran' => $refund->id_pembayaran,
                'jenis_refund' => (string) $refund->jenis_refund,
                'nominal' => $this->numbers->money($refund->nominal),
                'metode' => (string) $refund->metode,
                'status' => (string) $refund->status,
                'alasan' => (string) $refund->alasan,
                'requested_by' => $refund->requested_by,
                'approved_by' => $refund->approved_by,
                'approved_at' => $refund->approved_at?->toDateTimeString(),
                'paid_at' => $refund->paid_at?->toDateTimeString(),
                'created_at' => $refund->created_at?->toDateTimeString(),
            ])
            ->all();

        return [
            'kode_pesanan' => $order->kode_pesanan,
            'id_pesanan' => $order->getKey(),
            'jenis_refund' => $jenisRefund,
            'id_pembayaran' => $attempt?->getKey(),
            'total_pembayaran_applied' => $totalPembayaranApplied,
            'total_refund_aktif' => $totalRefundAktif,
            'sisa_nominal_refund' => $sisa,
            'refund_aktif' => $refundAktif,
            // Sumber kebenaran batas: `capFor`, bukan total_terbayar.
            'dasar' => $totalPembayaranApplied,
            'sudah_direfund' => $totalRefundAktif,
        ];
    }

    private function syncRefundMetadata(Refund $refund): void
    {
        $reconciliation = PaymentReconciliation::where('id_pesanan', $refund->id_pesanan)->first();

        if ($reconciliation === null) {
            return;
        }

        $totalRefundDibayarkan = $this->numbers->money((float) Refund::query()
            ->where('id_pesanan', $refund->id_pesanan)
            ->where('status', self::STATUS_DIBAYARKAN)
            ->whereNull('void_at')
            ->sum('nominal'));

        $metadata = $reconciliation->metadata ?? [];
        $metadata['total_refund_dibayarkan'] = $totalRefundDibayarkan;
        $metadata['last_refund'] = [
            'id_refund' => $refund->getKey(),
            'kode_refund' => $refund->kode_refund,
            'nominal' => $this->numbers->money($refund->nominal),
            'status' => (string) $refund->status,
        ];

        $reconciliation->metadata = $metadata;
        $reconciliation->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Refund $refund): array
    {
        return [
            'id_refund' => $refund->getKey(),
            'kode_refund' => $refund->kode_refund,
            'id_pesanan' => $refund->id_pesanan,
            'id_pembayaran' => $refund->id_pembayaran,
            'jenis_refund' => (string) $refund->jenis_refund,
            'nominal' => $this->numbers->money($refund->nominal),
            'metode' => (string) $refund->metode,
            'status' => (string) $refund->status,
            'alasan' => (string) $refund->alasan,
            'evidence_type' => $refund->evidence_type,
            'evidence_reference' => $refund->evidence_reference,
            'evidence_detail' => $refund->evidence_detail,
            'verified_amount' => $refund->verified_amount === null
                ? null
                : $this->numbers->money($refund->verified_amount),
            'verified_at' => $refund->verified_at?->toDateTimeString(),
            'verified_by' => $refund->verified_by,
            'reference_number' => $refund->reference_number,
            'approved_at' => $refund->approved_at?->toDateTimeString(),
            'rejected_at' => $refund->rejected_at?->toDateTimeString(),
            'paid_at' => $refund->paid_at?->toDateTimeString(),
            'void_at' => $refund->void_at?->toDateTimeString(),
        ];
    }
}
