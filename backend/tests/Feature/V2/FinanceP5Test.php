<?php

namespace Tests\Feature\V2;

use App\Models\Pengeluaran;
use App\Models\Pesanan;
use App\Models\V2\FinanceAlert;
use App\Models\V2\FinanceAlertRead;
use App\Models\V2\FinanceBudget;
use App\Models\V2\FinanceExpenseApproval;
use App\Models\V2\FinanceReconciliation;
use App\Models\V2\FinanceRefundRecord;
use App\Models\V2\FinanceRevenueRecognition;
use App\Models\V2\FinanceSummarySnapshot;
use App\Models\V2\FinanceSummaryWindow;
use App\Models\V2\Refund;
use App\Services\V2\Finance\AlertEvaluatorService;
use App\Services\V2\Finance\FinanceSummaryService;
use App\Services\V2\Finance\ServicePerformanceService;
use Illuminate\Support\Facades\Artisan;
use Tests\V2TestCase;

class FinanceP5Test extends V2TestCase
{
    public function test_alert_triggers_dedup_and_episode_transitions(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');

        // Budget near limit
        FinanceBudget::create([
            'period_month' => '2026-12', 'category_id' => null, 'category_name' => 'Operasional',
            'amount' => 100000, 'warning_threshold_percent' => 80, 'status' => 'active',
            'created_by' => $owner->id, 'created_by_name' => $owner->name, 'updated_by' => $owner->id, 'updated_by_name' => $owner->name,
        ]);
        Pengeluaran::factory()->create([
            'kategori' => 'Operasional', 'jumlah' => 85000, 'tanggal' => '2026-12-01',
            'status_pengeluaran' => 'berlaku', 'biaya_benar_dikeluarkan' => true,
        ]);

        $evaluator = app(AlertEvaluatorService::class);
        $stats1 = $evaluator->evaluate();
        $this->assertSame(1, FinanceAlert::where('rule_key', 'budget.near_limit')->count());
        $alert1 = FinanceAlert::where('rule_key', 'budget.near_limit')->firstOrFail();
        $this->assertSame('active', $alert1->condition_status);
        $this->assertSame('near_limit', $alert1->condition_state);

        // Same state rerun should not create duplicate
        $stats2 = $evaluator->evaluate();
        $this->assertSame(1, FinanceAlert::where('episode_group_key', $alert1->episode_group_key)->count());

        // Over limit creates new episode
        Pengeluaran::factory()->create([
            'kategori' => 'Operasional', 'jumlah' => 20000, 'tanggal' => '2026-12-02',
            'status_pengeluaran' => 'berlaku', 'biaya_benar_dikeluarkan' => true,
        ]);
        $evaluator->evaluate();
        $this->assertSame(2, FinanceAlert::where('episode_group_key', $alert1->episode_group_key)->count());
        $alert1->refresh();
        $this->assertSame('resolved', $alert1->condition_status);
        $over = FinanceAlert::where('episode_group_key', $alert1->episode_group_key)->where('condition_state','over_limit')->firstOrFail();
        $this->assertSame('active', $over->condition_status);
        $this->assertSame($alert1->id_finance_alert, $over->previous_alert_id);
    }

    public function test_alert_read_state_is_per_user_and_per_episode(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');

        FinanceBudget::create([
            'period_month' => '2026-12', 'category_id' => null, 'category_name' => 'Gaji',
            'amount' => 100000, 'warning_threshold_percent' => 80, 'status' => 'active',
            'created_by' => $owner->id, 'created_by_name' => $owner->name, 'updated_by' => $owner->id, 'updated_by_name' => $owner->name,
        ]);
        Pengeluaran::factory()->create(['kategori' => 'Gaji', 'jumlah' => 90000, 'tanggal' => '2026-12-01', 'status_pengeluaran' => 'berlaku', 'biaya_benar_dikeluarkan' => true]);

        $evaluator = app(AlertEvaluatorService::class);
        $evaluator->evaluate();
        $a1 = FinanceAlert::firstOrFail();

        $this->actingAs($admin)->postJson("/api/v2/finance/p5/alerts/{$a1->id_finance_alert}/read")->assertOk();
        $this->assertDatabaseHas('finance_alert_reads', ['finance_alert_id' => $a1->id_finance_alert, 'user_id' => $admin->id]);
        $this->assertDatabaseMissing('finance_alert_reads', ['finance_alert_id' => $a1->id_finance_alert, 'user_id' => $owner->id]);

        // New episode should be unread for both
        Pengeluaran::factory()->create(['kategori' => 'Gaji', 'jumlah' => 20000, 'tanggal' => '2026-12-02', 'status_pengeluaran' => 'berlaku', 'biaya_benar_dikeluarkan' => true]);
        $evaluator->evaluate();
        $a2 = FinanceAlert::where('episode_group_key', $a1->episode_group_key)->where('condition_state','over_limit')->firstOrFail();
        $this->assertDatabaseMissing('finance_alert_reads', ['finance_alert_id' => $a2->id_finance_alert, 'user_id' => $admin->id]);
        $this->assertDatabaseMissing('finance_alert_reads', ['finance_alert_id' => $a2->id_finance_alert, 'user_id' => $owner->id]);
        // old read preserved
        $this->assertDatabaseHas('finance_alert_reads', ['finance_alert_id' => $a1->id_finance_alert, 'user_id' => $admin->id]);
    }
    public function test_refund_alert_not_duplicated_and_reconciliation_distinguished(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedMasterData();
        $order = $this->orderWithLines([['harga'=>10000,'jumlah'=>1,'satuan'=>'kg']], ['status_pesanan'=>'selesai']);
        $refund = Refund::factory()->create(['id_pesanan'=>$order->id_pesanan,'nominal'=>5000,'status'=>'disetujui']);
        FinanceRefundRecord::create([
            'id_refund'=>$refund->id_refund,'id_pesanan'=>$order->id_pesanan,'status'=>'approved_unpaid','amount'=>5000,
            'approved_at'=>now(),'actor_id'=>$owner->id,'actor_name'=>$owner->name,
        ]);
        FinanceReconciliation::create([
            'cash_account_id'=>null,'scope'=>'ad_hoc','period_start'=>'2026-12-01','period_end'=>'2026-12-01',
            'system_balance'=>1000,'actual_balance'=>1000,'difference_amount'=>0,'status'=>'open',
            'created_by'=>$owner->id,'created_by_name'=>$owner->name,
        ]);
        FinanceReconciliation::create([
            'cash_account_id'=>null,'scope'=>'ad_hoc','period_start'=>'2026-12-01','period_end'=>'2026-12-01',
            'system_balance'=>1000,'actual_balance'=>900,'difference_amount'=>-100,'status'=>'open',
            'created_by'=>$owner->id,'created_by_name'=>$owner->name,
        ]);

        $evaluator = app(AlertEvaluatorService::class);
        $evaluator->evaluate();
        $evaluator->evaluate();
        $this->assertSame(1, FinanceAlert::where('rule_key','refund.approved_unpaid')->count());
        $this->assertSame(1, FinanceAlert::where('rule_key','reconciliation.open')->count());
        $this->assertSame(1, FinanceAlert::where('rule_key','reconciliation.unresolved_difference')->count());
    }

    public function test_service_performance_allocation_reconciliation_and_pd_p5_09_block(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $master = $this->seedMasterData();

        $order = Pesanan::factory()->create([
            'status_pesanan'=>'selesai','completed_at'=>'2026-12-01 10:00:00','subtotal'=>100000,'diskon'=>10000,'total_harga'=>90000,'void_at'=>null
        ]);
        $layanan2 = \App\Models\Layanan::factory()->create(['nama_layanan' => 'Setrika', 'harga' => 40000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order->id_pesanan,'id_layanan'=>$master['layanan']->id_layanan,'nama_layanan'=>$master['layanan']->nama_layanan,'harga_satuan'=>60000,'jumlah'=>1,'satuan'=>'kg','subtotal'=>60000,'alokasi_diskon'=>6000,'netto'=>54000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order->id_pesanan,'id_layanan'=>$layanan2->id_layanan,'nama_layanan'=>'Setrika','harga_satuan'=>40000,'jumlah'=>1,'satuan'=>'pcs','subtotal'=>40000,'alokasi_diskon'=>4000,'netto'=>36000]);
        FinanceRevenueRecognition::create([
            'id_pesanan'=>$order->id_pesanan,'recognized_at'=>'2026-12-01 10:00:00','period_date'=>'2026-12-01',
            'gross_amount'=>100000,'discount_amount'=>10000,'net_amount'=>90000,'status'=>'posted',
            'source_type'=>'order_completion','source_id'=>$order->id_pesanan,'idempotency_key'=>'rr:test:1',
        ]);
        \App\Models\V2\FinanceAdjustment::create([
            'kode_adjustment'=>'ADJ-TEST-1','id_pesanan'=>$order->id_pesanan,'source_type'=>'order','source_period_date'=>'2026-12-01',
            'correction_period_date'=>'2026-12-01','adjustment_type'=>'revenue','before_value'=>90000,'after_value'=>85000,'delta_value'=>-5000,
            'affects_revenue'=>true,'affects_receivable'=>false,'affects_cash'=>false,'reason'=>'test','status'=>'applied',
            'submitted_by'=>$owner->id,'submitted_by_name'=>$owner->name,'submitted_at'=>now(),'approved_at'=>now(),'applied_at'=>now(),
        ]);

        $svc = app(ServicePerformanceService::class);
        $report = $svc->report(['period'=>'custom','from'=>'2026-12-01','to'=>'2026-12-31']);
        $this->assertMoney(90000, $report['summary']['recognized_revenue_posted']);
        $this->assertMoney(90000, $report['summary']['allocated_to_services']);
        $this->assertMoney(0, $report['summary']['excluded_data_quality']);
        $this->assertMoney(-5000, $report['summary']['unallocated_adjustment_pd_p5_09']);
        $this->assertMoney(0, $report['summary']['recon_check']);
        $this->assertTrue($report['metadata']['pd_p5_09_blocked']);
        $sumAllocated = collect($report['rows'])->sum('allocated_revenue');
        $this->assertMoney(90000, $sumAllocated);
    }

    public function test_summary_idempotency_regenerate_and_versioning(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $svc = app(FinanceSummaryService::class);

        $r1 = $svc->runWindow('daily','2026-12-01','2026-12-01','scheduled',null,null,false);
        $this->assertFalse($r1['deduped']);
        $this->assertSame(1, (int)$r1['snapshot']->snapshot_version);

        $r2 = $svc->runWindow('daily','2026-12-01','2026-12-01','scheduled',null,null,false);
        $this->assertTrue($r2['deduped']);
        $this->assertSame($r1['snapshot']->id_finance_summary_snapshot, $r2['snapshot']->id_finance_summary_snapshot);

        $r3 = $svc->runWindow('daily','2026-12-01','2026-12-01','catch_up',null,'catchup',false);
        $this->assertTrue($r3['deduped']);

        $r4 = $svc->generate(['summary_type'=>'daily','period_start'=>'2026-12-01','period_end'=>'2026-12-01'], $owner);
        $this->assertTrue($r4['deduped']);

        $regen = $svc->regenerate($r1['snapshot']->fresh(), ['reason'=>'Perbaikan data'], $owner);
        $this->assertSame(2, (int)$regen['snapshot_version']);
        $this->assertTrue((bool)$regen['is_current']);
        $this->assertSame($r1['snapshot']->id_finance_summary_snapshot, $regen['supersedes_snapshot_id']);
        $this->assertFalse((bool)$r1['snapshot']->fresh()->is_current);

        $r5 = $svc->runWindow('daily','2026-12-01','2026-12-01','scheduled',null,null,false);
        $this->assertTrue($r5['deduped']);
        $this->assertSame($regen['snapshot_id'], $r5['snapshot']->id_finance_summary_snapshot);
        $this->assertSame(1, FinanceSummaryWindow::where('logical_window_identity',$r1['snapshot']->logical_window_identity)->count());
        $this->assertSame(2, FinanceSummarySnapshot::where('logical_window_identity',$r1['snapshot']->logical_window_identity)->count());
    }

    public function test_p5_permissions_and_audit(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $karyawan = $this->userWithRole('karyawan');

        $this->actingAs($owner)->getJson('/api/v2/finance/p5/alerts')->assertOk();
        $this->actingAs($admin)->getJson('/api/v2/finance/p5/alerts')->assertOk();
        $this->actingAs($karyawan)->getJson('/api/v2/finance/p5/alerts')->assertForbidden();

        $this->actingAs($admin)->getJson('/api/v2/finance/p5/summaries')->assertOk();
        $this->actingAs($admin)->postJson('/api/v2/finance/p5/summaries/generate', ['summary_type'=>'daily','period_start'=>'2026-12-01','period_end'=>'2026-12-01'])->assertForbidden();
        $this->actingAs($karyawan)->getJson('/api/v2/finance/p5/summaries')->assertForbidden();

        $gen = $this->actingAs($owner)->postJson('/api/v2/finance/p5/summaries/generate', ['summary_type'=>'daily','period_start'=>'2026-12-01','period_end'=>'2026-12-01'])->assertCreated();
        $snapshotId = $gen->json('data.snapshot_id');
        $this->actingAs($owner)->postJson("/api/v2/finance/p5/summaries/{$snapshotId}/regenerate", ['reason'=>'uji audit'])->assertOk();
        $this->assertDatabaseHas('bi_audit_trails', ['entity_type'=>'finance_summary_snapshot','action'=>'regenerate']);
    }

    public function test_service_performance_allocation_no_adjustment_or_dq(): void
    {
        // Test case: No adjustment, no DQ exclusion. RR_order = 90000.
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $master = $this->seedMasterData();

        $order = Pesanan::factory()->create([
            'status_pesanan'=>'selesai','completed_at'=>'2026-12-01 10:00:00','subtotal'=>100000,'diskon'=>10000,'total_harga'=>90000,'void_at'=>null
        ]);
        $layanan2 = \App\Models\Layanan::factory()->create(['nama_layanan' => 'Setrika', 'harga' => 40000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order->id_pesanan,'id_layanan'=>$master['layanan']->id_layanan,'nama_layanan'=>$master['layanan']->nama_layanan,'harga_satuan'=>60000,'jumlah'=>1,'satuan'=>'kg','subtotal'=>60000,'alokasi_diskon'=>6000,'netto'=>54000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order->id_pesanan,'id_layanan'=>$layanan2->id_layanan,'nama_layanan'=>'Setrika','harga_satuan'=>40000,'jumlah'=>1,'satuan'=>'pcs','subtotal'=>40000,'alokasi_diskon'=>4000,'netto'=>36000]);
        FinanceRevenueRecognition::create([
            'id_pesanan'=>$order->id_pesanan,'recognized_at'=>'2026-12-01 10:00:00','period_date'=>'2026-12-01',
            'gross_amount'=>100000,'discount_amount'=>10000,'net_amount'=>90000,'status'=>'posted',
            'source_type'=>'order_completion','source_id'=>$order->id_pesanan,'idempotency_key'=>'rr:test:2',
        ]);

        $svc = app(ServicePerformanceService::class);
        $report = $svc->report(['period'=>'custom','from'=>'2026-12-01','to'=>'2026-12-31']);
        $this->assertMoney(90000, $report['summary']['rr_order']);
        $this->assertMoney(90000, $report['summary']['recognized_revenue_posted']);
        $this->assertMoney(90000, $report['summary']['allocated_to_services']);
        $this->assertMoney(0, $report['summary']['excluded_data_quality']);
        $this->assertMoney(0, $report['summary']['unallocated_adjustment_pd_p5_09']);
        $this->assertMoney(0, $report['summary']['recon_check']);
        $sumAllocated = collect($report['rows'])->sum('allocated_revenue');
        $this->assertMoney(90000, $sumAllocated);
    }

    public function test_service_performance_allocation_with_dq_and_adjustment(): void
    {
        // Test case: DQ exclusion (10000) + adjustment (-5000). 
        // Order 1: valid, RR=90000 → allocated. Order 2: DQ (netto<=0), RR=10000 → excluded.
        // RR_order = 100000 + (-5000) = 95000.
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $master = $this->seedMasterData();

        // Order 1: Valid details (netto > 0) → allocated
        $order1 = Pesanan::factory()->create([
            'status_pesanan'=>'selesai','completed_at'=>'2026-12-01 10:00:00','subtotal'=>100000,'diskon'=>10000,'total_harga'=>90000,'void_at'=>null
        ]);
        $layanan2 = \App\Models\Layanan::factory()->create(['nama_layanan' => 'Setrika', 'harga' => 40000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order1->id_pesanan,'id_layanan'=>$master['layanan']->id_layanan,'nama_layanan'=>$master['layanan']->nama_layanan,'harga_satuan'=>60000,'jumlah'=>1,'satuan'=>'kg','subtotal'=>60000,'alokasi_diskon'=>6000,'netto'=>54000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order1->id_pesanan,'id_layanan'=>$layanan2->id_layanan,'nama_layanan'=>'Setrika','harga_satuan'=>40000,'jumlah'=>1,'satuan'=>'pcs','subtotal'=>40000,'alokasi_diskon'=>4000,'netto'=>36000]);
        FinanceRevenueRecognition::create([
            'id_pesanan'=>$order1->id_pesanan,'recognized_at'=>'2026-12-01 10:00:00','period_date'=>'2026-12-01',
            'gross_amount'=>100000,'discount_amount'=>10000,'net_amount'=>90000,'status'=>'posted',
            'source_type'=>'order_completion','source_id'=>$order1->id_pesanan,'idempotency_key'=>'rr:test:3a',
        ]);

        // Order 2: DQ issue (netto=0) → excluded
        $order2 = Pesanan::factory()->create([
            'status_pesanan'=>'selesai','completed_at'=>'2026-12-01 11:00:00','subtotal'=>10000,'diskon'=>0,'total_harga'=>10000,'void_at'=>null
        ]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order2->id_pesanan,'id_layanan'=>$master['layanan']->id_layanan,'nama_layanan'=>'Invalid Detail','harga_satuan'=>1000,'jumlah'=>1,'satuan'=>'pcs','subtotal'=>1000,'alokasi_diskon'=>0,'netto'=>0]);
        FinanceRevenueRecognition::create([
            'id_pesanan'=>$order2->id_pesanan,'recognized_at'=>'2026-12-01 11:00:00','period_date'=>'2026-12-01',
            'gross_amount'=>10000,'discount_amount'=>0,'net_amount'=>10000,'status'=>'posted',
            'source_type'=>'order_completion','source_id'=>$order2->id_pesanan,'idempotency_key'=>'rr:test:3b',
        ]);

        // Adjustment: -5000
        \App\Models\V2\FinanceAdjustment::create([
            'kode_adjustment'=>'ADJ-TEST-MIXED','id_pesanan'=>$order1->id_pesanan,'source_type'=>'order','source_period_date'=>'2026-12-01',
            'correction_period_date'=>'2026-12-01','adjustment_type'=>'revenue','before_value'=>90000,'after_value'=>85000,'delta_value'=>-5000,
            'affects_revenue'=>true,'affects_receivable'=>false,'affects_cash'=>false,'reason'=>'test','status'=>'applied',
            'submitted_by'=>$owner->id,'submitted_by_name'=>$owner->name,'submitted_at'=>now(),'approved_at'=>now(),'applied_at'=>now(),
        ]);
        
        $svc = app(ServicePerformanceService::class);
        $report = $svc->report(['period'=>'custom','from'=>'2026-12-01','to'=>'2026-12-31']);
        $this->assertMoney(95000, $report['summary']['rr_order']);
        $this->assertMoney(100000, $report['summary']['recognized_revenue_posted']);
        $this->assertMoney(90000, $report['summary']['allocated_to_services']);
        $this->assertMoney(10000, $report['summary']['excluded_data_quality']);
        $this->assertMoney(-5000, $report['summary']['unallocated_adjustment_pd_p5_09']);
        $this->assertMoney(0, $report['summary']['recon_check']);
        $sumAllocated = collect($report['rows'])->sum('allocated_revenue');
        $this->assertMoney(90000, $sumAllocated);
    }

    public function test_service_performance_allocation_positive_adjustment(): void
    {
        // Test case: Positive adjustment (+3000). RR_order = 90000 + 3000 = 93000.
        $this->setClock('2026-12-02 09:00:00');
        $owner = $this->userWithRole('owner');
        $master = $this->seedMasterData();

        $order = Pesanan::factory()->create([
            'status_pesanan'=>'selesai','completed_at'=>'2026-12-01 10:00:00','subtotal'=>100000,'diskon'=>10000,'total_harga'=>90000,'void_at'=>null
        ]);
        $layanan2 = \App\Models\Layanan::factory()->create(['nama_layanan' => 'Setrika', 'harga' => 40000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order->id_pesanan,'id_layanan'=>$master['layanan']->id_layanan,'nama_layanan'=>$master['layanan']->nama_layanan,'harga_satuan'=>60000,'jumlah'=>1,'satuan'=>'kg','subtotal'=>60000,'alokasi_diskon'=>6000,'netto'=>54000]);
        \App\Models\DetailPesanan::factory()->create(['id_pesanan'=>$order->id_pesanan,'id_layanan'=>$layanan2->id_layanan,'nama_layanan'=>'Setrika','harga_satuan'=>40000,'jumlah'=>1,'satuan'=>'pcs','subtotal'=>40000,'alokasi_diskon'=>4000,'netto'=>36000]);
        FinanceRevenueRecognition::create([
            'id_pesanan'=>$order->id_pesanan,'recognized_at'=>'2026-12-01 10:00:00','period_date'=>'2026-12-01',
            'gross_amount'=>100000,'discount_amount'=>10000,'net_amount'=>90000,'status'=>'posted',
            'source_type'=>'order_completion','source_id'=>$order->id_pesanan,'idempotency_key'=>'rr:test:pos',
        ]);
        \App\Models\V2\FinanceAdjustment::create([
            'kode_adjustment'=>'ADJ-TEST-POS','id_pesanan'=>$order->id_pesanan,'source_type'=>'order','source_period_date'=>'2026-12-01',
            'correction_period_date'=>'2026-12-01','adjustment_type'=>'revenue','before_value'=>90000,'after_value'=>93000,'delta_value'=>3000,
            'affects_revenue'=>true,'affects_receivable'=>false,'affects_cash'=>false,'reason'=>'test','status'=>'applied',
            'submitted_by'=>$owner->id,'submitted_by_name'=>$owner->name,'submitted_at'=>now(),'approved_at'=>now(),'applied_at'=>now(),
        ]);

        $svc = app(ServicePerformanceService::class);
        $report = $svc->report(['period'=>'custom','from'=>'2026-12-01','to'=>'2026-12-31']);
        $this->assertMoney(93000, $report['summary']['rr_order']);
        $this->assertMoney(90000, $report['summary']['recognized_revenue_posted']);
        $this->assertMoney(90000, $report['summary']['allocated_to_services']);
        $this->assertMoney(0, $report['summary']['excluded_data_quality']);
        $this->assertMoney(3000, $report['summary']['unallocated_adjustment_pd_p5_09']);
        $this->assertMoney(0, $report['summary']['recon_check']);
        $sumAllocated = collect($report['rows'])->sum('allocated_revenue');
        $this->assertMoney(90000, $sumAllocated);
    }
}
