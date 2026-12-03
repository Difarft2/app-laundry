<?php

namespace Tests\Feature\V2;

use App\Models\Pengeluaran;
use App\Models\V2\CashAccount;
use App\Models\V2\FinanceCategory;
use App\Models\V2\FinanceCustomerAdvance;
use App\Models\V2\FinanceRefundRecord;
use App\Models\V2\PaymentReconciliation;
use App\Models\V2\Refund;
use App\Services\V2\Finance\CashReceiptService;
use App\Services\V2\Finance\CustomerAdvanceService;
use App\Services\V2\Finance\FinanceAdjustmentService;
use App\Services\V2\Finance\FinanceRefundService;
use App\Services\V2\Finance\RevenueRecognitionService;
use Tests\V2TestCase;

class FinanceP3ReportTest extends V2TestCase
{
    private function cash(string $name = 'Kas P3'): CashAccount
    {
        return CashAccount::create([
            'kode_akun' => 'P3-' . strtoupper(bin2hex(random_bytes(3))),
            'nama_akun' => $name,
            'tipe_akun' => 'tunai',
            'is_active' => true,
        ]);
    }

    private function seedP3Data($owner): array
    {
        $master = $this->seedMasterData();
        $cash = $this->cash();
        $other = FinanceCategory::where('kode_kategori', 'CIN-OTHER')->firstOrFail();

        // Revenue recognized in period
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai',
            'completed_at' => '2026-12-05 10:00:00',
            'tanggal_selesai' => '2026-12-05 10:00:00',
            'nama_pelanggan' => 'Budi',
        ]);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        // Expense accrual in period
        Pengeluaran::create([
            'kode_pengeluaran' => 'EXP-P3-001',
            'tanggal' => '2026-12-06',
            'kategori' => 'Operasional',
            'deskripsi' => 'Listrik',
            'jumlah' => 30000,
            'paid_amount' => 10000,
            'payment_status' => 'sebagian_dibayar',
            'status_pengeluaran' => 'berlaku',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        // Cash in
        app(CashReceiptService::class)->create([
            'cash_account_id' => $cash->id_cash_account,
            'finance_category_id' => $other->id_finance_category,
            'amount' => 50000,
            'received_at' => '2026-12-07 10:00:00',
        ], $owner);

        // Paid refund in period (reduces net revenue, cash out)
        $refund = Refund::create([
            'kode_refund' => 'RF-P3-001',
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 10000,
            'metode' => 'tunai',
            'status' => 'disetujui',
            'alasan' => 'uji',
            'requested_by' => $owner->id,
            'approved_by' => $owner->id,
            'approved_at' => '2026-12-08 09:00:00',
        ]);
        app(FinanceRefundService::class)->syncApproved($refund, $owner);
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'PAY-P3-001',
            'cash_account_id' => $cash->id_cash_account,
        ])->assertOk();

        // Outstanding advance liability
        FinanceCustomerAdvance::create([
            'id_pesanan' => $order->id_pesanan,
            'source_type' => 'manual_test',
            'source_id' => 9999,
            'amount_received' => 20000,
            'amount_allocated' => 0,
            'amount_refunded' => 0,
            'amount_remaining' => 20000,
            'status' => 'outstanding',
            'received_at' => '2026-12-01 08:00:00',
            'idempotency_key' => 'adv-p3-1',
            'actor_id' => $owner->id,
            'actor_name' => $owner->name,
        ]);

        return compact('master','cash','order','refund');
    }

    public function test_owner_can_access_all_six_p3_menus(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedP3Data($owner);

        $params = ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31'];
        foreach (['dashboard','revenue','expenses','profit-loss','cash-flow','reports'] as $menu) {
            $res = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/' . $menu . '?' . http_build_query($params));
            $res->assertOk()->assertJsonPath('success', true);
        }
    }

    public function test_p3_dashboard_numbers_are_consistent_with_services_and_drilldown(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedP3Data($owner);
        $params = ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31'];

        $dashboard = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/dashboard?' . http_build_query($params))->assertOk()->json('data');
        $pl = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/profit-loss?' . http_build_query($params))->assertOk()->json('data');
        $cf = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/cash-flow?' . http_build_query($params))->assertOk()->json('data');

        $this->assertEquals($pl['summary']['pendapatan_bersih'], collect($dashboard['metrics'])->firstWhere('code','P3-NETREV')['value']);
        $this->assertEquals($pl['summary']['laba_bersih'], collect($dashboard['metrics'])->firstWhere('code','P3-PROFIT')['value']);
        $this->assertEquals($cf['totals']['ending_balance'], collect($dashboard['metrics'])->firstWhere('code','P3-CASH-END')['value']);

        $report = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/reports/finance-profit-loss?' . http_build_query($params))->assertOk()->json('data.report');
        $drill = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/reports/finance-profit-loss/drilldown?' . http_build_query($params))->assertOk()->json('data');
        $this->assertEquals($report['summary']['laba_bersih'], $pl['summary']['laba_bersih']);
        $this->assertNotEmpty($drill['summary']);
    }

    public function test_p3_reports_are_consistent_with_source_transactions_and_exportable(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedP3Data($owner);
        $params = ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31'];

        $revenue = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/revenue?' . http_build_query($params))->assertOk()->json('data');
        $this->assertCount(1, $revenue['details']);
        $this->assertEquals(100000.0, (float) $revenue['summary']['pendapatan_jasa']);
        $this->assertEquals(10000.0, (float) $revenue['summary']['refund_dibayar']);
        $this->assertEquals(90000.0, (float) $revenue['summary']['pendapatan_bersih']);

        $expenses = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/expenses?' . http_build_query($params))->assertOk()->json('data');
        $this->assertEquals(30000.0, (float) $expenses['summary']['beban_usaha']);
        $this->assertCount(1, $expenses['details']);

        $export = $this->actingAs($owner, 'sanctum')->get('/api/v2/finance/p3/reports/finance-profit-loss/export?' . http_build_query($params + ['format' => 'xlsx']));
        $export->assertOk();
        $this->assertStringContainsString('spreadsheetml', $export->headers->get('content-type'));
    }

    public function test_p3_cashflow_supports_consecutive_period_carryover_and_date_range(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedMasterData();
        $cash = $this->cash('Carry P3');
        $other = FinanceCategory::where('kode_kategori', 'CIN-OTHER')->firstOrFail();
        app(CashReceiptService::class)->create(['cash_account_id'=>$cash->id_cash_account,'finance_category_id'=>$other->id_finance_category,'amount'=>100000,'received_at'=>'2026-11-10 10:00:00'], $owner);
        app(CashReceiptService::class)->create(['cash_account_id'=>$cash->id_cash_account,'finance_category_id'=>$other->id_finance_category,'amount'=>50000,'received_at'=>'2026-12-05 10:00:00'], $owner);

        $nov = $this->actingAs($owner,'sanctum')->getJson('/api/v2/finance/p3/cash-flow?' . http_build_query(['period'=>'custom','from'=>'2026-11-01','to'=>'2026-11-30','cash_account_id'=>$cash->id_cash_account]))->assertOk()->json('data');
        $dec = $this->actingAs($owner,'sanctum')->getJson('/api/v2/finance/p3/cash-flow?' . http_build_query(['period'=>'custom','from'=>'2026-12-01','to'=>'2026-12-31','cash_account_id'=>$cash->id_cash_account]))->assertOk()->json('data');

        $this->assertEquals(0.0, (float)$nov['totals']['opening_balance']);
        $this->assertEquals(100000.0, (float)$nov['totals']['ending_balance']);
        $this->assertEquals(100000.0, (float)$dec['totals']['opening_balance']);
        $this->assertEquals(150000.0, (float)$dec['totals']['ending_balance']);
    }

    public function test_p3_permissions_owner_admin_view_and_action_export_restrictions(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $this->seedP3Data($owner);

        $params = ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31'];
        $this->actingAs($admin, 'sanctum')->getJson('/api/v2/finance/p3/dashboard?' . http_build_query($params))->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v2/finance/p3/profit-loss?' . http_build_query($params))->assertOk();

        // Admin view allowed (A8), but export depends on bi.export permission; admin may not have it by default.
        $export = $this->actingAs($admin, 'sanctum')->get('/api/v2/finance/p3/reports/finance-profit-loss/export?' . http_build_query($params + ['format'=>'xlsx']));
        if ($admin->can('bi.export')) {
            $export->assertOk();
        } else {
            $export->assertStatus(403);
        }

        // Financial action restriction representative: Admin A8 view only, cannot perform owner-only opening balance/cash action.
        $cash = CashAccount::firstOrFail();
        $other = FinanceCategory::where('kode_kategori','CIN-OTHER')->firstOrFail();
        $this->actingAs($admin, 'sanctum')->postJson('/api/v2/finance/cash-receipts', [
            'cash_account_id' => $cash->id_cash_account,
            'finance_category_id' => $other->id_finance_category,
            'amount' => 1000,
            'received_at' => '2026-12-01 10:00:00',
        ])->assertStatus(403);
    }

    public function test_p3_empty_and_data_quality_indicators(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedMasterData();

        $params = ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31'];
        $dashboard = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/dashboard?' . http_build_query($params))->assertOk()->json('data');
        $this->assertEquals(0.0, (float) collect($dashboard['metrics'])->firstWhere('code','P3-NETREV')['value']);
        $this->assertNotEmpty($dashboard['alerts']); // includes OP-01/OP-02 pending

        $unreconciled = PaymentReconciliation::create([
            'id_pesanan' => $this->orderWithLines([['harga'=>1000,'jumlah'=>1]])->id_pesanan,
            'total_harga' => 1000,
            'total_applied' => 0,
            'piutang' => 1000,
            'status' => 'kurang',
            'calculated_at' => now(),
        ]);
        $this->assertNotNull($unreconciled->id_rekonsiliasi);

        $res = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/p3/revenue?' . http_build_query($params))->assertOk()->json('data');
        $types = collect($res['alerts'])->pluck('type')->all();
        $this->assertContains('unreconciled', $types);
    }
}
