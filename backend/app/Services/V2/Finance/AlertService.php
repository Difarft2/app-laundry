<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\FinanceAlert;
use App\Models\V2\FinanceAlertEvent;
use App\Models\V2\FinanceAlertRead;
use App\Models\V2\FinanceAlertRule;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AlertService
{
    public function __construct(private readonly BiClock $clock, private readonly BiAuditService $audit) {}

    /** @return array<string,mixed> */
    public function list(array $filters, User $actor): array
    {
        $q = FinanceAlert::query()->with(['rule']);
        if (!empty($filters['condition_status'])) $q->where('condition_status', $filters['condition_status']);
        if (!empty($filters['category'])) $q->where('category', $filters['category']);
        if (!empty($filters['priority'])) $q->where('priority', $filters['priority']);
        if (!empty($filters['rule_key'])) $q->where('rule_key', $filters['rule_key']);
        if (!empty($filters['period_key'])) $q->where('period_key', $filters['period_key']);
        if (!empty($filters['entity_type'])) $q->where('entity_type', $filters['entity_type']);
        if (isset($filters['read_state'])) {
            if ($filters['read_state'] === 'unread') {
                $q->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $actor->id));
            } elseif ($filters['read_state'] === 'read') {
                $q->whereHas('reads', fn ($r) => $r->where('user_id', $actor->id));
            }
        }

        $alerts = $q->orderByRaw("FIELD(condition_status,'active','acknowledged','resolved','dismissed')")
            ->orderByRaw("FIELD(priority,'critical','high','medium','low')")
            ->orderByDesc('detected_at')
            ->orderByDesc('id_finance_alert')
            ->limit(min((int)($filters['limit'] ?? 100), 200))
            ->get();

        $readMap = FinanceAlertRead::query()
            ->where('user_id', $actor->id)
            ->whereIn('finance_alert_id', $alerts->pluck('id_finance_alert')->all())
            ->get()->keyBy('finance_alert_id');

        $unreadCount = FinanceAlert::query()->whereIn('condition_status', ['active', 'acknowledged'])
            ->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $actor->id))
            ->count();

        return [
            'items' => $alerts->map(fn (FinanceAlert $a) => $this->serializeListItem($a, $readMap->get($a->id_finance_alert)))->values()->all(),
            'summary' => [
                'unread_active_count' => $unreadCount,
                'total' => $alerts->count(),
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function detail(FinanceAlert $alert, User $actor): array
    {
        $alert->load(['events' => fn ($q) => $q->orderByDesc('occurred_at')->limit(100), 'rule']);
        $read = FinanceAlertRead::query()->where('finance_alert_id', $alert->id_finance_alert)->where('user_id', $actor->id)->first();
        $episodeHistory = FinanceAlert::query()
            ->where('episode_group_key', $alert->episode_group_key)
            ->orderByDesc('detected_at')->orderByDesc('id_finance_alert')->limit(20)
            ->get(['id_finance_alert','condition_status','condition_state','detected_at','resolved_at','previous_alert_id']);

        return array_merge($this->serializeListItem($alert, $read), [
            'episode_history' => $episodeHistory->map(fn ($e) => [
                'id_finance_alert' => $e->id_finance_alert,
                'condition_status' => $e->condition_status,
                'condition_state' => $e->condition_state,
                'detected_at' => optional($e->detected_at)->toDateTimeString(),
                'resolved_at' => optional($e->resolved_at)->toDateTimeString(),
                'previous_alert_id' => $e->previous_alert_id,
            ])->values()->all(),
            'condition_history' => $alert->events->map(fn (FinanceAlertEvent $ev) => [
                'action' => $ev->action,
                'from_status' => $ev->from_status,
                'to_status' => $ev->to_status,
                'from_condition_state' => $ev->from_condition_state,
                'to_condition_state' => $ev->to_condition_state,
                'reason' => $ev->reason,
                'actor_name' => $ev->actor_name,
                'occurred_at' => optional($ev->occurred_at)->toDateTimeString(),
                'metadata' => $ev->metadata,
            ])->values()->all(),
            'events' => $alert->events->map(fn (FinanceAlertEvent $ev) => [
                'action' => $ev->action, 'from_status' => $ev->from_status, 'to_status' => $ev->to_status,
                'reason' => $ev->reason, 'actor_name' => $ev->actor_name, 'occurred_at' => optional($ev->occurred_at)->toDateTimeString(),
            ])->values()->all(),
            'intended_recipient' => [
                'action_owner_role' => $alert->action_owner_role,
                'action_owner_user_id' => $alert->action_owner_user_id,
                'action_scope' => $alert->action_scope,
            ],
            'data_quality_flags' => $alert->metadata['data_quality_flags'] ?? [],
            'related_links' => $alert->metadata['related_links'] ?? ($alert->source_url ? [['label' => 'Sumber', 'url' => $alert->source_url]] : []),
        ]);
    }

    public function markRead(FinanceAlert $alert, User $actor): array
    {
        $read = FinanceAlertRead::query()->firstOrCreate(
            ['finance_alert_id' => $alert->id_finance_alert, 'user_id' => $actor->id],
            ['read_at' => $this->clock->now(), 'read_channel' => 'in_app']
        );
        return ['alert_id' => $alert->id_finance_alert, 'user_id' => $actor->id, 'read_at' => optional($read->read_at)->toDateTimeString(), 'read_channel' => $read->read_channel];
    }

    public function acknowledge(FinanceAlert $alert, User $actor, ?string $reason = null): FinanceAlert
    {
        return DB::transaction(function () use ($alert, $actor, $reason): FinanceAlert {
            $a = FinanceAlert::query()->whereKey($alert->id_finance_alert)->lockForUpdate()->firstOrFail();
            if ($a->condition_status !== 'active') {
                throw ValidationException::withMessages(['alert' => 'Hanya alert aktif yang dapat diakui.']);
            }
            $from = $a->condition_status;
            $a->condition_status = 'acknowledged';
            $a->acknowledged_at = $this->clock->now();
            $a->updated_by = $actor->id; $a->updated_by_name = $actor->name;
            $a->save();
            $this->event($a, 'acknowledge', $from, 'acknowledged', $a->condition_state, $a->condition_state, $reason, $actor);
            $this->audit->record('finance_alert', $a->id_finance_alert, 'acknowledge', $actor, $reason, ['condition_status' => $from], ['condition_status' => 'acknowledged']);
            return $a->fresh();
        });
    }

    public function dismiss(FinanceAlert $alert, User $actor, ?string $reason = null): FinanceAlert
    {
        return DB::transaction(function () use ($alert, $actor, $reason): FinanceAlert {
            $a = FinanceAlert::query()->whereKey($alert->id_finance_alert)->lockForUpdate()->firstOrFail();
            if (!in_array($a->condition_status, ['active', 'acknowledged'], true)) {
                throw ValidationException::withMessages(['alert' => 'Alert sudah tidak aktif.']);
            }
            // Policy: jangan dismiss selisih finansial kritis tanpa jejak; reason wajib.
            $critical = in_array($a->rule_key, ['reconciliation.unresolved_difference'], true) || $a->priority === 'critical';
            if ($critical && trim((string)$reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan wajib untuk dismiss alert kritis/selisih finansial.']);
            }
            $from = $a->condition_status;
            $a->condition_status = 'dismissed';
            $a->dismissed_at = $this->clock->now();
            $a->active_dedup_key = null;
            $a->updated_by = $actor->id; $a->updated_by_name = $actor->name;
            $a->save();
            $this->event($a, 'dismiss', $from, 'dismissed', $a->condition_state, $a->condition_state, $reason, $actor);
            $this->audit->record('finance_alert', $a->id_finance_alert, 'dismiss', $actor, $reason, ['condition_status' => $from], ['condition_status' => 'dismissed']);
            return $a->fresh();
        });
    }

    /** @return array<string,mixed> */
    public function listRules(): array
    {
        $rules = FinanceAlertRule::query()->orderBy('category')->orderBy('rule_key')->get();
        return ['items' => $rules->map(fn (FinanceAlertRule $r) => [
            'id_finance_alert_rule' => $r->id_finance_alert_rule,
            'rule_key' => $r->rule_key, 'category' => $r->category, 'default_priority' => $r->default_priority,
            'is_enabled' => (bool)$r->is_enabled, 'config' => $r->config, 'description' => $r->description,
            'updated_by_name' => $r->updated_by_name, 'updated_at' => optional($r->updated_at)->toDateTimeString(),
        ])->values()->all()];
    }

    /** @param array<string,mixed> $data */
    public function updateRule(FinanceAlertRule $rule, array $data, User $actor): FinanceAlertRule
    {
        return DB::transaction(function () use ($rule, $data, $actor): FinanceAlertRule {
            $r = FinanceAlertRule::query()->whereKey($rule->id_finance_alert_rule)->lockForUpdate()->firstOrFail();
            $before = $r->toArray();
            if (array_key_exists('is_enabled', $data)) $r->is_enabled = (bool)$data['is_enabled'];
            if (array_key_exists('default_priority', $data)) $r->default_priority = (string)$data['default_priority'];
            if (array_key_exists('config', $data)) $r->config = is_array($data['config']) ? $data['config'] : $r->config;
            if (array_key_exists('description', $data)) $r->description = $data['description'];
            $r->updated_by = $actor->id; $r->updated_by_name = $actor->name;
            $r->save();
            $this->audit->record('finance_alert_rule', $r->id_finance_alert_rule, 'update', $actor, $data['reason'] ?? null, $before, $r->fresh()->toArray());
            return $r->fresh();
        });
    }

    public function recordEvent(FinanceAlert $alert, string $action, ?string $fromStatus, ?string $toStatus, ?string $fromState, ?string $toState, ?string $reason, ?User $actor, array $metadata = []): void
    {
        $this->event($alert, $action, $fromStatus, $toStatus, $fromState, $toState, $reason, $actor, $metadata);
    }

    private function event(FinanceAlert $alert, string $action, ?string $fromStatus, ?string $toStatus, ?string $fromState, ?string $toState, ?string $reason, ?User $actor, array $metadata = []): void
    {
        FinanceAlertEvent::create([
            'finance_alert_id' => $alert->id_finance_alert,
            'action' => $action, 'from_status' => $fromStatus, 'to_status' => $toStatus,
            'from_condition_state' => $fromState, 'to_condition_state' => $toState,
            'reason' => $reason, 'metadata' => $metadata ?: null,
            'actor_id' => $actor?->id, 'actor_name' => $actor?->name ?? 'system',
            'occurred_at' => $this->clock->now(),
        ]);
    }

    /** @return array<string,mixed> */
    private function serializeListItem(FinanceAlert $a, ?FinanceAlertRead $read): array
    {
        return [
            'id' => $a->id_finance_alert,
            'episode_group_key' => $a->episode_group_key,
            'previous_alert_id' => $a->previous_alert_id,
            'rule_key' => $a->rule_key,
            'category' => $a->category,
            'priority' => $a->priority,
            'condition_status' => $a->condition_status,
            'condition_state' => $a->condition_state,
            'title' => $a->title,
            'message' => $a->message,
            'entity_type' => $a->entity_type,
            'entity_id' => $a->entity_id,
            'period_key' => $a->period_key,
            'detected_at' => optional($a->detected_at)->toDateTimeString(),
            'updated_at' => optional($a->updated_at)->toDateTimeString(),
            'condition_signature' => $a->condition_signature,
            'current_values' => $a->current_values,
            'action_owner' => ['role' => $a->action_owner_role, 'user_id' => $a->action_owner_user_id, 'scope' => $a->action_scope],
            'source_url' => $a->source_url,
            'my_read_state' => $read ? 'read' : 'unread',
            'my_read_at' => optional($read?->read_at)->toDateTimeString(),
        ];
    }
}
