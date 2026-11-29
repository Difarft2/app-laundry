<?php

namespace Tests\Feature\V2;

use App\Models\AntarJemput;
use App\Models\MetodePembayaran;
use App\Models\Pengeluaran;
use App\Services\V2\Kpi\KpiDefinitions;
use Tests\V2TestCase;

/**
 * Kontrak HTTP yang dikonsumsi dashboard/src/services/bi-v2.ts.
 * Data uji dibuat di laundry_phase1_test melalui RefreshDatabase; tidak ada
 * pembacaan atau penulisan ke database produksi.
 */
final class DashboardApiContractTest extends V2TestCase
{
    public function test_dashboard_scopes_return_the_shape_consumed_by_the_dashboard(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $staff = $this->userWithRole('karyawan');
        $courier = $this->userWithRole('kurir');

        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 10]], [
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-02 08:00:00',
            'tanggal_selesai' => '2026-11-10 08:00:00',
        ]);
        $this->paymentAt($order, $master['transfer'], 60000, '2026-11-05 09:00:00');

        $task = AntarJemput::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_kurir' => $courier->id,
            'jenis_antar_jemput' => 'penjemputan',
            'status_antar_jemput' => 'selesai',
            'jadwal' => '2026-11-05 09:00:00',
            'tanggal_selesai' => '2026-11-05 10:00:00',
            'verified_at' => '2026-11-05 09:30:00',
        ]);
        Pengeluaran::factory()->create([
            'jumlah' => 5000,
            'tanggal' => '2026-11-05',
            'status_pengeluaran' => 'berlaku',
            'is_automatic' => true,
            'source_type' => 'antar_jemput',
            'source_id' => $task->id_antar_jemput,
        ]);

        $ownerData = $this->dashboard($owner, 'owner');
        $this->assertSame('owner', $ownerData['scope']);
        $this->assertSame('owner', $ownerData['scope_detail']['role']);
        $this->assertSame('monthly', $ownerData['period']['type']);
        $this->assertSame('Asia/Jakarta', $ownerData['period']['timezone']);
        $this->assertTrue($ownerData['period']['inclusive']);
        $this->assertSame(
            KpiDefinitions::codes(),
            array_values(array_map('strval', array_keys($ownerData['metrics'])))
        );

        foreach ($ownerData['metrics'] as $code => $metric) {
            $this->assertSame($code, $metric['code']);
            $this->assertArrayHasKey('value', $metric);
            $this->assertArrayHasKey('unit', $metric);
            $this->assertArrayHasKey('numerator', $metric);
            $this->assertArrayHasKey('denominator', $metric);
            $this->assertArrayHasKey('status', $metric);
            $this->assertArrayHasKey('readiness', $metric);
            $this->assertSame($metric, $ownerData['groups'][$metric['group']][$code]);
        }

        $this->assertMoney(60000, $ownerData['metrics']['F-04']['value']);
        $this->assertSame(KpiDefinitions::GROUPS, array_values(array_map('strval', array_keys($ownerData['groups']))));

        $operationalData = $this->dashboard($staff, 'operational');
        $this->assertSame('operational', $operationalData['scope']);
        $this->assertSame('karyawan', $operationalData['scope_detail']['role']);
        $this->assertArrayHasKey('O-01', $operationalData['metrics']);
        $this->assertArrayHasKey('S-01', $operationalData['metrics']);
        $this->assertArrayHasKey('L-10', $operationalData['metrics']);
        $this->assertArrayNotHasKey('F-04', $operationalData['metrics']);
        $this->assertMoney(1, $operationalData['metrics']['O-01']['value']);

        $courierData = $this->dashboard($courier, 'courier');
        $this->assertSame('courier', $courierData['scope']);
        $this->assertSame('kurir', $courierData['scope_detail']['role']);
        $this->assertSame($courier->id, $courierData['scope_detail']['courier_id']);
        $this->assertSame(
            KpiDefinitions::codesForGroup(KpiDefinitions::GROUP_LOGISTICS),
            array_values(array_map('strval', array_keys($courierData['metrics'])))
        );
        $this->assertArrayNotHasKey('O-01', $courierData['metrics']);
        $this->assertArrayNotHasKey('F-04', $courierData['metrics']);
    }

    public function test_definitions_and_single_metric_endpoints_match_the_dashboard_contract(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $payload = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi/definitions')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->json('data');

        $definitions = array_values($payload['definitions']);

        $this->assertSame(count(KpiDefinitions::all()), $payload['count']);
        $this->assertCount(count(KpiDefinitions::all()), $definitions);

        foreach ($definitions as $definition) {
            foreach (['code', 'label', 'group', 'unit', 'formula', 'source', 'grain', 'readiness', 'timezone', 'filters'] as $key) {
                $this->assertArrayHasKey($key, $definition, "Definisi {$definition['code']} kehilangan {$key}.");
            }
            $this->assertSame('Asia/Jakarta', $definition['timezone']);
        }

        $metric = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi/F-04?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metric.code', 'F-04')
            ->json('data.metric');

        $this->assertSame('rupiah', $metric['unit']);
        $this->assertArrayHasKey('value', $metric);
        $this->assertArrayHasKey('period', $metric);
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboard(\App\Models\User $user, string $scope): array
    {
        return $this->actingAs($user, 'sanctum')
            ->getJson('/api/v2/dashboard/'.$scope.'?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.scope', $scope)
            ->json('data');
    }

    private function paymentAt(
        \App\Models\Pesanan $order,
        MetodePembayaran $method,
        float $applied,
        string $at,
    ): \App\Models\Pembayaran {
        $payment = $this->successfulPayment($order, $applied, $method);
        $payment->update(['tanggal_pembayaran' => $at]);

        return $payment->refresh();
    }
}
