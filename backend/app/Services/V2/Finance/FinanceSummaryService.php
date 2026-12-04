<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\FinanceSummaryRun;
use App\Models\V2\FinanceSummarySnapshot;
use App\Models\V2\FinanceSummaryWindow;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use App\Services\V2\Shared\BiPeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceSummaryService
{
    public const SCHEMA_VERSION = 'p5-summary-v1';
    public const SOURCE_VERSION = 'p3p4p5-v1';

    public function __construct(
        private readonly BiClock $clock,
        private readonly BiPeriodService $periods,
        private readonly BiNumberService $numbers,
        private readonly BiAuditService $audit,
        private readonly P3FinanceReportService $p3,
        private readonly FinanceBudgetService $budgets,
        private readonly FinanceTargetService $targets,
        private readonly FinanceReconciliationService $reconciliations,
    ) {}

    /** @return array<string,mixed> */
    public function list(array $filters = []): array
    {
        $q = FinanceSummarySnapshot::query()->with('window');
        if (!empty($filters['summary_type'])) $q->where('summary_type', $filters['summary_type']);
        if (!empty($filters['current_only'])) $q->where('is_current', true);
        $q->orderByDesc('generated_at')->orderByDesc('id_finance_summary_snapshot');
        $items = $q->limit(min((int)($filters['limit'] ?? 50), 200))->get();
        return ['items' => $items->map(fn ($s) => $this->serializeSnapshot($s, false))->values()->all()];
    }

    /** @return array<string,mixed> */
    public function detail(FinanceSummarySnapshot $snapshot): array
    {
        $snapshot->load('window');
        return $this->serializeSnapshot($snapshot, true);
    }

    /**
     * Manual/on-demand generate for custom or standard window. Run biasa dedup.
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function generate(array $data, User $actor): array
    {
        $summaryType = (string)($data['summary_type'] ?? 'custom');
        if (!in_array($summaryType, ['daily','weekly','monthly','custom'], true)) {
            throw ValidationException::withMessages(['summary_type' => 'Jenis ringkasan tidak valid.']);
        }
        [$start, $end] = $this->resolveWindow($summaryType, $data);
        $trigger = 'manual_generate';
        $result = $this->runWindow($summaryType, $start, $end, $trigger, $actor, $data['reason'] ?? null, false);
        return $this->serializeSnapshot($result['snapshot'], true) + ['run' => $this->serializeRun($result['run']), 'deduped' => $result['deduped']];
    }

    /**
     * Regenerate: controlled versioning. Creates new snapshot_version.
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function regenerate(FinanceSummarySnapshot $snapshot, array $data, User $actor): array
    {
        $reason = trim((string)($data['reason'] ?? ''));
        if ($reason === '') throw ValidationException::withMessages(['reason' => 'Alasan regenerate wajib diisi.']);
        $snapshot->load('window');
        $result = $this->runWindow(
            $snapshot->summary_type,
            $snapshot->period_start->toDateString(),
            $snapshot->period_end->toDateString(),
            'regenerate',
            $actor,
            $reason,
            true,
            $snapshot
        );
        return $this->serializeSnapshot($result['snapshot'], true) + ['run' => $this->serializeRun($result['run']), 'deduped' => false];
    }

    /**
     * @return array{snapshot:FinanceSummarySnapshot,run:FinanceSummaryRun,deduped:bool}
     */
    public function runWindow(string $summaryType, string $start, string $end, string $triggerType, ?User $actor, ?string $reason, bool $isRegenerate, ?FinanceSummarySnapshot $regenerateSource = null): array
    {
        $tz = 'Asia/Jakarta';
        $identity = $this->logicalWindowIdentity($summaryType, $start, $end, $tz, self::SCHEMA_VERSION, self::SOURCE_VERSION);
        $isNormalRun = in_array($triggerType, ['scheduled','catch_up','manual_generate'], true);

        $attempts = 0;
        while (true) {
            $attempts++;
            try {
                return $this->runWindowTransaction($summaryType, $start, $end, $tz, $identity, $triggerType, $actor, $reason, $isRegenerate, $regenerateSource, $isNormalRun);
            } catch (UniqueConstraintViolationException|QueryException $e) {
                if ($attempts < 3 && $this->isWindowIdentityConflict($e, $identity)) {
                    // Another transaction created the same logical window first. Retry idempotently.
                    continue;
                }
                throw $e;
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                if ($attempts < 3) {
                    usleep(100000 * $attempts);
                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * @return array{snapshot:FinanceSummarySnapshot,run:FinanceSummaryRun,deduped:bool}
     */
    private function runWindowTransaction(string $summaryType, string $start, string $end, string $tz, string $identity, string $triggerType, ?User $actor, ?string $reason, bool $isRegenerate, ?FinanceSummarySnapshot $regenerateSource, bool $isNormalRun): array
    {
        $this->ensureWindowExists($summaryType, $start, $end, $tz, $identity);

        return DB::transaction(function () use ($summaryType, $start, $end, $tz, $identity, $triggerType, $actor, $reason, $isRegenerate, $regenerateSource, $isNormalRun): array {
            $window = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->lockForUpdate()->firstOrFail();

            $current = $window->current_snapshot_id
                ? FinanceSummarySnapshot::query()->whereKey($window->current_snapshot_id)->lockForUpdate()->first()
                : null;

            // Normal run dedup: return existing current snapshot.
            if ($isNormalRun && $current) {
                $run = $this->createRun($window, $identity, $triggerType, 'completed', $actor, $reason, $current, ['deduped' => true, 'returned_snapshot_id' => $current->id_finance_summary_snapshot], null);
                return ['snapshot' => $current->fresh('window'), 'run' => $run, 'deduped' => true];
            }

            if ($isRegenerate) {
                if (!$current) {
                    throw ValidationException::withMessages(['snapshot' => 'Tidak ada snapshot current untuk diregenerasi.']);
                }
                if ($regenerateSource && $regenerateSource->id_finance_summary_snapshot !== $current->id_finance_summary_snapshot) {
                    // Allow regenerate of current only to keep invariant simple and safe.
                    throw ValidationException::withMessages(['snapshot' => 'Hanya snapshot current yang dapat diregenerasi.']);
                }
            }

            $run = $this->createRun($window, $identity, $triggerType, 'running', $actor, $reason, null, ['regenerate_of' => $current?->id_finance_summary_snapshot], $this->clock->now());

            try {
                $payload = $this->buildPayload($summaryType, $start, $end, $tz, $triggerType, $actor, $run, $current);
                $status = !empty($payload['data_quality']['alerts']) ? 'completed_with_warnings' : 'completed';
                $checksum = hash('sha256', json_encode($payload));
                $nextVersion = $current ? ((int)$current->snapshot_version + 1) : 1;

                $snapshot = FinanceSummarySnapshot::create([
                    'run_id' => $run->id_finance_summary_run,
                    'window_id' => $window->id_finance_summary_window,
                    'logical_window_identity' => $identity,
                    'summary_type' => $summaryType,
                    'period_start' => $start, 'period_end' => $end,
                    'timezone' => $tz, 'schema_version' => self::SCHEMA_VERSION, 'source_version' => self::SOURCE_VERSION,
                    'snapshot_version' => $nextVersion,
                    'is_current' => true,
                    'supersedes_snapshot_id' => $current?->id_finance_summary_snapshot,
                    'trigger_type' => $triggerType,
                    'status' => $status,
                    'payload' => $payload,
                    'checksum' => $checksum,
                    'source_refs' => $payload['source_refs'] ?? null,
                    'data_quality' => $payload['data_quality'] ?? null,
                    'generated_by' => $actor?->id,
                    'generated_by_name' => $actor?->name ?? 'system',
                    'generated_at' => $this->clock->now(),
                    'reason' => $reason,
                ]);

                if ($current) {
                    $current->is_current = false;
                    $current->save();
                }
                $window->current_snapshot_id = $snapshot->id_finance_summary_snapshot;
                $window->current_snapshot_version = $nextVersion;
                $window->save();

                $run->status = $status;
                $run->snapshot_id = $snapshot->id_finance_summary_snapshot;
                $run->finished_at = $this->clock->now();
                $run->metadata = array_merge($run->metadata ?? [], ['snapshot_version' => $nextVersion]);
                $run->save();

                $this->audit->record(
                    'finance_summary_snapshot',
                    $snapshot->id_finance_summary_snapshot,
                    $isRegenerate ? 'regenerate' : 'generate',
                    $actor,
                    $reason,
                    $current ? ['current_snapshot_id' => $current->id_finance_summary_snapshot, 'current_snapshot_version' => $current->snapshot_version] : [],
                    ['snapshot_id' => $snapshot->id_finance_summary_snapshot, 'snapshot_version' => $nextVersion, 'logical_window_identity' => $identity, 'trigger_type' => $triggerType]
                );

                return ['snapshot' => $snapshot->fresh('window'), 'run' => $run->fresh(), 'deduped' => false];
            } catch (\Throwable $e) {
                $run->status = 'failed';
                $run->error_message = $e->getMessage();
                $run->finished_at = $this->clock->now();
                $run->save();
                throw $e;
            }
        });
    }

    private function logicalWindowIdentity(string $type, string $start, string $end, string $tz, string $schema, string $source): string
    {
        return implode('|', [$type, $start, $end, $tz, $schema, $source]);
    }

    /** @param array<string,mixed> $metadata */
    private function createRun(FinanceSummaryWindow $window, string $identity, string $triggerType, string $status, ?User $actor, ?string $reason, ?FinanceSummarySnapshot $snapshot, array $metadata, $startedAt): FinanceSummaryRun
    {
        return FinanceSummaryRun::create([
            'window_id' => $window->id_finance_summary_window,
            'logical_window_identity' => $identity,
            'summary_type' => $window->summary_type,
            'period_start' => $window->period_start->toDateString(),
            'period_end' => $window->period_end->toDateString(),
            'timezone' => $window->timezone,
            'schema_version' => $window->schema_version,
            'source_version' => $window->source_version,
            'trigger_type' => $triggerType,
            'status' => $status,
            'snapshot_id' => $snapshot?->id_finance_summary_snapshot,
            'requested_by' => $actor?->id,
            'requested_by_name' => $actor?->name ?? 'system',
            'reason' => $reason,
            'metadata' => $metadata ?: null,
            'started_at' => $startedAt,
            'finished_at' => in_array($status, ['completed','completed_with_warnings','failed','cancelled'], true) ? $this->clock->now() : null,
        ]);
    }

    /** @return array{0:string,1:string} */
    private function resolveWindow(string $summaryType, array $data): array
    {
        $tz = 'Asia/Jakarta';
        if ($summaryType === 'custom') {
            $start = (string)($data['period_start'] ?? $data['from'] ?? '');
            $end = (string)($data['period_end'] ?? $data['to'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
                throw ValidationException::withMessages(['period' => 'Periode custom membutuhkan period_start dan period_end (YYYY-MM-DD).']);
            }
            if ($end < $start) throw ValidationException::withMessages(['period_end' => 'period_end harus >= period_start.']);
            return [$start, $end];
        }
        $anchor = isset($data['anchor_date']) ? CarbonImmutable::parse($data['anchor_date'], $tz) : $this->clock->now()->setTimezone($tz);
        if ($summaryType === 'daily') {
            $d = $anchor->subDay()->toDateString();
            return [$d, $d];
        }
        if ($summaryType === 'weekly') {
            $end = $anchor->subWeek()->endOfWeek(CarbonImmutable::MONDAY);
            $start = $end->startOfWeek(CarbonImmutable::MONDAY);
            return [$start->toDateString(), $end->toDateString()];
        }
        // monthly
        $prev = $anchor->subMonthNoOverflow()->startOfMonth();
        return [$prev->toDateString(), $prev->endOfMonth()->toDateString()];
    }

    /** @return array<string,mixed> */
    protected function buildPayload(string $summaryType, string $start, string $end, string $tz, string $triggerType, ?User $actor, FinanceSummaryRun $run, ?FinanceSummarySnapshot $current): array
    {
        $filters = ['period' => 'custom', 'from' => $start, 'to' => $end];
        $dashboard = $this->p3->dashboard($filters);
        $pl = $this->p3->profitLoss($filters);
        $cash = $this->p3->cashFlow($filters);
        $periodMonth = substr($end, 0, 7);

        $budgetAlerts = collect(($this->budgets->list($periodMonth)['items'] ?? []))->filter(fn ($b) => !empty($b['alert']))->values()->all();
        $target = collect(($this->targets->list($periodMonth)['items'] ?? []))->first();
        $recons = $this->reconciliations->list([]);
        $reconItems = $recons['items'] ?? [];
        $openRecon = collect($reconItems)->whereIn('status', ['open','investigated'])->count();
        $diffRecon = collect($reconItems)->filter(fn ($r) => abs((float)($r['difference_amount'] ?? 0)) > 0.00001 && in_array($r['status'] ?? '', ['open','investigated'], true))->count();

        $dqAlerts = $dashboard['alerts'] ?? [];

        return [
            'period' => ['type' => $summaryType, 'start' => $start, 'end' => $end, 'timezone' => $tz, 'label' => $start . ' s.d. ' . $end],
            'generation' => [
                'run_id' => $run->id_finance_summary_run,
                'snapshot_id' => null,
                'snapshot_version' => $current ? ((int)$current->snapshot_version + 1) : 1,
                'generated_at' => $this->clock->now()->toIso8601String(),
                'generator' => $actor?->name ?? 'system',
                'trigger_type' => $triggerType,
            ],
            'contract_versions' => ['schema_version' => self::SCHEMA_VERSION, 'source_version' => self::SOURCE_VERSION],
            'source_refs' => [
                'included_modules' => ['P3', 'A1', 'A2', 'A4', 'A5', 'A6_available_read_only'],
                'query_window' => ['from' => $start, 'to' => $end],
            ],
            'kpis' => [
                'pendapatan_jasa' => $pl['summary']['pendapatan_jasa'] ?? null,
                'refund_dibayar' => $pl['summary']['refund_dibayar'] ?? null,
                'pendapatan_bersih' => $pl['summary']['pendapatan_bersih'] ?? null,
                'beban_usaha' => $pl['summary']['beban_usaha'] ?? null,
                'laba_bersih' => $pl['summary']['laba_bersih'] ?? null,
                'saldo_kas_akhir' => $cash['totals']['ending_balance'] ?? null,
                'piutang' => $dashboard['receivable_summary']['total_receivable'] ?? null,
                'kewajiban_dp_refund' => [
                    'outstanding_customer_advance' => $dashboard['liabilities']['outstanding_customer_advance'] ?? null,
                    'unpaid_refund' => $dashboard['liabilities']['unpaid_refund'] ?? null,
                ],
            ],
            'controls' => [
                'budget_alerts' => $budgetAlerts,
                'target_achievement' => $target,
                'reconciliation_open_or_diff' => ['open' => $openRecon, 'unresolved_difference' => $diffRecon],
                'expense_approvals_pending' => \App\Models\V2\FinanceExpenseApproval::query()->where('status','pending')->count(),
            ],
            'data_quality' => [
                'incomplete' => collect($dqAlerts)->contains(fn ($a) => ($a['type'] ?? '') === 'incomplete'),
                'unreconciled' => collect($dqAlerts)->contains(fn ($a) => ($a['type'] ?? '') === 'unreconciled'),
                'op_status' => ['OP-01' => 'Pending', 'OP-02' => 'Pending'],
                'alerts' => $dqAlerts,
            ],
            'links' => [
                ['label' => 'Dashboard Keuangan', 'url' => '/bi/v2/finance/dashboard'],
                ['label' => 'Pendapatan', 'url' => '/bi/v2/finance/revenue'],
                ['label' => 'Pengeluaran', 'url' => '/bi/v2/finance/expenses'],
                ['label' => 'Laba Rugi', 'url' => '/bi/v2/finance/profit-loss'],
                ['label' => 'Arus Kas', 'url' => '/bi/v2/finance/cash-flow'],
                ['label' => 'Laporan', 'url' => '/bi/v2/finance/reports'],
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function serializeRun(FinanceSummaryRun $run): array
    {
        return [
            'id_finance_summary_run' => $run->id_finance_summary_run,
            'logical_window_identity' => $run->logical_window_identity,
            'summary_type' => $run->summary_type,
            'period_start' => optional($run->period_start)->toDateString(),
            'period_end' => optional($run->period_end)->toDateString(),
            'trigger_type' => $run->trigger_type,
            'status' => $run->status,
            'snapshot_id' => $run->snapshot_id,
            'requested_by_name' => $run->requested_by_name,
            'reason' => $run->reason,
            'error_message' => $run->error_message,
            'started_at' => optional($run->started_at)->toDateTimeString(),
            'finished_at' => optional($run->finished_at)->toDateTimeString(),
        ];
    }

    private function ensureWindowExists(string $summaryType, string $start, string $end, string $tz, string $identity): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $existing = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->first();
            if ($existing) {
                return;
            }

            try {
                DB::transaction(function () use ($summaryType, $start, $end, $tz, $identity): void {
                    $already = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->lockForUpdate()->first();
                    if ($already) {
                        return;
                    }
                    $this->pauseBeforeWindowInsert($identity);
                    FinanceSummaryWindow::create([
                        'logical_window_identity' => $identity,
                        'summary_type' => $summaryType,
                        'period_start' => $start,
                        'period_end' => $end,
                        'timezone' => $tz,
                        'schema_version' => self::SCHEMA_VERSION,
                        'source_version' => self::SOURCE_VERSION,
                    ]);
                });
                return;
            } catch (UniqueConstraintViolationException|QueryException $e) {
                // Failed insert transaction is already rolled back by DB::transaction.
                // Only the window identity unique conflict is recovered. Other DB errors rethrow.
                if ($this->isWindowIdentityConflict($e, $identity)) {
                    $winner = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->first();
                    if ($winner) {
                        return;
                    }
                    if ($attempt < 5) {
                        usleep(100000 * $attempt);
                        continue;
                    }
                }
                throw $e;
            }
        }

        FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->firstOrFail();
    }

    /**
     * Test-only hook. Production path is a no-op.
     * Concurrency tests set this so two processes both observe "window missing"
     * before either insert commits, forcing the unique constraint race.
     */
    protected function pauseBeforeWindowInsert(string $identity): void
    {
    }

    private function isWindowIdentityConflict(QueryException $e, string $identity): bool
    {
        $message = $e->getMessage();
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        $targetsWindowIdentity = str_contains($message, 'finance_summary_windows_identity_unique')
            || (str_contains($message, 'finance_summary_windows') && str_contains($message, 'logical_window_identity'))
            || str_contains($message, 'finance_summary_snapshots_identity_version_unique');

        if (!$targetsWindowIdentity) {
            return false;
        }

        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }

        // MySQL/MariaDB duplicate key, SQLite unique, Postgres unique.
        if ($sqlState === '23000' && in_array($driverCode, [1062, 19, 2067, 23505], true)) {
            return true;
        }

        // Concurrent insert race can surface as lock wait timeout/deadlock before duplicate key.
        // Retry only when the conflict is clearly on the window identity insert path.
        if (in_array($driverCode, [1205, 1213], true)) {
            return true;
        }

        return false;
    }

    /** @return array<string,mixed> */
    private function serializeSnapshot(FinanceSummarySnapshot $s, bool $includePayload): array
    {
        $data = [
            'snapshot_id' => $s->id_finance_summary_snapshot,
            'run_id' => $s->run_id,
            'snapshot_version' => $s->snapshot_version,
            'schema_version' => $s->schema_version,
            'source_version' => $s->source_version,
            'summary_type' => $s->summary_type,
            'period' => ['start' => optional($s->period_start)->toDateString(), 'end' => optional($s->period_end)->toDateString(), 'timezone' => $s->timezone],
            'generated_at' => optional($s->generated_at)->toDateTimeString(),
            'generator' => $s->generated_by_name,
            'trigger_type' => $s->trigger_type,
            'status' => $s->status,
            'is_current' => (bool)$s->is_current,
            'supersedes_snapshot_id' => $s->supersedes_snapshot_id,
            'data_quality' => $s->data_quality,
            'checksum' => $s->checksum,
            'reason' => $s->reason,
        ];
        if ($includePayload) {
            $data['payload'] = $s->payload;
            $data['source_refs'] = $s->source_refs;
        }
        return $data;
    }
}
