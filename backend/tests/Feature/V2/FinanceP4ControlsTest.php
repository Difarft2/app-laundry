<?php

namespace Tests\Feature\V2;

use App\Models\Pengeluaran;
use App\Models\V2\CashAccount;
use App\Models\V2\FinanceCategory;
use App\Services\V2\Finance\CashReceiptService;
use App\Services\V2\Finance\RevenueRecognitionService;
use Tests\V2TestCase;

class FinanceP4ControlsTest extends V2TestCase
{
    private function cash(string $name='Kas P4'): CashAccount
    {
        return CashAccount::create(['kode_akun'=>'P4-'.strtoupper(bin2hex(random_bytes(3))),'nama_akun'=>$name,'tipe_akun'=>'tunai','is_active'=>true]);
    }

    public function test_a1_budgeting_actuals_warnings_and_no_transaction_blocking(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedMasterData();

        $this->actingAs($owner,'sanctum')->postJson('/api/v2/finance/p4/budgets', [
            'period_month'=>'2026-12','category_name'=>'Operasional','amount'=>100000,'warning_threshold_percent'=>80,'reason'=>'setup'
        ])->assertOk()->assertJsonPath('data.alert', null);

        Pengeluaran::create(['kode_pengeluaran'=>'EXP-A1-1','tanggal'=>'2026-12-05','kategori'=>'Operasional','deskripsi'=>'A','jumlah'=>90000,'status_pengeluaran'=>'berlaku','created_by'=>$owner->id,'updated_by'=>$owner->id]);
        $list = $this->actingAs($owner,'sanctum')->getJson('/api/v2/finance/p4/budgets?period_month=2026-12')->assertOk()->json('data.items');
        $this->assertCount(1, $list);
        $this->assertEquals(90000.0, (float)$list[0]['actual']);
        $this->assertEquals('near_limit', $list[0]['alert']);

        // Budget does not block creating/recording expense (existing flow still works)
        $expense = Pengeluaran::create(['kode_pengeluaran'=>'EXP-A1-2','tanggal'=>'2026-12-06','kategori'=>'Operasional','deskripsi'=>'B','jumlah'=>50000,'status_pengeluaran'=>'berlaku','created_by'=>$owner->id,'updated_by'=>$owner->id]);
        $this->assertNotNull($expense->id_pengeluaran);
        $list2 = $this->actingAs($owner,'sanctum')->getJson('/api/v2/finance/p4/budgets?period_month=2026-12')->assertOk()->json('data.items');
        $this->assertEquals('over_limit', $list2[0]['alert']);
    }

    public function test_a2_targets_owner_manage_actuals_and_audit(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $this->seedMasterData();

        $order = $this->orderWithLines([['harga'=>100000,'jumlah'=>1]], ['status_pesanan'=>'selesai','completed_at'=>'2026-12-05 10:00:00','tanggal_selesai'=>'2026-12-05 10:00:00']);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        $this->actingAs($admin,'sanctum')->postJson('/api/v2/finance/p4/targets', [
            'period_month'=>'2026-12','target_pendapatan_jasa'=>200000,'target_pendapatan_bersih'=>150000,'target_laba_bersih'=>50000,'reason'=>'admin try'
        ])->assertStatus(403);

        $res = $this->actingAs($owner,'sanctum')->postJson('/api/v2/finance/p4/targets', [
            'period_month'=>'2026-12','target_pendapatan_jasa'=>200000,'target_pendapatan_bersih'=>150000,'target_laba_bersih'=>50000,'reason'=>'setup'
        ])->assertOk()->json('data');
        $this->assertEquals(100000.0, (float) collect($res['targets'])->firstWhere('key','pendapatan_jasa')['actual']);
        $this->assertEquals(50.0, (float) collect($res['targets'])->firstWhere('key','pendapatan_jasa')['achievement_percent']);

        $this->actingAs($owner,'sanctum')->postJson('/api/v2/finance/p4/targets', [
            'period_month'=>'2026-12','target_pendapatan_jasa'=>300000,'target_pendapatan_bersih'=>150000,'target_laba_bersih'=>50000,'reason'=>'revisi'
        ])->assertOk();
        $this->assertDatabaseHas('finance_target_revisions', ['action'=>'updated','reason'=>'revisi']);
    }

    public function test_a4_reconciliation_compares_system_actual_no_auto_adjustment(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $this->seedMasterData();
        $cash = $this->cash();
        $cat = FinanceCategory::where('kode_kategori','CIN-OTHER')->firstOrFail();
        app(CashReceiptService::class)->create(['cash_account_id'=>$cash->id_cash_account,'finance_category_id'=>$cat->id_finance_category,'amount'=>100000,'received_at'=>'2026-12-05 10:00:00'], $owner);

        $before = \App\Models\V2\CashLedgerEntry::where('cash_account_id',$cash->id_cash_account)->count();
        $rec = $this->actingAs($owner,'sanctum')->postJson('/api/v2/finance/p4/reconciliations', [
            'cash_account_id'=>$cash->id_cash_account,'scope'=>'cash_daily','period_start'=>'2026-12-05','period_end'=>'2026-12-05','actual_balance'=>90000,'reason'=>'selisih','evidence_ref'=>'EV-1'
        ])->assertCreated()->json('data');

        $this->assertEquals(100000.0, (float)$rec['system_balance']);
        $this->assertEquals(90000.0, (float)$rec['actual_balance']);
        $this->assertEquals(-10000.0, (float)$rec['difference_amount']);
        $after = \App\Models\V2\CashLedgerEntry::where('cash_account_id',$cash->id_cash_account)->count();
        $this->assertSame($before, $after); // no auto adjustment

        $this->actingAs($owner,'sanctum')->patchJson('/api/v2/finance/p4/reconciliations/'.$rec['id_finance_reconciliation'].'/status', [
            'status'=>'resolved','reason'=>'dikoreksi manual','correction_ref'=>'ADJ-001'
        ])->assertOk()->assertJsonPath('data.status','resolved');
    }

    public function test_a5_expense_approval_flow_blocks_payment_until_approved_and_no_self_approve(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $this->seedMasterData();
        $cash = $this->cash();

        $expense = Pengeluaran::create(['kode_pengeluaran'=>'EXP-A5-1','tanggal'=>'2026-12-05','kategori'=>'Aset','deskripsi'=>'Laptop','jumlah'=>600000,'status_pengeluaran'=>'berlaku','created_by'=>$admin->id,'updated_by'=>$admin->id]);

        // Payment should be blocked because sensitive/threshold requires approval
        $payBlocked = $this->actingAs($owner,'sanctum')->postJson('/api/v2/finance/expenses/'.$expense->id_pengeluaran.'/payments', [
            'cash_account_id'=>$cash->id_cash_account,'amount'=>600000,'paid_at'=>'2026-12-06 10:00:00','method'=>'tunai'
        ]);
        $payBlocked->assertStatus(422);

        $submit = $this->actingAs($admin,'sanctum')->postJson('/api/v2/finance/p4/expense-approvals/'.$expense->id_pengeluaran.'/submit', ['reason'=>'butuh laptop','evidence_ref'=>'INV-1'])
            ->assertCreated()->json('data');
        $this->assertEquals('pending', $submit['status']);

        // Admin cannot decide (no decide permission) / cannot self-approve
        $this->actingAs($admin,'sanctum')->postJson('/api/v2/finance/p4/expense-approvals/'.$submit['id_finance_expense_approval'].'/decide', [
            'decision'=>'approved','reason'=>'ok'
        ])->assertStatus(403);

        // Owner approves
        $this->actingAs($owner,'sanctum')->postJson('/api/v2/finance/p4/expense-approvals/'.$submit['id_finance_expense_approval'].'/decide', [
            'decision'=>'approved','reason'=>'disetujui'
        ])->assertOk()->assertJsonPath('data.status','approved');

        $expense->refresh();
        $this->assertEquals('approved', $expense->approval_status);
        $this->assertTrue((bool)$expense->approval_required);

        // Approved != cash out
        $this->assertEquals(0.0, (float)$expense->paid_amount);

        // Payment now allowed; cash decreases only on actual payment
        $this->actingAs($owner,'sanctum')->postJson('/api/v2/finance/expenses/'.$expense->id_pengeluaran.'/payments', [
            'cash_account_id'=>$cash->id_cash_account,'amount'=>600000,'paid_at'=>'2026-12-06 10:00:00','payment_method'=>'tunai'
        ])->assertCreated();
        $expense->refresh();
        $this->assertEquals(600000.0, (float)$expense->paid_amount);
        $this->assertDatabaseHas('cash_ledger_entries', ['source_type'=>'expense_payment','direction'=>'out']);
    }

    public function test_p4_permissions_owner_admin_other_roles(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $karyawan = $this->userWithRole('karyawan');
        $this->seedMasterData();

        $this->actingAs($owner,'sanctum')->getJson('/api/v2/finance/p4/budgets?period_month=2026-12')->assertOk();
        $this->actingAs($admin,'sanctum')->getJson('/api/v2/finance/p4/budgets?period_month=2026-12')->assertOk();
        $this->actingAs($karyawan,'sanctum')->getJson('/api/v2/finance/p4/budgets?period_month=2026-12')->assertStatus(403);

        $this->actingAs($admin,'sanctum')->postJson('/api/v2/finance/p4/budgets', [
            'period_month'=>'2026-12','category_name'=>'Ops','amount'=>1,'reason'=>'x'
        ])->assertStatus(403);
    }
}
