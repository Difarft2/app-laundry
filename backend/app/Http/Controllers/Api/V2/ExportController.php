<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Report\ExportRequest;
use App\Models\User;
use App\Services\V2\Export\ExportService;
use App\Services\V2\Report\ReportAccessService;
use Illuminate\Http\Response;

final class ExportController extends V2Controller
{
    public function __construct(
        private readonly ExportService $exports,
        private readonly ReportAccessService $access,
    ) {
    }

    public function download(ExportRequest $request, string $report): Response
    {
        $user = $this->actor($request);
        $this->access->assertCanExport($report, $user);

        $validated = $request->validated();
        $format = strtolower((string) $validated['format']);
        $filters = $this->filters($validated, $user);

        $binary = $format === 'pdf'
            ? $this->exports->pdf($report, $filters)
            : $this->exports->xlsx($report, $filters);

        $filename = $this->exports->filename($report, $filters, $format);

        return response($binary, 200, [
            'Content-Type' => $this->exports->contentType($format),
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($binary),
            'X-Report-ID' => $report,
            'X-Export-Format' => $format,
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function filters(array $validated, User $user): array
    {
        unset($validated['format']);
        $validated['creator'] = [
            'id' => $user->getKey(),
            'name' => (string) $user->name,
        ];

        return $validated;
    }
}
