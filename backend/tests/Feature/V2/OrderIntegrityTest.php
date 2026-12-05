<?php

namespace Tests\Feature\V2;

use App\Models\DetailPesanan;
use App\Models\Layanan;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\BiAuditTrail;
use App\Models\V2\Customer;
use App\Models\V2\DiscountAllocation;
use App\Services\V2\Order\OrderException;
use App\Services\V2\Order\OrderService;
use Illuminate\Database\Eloquent\Collection;
use Tests\V2TestCase;

class OrderIntegrityTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
    }

    public function test_single_line_order_persists_exact_totals_history_and_audit(): void
    {
        $this->setClock('2026-11-29 09:00:00');
        $owner = $this->userWithRole('owner');
        $layanan = Layanan::query()->firstOrFail();

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/orders', $this->payload([
            ['id_layanan' => $layanan->id_layanan, 'jumlah' => 2.5],
        ]));

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_pesanan', 'menunggu')
            ->assertJsonPath('data.subtotal', 25000)
            ->assertJsonPath('data.total_harga', 25000)
            ->assertJsonPath('data.detail_pesanan.0.netto', 25000);

        $order = Pesanan::query()->findOrFail($response->json('data.id_pesanan'));

        $this->assertMoney(25000, $order->subtotal);
        $this->assertMoney(0, $order->diskon);
        $this->assertMoney(25000, $order->total_harga);
        $this->assertSame('menunggu', $order->status_pesanan);
        $this->assertNull($order->sub_status);
        $this->assertNotNull($order->customer_id);
        $this->assertSame(1, Customer::query()->count());

        $details = DetailPesanan::query()->where('id_pesanan', $order->id_pesanan)->get();
        $this->assertCount(1, $details);
        $this->assertMoney(10000, $details[0]->harga_satuan);
        $this->assertSame('2.50', number_format((float) $details[0]->jumlah, 2, '.', ''));
        $this->assertMoney(25000, $details[0]->subtotal);
        $this->assertMoney(0, $details[0]->alokasi_diskon);
        $this->assertMoney(25000, $details[0]->netto);

        $allocations = DiscountAllocation::query()->where('id_pesanan', $order->id_pesanan)->get();
        $this->assertCount(1, $allocations);
        $this->assertSame($details[0]->id_detail_pesanan, $allocations[0]->id_detail_pesanan);
        $this->assertMoney(0, $allocations[0]->nominal);

        $history = $order->riwayatStatus()->orderBy('id_riwayat_status_pesanan')->get();
        $this->assertCount(1, $history);
        $this->assertNull($history[0]->status_sebelumnya);
        $this->assertSame('menunggu', $history[0]->status_selanjutnya);
        $this->assertSame($owner->id, $history[0]->id_user);
        $this->assertSame('2026-11-29 02:00:00', $history[0]->tanggal_perubahan->toDateTimeString());

        $audits = $this->orderAudits((int) $order->id_pesanan);
        $this->assertCount(1, $audits);
        $this->assertSame('order_created', $audits[0]->action);
        $this->assertSame($owner->id, $audits[0]->actor_id);
        $this->assertNull($audits[0]->before);
        $this->assertMoney(25000, $audits[0]->after['total_harga']);
        $this->assertSame([0.0], $this->floatsOf($audits[0]->after['discount_allocations']));
    }

    public function test_multi_line_order_has_exact_cent_level_discount_allocation(): void
    {
        $owner = $this->userWithRole('owner');
        $first = Layanan::factory()->create(['harga' => 100, 'nama_layanan' => 'Cuci A']);
        $second = Layanan::factory()->create(['harga' => 200, 'nama_layanan' => 'Cuci B']);
        $third = Layanan::factory()->create(['harga' => 300, 'nama_layanan' => 'Cuci C']);

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/orders', $this->payload([
            ['id_layanan' => $first->id_layanan, 'jumlah' => 1],
            ['id_layanan' => $second->id_layanan, 'jumlah' => 1],
            ['id_layanan' => $third->id_layanan, 'jumlah' => 1],
        ], [
            'no_hp' => '081111111111',
            'tipe_diskon' => 'nominal',
            'nilai_diskon' => 100,
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.subtotal', 600)
            ->assertJsonPath('data.diskon', 100)
            ->assertJsonPath('data.total_harga', 500)
            ->assertJsonPath('data.total_alokasi_diskon', 100);

        $order = Pesanan::query()->findOrFail($response->json('data.id_pesanan'));
        $details = DetailPesanan::query()->where('id_pesanan', $order->id_pesanan)
            ->orderBy('id_detail_pesanan')->get();

        $this->assertCount(3, $details);
        $this->assertSame([100.0, 200.0, 300.0], $this->floats($details, 'subtotal'));
        $this->assertSame([16.67, 33.33, 50.0], $this->floats($details, 'alokasi_diskon'));
        $this->assertSame([83.33, 166.67, 250.0], $this->floats($details, 'netto'));
        $this->assertSame(500.0, round(array_sum($this->floats($details, 'netto')), 2));

        $allocations = DiscountAllocation::query()->where('id_pesanan', $order->id_pesanan)
            ->orderBy('id_alokasi_diskon')->get();
        $this->assertCount(3, $allocations);
        $this->assertSame(
            $details->pluck('id_detail_pesanan')->all(),
            $allocations->pluck('id_detail_pesanan')->all()
        );
        $this->assertSame([16.67, 33.33, 50.0], $this->floats($allocations, 'nominal'));

        $audits = $this->orderAudits((int) $order->id_pesanan);
        $this->assertCount(1, $audits);
        $this->assertSame([16.67, 33.33, 50.0], $this->floatsOf($audits[0]->after['discount_allocations']));
        $this->assertMoney(100, $audits[0]->after['diskon']);
        $this->assertMoney(500, $audits[0]->after['total_harga']);
    }

    public function test_percent_discount_is_calculated_and_allocated_across_lines(): void
    {
        $owner = $this->userWithRole('owner');
        $first = Layanan::factory()->create(['harga' => 10000]);
        $second = Layanan::factory()->create(['harga' => 5000]);

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/orders', $this->payload([
            ['id_layanan' => $first->id_layanan, 'jumlah' => 2],
            ['id_layanan' => $second->id_layanan, 'jumlah' => 1.5],
        ], [
            'no_hp' => '081222222222',
            'tipe_diskon' => 'persen',
            'nilai_diskon' => 10,
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.tipe_diskon', 'persen')
            ->assertJsonPath('data.nilai_diskon', 10)
            ->assertJsonPath('data.subtotal', 27500)
            ->assertJsonPath('data.diskon', 2750)
            ->assertJsonPath('data.total_harga', 24750);

        $order = Pesanan::query()->findOrFail($response->json('data.id_pesanan'));
        $this->assertMoney(10, $order->nilai_diskon);
        $this->assertMoney(2750, $order->diskon);

        $details = DetailPesanan::query()->where('id_pesanan', $order->id_pesanan)
            ->orderBy('id_detail_pesanan')->get();
        $this->assertSame([2000.0, 750.0], $this->floats($details, 'alokasi_diskon'));
        $this->assertSame([18000.0, 6750.0], $this->floats($details, 'netto'));
        $this->assertSame(2750.0, round(array_sum($this->floats($details, 'alokasi_diskon')), 2));
    }

    public function test_nominal_discount_without_type_is_recorded_as_nominal(): void
    {
        $owner = $this->userWithRole('owner');
        $layanan = Layanan::query()->firstOrFail();

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/orders', $this->payload([
            ['id_layanan' => $layanan->id_layanan, 'jumlah' => 2.5],
        ], [
            'no_hp' => '081333333333',
            'diskon' => 5000,
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.tipe_diskon', 'nominal')
            ->assertJsonPath('data.nilai_diskon', 5000)
            ->assertJsonPath('data.diskon', 5000)
            ->assertJsonPath('data.total_harga', 20000);

        $order = Pesanan::query()->findOrFail($response->json('data.id_pesanan'));
        $this->assertSame('nominal', $order->tipe_diskon);
        $this->assertMoney(5000, $order->nilai_diskon);
        $this->assertMoney(5000, $order->diskon);
        $this->assertMoney(20000, $order->total_harga);

        $detail = DetailPesanan::query()->where('id_pesanan', $order->id_pesanan)->firstOrFail();
        $this->assertMoney(5000, $detail->alokasi_diskon);
        $this->assertMoney(20000, $detail->netto);
    }

    public function test_excessive_discount_is_rejected_and_percent_over_100_is_rejected(): void
    {
        $owner = $this->userWithRole('owner');
        $layanan = Layanan::query()->firstOrFail();

        $ordersBefore = Pesanan::query()->count();
        $auditsBefore = BiAuditTrail::query()->count();

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/orders', $this->payload([
            ['id_layanan' => $layanan->id_layanan, 'jumlah' => 1],
        ], [
            'no_hp' => '081444444444',
            'tipe_diskon' => 'nominal',
            'nilai_diskon' => 15000,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Diskon nominal tidak boleh melebihi subtotal pesanan.');

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/orders', $this->payload([
            ['id_layanan' => $layanan->id_layanan, 'jumlah' => 1],
        ], [
            'no_hp' => '081555555555',
            'tipe_diskon' => 'persen',
            'nilai_diskon' => 101,
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('nilai_diskon');

        $this->assertSame($ordersBefore, Pesanan::query()->count());
        $this->assertSame($auditsBefore, BiAuditTrail::query()->count());
        $this->assertDatabaseMissing('pesanan', ['no_hp' => '081444444444']);
        $this->assertDatabaseMissing('pesanan', ['no_hp' => '081555555555']);
    }

    public function test_cancel_is_allowed_only_from_menunggu_and_is_audited(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $orders = app(OrderService::class);

        $waiting = $orders->create($this->payload([
            ['id_layanan' => Layanan::query()->firstOrFail()->id_layanan, 'jumlah' => 1],
        ], ['no_hp' => '081666666666']), $owner);

        $this->actingAs($karyawan, 'sanctum')->postJson(
            '/api/v2/orders/'.$waiting->id_pesanan.'/status',
            ['status' => 'dibatalkan', 'keterangan' => 'Pelanggan membatalkan.']
        )->assertOk()->assertJsonPath('data.status_pesanan', 'dibatalkan');

        $waiting = $waiting->fresh();
        $this->assertSame('dibatalkan', $waiting->status_pesanan);
        $this->assertNull($waiting->sub_status);

        $history = $waiting->riwayatStatus()->orderBy('id_riwayat_status_pesanan')->get();
        $this->assertCount(2, $history);
        $this->assertSame('menunggu', $history[1]->status_sebelumnya);
        $this->assertSame('dibatalkan', $history[1]->status_selanjutnya);
        $this->assertSame('Pelanggan membatalkan.', $history[1]->keterangan);
        $this->assertSame($karyawan->id, $history[1]->id_user);

        $audits = $this->orderAudits((int) $waiting->id_pesanan);
        $this->assertCount(2, $audits);
        $this->assertSame('order_cancelled', $audits[1]->action);
        $this->assertSame('Pelanggan membatalkan.', $audits[1]->reason);
        $this->assertSame('menunggu', $audits[1]->before['status_pesanan']);
        $this->assertSame('dibatalkan', $audits[1]->after['status_pesanan']);

        $processed = $orders->create($this->payload([
            ['id_layanan' => Layanan::query()->firstOrFail()->id_layanan, 'jumlah' => 1],
        ], ['no_hp' => '081777777777']), $owner);
        $orders->transition($processed, 'diproses', $owner);

        $historyBefore = $processed->riwayatStatus()->count();
        $auditsBefore = $this->orderAudits((int) $processed->id_pesanan)->count();

        // Cancel-from-diproses is a business-rule rejection (422); actor must be
        // laundry-authorized (Owner/Admin are read-only) to reach that rule.
        $this->actingAs($karyawan, 'sanctum')->postJson(
            '/api/v2/orders/'.$processed->id_pesanan.'/status',
            ['status' => 'dibatalkan', 'keterangan' => 'Pembatalan terlambat.']
        )->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame('diproses', $processed->fresh()->status_pesanan);
        $this->assertSame($historyBefore, $processed->riwayatStatus()->count());
        $this->assertSame($auditsBefore, $this->orderAudits((int) $processed->id_pesanan)->count());
    }

    public function test_status_flow_writes_history_and_audit_while_siap_diambil_stays_finishing(): void
    {
        $this->setClock('2026-11-29 08:30:00');
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $order = app(OrderService::class)->create($this->payload([
            ['id_layanan' => Layanan::query()->firstOrFail()->id_layanan, 'jumlah' => 1],
        ], ['no_hp' => '081888888888']), $owner);

        foreach (['diproses', 'finishing'] as $target) {
            $this->actingAs($karyawan, 'sanctum')->postJson(
                '/api/v2/orders/'.$order->id_pesanan.'/status',
                ['status' => $target, 'keterangan' => 'Lanjut ke '.$target.'.']
            )->assertOk()->assertJsonPath('data.status_pesanan', $target);
        }

        $this->actingAs($karyawan, 'sanctum')->postJson(
            '/api/v2/orders/'.$order->id_pesanan.'/status',
            ['status' => 'siap_diambil', 'keterangan' => 'Menunggu diambil.']
        )->assertOk()
            ->assertJsonPath('data.status_pesanan', 'finishing')
            ->assertJsonPath('data.sub_status', 'siap_diambil');

        $order = $order->fresh();
        $this->assertSame('finishing', $order->status_pesanan);
        $this->assertSame('siap_diambil', $order->sub_status);

        $history = $order->riwayatStatus()->orderBy('id_riwayat_status_pesanan')->get();
        $this->assertCount(4, $history);
        $this->assertSame(
            [null, 'menunggu', 'diproses', 'finishing'],
            $history->pluck('status_sebelumnya')->all()
        );
        $this->assertSame(
            ['menunggu', 'diproses', 'finishing', 'finishing'],
            $history->pluck('status_selanjutnya')->all()
        );
        $this->assertStringContainsString('siap_diambil', (string) $history[3]->keterangan);
        $this->assertSame('2026-11-29 01:30:00', $history[3]->tanggal_perubahan->toDateTimeString());

        $audits = $this->orderAudits((int) $order->id_pesanan);
        $this->assertCount(4, $audits);
        $this->assertSame([
            'order_created',
            'order_status_transition',
            'order_status_transition',
            'order_sub_status',
        ], $audits->pluck('action')->all());
        $this->assertSame('Menunggu diambil.', $audits[3]->reason);
        $statusBefore = $audits[3]->before;
        $this->assertNull($statusBefore['sub_status']);
        $this->assertSame('siap_diambil', $audits[3]->after['sub_status']);
        $this->assertSame('finishing', $audits[3]->after['status_pesanan']);
    }

    public function test_completion_on_time_records_proof_receiver_actor_and_audit(): void
    {
        $this->setClock('2026-11-29 09:30:00');
        $owner = $this->userWithRole('owner');
        $orders = app(OrderService::class);
        $order = $orders->create($this->payload([
            ['id_layanan' => Layanan::query()->firstOrFail()->id_layanan, 'jumlah' => 1],
        ], [
            'no_hp' => '081999999999',
            'tanggal_masuk' => '2026-11-29 08:00:00',
            'estimasi_selesai' => '2026-11-29 10:00:00',
            'fulfillment_type' => 'pickup_outlet',
        ]), $owner);
        $orders->transition($order, 'diproses', $owner);
        $orders->transition($order, 'finishing', $owner);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/orders/'.$order->id_pesanan.'/complete',
            [
                'bukti_serah_terima' => 'BUKTI-OUTLET-1',
                'nama_penerima' => 'Siti Aminah',
                'keterangan' => 'Diambil di outlet.',
            ]
        )->assertOk()->assertJsonPath('data.status_pesanan', 'selesai');

        $order = $order->fresh();
        $this->assertSame('selesai', $order->status_pesanan);
        $this->assertNull($order->sub_status);
        $this->assertSame('BUKTI-OUTLET-1', $order->bukti_serah_terima);
        $this->assertSame('Siti Aminah', $order->nama_penerima);
        $this->assertSame($owner->id, $order->completed_by);
        $this->assertSame('2026-11-29 02:30:00', $order->tanggal_selesai->toDateTimeString());
        $this->assertSame('2026-11-29 02:30:00', $order->completed_at->toDateTimeString());
        $this->assertSame('2026-11-29 03:00:00', $order->estimasi_selesai->toDateTimeString());

        $history = $order->riwayatStatus()->orderBy('id_riwayat_status_pesanan')->get();
        $last = $history->last();
        $this->assertSame('finishing', $last->status_sebelumnya);
        $this->assertSame('selesai', $last->status_selanjutnya);
        $this->assertSame('Diambil di outlet.', $last->keterangan);
        $this->assertSame($owner->id, $last->id_user);

        $audits = $this->orderAudits((int) $order->id_pesanan);
        $this->assertSame('order_completed', $audits->last()->action);
        $this->assertSame('Diambil di outlet.', $audits->last()->reason);
        $this->assertSame('finishing', $audits->last()->before['status_pesanan']);
        $this->assertSame('selesai', $audits->last()->after['status_pesanan']);
        $this->assertSame('BUKTI-OUTLET-1', $audits->last()->after['bukti_serah_terima']);
        $this->assertSame($owner->id, $audits->last()->after['completed_by']);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/orders/'.$order->id_pesanan)
            ->assertOk()
            ->assertJsonPath('data.dapat_dinilai_tepat_waktu', true)
            ->assertJsonPath('data.tepat_waktu', true);
    }

    public function test_completion_after_estimate_is_flagged_as_late(): void
    {
        $this->setClock('2026-11-29 09:30:00');
        $owner = $this->userWithRole('owner');
        $orders = app(OrderService::class);
        $order = $orders->create($this->payload([
            ['id_layanan' => Layanan::query()->firstOrFail()->id_layanan, 'jumlah' => 1],
        ], [
            'no_hp' => '082000000001',
            'tanggal_masuk' => '2026-11-29 07:00:00',
            'estimasi_selesai' => '2026-11-29 09:00:00',
            'fulfillment_type' => 'dropoff',
        ]), $owner);
        $orders->transition($order, 'diproses', $owner);
        $orders->transition($order, 'finishing', $owner);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/orders/'.$order->id_pesanan.'/complete',
            ['bukti_serah_terima' => 'BUKTI-LATE-1', 'nama_penerima' => 'Andi']
        )->assertOk();

        $order = $order->fresh();
        $this->assertSame('2026-11-29 02:00:00', $order->estimasi_selesai->toDateTimeString());
        $this->assertSame('2026-11-29 02:30:00', $order->tanggal_selesai->toDateTimeString());
        $this->assertSame('BUKTI-LATE-1', $order->bukti_serah_terima);
        $this->assertSame('Andi', $order->nama_penerima);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/orders/'.$order->id_pesanan)
            ->assertOk()
            ->assertJsonPath('data.dapat_dinilai_tepat_waktu', true)
            ->assertJsonPath('data.tepat_waktu', false);
    }

    public function test_completion_without_estimate_is_not_scored_for_timeliness(): void
    {
        $this->setClock('2026-11-29 10:00:00');
        $owner = $this->userWithRole('owner');
        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
            'status_pesanan' => 'finishing',
            'estimasi_selesai' => null,
            'fulfillment_type' => 'pickup_outlet',
            'no_hp' => '082000000002',
        ]);

        app(OrderService::class)->complete($order, $owner, [
            'bukti_serah_terima' => 'BUKTI-NO-EST',
            'nama_penerima' => 'Budi',
        ]);

        $order = $order->fresh();
        $this->assertNull($order->estimasi_selesai);
        $this->assertSame('selesai', $order->status_pesanan);
        $this->assertSame('2026-11-29 03:00:00', $order->tanggal_selesai->toDateTimeString());
        $this->assertSame(1, $order->riwayatStatus()->count());
        $this->assertSame(1, $this->orderAudits((int) $order->id_pesanan)->count());

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/orders/'.$order->id_pesanan)
            ->assertOk()
            ->assertJsonPath('data.dapat_dinilai_tepat_waktu', false)
            ->assertJsonPath('data.tepat_waktu', null);
    }

    public function test_completion_requires_proof_and_receiver_before_writing_status(): void
    {
        $this->setClock('2026-11-29 10:00:00');
        $owner = $this->userWithRole('owner');
        $order = $this->finishingOrder('pickup_outlet', '082000000003');
        $orders = app(OrderService::class);

        try {
            $orders->complete($order, $owner, [
                'bukti_serah_terima' => '   ',
                'nama_penerima' => 'Budi',
            ]);
            $this->fail('Bukti serah terima wajib diisi.');
        } catch (OrderException $exception) {
            $this->assertStringContainsString('Bukti serah terima wajib', $exception->getMessage());
        }

        try {
            $orders->complete($order, $owner, [
                'bukti_serah_terima' => 'BUKTI-OK',
                'nama_penerima' => ' ',
            ]);
            $this->fail('Nama penerima wajib diisi.');
        } catch (OrderException $exception) {
            $this->assertStringContainsString('Nama penerima wajib', $exception->getMessage());
        }

        $this->assertSame('finishing', $order->fresh()->status_pesanan);
        $this->assertNull($order->fresh()->bukti_serah_terima);
        $this->assertNull($order->fresh()->nama_penerima);
        $this->assertSame(0, $order->riwayatStatus()->count());
        $this->assertSame(0, $this->orderAudits((int) $order->id_pesanan)->count());

        $completed = $orders->complete($order, $owner, [
            'bukti_serah_terima' => 'BUKTI-OK',
            'nama_penerima' => 'Budi',
        ]);
        $this->assertSame('selesai', $completed->status_pesanan);
        $this->assertSame('BUKTI-OK', $completed->bukti_serah_terima);
        $this->assertSame('Budi', $completed->nama_penerima);
    }

    public function test_completion_actor_rules_follow_stored_fulfillment_type(): void
    {
        $this->setClock('2026-11-29 11:00:00');
        $owner = $this->userWithRole('owner');
        $kurir = $this->userWithRole('kurir');
        $karyawan = $this->userWithRole('karyawan');
        $orders = app(OrderService::class);

        $delivery = $this->finishingOrder('delivery', '082000000004');

        try {
            $orders->complete($delivery, $owner, [
                'bukti_serah_terima' => 'BUKTI-DELIVERY',
                'nama_penerima' => 'Rina',
            ]);
            $this->fail('Owner tidak dapat mengonfirmasi pengantaran.');
        } catch (OrderException $exception) {
            $this->assertSame(403, $exception->status());
            $this->assertStringContainsString('kurir', $exception->getMessage());
        }

        $this->assertSame('finishing', $delivery->fresh()->status_pesanan);
        $this->assertSame(0, $delivery->riwayatStatus()->count());

        $delivered = $orders->complete($delivery, $kurir, [
            'bukti_serah_terima' => 'BUKTI-DELIVERY',
            'nama_penerima' => 'Rina',
        ]);
        $this->assertSame('selesai', $delivered->status_pesanan);
        $this->assertSame($kurir->id, $delivered->completed_by);

        $pickup = $this->finishingOrder('pickup_outlet', '082000000005');

        try {
            $orders->complete($pickup, $kurir, [
                'bukti_serah_terima' => 'BUKTI-PICKUP',
                'nama_penerima' => 'Rina',
            ]);
            $this->fail('Kurir tidak dapat mengonfirmasi pengambilan di outlet.');
        } catch (OrderException $exception) {
            $this->assertSame(403, $exception->status());
            $this->assertStringContainsString('outlet atau kasir', $exception->getMessage());
        }

        $this->assertSame('finishing', $pickup->fresh()->status_pesanan);
        $this->assertSame(0, $pickup->riwayatStatus()->count());

        $pickedUp = $orders->complete($pickup, $karyawan, [
            'bukti_serah_terima' => 'BUKTI-PICKUP',
            'nama_penerima' => 'Rina',
        ]);
        $this->assertSame('selesai', $pickedUp->status_pesanan);
        $this->assertSame($karyawan->id, $pickedUp->completed_by);
    }

    public function test_completion_actor_matrix_uses_authenticated_role_and_ignores_request_role(): void
    {
        $this->setClock('2026-11-29 13:00:00');
        $admin = $this->userWithRole('admin');
        $karyawan = $this->userWithRole('karyawan');
        $kurir = $this->userWithRole('kurir');
        $orders = app(OrderService::class);

        // Admin and Karyawan operate outlet handovers.
        foreach (['dropoff', 'pickup_outlet'] as $fulfillmentType) {
            foreach ([$admin, $karyawan] as $actor) {
                $order = $this->finishingOrder(
                    $fulfillmentType,
                    'UAT-OUTLET-'.$actor->id
                );

                $completed = $orders->complete($order, $actor, [
                    'bukti_serah_terima' => 'UAT-BUKTI-OUTLET-'.$actor->id,
                    'nama_penerima' => 'UAT-Penerima-Outlet',
                ]);

                $this->assertSame('selesai', $completed->status_pesanan);
                $this->assertSame($actor->id, $completed->completed_by);
            }
        }

        // Admin and Karyawan cannot confirm courier deliveries.
        foreach ([$admin, $karyawan] as $actor) {
            $delivery = $this->finishingOrder('delivery', 'UAT-DELIV-'.$actor->id);

            try {
                $orders->complete($delivery, $actor, [
                    'bukti_serah_terima' => 'UAT-BUKTI-DELIVERY',
                    'nama_penerima' => 'UAT-Penerima-Delivery',
                ]);
                $this->fail('Admin/Karyawan tidak boleh mengonfirmasi pengantaran.');
            } catch (OrderException $exception) {
                $this->assertSame(403, $exception->status());
                $this->assertStringContainsString('kurir', $exception->getMessage());
            }

            $this->assertSame('finishing', $delivery->fresh()->status_pesanan);
        }

        // Kurir handles delivery only, never outlet handovers.
        $kurirOutlet = $this->finishingOrder('dropoff', 'UAT-KURIR-OUTLET');

        try {
            $orders->complete($kurirOutlet, $kurir, [
                'bukti_serah_terima' => 'UAT-BUKTI-KURIR-OUTLET',
                'nama_penerima' => 'UAT-Penerima-Outlet',
            ]);
            $this->fail('Kurir tidak boleh mengonfirmasi dropoff.');
        } catch (OrderException $exception) {
            $this->assertSame(403, $exception->status());
        }

        $this->assertSame('finishing', $kurirOutlet->fresh()->status_pesanan);

        $kurirDelivery = $this->finishingOrder('delivery', 'UAT-KURIR-DELIVERY');
        $delivered = $orders->complete($kurirDelivery, $kurir, [
            'bukti_serah_terima' => 'UAT-BUKTI-KURIR-DELIVERY',
            'nama_penerima' => 'UAT-Penerima-Delivery',
        ]);
        $this->assertSame('selesai', $delivered->status_pesanan);
        $this->assertSame($kurir->id, $delivered->completed_by);

        // A role supplied by the client is never trusted: the authenticated
        // actor and the stored fulfillment type remain authoritative.
        $spoofedOutlet = $this->finishingOrder('pickup_outlet', 'UAT-SPOOF-OUTLET');
        $this->actingAs($admin, 'sanctum')->postJson(
            '/api/v2/orders/'.$spoofedOutlet->id_pesanan.'/complete',
            [
                'bukti_serah_terima' => 'UAT-SPOOF-BUKTI-ADMIN',
                'nama_penerima' => 'UAT-Spoof-Penerima',
                'role' => 'kurir',
                'fulfillment_type' => 'delivery',
            ]
        )->assertOk()->assertJsonPath('data.status_pesanan', 'selesai');
        $this->assertSame($admin->id, $spoofedOutlet->fresh()->completed_by);

        $spoofedBlocked = $this->finishingOrder('pickup_outlet', 'UAT-SPOOF-BLOCKED');
        $this->actingAs($kurir, 'sanctum')->postJson(
            '/api/v2/orders/'.$spoofedBlocked->id_pesanan.'/complete',
            [
                'bukti_serah_terima' => 'UAT-SPOOF-BUKTI-KURIR',
                'nama_penerima' => 'UAT-Spoof-Penerima',
                'role' => 'admin',
            ]
        )->assertForbidden();
        $this->assertSame('finishing', $spoofedBlocked->fresh()->status_pesanan);
        $this->assertNull($spoofedBlocked->fresh()->completed_by);
    }

    public function test_legacy_statuses_are_read_only_for_v2_transitions(): void
    {
        $owner = $this->userWithRole('owner');
        $order = app(OrderService::class)->create($this->payload([
            ['id_layanan' => Layanan::query()->firstOrFail()->id_layanan, 'jumlah' => 1],
        ], ['no_hp' => '082000000006']), $owner);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/orders/'.$order->id_pesanan.'/status',
            ['status' => 'proses_laundry']
        )->assertStatus(403);

        try {
            app(OrderService::class)->transition($order, 'proses_laundry', $owner);
            $this->fail('Status legacy proses_laundry tidak boleh dipakai V2.');
        } catch (OrderException $exception) {
            $this->assertStringContainsString('tidak diizinkan', $exception->getMessage());
        }

        $this->assertSame('menunggu', $order->fresh()->status_pesanan);
        $this->assertSame(1, $order->riwayatStatus()->count());
        $this->assertSame(1, $this->orderAudits((int) $order->id_pesanan)->count());
    }

    public function test_voided_order_is_soft_deleted_and_kept_in_void_audit_register(): void
    {
        $this->setClock('2026-11-29 12:00:00');
        $owner = $this->userWithRole('owner');
        $order = app(OrderService::class)->create($this->payload([
            ['id_layanan' => Layanan::query()->firstOrFail()->id_layanan, 'jumlah' => 1],
        ], ['no_hp' => '082000000007']), $owner);

        $this->actingAs($owner, 'sanctum')->postJson(
            '/api/v2/orders/'.$order->id_pesanan.'/void',
            ['alasan' => 'Salah input pelanggan.']
        )->assertOk()->assertJsonPath('data.void.void_reason', 'Salah input pelanggan.');

        $this->assertNull(Pesanan::query()->find($order->id_pesanan));
        $voided = Pesanan::withTrashed()->findOrFail($order->id_pesanan);
        $this->assertNotNull($voided->void_at);
        $this->assertSame('2026-11-29 05:00:00', $voided->void_at->toDateTimeString());
        $this->assertSame($owner->id, $voided->void_by);
        $this->assertSame('Salah input pelanggan.', $voided->void_reason);
        $this->assertNotNull($voided->deleted_at);
        $this->assertMoney(10000, $voided->total_harga);

        $audits = $this->orderAudits((int) $order->id_pesanan);
        $this->assertSame('order_voided', $audits->last()->action);
        $this->assertSame('Salah input pelanggan.', $audits->last()->reason);
        $this->assertSame($owner->id, $audits->last()->actor_id);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/audit/void?period=daily')
            ->assertOk()
            ->assertJsonPath('data.items.0.entity_type', 'pesanan')
            ->assertJsonPath('data.items.0.entity_id', $order->id_pesanan)
            ->assertJsonPath('data.items.0.original_amount', 10000)
            ->assertJsonPath('data.items.0.void.void_by', $owner->id)
            ->assertJsonPath('data.items.0.void.void_by_name', 'Owner User')
            ->assertJsonPath('data.items.0.void.void_reason', 'Salah input pelanggan.');
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $lines, array $extra = []): array
    {
        return array_merge([
            'nama_pelanggan' => 'Pelanggan Uji',
            'no_hp' => '081234567890',
            'alamat' => 'Jl. Uji No. 1',
            'detail_pesanan' => $lines,
        ], $extra);
    }

    private function finishingOrder(string $fulfillmentType, string $phone): Pesanan
    {
        return $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
            'status_pesanan' => 'finishing',
            'fulfillment_type' => $fulfillmentType,
            'no_hp' => $phone,
            'estimasi_selesai' => null,
        ]);
    }

    private function orderAudits(int $orderId): Collection
    {
        return BiAuditTrail::query()
            ->where('entity_type', 'pesanan')
            ->where('entity_id', $orderId)
            ->orderBy('id_audit')
            ->get();
    }

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Model>  $models
     * @return list<float>
     */
    private function floats(Collection $models, string $attribute): array
    {
        return $models->map(fn ($model): float => round((float) $model->getAttribute($attribute), 2))->all();
    }

    /**
     * @param  list<mixed>  $values
     * @return list<float>
     */
    private function floatsOf(array $values): array
    {
        return array_map(static fn ($value): float => round((float) $value, 2), $values);
    }
}
