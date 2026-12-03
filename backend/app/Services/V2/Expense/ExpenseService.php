<?php

namespace App\Services\V2\Expense;

use App\Models\AntarJemput;
use App\Models\Pengeluaran;
use App\Models\User;
use App\Models\V2\ExpenseCategory;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Expense rules follow Q-12/Q-12.5: expense status is independent from the
 * source transaction, actual amounts are mandatory, duplicates are rejected,
 * and an incurred non-refundable cost is never cancelled automatically.
 */
final class ExpenseService
{
    public const SOURCE_TYPE_TASK = 'antar_jemput';

    public const SOURCE_COMPONENT_TASK_COST = 'biaya_aktual';

    private const STATUS_BERLAKU = 'berlaku';

    private const STATUS_DIBATALKAN = 'dibatalkan';

    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAccessService $access,
        private readonly BiAuditService $audit,
    ) {
    }

    /**
     * Manual expenses are restricted to owner/admin holding both the V2
     * expense-create permission and finance.manage (Q-12.5 detail 1).
     *
     * @param  array<string, mixed>  $data
     */
    public function createManual(array $data, User $actor): Pengeluaran
    {
        $this->assertFinanceOwnerOrAdmin($actor);
        $this->access->allow($actor, 'bi.expenses.create');

        $category = ExpenseCategory::query()
            ->whereKey($data['kategori_id'] ?? null)
            ->where('aktif', true)
            ->first();

        throw_if(! ($category instanceof ExpenseCategory), ValidationException::withMessages([
            'kategori_id' => 'Kategori pengeluaran aktif tidak ditemukan.',
        ]));

        $amount = $this->actualAmount($data['jumlah'] ?? null);
        $incurred = (bool) ($data['biaya_benar_dikeluarkan'] ?? false);
        $nonRefundable = (bool) ($data['tidak_dapat_dikembalikan'] ?? false);
        $proof = $this->nullableString($data['bukti_biaya'] ?? null);

        $this->assertIncurredFlags($incurred, $nonRefundable, $proof);

        $date = $this->resolveDate($data['tanggal'] ?? null);
        $description = $this->nullableString($data['deskripsi'] ?? null);
        $sourceType = $this->nullableString($data['source_type'] ?? null);
        $sourceId = isset($data['source_id']) ? (int) $data['source_id'] : null;
        $sourceComponent = $this->nullableString($data['source_component'] ?? null);
        $override = (bool) ($data['override_duplicate'] ?? false);
        $overrideReason = $this->nullableString($data['override_reason'] ?? null);

        if ($override) {
            abort_unless($actor->hasRole('owner'), 403, 'Pengabaian duplikat hanya untuk Owner.');
            $this->access->allow($actor, 'bi.expenses.manage');

            throw_if($overrideReason === null, ValidationException::withMessages([
                'override_reason' => 'Alasan pengabaian duplikat wajib dicatat.',
            ]));
        }

        $duplicateKey = $this->manualDuplicateKey(
            $sourceType,
            $sourceId,
            $sourceComponent,
            $category,
            $amount,
            $date,
            $description
        );

        if ($override) {
            $duplicateKey .= ':override:'.Str::uuid();
        }

        return DB::transaction(function () use (
            $actor,
            $category,
            $amount,
            $incurred,
            $nonRefundable,
            $proof,
            $date,
            $description,
            $sourceType,
            $sourceId,
            $sourceComponent,
            $duplicateKey,
            $override,
            $overrideReason
        ): Pengeluaran {
            try {
                $expense = Pengeluaran::create([
                    'kode_pengeluaran' => $this->generateCode(),
                    'kategori' => $category->nama_kategori,
                    'deskripsi' => $description,
                    'jumlah' => $amount,
                    'tanggal' => $date,
                    'id_user' => $actor->id,
                    'kategori_id' => $category->getKey(),
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'source_component' => $sourceComponent,
                    'is_automatic' => false,
                    'status_pengeluaran' => self::STATUS_BERLAKU,
                    'payment_status' => 'unpaid',
                    'paid_amount' => 0,
                    'biaya_benar_dikeluarkan' => $incurred,
                    'tidak_dapat_dikembalikan' => $nonRefundable,
                    'bukti_biaya' => $proof,
                    'duplicate_key' => $duplicateKey,
                ]);
            } catch (QueryException $exception) {
                if (! $this->isDuplicateKeyViolation($exception)) {
                    throw $exception;
                }

                throw new ConflictHttpException(
                    'Pengeluaran dengan sumber, kategori, nominal, tanggal, dan keterangan yang sama sudah dicatat.'
                );
            }

            $this->writeStatusHistory(
                $expense,
                null,
                self::STATUS_BERLAKU,
                $incurred,
                $nonRefundable,
                $proof,
                'Pengeluaran manual dicatat.',
                $actor,
            );

            $this->audit->record(
                'pengeluaran',
                $expense->getKey(),
                'expense_manual_created',
                $actor,
                $description,
                [],
                $this->snapshot($expense),
            );

            if ($override) {
                $this->audit->record(
                    'pengeluaran',
                    $expense->getKey(),
                    'expense_duplicate_override',
                    $actor,
                    $overrideReason,
                    [],
                    [
                        'duplicate_key' => $duplicateKey,
                        'override_reason' => $overrideReason,
                        'overridden_at' => $this->clock->nowForDatabase(),
                    ],
                );
            }

            return $expense->load(['user', 'kategoriBi']);
        });
    }

    /**
     * Called when a pickup/delivery task reaches "selesai". A duplicate source
     * is rejected silently (the unique duplicate_key is the final guard).
     */
    public function createAutomaticForTask(AntarJemput $task): ?Pengeluaran
    {
        $amount = $this->actualAmountOrNull($task->biaya_aktual);

        if ($amount === null) {
            return null;
        }

        $duplicateKey = $this->taskDuplicateKey($task);

        return DB::transaction(function () use ($task, $amount, $duplicateKey): ?Pengeluaran {
            $duplicate = Pengeluaran::withTrashed()
                ->where('duplicate_key', $duplicateKey)
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                return null;
            }

            $category = $this->resolveAutomaticCategory();
            $date = $this->resolveDate(
                $task->tanggal_selesai?->toDateTimeString() ?? $this->clock->nowForDatabase()
            );
            $courier = $task->relationLoaded('kurir') ? $task->getRelation('kurir') : $task->kurir;

            $expense = Pengeluaran::create([
                'kode_pengeluaran' => $this->generateCode(),
                'kategori' => $category?->nama_kategori ?? 'Biaya Operasional Penjemputan/Pengantaran',
                'deskripsi' => sprintf(
                    'Biaya aktual tugas %s #%d%s',
                    $task->jenis_antar_jemput,
                    $task->getKey(),
                    $task->landing_reference ? ' ('.$task->landing_reference.')' : '',
                ),
                'jumlah' => $amount,
                'tanggal' => $date,
                'id_user' => $courier?->getKey(),
                'kategori_id' => $category?->getKey(),
                'source_type' => self::SOURCE_TYPE_TASK,
                'source_id' => $task->getKey(),
                'source_component' => self::SOURCE_COMPONENT_TASK_COST,
                'is_automatic' => true,
                'status_pengeluaran' => self::STATUS_BERLAKU,
                'payment_status' => 'unpaid',
                'paid_amount' => 0,
                'biaya_benar_dikeluarkan' => false,
                'tidak_dapat_dikembalikan' => false,
                'bukti_biaya' => null,
                'duplicate_key' => $duplicateKey,
            ]);

            $this->writeStatusHistory(
                $expense,
                null,
                self::STATUS_BERLAKU,
                false,
                false,
                null,
                'Pengeluaran otomatis dari penyelesaian tugas antar-jemput.',
                null,
            );

            $this->audit->record(
                'pengeluaran',
                $expense->getKey(),
                'expense_automatic_created',
                null,
                $category === null ? 'Kategori master belum tersedia; kategori deskriptif dipakai.' : null,
                [],
                $this->snapshot($expense),
            );

            return $expense->load(['user', 'kategoriBi']);
        });
    }

    /**
     * Expense status is deliberately independent from the source status.
     * Cancellation is only possible while the cost has not been incurred.
     *
     * @param  array<string, mixed>  $data
     */
    public function changeStatus(Pengeluaran $expense, string $status, array $data, User $actor): Pengeluaran
    {
        $this->access->allow($actor, 'bi.expenses.manage');

        abort_unless(
            in_array($status, [self::STATUS_BERLAKU, self::STATUS_DIBATALKAN], true),
            422,
            'Status pengeluaran tidak valid.',
        );

        abort_if($expense->void_at !== null, 422, 'Pengeluaran sudah di-void.');
        abort_if($expense->trashed(), 422, 'Pengeluaran sudah dihapus.');

        $before = $this->snapshot($expense);

        $requestedIncurred = array_key_exists('biaya_benar_dikeluarkan', $data)
            ? (bool) $data['biaya_benar_dikeluarkan']
            : null;
        $requestedNonRefundable = array_key_exists('tidak_dapat_dikembalikan', $data)
            ? (bool) $data['tidak_dapat_dikembalikan']
            : null;

        // Flags already set to true are sticky here. Clearing them is an
        // audited Owner correction, not a status update (UAT F-05/F-06).
        abort_if(
            $requestedIncurred === false && (bool) $expense->biaya_benar_dikeluarkan,
            422,
            'Biaya yang sudah benar dikeluarkan tidak dapat dihapus lewat status; gunakan endpoint koreksi Owner /correct.'
        );
        abort_if(
            $requestedNonRefundable === false && (bool) $expense->tidak_dapat_dikembalikan,
            422,
            'Penanda tidak dapat dikembalikan tidak dapat dihapus lewat status; gunakan endpoint koreksi Owner /correct.'
        );

        $incurred = (bool) $expense->biaya_benar_dikeluarkan || $requestedIncurred === true;
        $nonRefundable = (bool) $expense->tidak_dapat_dikembalikan || $requestedNonRefundable === true;
        $proof = $this->nullableString($data['bukti_biaya'] ?? $expense->bukti_biaya);
        $reason = $this->nullableString($data['reason'] ?? $data['alasan'] ?? null);

        if ($incurred) {
            // Q-12.5: only owner/admin with finance.manage may declare that a
            // cost was really incurred, and only with recorded proof.
            $this->assertFinanceOwnerOrAdmin($actor);
            $this->access->allow($actor, 'finance.manage');

            abort_if(
                $proof === null || $proof === '',
                422,
                'Bukti biaya wajib dicatat sebelum biaya dinyatakan benar dikeluarkan.',
            );
        }

        $this->assertIncurredFlags($incurred, $nonRefundable, $proof);

        abort_if(
            $status === self::STATUS_DIBATALKAN && $expense->biaya_benar_dikeluarkan,
            422,
            'Biaya yang sudah benar dikeluarkan tidak dapat dibatalkan.',
        );

        abort_if(
            $status === self::STATUS_DIBATALKAN && $incurred,
            422,
            'Tandai biaya sebagai benar dikeluarkan hanya jika biaya tetap berlaku.',
        );

        if ($status === self::STATUS_DIBATALKAN) {
            abort_if(
                $reason === null || $reason === '',
                422,
                'Alasan pembatalan wajib dicatat.',
            );
        }

        if ($status === self::STATUS_BERLAKU && $expense->tidak_dapat_dikembalikan && ! $incurred) {
            abort_if(
                ! $expense->biaya_benar_dikeluarkan,
                422,
                'Penanda tidak dapat dikembalikan hanya berlaku untuk biaya yang benar dikeluarkan.',
            );
        }

        return DB::transaction(function () use (
            $expense,
            $status,
            $incurred,
            $nonRefundable,
            $proof,
            $reason,
            $actor,
            $before,
        ): Pengeluaran {
            $expense->update([
                'status_pengeluaran' => $status,
                'biaya_benar_dikeluarkan' => $incurred,
                'tidak_dapat_dikembalikan' => $nonRefundable,
                'bukti_biaya' => $proof,
                'status_changed_at' => $this->clock->nowForDatabase(),
                'status_changed_by' => $actor->id,
                'status_reason' => $reason,
            ]);

            $this->writeStatusHistory(
                $expense,
                $before['status_pengeluaran'],
                $status,
                $incurred,
                $nonRefundable,
                $proof,
                $reason,
                $actor,
            );

            $this->audit->record(
                'pengeluaran',
                $expense->getKey(),
                $status === self::STATUS_DIBATALKAN ? 'expense_cancelled' : 'expense_status_changed',
                $actor,
                $reason,
                $before,
                $this->snapshot($expense),
            );

            return $expense->load(['user', 'kategoriBi']);
        });
    }

    /**
     * Owner-only correction of status and flags. Unlike a status update this
     * can clear previously true flags, but it always records reason, proof,
     * actor and time in both the status history and the audit trail.
     *
     * @param  array<string, mixed>  $data
     */
    public function correct(Pengeluaran $expense, array $data, User $actor): Pengeluaran
    {
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.expenses.manage');

        abort_if($expense->void_at !== null, 422, 'Pengeluaran sudah di-void.');
        abort_if($expense->trashed(), 422, 'Pengeluaran sudah dihapus.');

        $status = (string) ($data['status'] ?? self::STATUS_BERLAKU);

        abort_unless(
            in_array($status, [self::STATUS_BERLAKU, self::STATUS_DIBATALKAN], true),
            422,
            'Status pengeluaran tidak valid.'
        );

        $incurred = (bool) ($data['biaya_benar_dikeluarkan'] ?? false);
        $nonRefundable = (bool) ($data['tidak_dapat_dikembalikan'] ?? false);
        $proof = $this->nullableString($data['bukti_biaya'] ?? null);
        $reason = $this->nullableString($data['reason'] ?? $data['alasan'] ?? null);

        abort_if($reason === null, 422, 'Alasan koreksi wajib dicatat.');
        abort_if($proof === null, 422, 'Bukti biaya wajib dicatat untuk koreksi.');
        abort_if(
            $status === self::STATUS_DIBATALKAN && $incurred,
            422,
            'Biaya yang benar dikeluarkan tidak dapat dibatalkan.'
        );
        abort_if(
            $status === self::STATUS_DIBATALKAN && $nonRefundable,
            422,
            'Biaya yang tidak dapat dikembalikan tidak dapat dibatalkan.'
        );

        $this->assertIncurredFlags($incurred, $nonRefundable, $proof);

        return DB::transaction(function () use (
            $expense,
            $status,
            $incurred,
            $nonRefundable,
            $proof,
            $reason,
            $actor
        ): Pengeluaran {
            $before = $this->snapshot($expense);
            $now = $this->clock->nowForDatabase();

            $expense->update([
                'status_pengeluaran' => $status,
                'biaya_benar_dikeluarkan' => $incurred,
                'tidak_dapat_dikembalikan' => $nonRefundable,
                'bukti_biaya' => $proof,
                'status_changed_at' => $now,
                'status_changed_by' => $actor->id,
                'status_reason' => $reason,
            ]);

            $this->writeStatusHistory(
                $expense,
                $before['status_pengeluaran'],
                $status,
                $incurred,
                $nonRefundable,
                $proof,
                $reason,
                $actor,
            );

            $this->audit->record(
                'pengeluaran',
                $expense->getKey(),
                'expense_corrected',
                $actor,
                $reason,
                $before,
                array_merge($this->snapshot($expense), [
                    'corrected_at' => $now,
                    'corrected_by' => $actor->id,
                    'correction_reason' => $reason,
                ])
            );

            return $expense->load(['user', 'kategoriBi']);
        });
    }

    /**
     * Void is an audit action, not a deletion: the row, its status history and
     * its source link are retained. An incurred non-refundable cost stays
     * "berlaku" and cannot be voided out of reports (Q-12.5 detail 3).
     */
    public function void(Pengeluaran $expense, User $actor, string $reason): Pengeluaran
    {
        $this->access->allow($actor, ['bi.expenses.manage', 'bi.void.manage']);

        abort_unless($actor->hasRole(['owner', 'admin']), 403, 'Void pengeluaran hanya untuk Owner/Admin.');
        abort_if($expense->void_at !== null, 422, 'Pengeluaran sudah di-void.');
        abort_if($expense->trashed(), 422, 'Pengeluaran sudah dihapus.');
        abort_if(trim($reason) === '', 422, 'Alasan void wajib dicatat.');

        abort_if(
            $expense->biaya_benar_dikeluarkan && $expense->tidak_dapat_dikembalikan,
            422,
            'Biaya aktual yang tidak dapat dikembalikan tetap tercatat dan tidak dapat di-void.',
        );

        $before = $this->snapshot($expense);

        return DB::transaction(function () use ($expense, $actor, $reason, $before): Pengeluaran {
            $now = $this->clock->nowForDatabase();

            $expense->update([
                'status_pengeluaran' => self::STATUS_DIBATALKAN,
                'void_at' => $now,
                'void_by' => $actor->id,
                'void_reason' => $reason,
                'status_changed_at' => $now,
                'status_changed_by' => $actor->id,
                'status_reason' => $reason,
            ]);

            $this->writeStatusHistory(
                $expense,
                $before['status_pengeluaran'],
                self::STATUS_DIBATALKAN,
                (bool) $expense->biaya_benar_dikeluarkan,
                (bool) $expense->tidak_dapat_dikembalikan,
                $expense->bukti_biaya,
                $reason,
                $actor,
            );

            $this->audit->record(
                'pengeluaran',
                $expense->getKey(),
                'expense_voided',
                $actor,
                $reason,
                $before,
                $this->snapshot($expense),
            );

            return $expense->load(['user', 'kategoriBi']);
        });
    }

    private static function taskDuplicateKey(AntarJemput $task): string
    {
        return sprintf(
            '%s:%d:%s',
            self::SOURCE_TYPE_TASK,
            $task->getKey(),
            self::SOURCE_COMPONENT_TASK_COST,
        );
    }

    /**
     * Server-side identity for a manual expense. A client fingerprint is never
     * accepted; the description is only part of the identity when the expense
     * has no source reference at all.
     */
    private function manualDuplicateKey(
        ?string $sourceType,
        ?int $sourceId,
        ?string $sourceComponent,
        ExpenseCategory $category,
        float $amount,
        string $date,
        ?string $description,
    ): string {
        $parts = [
            'manual',
            $sourceType ?? '-',
            $sourceId !== null ? (string) $sourceId : '-',
            $sourceComponent ?? '-',
            (string) $category->getKey(),
            number_format($amount, 2, '.', ''),
            $date,
        ];

        if ($sourceType === null && $sourceId === null && $sourceComponent === null) {
            $parts[] = $this->normalizeDescription($description);
        }

        return 'manual:'.hash('sha256', implode('|', $parts));
    }

    private function normalizeDescription(?string $description): string
    {
        if ($description === null) {
            return '-';
        }

        $normalized = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $description)));

        return $normalized === '' ? '-' : $normalized;
    }

    private function isDuplicateKeyViolation(QueryException $exception): bool
    {
        if (in_array($exception->getCode(), ['23000', '23505'], true)) {
            return true;
        }

        return (int) ($exception->errorInfo[1] ?? 0) === 1062
            || str_contains(strtolower($exception->getMessage()), 'duplicate');
    }

    private function assertFinanceOwnerOrAdmin(User $actor): void
    {
        abort_unless(
            $actor->hasRole(['owner', 'admin']),
            403,
            'Pencatatan/pencairan biaya aktual hanya untuk Owner/Admin.',
        );

        $this->access->allow($actor, 'finance.manage');
    }

    private function assertIncurredFlags(bool $incurred, bool $nonRefundable, ?string $proof): void
    {
        throw_if(
            $nonRefundable && ! $incurred,
            ValidationException::withMessages([
                'tidak_dapat_dikembalikan' => 'Biaya tidak dapat dikembalikan harus ditandai sebagai biaya yang benar dikeluarkan.',
            ]),
        );

        if ($incurred && ($proof === null || $proof === '')) {
            throw ValidationException::withMessages([
                'bukti_biaya' => 'Bukti biaya wajib dicatat sebelum biaya dinyatakan benar dikeluarkan.',
            ]);
        }
    }

    private function actualAmount(mixed $value): float
    {
        $amount = $this->actualAmountOrNull($value);

        throw_if($amount === null, ValidationException::withMessages([
            'jumlah' => 'Nominal aktual pengeluaran harus lebih dari nol.',
        ]));

        return $amount;
    }

    private function actualAmountOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $amount = $this->numbers->money($value);

        return $amount > 0 ? $amount : null;
    }

    private function resolveDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return $this->clock->now()->toDateString();
        }

        try {
            return CarbonImmutable::parse((string) $value, BiClock::TIMEZONE)
                ->toDateString();
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'tanggal' => 'Format tanggal tidak valid.',
            ]);
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function generateCode(): string
    {
        do {
            $code = 'PGL-V2-'.$this->clock->now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Pengeluaran::withTrashed()->where('kode_pengeluaran', $code)->exists());

        return $code;
    }

    private function resolveAutomaticCategory(): ?ExpenseCategory
    {
        $preferred = [
            'biaya-operasional-antar-jemput',
            'operasional-antar-jemput',
            'biaya-aktual',
            'transportasi-kurir',
        ];

        $category = ExpenseCategory::query()
            ->where('aktif', true)
            ->whereIn('kode_kategori', $preferred)
            ->orderByRaw('CASE kode_kategori '
                .implode(' ', array_map(
                    fn (string $code, int $index): string => 'WHEN \''.$code.'\' THEN '.$index.' ',
                    $preferred,
                    array_keys($preferred),
                ))
                .'ELSE 99 END')
            ->first();

        return $category ?? ExpenseCategory::query()
            ->where('aktif', true)
            ->orderBy('id_kategori')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $before
     */
    private function writeStatusHistory(
        Pengeluaran $expense,
        ?string $before,
        string $after,
        bool $incurred,
        bool $nonRefundable,
        ?string $proof,
        ?string $reason,
        ?User $actor,
    ): void {
        $expense->statusHistories()->create([
            'status_sebelumnya' => $before,
            'status_selanjutnya' => $after,
            'biaya_benar_dikeluarkan' => $incurred,
            'tidak_dapat_dikembalikan' => $nonRefundable,
            'bukti_biaya' => $proof,
            'reason' => $reason,
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'system',
            'occurred_at' => $this->clock->nowForDatabase(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Pengeluaran $expense): array
    {
        return [
            'id_pengeluaran' => $expense->getKey(),
            'kode_pengeluaran' => $expense->kode_pengeluaran,
            'jumlah' => (float) $expense->jumlah,
            'tanggal' => $expense->tanggal?->toDateString(),
            'status_pengeluaran' => $expense->status_pengeluaran,
            'biaya_benar_dikeluarkan' => (bool) $expense->biaya_benar_dikeluarkan,
            'tidak_dapat_dikembalikan' => (bool) $expense->tidak_dapat_dikembalikan,
            'bukti_biaya' => $expense->bukti_biaya,
            'source_type' => $expense->source_type,
            'source_id' => $expense->source_id,
            'source_component' => $expense->source_component,
            'duplicate_key' => $expense->duplicate_key,
            'void_at' => $expense->void_at?->toDateTimeString(),
        ];
    }
}
