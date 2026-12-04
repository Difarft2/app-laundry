<?php

namespace App\Services\V2\Logistics;

use App\Models\AntarJemput;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\Region;
use App\Services\V2\Expense\ExpenseService;
use App\Services\V2\Region\RegionService;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * V2 pickup/delivery tasks. Couriers only see and update their own tasks;
 * outlet staff verify landing requests before they can be linked to an order.
 * Source cancellation never changes the status of an incurred expense.
 */
final class LogisticsService
{
    private const TRANSITIONS = [
        'menunggu_verifikasi' => ['menunggu', 'gagal'],
        'menunggu' => ['ditugaskan', 'gagal'],
        'ditugaskan' => ['menuju_lokasi', 'gagal'],
        'menuju_lokasi' => ['barang_diambil', 'barang_diantar', 'menuju_laundry', 'gagal'],
        'barang_diambil' => ['menuju_laundry', 'gagal'],
        'menuju_laundry' => ['pakaian_sampai_laundry', 'gagal'],
        'pakaian_sampai_laundry' => ['selesai', 'gagal'],
        'barang_diantar' => ['selesai', 'gagal'],
        'selesai' => [],
        'gagal' => [],
    ];

    private const STATUSES = [
        'menunggu_verifikasi',
        'menunggu',
        'ditugaskan',
        'menuju_lokasi',
        'barang_diambil',
        'barang_diantar',
        'menuju_laundry',
        'pakaian_sampai_laundry',
        'selesai',
        'gagal',
    ];

    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAccessService $access,
        private readonly BiAuditService $audit,
        private readonly ExpenseService $expenseService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTask(array $data, User $actor): AntarJemput
    {
        $this->access->allow($actor, 'bi.logistics.manage');

        $sumber = (string) ($data['sumber'] ?? 'internal');
        abort_unless(in_array($sumber, ['internal', 'landing'], true), 422, 'Sumber tugas tidak valid.');

        $orderId = isset($data['id_pesanan']) ? (int) $data['id_pesanan'] : null;
        $landingReference = $this->nullableString($data['landing_reference'] ?? null);

        if ($sumber === 'internal') {
            throw_if($orderId === null, ValidationException::withMessages([
                'id_pesanan' => 'Tugas internal wajib ditautkan ke pesanan.',
            ]));
            $this->assertActiveOrder($orderId);
        } else {
            throw_if($orderId !== null, ValidationException::withMessages([
                'id_pesanan' => 'Pickup landing ditautkan ke pesanan setelah diverifikasi outlet.',
            ]));
            throw_if($landingReference === null, ValidationException::withMessages([
                'landing_reference' => 'Referensi permintaan landing wajib diisi.',
            ]));
            throw_if(isset($data['id_kurir']), ValidationException::withMessages([
                'id_kurir' => 'Tugas landing belum dapat ditugaskan sebelum diverifikasi outlet.',
            ]));
        }

        $this->validateRegion($data);

        $courierId = isset($data['id_kurir']) ? (int) $data['id_kurir'] : null;

        if ($courierId !== null) {
            $this->assertAssignableCourier($courierId);
        }

        $status = $sumber === 'landing'
            ? 'menunggu_verifikasi'
            : ($courierId !== null ? 'ditugaskan' : 'menunggu');
        $actualCost = $this->positiveAmountOrNull($data['biaya_aktual'] ?? null);

        return DB::transaction(function () use (
            $data,
            $actor,
            $sumber,
            $orderId,
            $landingReference,
            $courierId,
            $status,
            $actualCost
        ): AntarJemput {
            $task = AntarJemput::create([
                'id_pesanan' => $orderId,
                'id_kurir' => $courierId,
                'sumber' => $sumber,
                'jenis_antar_jemput' => (string) $data['jenis_antar_jemput'],
                'status_antar_jemput' => $status,
                'alamat_tujuan' => (string) $data['alamat_tujuan'],
                'nama_penerima' => $this->nullableString($data['nama_penerima'] ?? null),
                'no_hp_penerima' => $this->nullableString($data['no_hp_penerima'] ?? null),
                'jadwal' => $this->nullableString($data['jadwal'] ?? null),
                'catatan' => $this->nullableString($data['catatan'] ?? null),
                'provinsi_code' => $this->nullableString($data['provinsi_code'] ?? null),
                'kota_kabupaten_code' => $this->nullableString($data['kota_kabupaten_code'] ?? null),
                'kecamatan_code' => $this->nullableString($data['kecamatan_code'] ?? null),
                'landing_reference' => $landingReference,
                'biaya_aktual' => $actualCost,
            ]);

            $this->writeTaskHistory(
                $task,
                null,
                $status,
                $actor,
                $sumber === 'landing'
                    ? 'Permintaan pickup landing menunggu verifikasi outlet.'
                    : 'Tugas antar-jemput internal dibuat.',
            );

            $this->audit->record(
                'antar_jemput',
                $task->getKey(),
                'task_created',
                $actor,
                $this->nullableString($data['catatan'] ?? null),
                [],
                $this->snapshot($task),
            );

            return $this->loadRelations($task);
        });
    }

    /**
     * Outlet verification is mandatory before a landing task may be assigned
     * or linked to an order (Q-19).
     *
     * @param  array<string, mixed>  $data
     */
    public function verifyLanding(AntarJemput $task, array $data, User $actor): AntarJemput
    {
        $this->assertOutletStaff($actor, 'bi.logistics.update');

        abort_unless($task->sumber === 'landing', 422, 'Hanya tugas landing yang perlu diverifikasi.');
        abort_if($task->void_at !== null, 422, 'Tugas sudah di-void.');

        $reason = $this->nullableString($data['keterangan'] ?? null);

        return DB::transaction(function () use ($task, $actor, $reason): AntarJemput {
            $locked = $this->lockTask($task);

            abort_unless(
                $locked->status_antar_jemput === 'menunggu_verifikasi',
                422,
                'Permintaan ini sudah diverifikasi atau ditolak.',
            );

            $before = $this->snapshot($locked);
            $now = $this->clock->nowForDatabase();

            $locked->update([
                'status_antar_jemput' => 'menunggu',
                'verified_at' => $now,
                'verified_by' => $actor->id,
            ]);

            $this->writeTaskHistory(
                $locked,
                'menunggu_verifikasi',
                'menunggu',
                $actor,
                $reason ?? 'Permintaan landing diverifikasi petugas outlet.',
            );

            $this->audit->record(
                'antar_jemput',
                $locked->getKey(),
                'task_landing_verified',
                $actor,
                $reason,
                $before,
                $this->snapshot($locked),
            );

            return $this->loadRelations($locked);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assign(AntarJemput $task, array $data, User $actor): AntarJemput
    {
        $this->access->allow($actor, 'bi.logistics.manage');

        abort_if($task->void_at !== null, 422, 'Tugas sudah di-void.');
        abort_unless(
            in_array($task->status_antar_jemput, ['menunggu', 'ditugaskan'], true),
            422,
            'Kurir hanya dapat diubah sebelum tugas berjalan.',
        );

        $courierId = (int) ($data['id_kurir'] ?? 0);
        $this->assertAssignableCourier($courierId);

        if ((int) $task->id_kurir === $courierId) {
            abort(422, 'Tugas sudah ditugaskan ke kurir tersebut.');
        }

        return DB::transaction(function () use ($task, $actor, $courierId): AntarJemput {
            $locked = $this->lockTask($task);

            abort_if($locked->sumber === 'landing' && $locked->verified_at === null, 422, 'Verifikasi outlet diperlukan sebelum penugasan.');
            abort_unless(
                in_array($locked->status_antar_jemput, ['menunggu', 'ditugaskan'], true),
                422,
                'Tugas sudah berjalan atau selesai.',
            );

            $before = $this->snapshot($locked);
            $statusBefore = $locked->status_antar_jemput;
            $courier = User::withTrashed()->findOrFail($courierId);

            $locked->update([
                'id_kurir' => $courierId,
                'status_antar_jemput' => 'ditugaskan',
            ]);

            $this->writeTaskHistory(
                $locked,
                $statusBefore,
                'ditugaskan',
                $actor,
                'Kurir ditugaskan: '.$courier->name,
            );

            $this->audit->record(
                'antar_jemput',
                $locked->getKey(),
                'task_assigned',
                $actor,
                null,
                $before,
                $this->snapshot($locked),
            );

            return $this->loadRelations($locked);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStatus(AntarJemput $task, string $status, array $data, User $actor): AntarJemput
    {
        $this->access->allow($actor, 'bi.delivery.update-status');

        abort_unless(in_array($status, self::STATUSES, true), 422, 'Status tugas tidak valid.');
        abort_if($task->void_at !== null, 422, 'Tugas sudah di-void.');
        abort_if($task->trashed(), 422, 'Tugas sudah dihapus.');

        if ($actor->hasRole('kurir')) {
            abort_if(
                (int) $task->id_kurir !== (int) $actor->id,
                403,
                'Kurir hanya dapat memperbarui tugas miliknya.',
            );
        }

        abort_unless(
            in_array($status, self::TRANSITIONS[$task->status_antar_jemput] ?? [], true),
            422,
            "Status tidak dapat diubah dari {$task->status_antar_jemput} ke {$status}.",
        );

        abort_if(
            $task->sumber === 'landing'
                && $task->verified_at === null
                && $status !== 'gagal',
            422,
            'Verifikasi outlet diperlukan sebelum tugas diproses.',
        );

        abort_if(
            $status === 'ditugaskan' && $task->id_kurir === null,
            422,
            'Tugaskan kurir terlebih dahulu.',
        );

        abort_if(
            $status === 'selesai' && $task->id_kurir === null,
            422,
            'Tugas hanya dapat diselesaikan setelah ditugaskan ke kurir.',
        );

        abort_if(
            $status === 'barang_diantar' && $task->jenis_antar_jemput !== 'pengantaran',
            422,
            'Status barang diantar hanya untuk tugas pengantaran.',
        );

        abort_if(
            in_array($status, ['barang_diambil', 'menuju_laundry', 'pakaian_sampai_laundry'], true)
                && $task->jenis_antar_jemput !== 'penjemputan',
            422,
            'Status ini hanya untuk tugas penjemputan.',
        );

        $actualCost = array_key_exists('biaya_aktual', $data)
            ? $this->positiveAmountOrNull($data['biaya_aktual'])
            : $this->positiveAmountOrNull($task->biaya_aktual);

        return DB::transaction(function () use ($task, $actor, $status, $data, $actualCost): AntarJemput {
            $locked = $this->lockTask($task);

            abort_unless(
                in_array($status, self::TRANSITIONS[$locked->status_antar_jemput] ?? [], true),
                422,
                'Status tugas berubah saat permintaan diproses.',
            );

            $before = $this->snapshot($locked);
            $statusBefore = $locked->status_antar_jemput;
            $payload = [
                'status_antar_jemput' => $status,
                'biaya_aktual' => $actualCost,
            ];

            if (array_key_exists('nama_penerima', $data)) {
                $payload['nama_penerima'] = $this->nullableString($data['nama_penerima']);
            }

            if ($status === 'selesai') {
                // Q-23: completion time and the confirming actor are recorded.
                $payload['tanggal_selesai'] = $this->clock->nowForDatabase();
            }

            $locked->update($payload);

            $historyReason = $this->nullableString($data['keterangan'] ?? null)
                ?? ($status === 'selesai'
                    ? 'Tugas diselesaikan; biaya aktual dicatat jika tersedia.'
                    : null);

            $this->writeTaskHistory($locked, $statusBefore, $status, $actor, $historyReason);

            $expense = null;

            if ($status === 'selesai' && $actualCost !== null) {
                // Q-12: automatic expense is recorded when the task completes.
                $expense = $this->expenseService->createAutomaticForTask($locked->refresh());
            }

            $this->audit->record(
                'antar_jemput',
                $locked->getKey(),
                'task_status_changed',
                $actor,
                $historyReason,
                $before,
                array_merge($this->snapshot($locked), [
                    'expense_id' => $expense?->getKey(),
                    'expense_duplicate_key' => $expense?->duplicate_key,
                ]),
            );

            return $this->loadRelations($locked);
        });
    }

    public function linkOrder(AntarJemput $task, int $orderId, User $actor): AntarJemput
    {
        $this->access->allow($actor, 'bi.logistics.manage');

        abort_if($task->void_at !== null, 422, 'Tugas sudah di-void.');
        $this->assertActiveOrder($orderId);

        if ($task->id_pesanan !== null) {
            abort_if((int) $task->id_pesanan !== $orderId, 422, 'Tugas sudah ditautkan ke pesanan lain.');

            return $this->loadRelations($task);
        }

        abort_if(
            $task->sumber === 'landing' && $task->verified_at === null,
            422,
            'Pickup landing wajib diverifikasi outlet sebelum ditautkan ke pesanan.',
        );

        return DB::transaction(function () use ($task, $orderId, $actor): AntarJemput {
            $locked = $this->lockTask($task);

            abort_if($locked->id_pesanan !== null, 422, 'Tugas sudah ditautkan ke pesanan lain.');
            abort_if(
                $locked->sumber === 'landing' && $locked->verified_at === null,
                422,
                'Pickup landing wajib diverifikasi outlet sebelum ditautkan ke pesanan.',
            );

            $before = $this->snapshot($locked);
            $locked->update(['id_pesanan' => $orderId]);

            $this->writeTaskHistory(
                $locked,
                $locked->status_antar_jemput,
                $locked->status_antar_jemput,
                $actor,
                'Tugas ditautkan ke pesanan #'.$orderId.' setelah verifikasi pakaian.',
            );

            $this->audit->record(
                'antar_jemput',
                $locked->getKey(),
                'task_order_linked',
                $actor,
                null,
                $before,
                $this->snapshot($locked),
            );

            return $this->loadRelations($locked);
        });
    }

    /**
     * Voiding the source task is intentionally independent from expense
     * status. An incurred non-refundable expense remains "berlaku".
     */
    public function void(AntarJemput $task, User $actor, string $reason): AntarJemput
    {
        $this->access->allow($actor, ['bi.logistics.manage', 'bi.void.manage']);

        abort_unless($actor->hasRole(['owner', 'admin']), 403, 'Void tugas hanya untuk Owner/Admin.');
        abort_if($task->void_at !== null, 422, 'Tugas sudah di-void.');
        abort_if(trim($reason) === '', 422, 'Alasan void wajib dicatat.');

        return DB::transaction(function () use ($task, $actor, $reason): AntarJemput {
            $locked = $this->lockTask($task);
            abort_if($locked->void_at !== null, 422, 'Tugas sudah di-void.');

            $before = $this->snapshot($locked);
            $statusBefore = $locked->status_antar_jemput;
            $now = $this->clock->nowForDatabase();

            $locked->update([
                'status_antar_jemput' => 'gagal',
                'void_at' => $now,
                'void_by' => $actor->id,
                'void_reason' => $reason,
            ]);

            $this->writeTaskHistory($locked, $statusBefore, 'gagal', $actor, $reason);

            $this->audit->record(
                'antar_jemput',
                $locked->getKey(),
                'task_voided',
                $actor,
                $reason,
                $before,
                $this->snapshot($locked),
            );

            // Traceability only: no expense status mutation. Q-12.5 requires
            // the finance owner/admin to decide cancellation separately.
            $expense = \App\Models\Pengeluaran::withTrashed()
                ->where('source_type', ExpenseService::SOURCE_TYPE_TASK)
                ->where('source_id', $locked->getKey())
                ->where('source_component', ExpenseService::SOURCE_COMPONENT_TASK_COST)
                ->first();

            if ($expense !== null) {
                $this->audit->record(
                    'pengeluaran',
                    $expense->getKey(),
                    'expense_source_voided',
                    $actor,
                    $reason,
                    [],
                    [
                        'source_type' => ExpenseService::SOURCE_TYPE_TASK,
                        'source_id' => $locked->getKey(),
                        'status_pengeluaran' => $expense->status_pengeluaran,
                        'biaya_benar_dikeluarkan' => (bool) $expense->biaya_benar_dikeluarkan,
                        'tidak_dapat_dikembalikan' => (bool) $expense->tidak_dapat_dikembalikan,
                    ],
                );
            }

            return $this->loadRelations($locked);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateRegion(array $data): void
    {
        $provinsi = $this->nullableString($data['provinsi_code'] ?? null);
        $kota = $this->nullableString($data['kota_kabupaten_code'] ?? null);
        $kecamatan = $this->nullableString($data['kecamatan_code'] ?? null);

        if ($provinsi === null && $kota === null && $kecamatan === null) {
            return;
        }

        throw_if(
            $provinsi === null || $kota === null || $kecamatan === null,
            ValidationException::withMessages([
                'region' => 'Rantai provinsi, kota/kabupaten, dan kecamatan wajib lengkap.',
            ]),
        );

        if (class_exists(RegionService::class)) {
            $regionService = null;

            try {
                $regionService = app(RegionService::class);
            } catch (Throwable) {
                // Fall through to the local master check below.
            }

            if (is_object($regionService) && method_exists($regionService, 'validateChain')) {
                abort_unless(
                    (bool) $regionService->validateChain($provinsi, $kota, $kecamatan),
                    422,
                    'Rantai wilayah tidak valid pada master region.',
                );

                return;
            }
        }

        $validProvinsi = Region::query()->where('code', $provinsi)->where('level', 'provinsi')->where('aktif', true)->exists();
        $validKota = Region::query()
            ->where('code', $kota)
            ->where('level', 'kota_kabupaten')
            ->where('aktif', true)
            ->whereHas('parent', fn ($query) => $query->where('code', $provinsi))
            ->exists();
        $validKecamatan = Region::query()
            ->where('code', $kecamatan)
            ->where('level', 'kecamatan')
            ->where('aktif', true)
            ->whereHas('parent', fn ($query) => $query->where('code', $kota))
            ->exists();

        abort_unless($validProvinsi && $validKota && $validKecamatan, 422, 'Rantai wilayah tidak valid pada master region.');
    }

    private function assertOutletStaff(User $actor, string $permission): void
    {
        $this->access->allow($actor, $permission);
        abort_if($actor->hasRole('kurir'), 403, 'Verifikasi outlet tidak dapat dilakukan kurir.');
    }

    private function assertAssignableCourier(int $courierId): void
    {
        abort_if($courierId <= 0, 422, 'Kurir tidak valid.');

        $courier = User::role('kurir')->whereKey($courierId)->first();

        abort_if($courier === null, 422, 'Pengguna yang dipilih bukan kurir aktif.');
    }

    private function assertActiveOrder(int $orderId): void
    {
        $order = Pesanan::query()->whereKey($orderId)->first();

        abort_if($order === null || $order->void_at !== null, 422, 'Pesanan tidak ditemukan atau sudah di-void.');
    }

    private function lockTask(AntarJemput $task): AntarJemput
    {
        /** @var AntarJemput $locked */
        $locked = AntarJemput::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();

        return $locked;
    }

    private function positiveAmountOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $amount = $this->numbers->money($value);

        return $amount > 0 ? $amount : null;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function loadRelations(AntarJemput $task): AntarJemput
    {
        return $task->load(['pesanan', 'kurir', 'riwayatAntarJemput' => fn ($query) => $query
            ->with('user')
            ->latest('tanggal_perubahan')]);
    }

    private function writeTaskHistory(
        AntarJemput $task,
        ?string $before,
        string $after,
        User $actor,
        ?string $reason,
    ): void {
        $task->riwayatAntarJemput()->create([
            'id_user' => $actor->id,
            'status_sebelumnya' => $before,
            'status_selanjutnya' => $after,
            'keterangan' => $reason,
            'tanggal_perubahan' => $this->clock->nowForDatabase(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(AntarJemput $task): array
    {
        return [
            'id_antar_jemput' => $task->getKey(),
            'sumber' => $task->sumber,
            'id_pesanan' => $task->id_pesanan,
            'id_kurir' => $task->id_kurir,
            'landing_reference' => $task->landing_reference,
            'status_antar_jemput' => $task->status_antar_jemput,
            'verified_at' => $task->verified_at?->toDateTimeString(),
            'biaya_aktual' => $task->biaya_aktual === null ? null : (float) $task->biaya_aktual,
            'void_at' => $task->void_at?->toDateTimeString(),
        ];
    }
}
