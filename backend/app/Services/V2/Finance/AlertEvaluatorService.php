<?php

namespace App\Services\V2\Finance;

use App\Models\Pengeluaran;
use App\Models\Pesanan;
use App\Models\V2\FinanceAlert;
use App\Models\V2\FinanceAlertRule;
use App\Models\V2\FinanceBudget;
use App\Models\V2\FinanceExpenseApproval;
use App\Models\V2\FinanceReconciliation;
use App\Models\V2\FinanceRefundRecord;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;

final class AlertEvaluatorService
{
    public const SCHEMA_VERSION = 'p5-alert-v1';

    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly FinanceBudgetService $budgets,
        private readonly AlertService $alerts,
        private readonly P3FinanceReportService $p3,
    ) {}

    /** @return array<string,mixed> */
    public function evaluate(): array
    {
        $this->ensureDefaultRules();
        $stats = ['created' => 0, 'updated' => 0, 'resolved' => 0, 'unchanged' => 0];
        $now = $this->clock->now();

        $this->evaluateBudgets($now, $stats);
        $this->evaluateRefunds($now, $stats);
        $this->evaluateReconciliations($now, $stats);
        $this->evaluateDataQuality($now, $stats);
        $this->evaluateExpenseApprovals($now, $stats);

        return $stats;
    }

    private function ensureDefaultRules(): void
    {
        $defaults = [
            ['rule_key' => 'budget.near_limit', 'category' => 'Budget', 'default_priority' => 'medium', 'description' => 'Anggaran mendekati batas ambang peringatan.'],
            ['rule_key' => 'budget.over_limit', 'category' => 'Budget', 'default_priority' => 'high', 'description' => 'Anggaran melebihi batas.'],
            ['rule_key' => 'refund.approved_unpaid', 'category' => 'Refund', 'default_priority' => 'high', 'description' => 'Refund disetujui tetapi belum dibayar.'],
            ['rule_key' => 'reconciliation.open', 'category' => 'Reconciliation', 'default_priority' => 'medium', 'description' => 'Rekonsiliasi terbuka tanpa selisih nilai.'],
            ['rule_key' => 'reconciliation.unresolved_difference', 'category' => 'Reconciliation', 'default_priority' => 'high', 'description' => 'Rekonsiliasi memiliki selisih yang belum terselesaikan.'],
            ['rule_key' => 'data.incomplete_or_unreconciled', 'category' => 'Data Quality', 'default_priority' => 'medium', 'description' => 'Indikator data incomplete/unreconciled aktif.'],
            ['rule_key' => 'expense_approval.action_required', 'category' => 'Expense Approval', 'default_priority' => 'high', 'description' => 'Persetujuan pengeluaran membutuhkan tindakan.'],
        ];
        foreach ($defaults as $d) {
            FinanceAlertRule::query()->firstOrCreate(['rule_key' => $d['rule_key']], $d + ['is_enabled' => true, 'config' => null]);
        }
    }

    private function isRuleEnabled(string $ruleKey): bool
    {
        $rule = FinanceAlertRule::query()->where('rule_key', $ruleKey)->first();
        return $rule ? (bool)$rule->is_enabled : true;
    }

    /** @param array<string,int> $stats */
    private function evaluateBudgets($now, array &$stats): void
    {
        $enabledNear = $this->isRuleEnabled('budget.near_limit');
        $enabledOver = $this->isRuleEnabled('budget.over_limit');
        if (!$enabledNear && !$enabledOver) return;

        $budgets = FinanceBudget::query()->where('status', 'active')->get();
        $seenGroups = [];
        foreach ($budgets as $budget) {
            $actual = $this->budgets->actualFor($budget->period_month, $budget->category_name, $budget->category_id);
            $amount = $this->numbers->money($budget->amount);
            $warn = $this->numbers->money($budget->warning_threshold_percent);
            $pct = $amount <= 0.0 ? 0.0 : $this->numbers->money(($actual / $amount) * 100);
            $groupKey = "budget:{$budget->id_finance_budget}:{$budget->period_month}";
            $seenGroups[] = $groupKey;

            $state = null; $ruleKey = null; $priority = 'medium';
            if ($pct >= 100) { $state = 'over_limit'; $ruleKey = 'budget.over_limit'; $priority = 'high'; }
            elseif ($pct >= $warn) { $state = 'near_limit'; $ruleKey = 'budget.near_limit'; $priority = 'medium'; }

            $payload = [
                'rule_key' => $ruleKey ?? 'budget.near_limit',
                'category' => 'Budget',
                'priority' => $priority,
                'entity_type' => 'finance_budget',
                'entity_id' => (string)$budget->id_finance_budget,
                'period_key' => $budget->period_month,
                'title' => $state === 'over_limit'
                    ? "Anggaran {$budget->category_name} melebihi batas"
                    : "Anggaran {$budget->category_name} mendekati batas",
                'message' => "Periode {$budget->period_month}: aktual Rp " . number_format($actual, 2, ',', '.') . " dari anggaran Rp " . number_format($amount, 2, ',', '.') . " ({$pct}%).",
                'action_owner_role' => 'owner',
                'action_scope' => 'budget',
                'source_url' => '/bi/v2/finance/budgets',
                'current_values' => ['usage_percent' => $pct, 'actual' => $actual, 'amount' => $amount, 'warning_threshold_percent' => $warn, 'period_month' => $budget->period_month],
            ];

            if ($state === null) {
                // resolve any active episodes in group (both near/over)
                $this->resolveGroup($groupKey, $now, $stats, 'Kondisi anggaran kembali normal.');
                continue;
            }
            if (($state === 'near_limit' && !$enabledNear) || ($state === 'over_limit' && !$enabledOver)) {
                $this->resolveGroup($groupKey, $now, $stats, 'Rule dinonaktifkan.');
                continue;
            }
            $signature = hash('sha256', json_encode(['state' => $state, 'threshold' => $warn, 'period' => $budget->period_month, 'budget_id' => $budget->id_finance_budget]));
            $this->syncEpisode($groupKey, $ruleKey, $state, $signature, $payload, $now, $stats);
        }
    }

    /** @param array<string,int> $stats */
    private function evaluateRefunds($now, array &$stats): void
    {
        if (!$this->isRuleEnabled('refund.approved_unpaid')) {
            $this->resolveRule('refund.approved_unpaid', $now, $stats, 'Rule dinonaktifkan.');
            return;
        }
        $refunds = FinanceRefundRecord::query()->with('refund:id_refund,kode_refund,id_pesanan')
            ->where('status', 'approved_unpaid')->get();
        $activeGroups = [];
        foreach ($refunds as $r) {
            $groupKey = "refund:{$r->id_finance_refund_record}:approved_unpaid";
            $activeGroups[] = $groupKey;
            $state = 'approved_unpaid';
            $signature = hash('sha256', json_encode(['state' => $state, 'refund_record_id' => $r->id_finance_refund_record]));
            $kode = $r->refund?->kode_refund ?? ('#'.$r->id_refund);
            $this->syncEpisode($groupKey, 'refund.approved_unpaid', $state, $signature, [
                'rule_key' => 'refund.approved_unpaid', 'category' => 'Refund', 'priority' => 'high',
                'entity_type' => 'finance_refund_record', 'entity_id' => (string)$r->id_finance_refund_record,
                'period_key' => optional($r->approved_at)->format('Y-m'),
                'title' => "Refund {$kode} disetujui belum dibayar",
                'message' => "Kewajiban refund Rp " . number_format((float)$r->amount, 2, ',', '.') . " masih belum dibayar.",
                'action_owner_role' => 'owner', 'action_scope' => 'refund',
                'source_url' => '/bi/v2/refunds',
                'current_values' => ['amount' => $this->numbers->money($r->amount), 'approved_at' => optional($r->approved_at)->toDateTimeString(), 'id_pesanan' => $r->id_pesanan, 'kode_refund' => $kode],
            ], $now, $stats);
        }
        // Resolve active episodes for this rule whose group is no longer active
        $this->resolveMissingGroups('refund.approved_unpaid', $activeGroups, $now, $stats, 'Refund tidak lagi berstatus approved_unpaid.');
    }

    /** @param array<string,int> $stats */
    private function evaluateReconciliations($now, array &$stats): void
    {
        $openEnabled = $this->isRuleEnabled('reconciliation.open');
        $diffEnabled = $this->isRuleEnabled('reconciliation.unresolved_difference');
        if (!$openEnabled && !$diffEnabled) {
            $this->resolveRule('reconciliation.open', $now, $stats, 'Rule dinonaktifkan.');
            $this->resolveRule('reconciliation.unresolved_difference', $now, $stats, 'Rule dinonaktifkan.');
            return;
        }

        $recs = FinanceReconciliation::query()->with('account:id_cash_account,nama_akun')->get();
        $openGroups = []; $diffGroups = [];
        foreach ($recs as $rec) {
            $isUnresolved = in_array($rec->status, ['open', 'investigated'], true);
            $diff = $this->numbers->money($rec->difference_amount);
            $hasDiff = abs($diff) > 0.00001;
            $groupOpen = "reconciliation:{$rec->id_finance_reconciliation}:open";
            $groupDiff = "reconciliation:{$rec->id_finance_reconciliation}:difference";

            $basePayload = [
                'entity_type' => 'finance_reconciliation', 'entity_id' => (string)$rec->id_finance_reconciliation,
                'period_key' => optional($rec->period_end)->format('Y-m'),
                'action_owner_role' => 'owner', 'action_scope' => 'reconciliation',
                'source_url' => '/bi/v2/finance/reconciliations',
                'current_values' => [
                    'status' => $rec->status, 'difference_amount' => $diff,
                    'system_balance' => $this->numbers->money($rec->system_balance),
                    'actual_balance' => $this->numbers->money($rec->actual_balance),
                    'cash_account' => $rec->account?->nama_akun, 'scope' => $rec->scope,
                ],
            ];

            if ($isUnresolved && !$hasDiff) {
                $openGroups[] = $groupOpen;
                if ($openEnabled) {
                    $sig = hash('sha256', json_encode(['state' => 'open_no_difference', 'reconciliation_id' => $rec->id_finance_reconciliation]));
                    $this->syncEpisode($groupOpen, 'reconciliation.open', 'open_no_difference', $sig, $basePayload + [
                        'rule_key' => 'reconciliation.open', 'category' => 'Reconciliation', 'priority' => 'medium',
                        'title' => "Rekonsiliasi #{$rec->id_finance_reconciliation} masih terbuka",
                        'message' => "Rekonsiliasi {$rec->scope} masih terbuka tanpa selisih nilai.",
                    ], $now, $stats);
                } else {
                    $this->resolveGroup($groupOpen, $now, $stats, 'Rule dinonaktifkan.');
                }
                $this->resolveGroup($groupDiff, $now, $stats, 'Selisih tidak lagi ada.');
            } elseif ($isUnresolved && $hasDiff) {
                $diffGroups[] = $groupDiff;
                if ($diffEnabled) {
                    $sig = hash('sha256', json_encode(['state' => 'unresolved_difference', 'reconciliation_id' => $rec->id_finance_reconciliation]));
                    $this->syncEpisode($groupDiff, 'reconciliation.unresolved_difference', 'unresolved_difference', $sig, $basePayload + [
                        'rule_key' => 'reconciliation.unresolved_difference', 'category' => 'Reconciliation', 'priority' => 'high',
                        'title' => "Selisih rekonsiliasi #{$rec->id_finance_reconciliation} belum terselesaikan",
                        'message' => "Rekonsiliasi {$rec->scope} memiliki selisih Rp " . number_format($diff, 2, ',', '.'),
                    ], $now, $stats);
                } else {
                    $this->resolveGroup($groupDiff, $now, $stats, 'Rule dinonaktifkan.');
                }
                $this->resolveGroup($groupOpen, $now, $stats, 'Rekonsiliasi memiliki selisih; dialihkan ke alert selisih.');
            } else {
                $this->resolveGroup($groupOpen, $now, $stats, 'Rekonsiliasi tidak lagi terbuka.');
                $this->resolveGroup($groupDiff, $now, $stats, 'Rekonsiliasi telah terselesaikan.');
            }
        }
        $this->resolveMissingGroups('reconciliation.open', $openGroups, $now, $stats, 'Kondisi tidak lagi aktif.');
        $this->resolveMissingGroups('reconciliation.unresolved_difference', $diffGroups, $now, $stats, 'Kondisi tidak lagi aktif.');
    }

    /** @param array<string,int> $stats */
    private function evaluateDataQuality($now, array &$stats): void
    {
        if (!$this->isRuleEnabled('data.incomplete_or_unreconciled')) {
            $this->resolveRule('data.incomplete_or_unreconciled', $now, $stats, 'Rule dinonaktifkan.');
            return;
        }
        $periodKey = $now->format('Y-m');
        $from = $now->copy()->startOfMonth()->toDateString();
        $to = $now->copy()->endOfMonth()->toDateString();
        $alerts = $this->p3->dataQualityAlerts($from, $to);
        $activeGroups = [];

        foreach ($alerts as $a) {
            $indicatorKey = $this->dataQualityIndicatorKey($a);
            if ($indicatorKey === null) continue; // only contract-specified indicators
            $groupKey = "data_quality:{$indicatorKey}:{$periodKey}";
            $activeGroups[] = $groupKey;
            $state = 'indicator_active';
            $severity = (string)($a['severity'] ?? 'warning');
            $priority = $severity === 'warning' ? 'medium' : 'medium';
            if ($indicatorKey === 'payment_reconciliation_unbalanced') $priority = 'high';
            $sig = hash('sha256', json_encode(['state' => $state, 'indicator_key' => $indicatorKey, 'period' => $periodKey]));
            $this->syncEpisode($groupKey, 'data.incomplete_or_unreconciled', $state, $sig, [
                'rule_key' => 'data.incomplete_or_unreconciled', 'category' => 'Data Quality', 'priority' => $priority,
                'entity_type' => 'data_quality_indicator', 'entity_id' => $indicatorKey,
                'period_key' => $periodKey,
                'title' => $this->dataQualityTitle($indicatorKey),
                'message' => (string)($a['message'] ?? 'Indikator kualitas data aktif.'),
                'action_owner_role' => 'owner', 'action_scope' => 'data_quality',
                'source_url' => $this->dataQualitySourceUrl($indicatorKey),
                'current_values' => ['indicator_key' => $indicatorKey, 'severity' => $severity, 'period' => $periodKey],
                'metadata' => ['data_quality_flags' => [$indicatorKey]],
            ], $now, $stats);
        }

        // Only resolve groups for this rule/period that are no longer active. Keep other periods untouched.
        $this->resolveMissingGroupsForPeriod('data.incomplete_or_unreconciled', $periodKey, $activeGroups, $now, $stats, 'Indikator kualitas data tidak lagi aktif.');
    }

    private function dataQualityIndicatorKey(array $alert): ?string
    {
        $msg = strtolower((string)($alert['message'] ?? ''));
        $type = (string)($alert['type'] ?? '');
        if ($type === 'pending' && str_contains($msg, 'op-01') && str_contains($msg, 'op-02')) return 'op_pending';
        if ($type === 'incomplete' && str_contains($msg, 'completed_at')) return 'missing_completed_at';
        if ($type === 'unreconciled' && str_contains($msg, 'rekonsiliasi pembayaran')) return 'payment_reconciliation_unbalanced';
        return null;
    }

    private function dataQualityTitle(string $key): string
    {
        return match ($key) {
            'op_pending' => 'OP-01/OP-02 masih Pending',
            'missing_completed_at' => 'Pesanan selesai tanpa completed_at',
            'payment_reconciliation_unbalanced' => 'Rekonsiliasi pembayaran belum seimbang',
            default => 'Indikator kualitas data aktif',
        };
    }

    private function dataQualitySourceUrl(string $key): string
    {
        return match ($key) {
            'op_pending' => '/bi/v2/finance/dashboard',
            'missing_completed_at' => '/bi/v2/finance/reports',
            'payment_reconciliation_unbalanced' => '/bi/v2/finance/cash-flow',
            default => '/bi/v2/finance/dashboard',
        };
    }

    /** @param array<string,int> $stats */
    private function evaluateExpenseApprovals($now, array &$stats): void
    {
        if (!$this->isRuleEnabled('expense_approval.action_required')) {
            $this->resolveRule('expense_approval.action_required', $now, $stats, 'Rule dinonaktifkan.');
            return;
        }
        $approvals = FinanceExpenseApproval::query()->with('pengeluaran:id_pengeluaran,kategori,jumlah,tanggal')
            ->whereIn('status', ['pending', 'revision_requested'])->get();
        $activeGroups = [];
        foreach ($approvals as $ap) {
            $state = $ap->status === 'pending' ? 'pending_owner_decision' : 'revision_requested';
            $groupKey = "expense_approval:{$ap->id_finance_expense_approval}";
            $activeGroups[] = $groupKey;
            $sig = hash('sha256', json_encode(['state' => $state, 'approval_id' => $ap->id_finance_expense_approval]));
            $isPending = $state === 'pending_owner_decision';
            $this->syncEpisode($groupKey, 'expense_approval.action_required', $state, $sig, [
                'rule_key' => 'expense_approval.action_required', 'category' => 'Expense Approval', 'priority' => 'high',
                'entity_type' => 'finance_expense_approval', 'entity_id' => (string)$ap->id_finance_expense_approval,
                'period_key' => optional($ap->requested_at)->format('Y-m'),
                'title' => $isPending ? "Persetujuan pengeluaran #{$ap->id_pengeluaran} menunggu keputusan" : "Persetujuan pengeluaran #{$ap->id_pengeluaran} perlu revisi",
                'message' => $isPending ? 'Pengajuan membutuhkan keputusan Owner.' : 'Pengajuan membutuhkan revisi sesuai catatan keputusan.',
                'action_owner_role' => $isPending ? 'owner' : 'admin',
                'action_scope' => 'expense_approval',
                'source_url' => '/bi/v2/finance/expense-approvals',
                'current_values' => ['approval_status' => $ap->status, 'amount' => $this->numbers->money($ap->amount), 'category_name' => $ap->category_name, 'id_pengeluaran' => $ap->id_pengeluaran],
                'metadata' => [
                    'intended_recipient_note' => $isPending ? 'Owner sebagai pengambil keputusan; Admin dapat melihat sesuai A8 tetapi bukan penerima tindakan finansial otomatis.' : 'Pengaju/reviewer yang harus melakukan revisi sesuai alur P4; alert tidak mengubah permission P4.',
                ],
            ], $now, $stats);
        }
        $this->resolveMissingGroups('expense_approval.action_required', $activeGroups, $now, $stats, 'Persetujuan pengeluaran tidak lagi membutuhkan tindakan.');
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,int> $stats
     */
    private function syncEpisode(string $groupKey, string $ruleKey, string $state, string $signature, array $payload, $now, array &$stats): void
    {
        DB::transaction(function () use ($groupKey, $ruleKey, $state, $signature, $payload, $now, &$stats): void {
            $active = FinanceAlert::query()
                ->where('episode_group_key', $groupKey)
                ->whereIn('condition_status', ['active', 'acknowledged'])
                ->orderByDesc('detected_at')->orderByDesc('id_finance_alert')
                ->lockForUpdate()->get();

            $sameState = $active->firstWhere('condition_state', $state);
            if ($sameState) {
                // Update metadata only; do not create new episode, do not change read state.
                $sameState->current_values = $payload['current_values'] ?? $sameState->current_values;
                $sameState->condition_signature = $signature;
                $sameState->message = $payload['message'] ?? $sameState->message;
                $sameState->title = $payload['title'] ?? $sameState->title;
                $sameState->priority = $payload['priority'] ?? $sameState->priority;
                $sameState->source_url = $payload['source_url'] ?? $sameState->source_url;
                $sameState->action_owner_role = $payload['action_owner_role'] ?? $sameState->action_owner_role;
                $sameState->action_owner_user_id = $payload['action_owner_user_id'] ?? $sameState->action_owner_user_id;
                $sameState->action_scope = $payload['action_scope'] ?? $sameState->action_scope;
                $sameState->metadata = array_merge($sameState->metadata ?? [], $payload['metadata'] ?? []);
                $sameState->last_observed_at = $now;
                $sameState->updated_by_name = 'system';
                $sameState->save();

                // Resolve any other active episodes in same group (defensive)
                foreach ($active as $other) {
                    if ($other->id_finance_alert === $sameState->id_finance_alert) continue;
                    $this->resolveAlert($other, $now, 'Episode duplikatif dalam grup yang sama diselesaikan.', $stats);
                }
                $stats['unchanged']++;
                return;
            }

            $previous = $active->sortByDesc('id_finance_alert')->first();
            foreach ($active as $old) {
                $this->resolveAlert($old, $now, 'Transisi kondisi bermakna: ' . ($old->condition_state ?? '-') . ' -> ' . $state, $stats);
            }

            $rootId = $previous?->root_alert_id ?: $previous?->id_finance_alert;
            $alert = FinanceAlert::create([
                'rule_id' => FinanceAlertRule::query()->where('rule_key', $ruleKey)->value('id_finance_alert_rule'),
                'rule_key' => $ruleKey,
                'category' => $payload['category'] ?? 'General',
                'priority' => $payload['priority'] ?? 'medium',
                'condition_status' => 'active',
                'condition_state' => $state,
                'condition_signature' => $signature,
                'episode_group_key' => $groupKey,
                'previous_alert_id' => $previous?->id_finance_alert,
                'root_alert_id' => $rootId,
                'active_dedup_key' => $groupKey . '|' . $state,
                'entity_type' => $payload['entity_type'] ?? null,
                'entity_id' => isset($payload['entity_id']) ? (string)$payload['entity_id'] : null,
                'period_key' => $payload['period_key'] ?? null,
                'title' => $payload['title'] ?? $ruleKey,
                'message' => $payload['message'] ?? null,
                'action_owner_role' => $payload['action_owner_role'] ?? null,
                'action_owner_user_id' => $payload['action_owner_user_id'] ?? null,
                'action_scope' => $payload['action_scope'] ?? null,
                'source_url' => $payload['source_url'] ?? null,
                'current_values' => $payload['current_values'] ?? null,
                'metadata' => $payload['metadata'] ?? null,
                'detected_at' => $now,
                'last_observed_at' => $now,
                'created_by_name' => 'system',
                'updated_by_name' => 'system',
            ]);
            $this->alerts->recordEvent($alert, 'created', null, 'active', $previous?->condition_state, $state, 'Episode alert baru terdeteksi.', null, ['signature' => $signature]);
            $stats['created']++;
        });
    }

    /** @param array<string,int> $stats */
    private function resolveGroup(string $groupKey, $now, array &$stats, string $reason): void
    {
        DB::transaction(function () use ($groupKey, $now, &$stats, $reason): void {
            $active = FinanceAlert::query()->where('episode_group_key', $groupKey)
                ->whereIn('condition_status', ['active', 'acknowledged'])->lockForUpdate()->get();
            foreach ($active as $a) $this->resolveAlert($a, $now, $reason, $stats);
        });
    }

    /** @param array<string,int> $stats */
    private function resolveRule(string $ruleKey, $now, array &$stats, string $reason): void
    {
        DB::transaction(function () use ($ruleKey, $now, &$stats, $reason): void {
            $active = FinanceAlert::query()->where('rule_key', $ruleKey)
                ->whereIn('condition_status', ['active', 'acknowledged'])->lockForUpdate()->get();
            foreach ($active as $a) $this->resolveAlert($a, $now, $reason, $stats);
        });
    }

    /**
     * @param list<string> $activeGroups
     * @param array<string,int> $stats
     */
    private function resolveMissingGroups(string $ruleKey, array $activeGroups, $now, array &$stats, string $reason): void
    {
        $q = FinanceAlert::query()->where('rule_key', $ruleKey)->whereIn('condition_status', ['active', 'acknowledged']);
        if (!empty($activeGroups)) $q->whereNotIn('episode_group_key', $activeGroups);
        $ids = $q->pluck('id_finance_alert')->all();
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $now, &$stats, $reason): void {
                $a = FinanceAlert::query()->whereKey($id)->lockForUpdate()->first();
                if ($a && in_array($a->condition_status, ['active','acknowledged'], true)) {
                    $this->resolveAlert($a, $now, $reason, $stats);
                }
            });
        }
    }

    /**
     * @param list<string> $activeGroups
     * @param array<string,int> $stats
     */
    private function resolveMissingGroupsForPeriod(string $ruleKey, string $periodKey, array $activeGroups, $now, array &$stats, string $reason): void
    {
        $q = FinanceAlert::query()->where('rule_key', $ruleKey)->where('period_key', $periodKey)
            ->whereIn('condition_status', ['active', 'acknowledged']);
        if (!empty($activeGroups)) $q->whereNotIn('episode_group_key', $activeGroups);
        $ids = $q->pluck('id_finance_alert')->all();
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $now, &$stats, $reason): void {
                $a = FinanceAlert::query()->whereKey($id)->lockForUpdate()->first();
                if ($a && in_array($a->condition_status, ['active','acknowledged'], true)) {
                    $this->resolveAlert($a, $now, $reason, $stats);
                }
            });
        }
    }

    /** @param array<string,int> $stats */
    private function resolveAlert(FinanceAlert $alert, $now, string $reason, array &$stats): void
    {
        $from = $alert->condition_status;
        if (!in_array($from, ['active','acknowledged'], true)) return;
        $alert->condition_status = 'resolved';
        $alert->resolved_at = $now;
        $alert->active_dedup_key = null;
        $alert->updated_by_name = 'system';
        $alert->save();
        $this->alerts->recordEvent($alert, 'resolved', $from, 'resolved', $alert->condition_state, $alert->condition_state, $reason, null);
        $stats['resolved']++;
    }
}
