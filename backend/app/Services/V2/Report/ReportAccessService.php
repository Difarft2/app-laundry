<?php

namespace App\Services\V2\Report;

use App\Models\User;
use App\Services\V2\Shared\BiAccessService;
use InvalidArgumentException;

/**
 * Satu titik penegakan hak akses laporan dan ekspor.
 *
 * Karyawan hanya dapat melihat laporan operasional. Ekspor hanya Owner/Admin
 * dan memerlukan bi.export, sehingga data yang diekspor tidak pernah melebihi
 * data yang boleh dilihat pengguna.
 */
final class ReportAccessService
{
    public function __construct(
        private readonly ReportDefinitionCatalog $catalog,
        private readonly BiAccessService $access,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function assertCanView(string $reportId, User $user): array
    {
        try {
            $definition = $this->catalog->find($reportId);
        } catch (InvalidArgumentException) {
            abort(404, 'Laporan tidak ditemukan.');
        }

        $this->access->allow($user, $definition['access']['permissions']);

        return $definition;
    }

    /**
     * @return array<string, mixed>
     */
    public function assertCanExport(string $reportId, User $user): array
    {
        $definition = $this->assertCanView($reportId, $user);

        $this->access->allow($user, $definition['access']['export_permissions']);

        abort_unless(
            $user->hasRole($definition['access']['export_roles']),
            403,
            'Ekspor laporan hanya untuk Owner atau Admin.'
        );

        return $definition;
    }
}
