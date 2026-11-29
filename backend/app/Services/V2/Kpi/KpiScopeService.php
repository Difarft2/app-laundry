<?php

namespace App\Services\V2\Kpi;

use App\Models\User;
use App\Services\V2\Shared\BiAccessService;

/**
 * Server-side KPI scoping. Financial KPIs require bi.finance.view,
 * operational KPIs require bi.reports.operational.view, and a Kurir only ever
 * sees logistics KPIs limited to tasks assigned to that courier.
 */
final class KpiScopeService
{
    /** @var list<string> */
    private const OPERATIONAL_CODES = [
        'F-08', 'F-18', 'F-19', 'F-20',
    ];

    public function __construct(private readonly BiAccessService $access)
    {
    }

    /**
     * @return list<string>
     */
    public function codesFor(User $user): array
    {
        // Do not require bi.dashboard.view here: the controller is reached by
        // scoped dashboard routes that carry their own permission middleware.
        // The fallback below still denies users without a KPI scope.
        if ($this->access->has($user, 'bi.finance.view')) {
            return KpiDefinitions::codes();
        }

        if ($this->access->has($user, 'bi.reports.operational.view')) {
            return $this->operationalCodes();
        }

        if ($this->access->has($user, 'bi.logistics.view')) {
            return KpiDefinitions::codesForGroup(KpiDefinitions::GROUP_LOGISTICS);
        }

        abort(403, 'Tidak ada akses KPI.');
    }

    /**
     * @return list<string>
     */
    public function operationalCodes(): array
    {
        return array_values(array_merge(
            KpiDefinitions::codesForGroup(KpiDefinitions::GROUP_ORDERS),
            KpiDefinitions::codesForGroup(KpiDefinitions::GROUP_SERVICES),
            KpiDefinitions::codesForGroup(KpiDefinitions::GROUP_LOGISTICS),
            self::OPERATIONAL_CODES
        ));
    }

    /**
     * @return list<string>
     */
    public function courierCodes(): array
    {
        return KpiDefinitions::codesForGroup(KpiDefinitions::GROUP_LOGISTICS);
    }

    public function courierScope(User $user): ?int
    {
        if ($user->hasRole('kurir')) {
            return (int) $user->getKey();
        }

        $hasBroadAccess = $this->access->has($user, 'bi.finance.view')
            || $this->access->has($user, 'bi.reports.operational.view');

        return $hasBroadAccess ? null : (int) $user->getKey();
    }

    public function assertCanView(User $user, string $code): void
    {
        $code = strtoupper($code);

        if (! in_array($code, $this->codesFor($user), true)) {
            abort(403, "KPI {$code} tidak tersedia untuk peran Anda.");
        }
    }

    public function assertFinancial(User $user): void
    {
        $this->access->allow($user, ['bi.dashboard.view', 'bi.finance.view']);
    }

    public function assertOperational(User $user): void
    {
        $this->access->allow($user, ['bi.dashboard.view', 'bi.reports.operational.view']);
    }

    public function assertLogistics(User $user): void
    {
        $this->access->allow($user, ['bi.dashboard.view', 'bi.logistics.view']);
    }
}
