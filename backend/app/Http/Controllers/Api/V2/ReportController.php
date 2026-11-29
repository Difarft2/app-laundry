<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Report\IndexRequest;
use App\Http\Requests\Api\V2\Report\ReportRequest;
use App\Http\Resources\Api\V2\Report\ReportDataResource;
use App\Http\Resources\Api\V2\Report\ReportDefinitionResource;
use App\Http\Resources\Api\V2\Report\ReportDrilldownResource;
use App\Models\User;
use App\Services\V2\Report\ReportAccessService;
use App\Services\V2\Report\ReportService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\JsonResponse;

final class ReportController extends V2Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportAccessService $access,
        private readonly BiAccessService $biAccess,
    ) {
    }

    public function index(IndexRequest $request): JsonResponse
    {
        $user = $this->actor($request);
        $definitions = [];

        foreach ($this->reports->definitions() as $id => $definition) {
            if (! $this->biAccess->has($user, $definition['access']['permissions'])) {
                continue;
            }

            if (! $user->hasRole($definition['access']['roles'])) {
                continue;
            }

            $definitions[$id] = $definition;
        }

        return $this->success(ReportDefinitionResource::collection(array_values($definitions)));
    }

    public function show(ReportRequest $request, string $report): JsonResponse
    {
        $user = $this->actor($request);
        $this->access->assertCanView($report, $user);

        $data = $this->reports->data($report, $this->filters($request, $user));

        return $this->success(new ReportDataResource($data));
    }

    public function drilldown(ReportRequest $request, string $report): JsonResponse
    {
        $user = $this->actor($request);
        $this->access->assertCanView($report, $user);

        $data = $this->reports->drilldown($report, $this->filters($request, $user));

        return $this->success(new ReportDrilldownResource($data));
    }

    /**
     * @param  ReportRequest  $request
     * @return array<string, mixed>
     */
    private function filters($request, User $user): array
    {
        $filters = $request->validated();
        $filters['creator'] = [
            'id' => $user->getKey(),
            'name' => (string) $user->name,
        ];

        return $filters;
    }
}
