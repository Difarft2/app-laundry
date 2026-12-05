<?php

namespace Tests\Feature\V2;

use App\Models\AntarJemput;
use App\Models\Pengeluaran;
use App\Models\User;
use App\Models\V2\BiAuditTrail;
use App\Models\V2\ExpenseCategory;
use App\Models\V2\ExpenseStatusHistory;
use App\Services\V2\Expense\ExpenseService;
use App\Services\V2\Logistics\LogisticsService;
use Illuminate\Database\Eloquent\Collection;
use Tests\V2TestCase;
use Throwable;

class LogisticsExpenseTest extends V2TestCase
{
    protected $karyawan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
        $this->karyawan = $this->userWithRole('karyawan');
    }

    public function test_landing_pickup_is_linked_only_after_outlet_verification(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $kurir = $this->userWithRole('kurir');
        $logistics = app(LogisticsService::class);

        $task = $logistics->createTask($this->taskPayload('landing', [
            'landing_reference' => 'LR-2026-001',
            'jenis_antar_jemput' => 'penjemputan',
        ]), $owner);

        $this->assertSame('landing', $task->sumber);
        $this->assertSame('menunggu_verifikasi', $task->status_antar_jemput);
        $this->assertNull($task->id_pesanan);
        $this->assertNull($task->verified_at);
        $this->assertSame(1, $task->riwayatAntarJemput()->count());
        $this->assertSame('task_created', $this->taskAudits((int) $task->id_antar_jemput)->first()->action);

        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
            'no_hp' => '083000000001',
        ]);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/tasks/'.$task->id_antar_jemput.'/link-order',
            ['id_pesanan' => $order->id_pesanan]
        )->assertStatus(422);

        $this->assertNull($task->fresh()->id_pesanan);
        $this->assertSame(0, $this->taskAudits((int) $task->id_antar_jemput)
            ->where('action', 'task_order_linked')->count());

        $this->actingAs($kurir, 'sanctum')->postJson(
            '/api/v2/tasks/'.$task->id_antar_jemput.'/verify',
            ['keterangan' => 'Kurir mencoba verifikasi.']
        )->assertForbidden();

        $this->assertNull($task->fresh()->verified_at);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/tasks/'.$task->id_antar_jemput.'/verify',
            ['keterangan' => 'Pakaian sesuai permintaan landing.']
        )->assertOk()
            ->assertJsonPath('data.status_antar_jemput', 'menunggu')
            ->assertJsonPath('data.verified_by', $owner->id);

        $task = $task->fresh();
        $this->assertSame('2026-11-29 01:00:00', $task->verified_at->toDateTimeString());
        $this->assertSame($owner->id, $task->verified_by);

        $history = $task->riwayatAntarJemput()->orderBy('id_riwayat_antar_jemput')->get();
        $this->assertCount(2, $history);
        $this->assertSame('menunggu_verifikasi', $history[1]->status_sebelumnya);
        $this->assertSame('menunggu', $history[1]->status_selanjutnya);
        $this->assertSame('Pakaian sesuai permintaan landing.', $history[1]->keterangan);
        $this->assertSame($owner->id, $history[1]->id_user);

        $audit = $this->taskAudits((int) $task->id_antar_jemput)
            ->firstWhere('action', 'task_landing_verified');
        $this->assertNotNull($audit);
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame('Pakaian sesuai permintaan landing.', $audit->reason);
        $this->assertSame('menunggu_verifikasi', $audit->before['status_antar_jemput']);
        $this->assertSame('menunggu', $audit->after['status_antar_jemput']);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/tasks/'.$task->id_antar_jemput.'/link-order',
            ['id_pesanan' => $order->id_pesanan]
        )->assertOk()->assertJsonPath('data.id_pesanan', $order->id_pesanan);

        $task = $task->fresh()->load('pesanan');
        $this->assertSame($order->id_pesanan, $task->id_pesanan);
        $this->assertSame($order->kode_pesanan, $task->pesanan->kode_pesanan);
        $this->assertSame('menunggu', $task->status_antar_jemput);

        $history = $task->riwayatAntarJemput()->orderBy('id_riwayat_antar_jemput')->get();
        $this->assertCount(3, $history);
        $this->assertSame('menunggu', $history[2]->status_sebelumnya);
        $this->assertSame('menunggu', $history[2]->status_selanjutnya);
        $this->assertStringContainsString('ditautkan ke pesanan', (string) $history[2]->keterangan);

        $audit = $this->taskAudits((int) $task->id_antar_jemput)
            ->firstWhere('action', 'task_order_linked');
        $this->assertNotNull($audit);
        $this->assertNull($audit->before['id_pesanan']);
        $this->assertSame($order->id_pesanan, $audit->after['id_pesanan']);
        $this->assertSame($owner->id, $audit->actor_id);
    }

    public function test_completing_task_with_actual_cost_creates_one_automatic_expense(): void
    {
        $this->setClock('2026-11-29 10:00:00');
        $owner = $this->userWithRole('owner');
        $kurir = $this->userWithRole('kurir');
        $category = ExpenseCategory::query()->firstOrFail();
        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
            'no_hp' => '083000000002',
        ]);

        $task = app(LogisticsService::class)->createTask($this->taskPayload('internal', [
            'id_pesanan' => $order->id_pesanan,
            'id_kurir' => $kurir->id,
            'biaya_aktual' => 25000,
        ]), $owner);
        $this->assertSame('ditugaskan', $task->status_antar_jemput);

        $task = $this->completeTask($task, $this->karyawan);

        $this->assertSame('selesai', $task->status_antar_jemput);
        $this->assertSame('2026-11-29 03:00:00', $task->tanggal_selesai->toDateTimeString());
        $this->assertMoney(25000, $task->biaya_aktual);

        $expense = Pengeluaran::query()
            ->where('source_type', ExpenseService::SOURCE_TYPE_TASK)
            ->where('source_id', $task->id_antar_jemput)
            ->firstOrFail();

        $this->assertSame(1, Pengeluaran::query()->count());
        $this->assertStringStartsWith('PGL-V2-20261129-', $expense->kode_pengeluaran);
        $this->assertSame($category->id_kategori, $expense->kategori_id);
        $this->assertSame($category->nama_kategori, $expense->kategori);
        $this->assertStringContainsString('pengantaran', (string) $expense->deskripsi);
        $this->assertStringContainsString('#'.$task->id_antar_jemput, (string) $expense->deskripsi);
        $this->assertMoney(25000, $expense->jumlah);
        $this->assertSame('2026-11-29', $expense->tanggal->toDateString());
        $this->assertSame($kurir->id, $expense->id_user);
        $this->assertSame(ExpenseService::SOURCE_TYPE_TASK, $expense->source_type);
        $this->assertSame($task->id_antar_jemput, $expense->source_id);
        $this->assertSame(ExpenseService::SOURCE_COMPONENT_TASK_COST, $expense->source_component);
        $this->assertTrue($expense->is_automatic);
        $this->assertSame('berlaku', $expense->status_pengeluaran);
        $this->assertFalse($expense->biaya_benar_dikeluarkan);
        $this->assertFalse($expense->tidak_dapat_dikembalikan);
        $this->assertNull($expense->bukti_biaya);
        $this->assertSame('antar_jemput:'.$task->id_antar_jemput.':biaya_aktual', $expense->duplicate_key);

        $history = $expense->statusHistories()->firstOrFail();
        $this->assertNull($history->status_sebelumnya);
        $this->assertSame('berlaku', $history->status_selanjutnya);
        $this->assertFalse($history->biaya_benar_dikeluarkan);
        $this->assertFalse($history->tidak_dapat_dikembalikan);
        $this->assertNull($history->actor_id);
        $this->assertSame('system', $history->actor_name);
        $this->assertSame('2026-11-29 03:00:00', $history->occurred_at->toDateTimeString());

        $audit = BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('entity_id', $expense->id_pengeluaran)
            ->firstOrFail();
        $this->assertSame('expense_automatic_created', $audit->action);
        $this->assertNull($audit->actor_id);
        $this->assertSame($expense->duplicate_key, $audit->after['duplicate_key']);
        $this->assertMoney(25000, $audit->after['jumlah']);

        $taskAudit = $this->taskAudits((int) $task->id_antar_jemput)->last();
        $this->assertSame('task_status_changed', $taskAudit->action);
        $this->assertSame('selesai', $taskAudit->after['status_antar_jemput']);
        $this->assertSame($expense->id_pengeluaran, $taskAudit->after['expense_id']);
        $this->assertSame($expense->duplicate_key, $taskAudit->after['expense_duplicate_key']);

        $taskHistory = $task->riwayatAntarJemput()->latest('id_riwayat_antar_jemput')->firstOrFail();
        $this->assertSame('selesai', $taskHistory->status_selanjutnya);
        // History records the actual actor who performed 'selesai' (karyawan), not the order owner.
        $this->assertSame($this->karyawan->id, $taskHistory->id_user);
    }

    public function test_duplicate_automatic_expense_from_same_task_is_rejected(): void
    {
        $this->setClock('2026-11-29 10:00:00');
        $owner = $this->userWithRole('owner');
        $kurir = $this->userWithRole('kurir');
        $task = app(LogisticsService::class)->createTask($this->taskPayload('internal', [
            'id_pesanan' => $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
                'no_hp' => '083000000003',
            ])->id_pesanan,
            'id_kurir' => $kurir->id,
            'biaya_aktual' => 12500,
        ]), $owner);
        $task = $this->completeTask($task, $this->karyawan);

        $expense = Pengeluaran::query()->where('source_id', $task->id_antar_jemput)->firstOrFail();
        $expenseAuditsBefore = BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count();

        $duplicate = app(ExpenseService::class)->createAutomaticForTask($task->fresh());
        $this->assertNull($duplicate);
        $this->assertSame(1, Pengeluaran::query()->count());
        $this->assertSame($expenseAuditsBefore, BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count());

        try {
            app(LogisticsService::class)->updateStatus($task->fresh(), 'selesai', [], $this->karyawan);
            $this->fail('Tugas selesai tidak boleh diselesaikan ulang.');
        } catch (Throwable $exception) {
            $this->assertStringContainsString('Status tidak dapat diubah', $exception->getMessage());
        }

        $this->assertSame(1, Pengeluaran::query()->count());
        $this->assertSame($expense->duplicate_key, Pengeluaran::query()->firstOrFail()->duplicate_key);
    }

    public function test_task_without_system_cost_uses_manual_expense_with_actual_amount(): void
    {
        $this->setClock('2026-11-29 10:00:00');
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $kurir = $this->userWithRole('kurir');
        $category = ExpenseCategory::query()->firstOrFail();

        $task = app(LogisticsService::class)->createTask($this->taskPayload('internal', [
            'id_pesanan' => $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
                'no_hp' => '083000000004',
            ])->id_pesanan,
            'id_kurir' => $kurir->id,
        ]), $owner);
        $task = $this->completeTask($task, $this->karyawan);

        $this->assertNull($task->biaya_aktual);
        $this->assertSame(0, Pengeluaran::query()->count());
        $this->assertNull($this->taskAudits((int) $task->id_antar_jemput)->last()->after['expense_id']);

        $payload = [
            'kategori_id' => $category->id_kategori,
            'deskripsi' => 'Biaya parkir kurir',
            'jumlah' => 17500.50,
            'tanggal' => '2026-11-29',
            'biaya_benar_dikeluarkan' => true,
            'bukti_biaya' => 'Nota-PARK-1',
        ];

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/expenses', $payload);
        $response->assertCreated()->assertJsonPath('data.jumlah', 17500.5);

        $expense = Pengeluaran::query()->findOrFail($response->json('data.id_pengeluaran'));
        $this->assertFalse($expense->is_automatic);
        $this->assertNotNull($expense->duplicate_key);
        $this->assertStringStartsWith('manual:', (string) $expense->duplicate_key);
        $this->assertNull($expense->source_type);
        $this->assertNull($expense->source_id);
        $this->assertMoney(17500.50, $expense->jumlah);
        $this->assertSame('berlaku', $expense->status_pengeluaran);
        $this->assertTrue($expense->biaya_benar_dikeluarkan);
        $this->assertFalse($expense->tidak_dapat_dikembalikan);
        $this->assertSame('Nota-PARK-1', $expense->bukti_biaya);
        $this->assertSame($owner->id, $expense->id_user);

        $this->assertSame(1, $expense->statusHistories()->count());
        $audit = BiAuditTrail::query()->where('entity_type', 'pengeluaran')->firstOrFail();
        $this->assertSame('expense_manual_created', $audit->action);
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertMoney(17500.50, $audit->after['jumlah']);

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/expenses', $payload)->assertForbidden();
        $this->assertSame(1, Pengeluaran::query()->count());
    }

    public function test_expense_can_be_cancelled_before_cost_is_incurred_without_changing_source(): void
    {
        $this->setClock('2026-11-29 11:00:00');
        $owner = $this->userWithRole('owner');
        $kurir = $this->userWithRole('kurir');
        $task = app(LogisticsService::class)->createTask($this->taskPayload('internal', [
            'id_pesanan' => $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
                'no_hp' => '083000000005',
            ])->id_pesanan,
            'id_kurir' => $kurir->id,
            'biaya_aktual' => 8000,
        ]), $owner);
        $task = $this->completeTask($task, $this->karyawan);
        $expense = Pengeluaran::query()->where('source_id', $task->id_antar_jemput)->firstOrFail();
        $taskHistoryBefore = $task->riwayatAntarJemput()->count();
        $taskAuditsBefore = $this->taskAudits((int) $task->id_antar_jemput)->count();

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/status',
            ['status' => 'dibatalkan', 'alasan' => 'Biaya belum benar dikeluarkan.']
        )->assertOk()->assertJsonPath('data.status_pengeluaran', 'dibatalkan');

        $expense = $expense->fresh();
        $this->assertSame('dibatalkan', $expense->status_pengeluaran);
        $this->assertSame('Biaya belum benar dikeluarkan.', $expense->status_reason);
        $this->assertSame($owner->id, $expense->status_changed_by);
        $this->assertSame('2026-11-29 04:00:00', $expense->status_changed_at->toDateTimeString());
        $this->assertFalse($expense->biaya_benar_dikeluarkan);
        $this->assertNull($expense->void_at);

        $history = $expense->statusHistories()->orderBy('id_expense_status_history')->get();
        $this->assertCount(2, $history);
        $this->assertSame('berlaku', $history[1]->status_sebelumnya);
        $this->assertSame('dibatalkan', $history[1]->status_selanjutnya);
        $this->assertSame('Biaya belum benar dikeluarkan.', $history[1]->reason);
        $this->assertSame($owner->id, $history[1]->actor_id);

        $audit = BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('entity_id', $expense->id_pengeluaran)
            ->where('action', 'expense_cancelled')
            ->firstOrFail();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame('berlaku', $audit->before['status_pengeluaran']);
        $this->assertSame('dibatalkan', $audit->after['status_pengeluaran']);

        $this->assertSame('selesai', $task->fresh()->status_antar_jemput);
        $this->assertSame($taskHistoryBefore, $task->riwayatAntarJemput()->count());
        $this->assertSame($taskAuditsBefore, $this->taskAudits((int) $task->id_antar_jemput)->count());
    }

    public function test_incurred_non_refundable_expense_cannot_be_cancelled_or_voided(): void
    {
        $this->setClock('2026-11-29 11:00:00');
        $owner = $this->userWithRole('owner');
        $category = ExpenseCategory::query()->firstOrFail();
        $expense = Pengeluaran::factory()->create([
            'kategori_id' => $category->id_kategori,
            'jumlah' => 45000,
            'status_pengeluaran' => 'berlaku',
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => true,
            'bukti_biaya' => 'Kuitansi-45',
            'source_type' => ExpenseService::SOURCE_TYPE_TASK,
            'source_id' => 9911,
            'source_component' => ExpenseService::SOURCE_COMPONENT_TASK_COST,
        ]);

        $historyBefore = $expense->statusHistories()->count();
        $auditsBefore = BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count();

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/status',
            ['status' => 'dibatalkan', 'alasan' => 'Dicoba dibatalkan.']
        )->assertStatus(422);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/void',
            ['alasan' => 'Dicoba di-void.']
        )->assertStatus(422);

        $expense = $expense->fresh();
        $this->assertSame('berlaku', $expense->status_pengeluaran);
        $this->assertNull($expense->void_at);
        $this->assertTrue($expense->biaya_benar_dikeluarkan);
        $this->assertTrue($expense->tidak_dapat_dikembalikan);
        $this->assertMoney(45000, $expense->jumlah);
        $this->assertSame($historyBefore, $expense->statusHistories()->count());
        $this->assertSame($auditsBefore, BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count());
    }

    public function test_voiding_source_task_only_writes_audit_link_and_keeps_expense_berlaku(): void
    {
        $this->setClock('2026-11-29 12:00:00');
        $owner = $this->userWithRole('owner');
        $kurir = $this->userWithRole('kurir');
        $task = app(LogisticsService::class)->createTask($this->taskPayload('internal', [
            'id_pesanan' => $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
                'no_hp' => '083000000006',
            ])->id_pesanan,
            'id_kurir' => $kurir->id,
            'biaya_aktual' => 30000,
        ]), $owner);
        $task = $this->completeTask($task, $this->karyawan);
        $expense = Pengeluaran::query()->where('source_id', $task->id_antar_jemput)->firstOrFail();

        app(ExpenseService::class)->changeStatus($expense, 'berlaku', [
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => true,
            'bukti_biaya' => 'Nota-BBM-30',
        ], $owner);

        $expense = $expense->fresh();
        $expenseHistoryBefore = $expense->statusHistories()->count();
        $expenseAuditsBefore = BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count();

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/tasks/'.$task->id_antar_jemput.'/void',
            ['alasan' => 'Permintaan landing dibatalkan setelah biaya dikeluarkan.']
        )->assertOk()->assertJsonPath('data.status_antar_jemput', 'gagal');

        $task = $task->fresh();
        $this->assertSame('gagal', $task->status_antar_jemput);
        $this->assertSame('2026-11-29 05:00:00', $task->void_at->toDateTimeString());
        $this->assertSame($owner->id, $task->void_by);
        $this->assertSame('Permintaan landing dibatalkan setelah biaya dikeluarkan.', $task->void_reason);
        $this->assertSame('task_voided', $this->taskAudits((int) $task->id_antar_jemput)->last()->action);

        $expense = $expense->fresh();
        $this->assertSame('berlaku', $expense->status_pengeluaran);
        $this->assertNull($expense->void_at);
        $this->assertTrue($expense->biaya_benar_dikeluarkan);
        $this->assertTrue($expense->tidak_dapat_dikembalikan);
        $this->assertSame('Nota-BBM-30', $expense->bukti_biaya);
        $this->assertMoney(30000, $expense->jumlah);
        $this->assertSame($expenseHistoryBefore, $expense->statusHistories()->count());
        $this->assertSame($expenseAuditsBefore + 1, BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count());

        $audit = BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('entity_id', $expense->id_pengeluaran)
            ->where('action', 'expense_source_voided')
            ->firstOrFail();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame('Permintaan landing dibatalkan setelah biaya dikeluarkan.', $audit->reason);
        $this->assertSame([], $audit->before ?? []);
        $this->assertSame(ExpenseService::SOURCE_TYPE_TASK, $audit->after['source_type']);
        $this->assertSame($task->id_antar_jemput, $audit->after['source_id']);
        $this->assertSame('berlaku', $audit->after['status_pengeluaran']);
        $this->assertTrue($audit->after['biaya_benar_dikeluarkan']);
        $this->assertTrue($audit->after['tidak_dapat_dikembalikan']);
    }

    public function test_voided_expense_is_excluded_from_active_list_but_present_in_void_audit_register(): void
    {
        $this->setClock('2026-11-29 13:00:00');
        $owner = $this->userWithRole('owner');
        $category = ExpenseCategory::query()->firstOrFail();
        $expense = Pengeluaran::factory()->create([
            'kategori_id' => $category->id_kategori,
            'deskripsi' => 'Biaya listrik yang dibatalkan',
            'jumlah' => 125000,
            'status_pengeluaran' => 'berlaku',
            'biaya_benar_dikeluarkan' => false,
            'tidak_dapat_dikembalikan' => false,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/void',
            ['alasan' => 'Salah kategori.']
        )->assertOk()->assertJsonPath('data.status_pengeluaran', 'dibatalkan');

        $expense = $expense->fresh();
        $this->assertSame('dibatalkan', $expense->status_pengeluaran);
        $this->assertNotNull($expense->void_at);
        $this->assertSame('2026-11-29 06:00:00', $expense->void_at->toDateTimeString());
        $this->assertSame($owner->id, $expense->void_by);
        $this->assertSame('Salah kategori.', $expense->void_reason);
        $this->assertSame($owner->id, $expense->status_changed_by);

        $history = $expense->statusHistories()->orderBy('id_expense_status_history')->get();
        $this->assertCount(1, $history);
        $this->assertSame('berlaku', $history[0]->status_sebelumnya);
        $this->assertSame('dibatalkan', $history[0]->status_selanjutnya);
        $this->assertSame('Salah kategori.', $history[0]->reason);
        $this->assertSame($owner->id, $history[0]->actor_id);
        $this->assertSame('Owner User', $history[0]->actor_name);

        $audit = BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('entity_id', $expense->id_pengeluaran)
            ->where('action', 'expense_voided')
            ->firstOrFail();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame('Salah kategori.', $audit->reason);
        $this->assertMoney(125000, $audit->after['jumlah']);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/expenses?period=daily')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/expenses?include_void=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id_pengeluaran', $expense->id_pengeluaran);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/audit/void?period=daily')
            ->assertOk()
            ->assertJsonPath('data.items.0.entity_type', 'pengeluaran')
            ->assertJsonPath('data.items.0.entity_id', $expense->id_pengeluaran)
            ->assertJsonPath('data.items.0.reference', $expense->kode_pengeluaran)
            ->assertJsonPath('data.items.0.original_amount', 125000)
            ->assertJsonPath('data.items.0.status', 'dibatalkan')
            ->assertJsonPath('data.items.0.void.void_by', $owner->id)
            ->assertJsonPath('data.items.0.void.void_by_name', 'Owner User')
            ->assertJsonPath('data.items.0.void.void_reason', 'Salah kategori.');
    }

    public function test_status_update_cannot_clear_true_cost_flags(): void
    {
        $this->setClock('2026-11-29 14:00:00');
        $owner = $this->userWithRole('owner');
        $category = ExpenseCategory::query()->firstOrFail();
        $expense = Pengeluaran::factory()->create([
            'kategori_id' => $category->id_kategori,
            'jumlah' => 45000,
            'status_pengeluaran' => 'berlaku',
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => true,
            'bukti_biaya' => 'Kuitansi-45',
        ]);

        $historyBefore = $expense->statusHistories()->count();
        $auditsBefore = BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count();

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/status',
            [
                'status' => 'dibatalkan',
                'alasan' => 'Dicoba dibatalkan.',
                'biaya_benar_dikeluarkan' => false,
                'tidak_dapat_dikembalikan' => false,
            ]
        )->assertStatus(422)
            ->assertJsonPath('message', fn ($message) => is_string($message) && str_contains(strtolower($message), 'correct'));

        $this->assertSame('berlaku', $expense->fresh()->status_pengeluaran);
        $this->assertTrue($expense->fresh()->biaya_benar_dikeluarkan);
        $this->assertTrue($expense->fresh()->tidak_dapat_dikembalikan);
        $this->assertNull($expense->fresh()->void_at);
        $this->assertSame($historyBefore, $expense->fresh()->statusHistories()->count());
        $this->assertSame($auditsBefore, BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count());

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/void',
            ['alasan' => 'Dicoba di-void.']
        )->assertStatus(422);

        $this->assertSame('berlaku', $expense->fresh()->status_pengeluaran);
        $this->assertNull($expense->fresh()->void_at);
        $this->assertSame($historyBefore, $expense->fresh()->statusHistories()->count());
        $this->assertSame($auditsBefore, BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count());
    }

    public function test_owner_can_correct_flags_and_unlock_void_with_audit_trail(): void
    {
        $this->setClock('2026-11-29 15:00:00');
        $owner = $this->userWithRole('owner');
        $category = ExpenseCategory::query()->firstOrFail();
        $expense = Pengeluaran::factory()->create([
            'kategori_id' => $category->id_kategori,
            'jumlah' => 45000,
            'status_pengeluaran' => 'berlaku',
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => true,
            'bukti_biaya' => 'Kuitansi-45',
        ]);

        $historyBefore = $expense->statusHistories()->count();

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/correct',
            [
                'status' => 'dibatalkan',
                'biaya_benar_dikeluarkan' => false,
                'tidak_dapat_dikembalikan' => false,
                'bukti_biaya' => 'Kuitansi-Koreksi-45',
                'reason' => 'Bukti pembayaran ternyata tidak valid.',
            ]
        )->assertOk()
            ->assertJsonPath('data.status_pengeluaran', 'dibatalkan')
            ->assertJsonPath('data.biaya_benar_dikeluarkan', false)
            ->assertJsonPath('data.tidak_dapat_dikembalikan', false);

        $expense->refresh();
        $this->assertSame('dibatalkan', $expense->status_pengeluaran);
        $this->assertFalse($expense->biaya_benar_dikeluarkan);
        $this->assertFalse($expense->tidak_dapat_dikembalikan);
        $this->assertSame('Kuitansi-Koreksi-45', $expense->bukti_biaya);
        $this->assertSame('Bukti pembayaran ternyata tidak valid.', $expense->status_reason);
        $this->assertSame($owner->id, $expense->status_changed_by);
        $this->assertSame($historyBefore + 1, $expense->statusHistories()->count());

        $history = $expense->statusHistories()->latest('occurred_at')->firstOrFail();
        $this->assertSame('berlaku', $history->status_sebelumnya);
        $this->assertSame('dibatalkan', $history->status_selanjutnya);
        $this->assertSame('Bukti pembayaran ternyata tidak valid.', $history->reason);

        $audit = BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('entity_id', $expense->id_pengeluaran)
            ->where('action', 'expense_corrected')
            ->firstOrFail();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame('Bukti pembayaran ternyata tidak valid.', $audit->reason);
        $this->assertSame('Kuitansi-Koreksi-45', $audit->after['bukti_biaya']);
        $this->assertSame($owner->id, $audit->after['corrected_by']);
        $this->assertSame('Bukti pembayaran ternyata tidak valid.', $audit->after['correction_reason']);
        $this->assertNotNull($audit->after['corrected_at']);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/void',
            ['alasan' => 'Koreksi membuktikan biaya tidak jadi dikeluarkan.']
        )->assertOk()->assertJsonPath('data.status_pengeluaran', 'dibatalkan');

        $expense->refresh();
        $this->assertNotNull($expense->void_at);
        $this->assertSame($owner->id, $expense->void_by);
        $this->assertSame($historyBefore + 2, $expense->statusHistories()->count());
        $this->assertSame(1, BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('entity_id', $expense->id_pengeluaran)
            ->where('action', 'expense_voided')
            ->count());
    }

    public function test_non_owner_cannot_correct_expense(): void
    {
        $this->setClock('2026-11-29 15:30:00');
        $admin = $this->userWithRole('admin');
        $category = ExpenseCategory::query()->firstOrFail();
        $expense = Pengeluaran::factory()->create([
            'kategori_id' => $category->id_kategori,
            'jumlah' => 45000,
            'status_pengeluaran' => 'berlaku',
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => true,
            'bukti_biaya' => 'Kuitansi-45',
        ]);

        $historyBefore = $expense->statusHistories()->count();
        $auditsBefore = BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count();

        $this->actingAs($admin, 'sanctum')->postJson(
            '/api/v2/expenses/'.$expense->id_pengeluaran.'/correct',
            [
                'status' => 'dibatalkan',
                'biaya_benar_dikeluarkan' => false,
                'tidak_dapat_dikembalikan' => false,
                'bukti_biaya' => 'Kuitansi-Koreksi-45',
                'reason' => 'Admin mencoba mengoreksi biaya.',
            ]
        )->assertForbidden();

        $this->assertTrue($expense->fresh()->biaya_benar_dikeluarkan);
        $this->assertTrue($expense->fresh()->tidak_dapat_dikembalikan);
        $this->assertSame($historyBefore, $expense->fresh()->statusHistories()->count());
        $this->assertSame($auditsBefore, BiAuditTrail::query()->where('entity_type', 'pengeluaran')->count());
    }

    public function test_duplicate_manual_expenses_are_rejected_but_distinct_records_are_allowed(): void
    {
        $this->setClock('2026-11-29 16:00:00');
        $owner = $this->userWithRole('owner');
        $category = ExpenseCategory::query()->firstOrFail();

        $payload = [
            'kategori_id' => $category->id_kategori,
            'deskripsi' => 'Biaya transportasi duplikat',
            'jumlah' => 50000,
            'tanggal' => '2026-01-15',
            'source_type' => 'manual_ref',
            'source_id' => 7,
            'source_component' => 'transportasi',
            'biaya_benar_dikeluarkan' => false,
            'tidak_dapat_dikembalikan' => false,
        ];

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/expenses', $payload)->assertCreated();
        $original = Pengeluaran::query()->where('source_id', 7)->sole();

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/expenses', $payload)->assertStatus(409);

        $this->assertSame(1, Pengeluaran::query()->where('duplicate_key', $original->duplicate_key)->count());

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/expenses', array_merge($payload, [
            'deskripsi' => 'Biaya transportasi sumber lain',
            'source_id' => 8,
        ]))->assertCreated();

        $this->assertSame(1, Pengeluaran::query()->where('source_id', 8)->count());

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/expenses', array_merge($payload, [
            'deskripsi' => 'Biaya transportasi tanggal lain',
            'tanggal' => '2026-01-16',
        ]))->assertCreated();

        $this->assertSame(1, Pengeluaran::query()
            ->where('source_id', 7)
            ->where('tanggal', '2026-01-16')
            ->count());
        $this->assertSame(3, Pengeluaran::query()->count());
    }

    public function test_owner_can_override_duplicate_with_audit_trail(): void
    {
        $this->setClock('2026-11-29 16:30:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $category = ExpenseCategory::query()->firstOrFail();

        $payload = [
            'kategori_id' => $category->id_kategori,
            'deskripsi' => 'Biaya transportasi override',
            'jumlah' => 50000,
            'tanggal' => '2026-01-15',
            'source_type' => 'manual_ref',
            'source_id' => 9,
            'source_component' => 'transportasi',
            'biaya_benar_dikeluarkan' => false,
            'tidak_dapat_dikembalikan' => false,
        ];

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/expenses', $payload)->assertCreated();
        $original = Pengeluaran::query()->where('source_id', 9)->sole();

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/expenses', array_merge($payload, [
            'override_duplicate' => true,
            'override_reason' => 'Biaya kedua memang terjadi di hari yang sama.',
        ]))->assertCreated();

        $duplicateKey = $response->json('data.duplicate_key');
        $this->assertIsString($duplicateKey);
        $this->assertNotSame($original->duplicate_key, $duplicateKey);
        $this->assertStringContainsString(':override:', $duplicateKey);

        $audit = BiAuditTrail::query()
            ->where('entity_type', 'pengeluaran')
            ->where('action', 'expense_duplicate_override')
            ->firstOrFail();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame('Biaya kedua memang terjadi di hari yang sama.', $audit->reason);
        $this->assertSame($duplicateKey, $audit->after['duplicate_key']);
        $this->assertSame('Biaya kedua memang terjadi di hari yang sama.', $audit->after['override_reason']);
        $this->assertNotNull($audit->after['overridden_at']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v2/expenses', array_merge($payload, [
            'override_duplicate' => true,
            'override_reason' => 'Admin mencoba override duplikat.',
        ]))->assertForbidden();

        $this->assertSame(2, Pengeluaran::query()->count());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function taskPayload(string $sumber, array $extra = []): array
    {
        return array_merge([
            'sumber' => $sumber,
            'jenis_antar_jemput' => 'pengantaran',
            'alamat_tujuan' => 'Jl. Uji No. 2',
        ], $extra);
    }

    private function completeTask(AntarJemput $task, User $actor): AntarJemput
    {
        $sequence = $task->jenis_antar_jemput === 'pengantaran'
            ? ['menuju_lokasi', 'barang_diantar', 'selesai']
            : ['menuju_lokasi', 'barang_diambil', 'menuju_laundry', 'pakaian_sampai_laundry', 'selesai'];

        $logistics = app(LogisticsService::class);

        foreach ($sequence as $status) {
            $task = $logistics->updateStatus($task, $status, [], $actor);
        }

        return $task;
    }

    private function taskAudits(int $taskId): Collection
    {
        return BiAuditTrail::query()
            ->where('entity_type', 'antar_jemput')
            ->where('entity_id', $taskId)
            ->orderBy('id_audit')
            ->get();
    }
}
