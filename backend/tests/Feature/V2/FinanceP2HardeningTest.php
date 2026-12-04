<?php

namespace Tests\Feature\V2;

use App\Models\Pembayaran;
use App\Models\V2\CashAccount;
use App\Models\V2\FinanceCategory;
use App\Models\V2\FinanceCustomerAdvance;
use App\Models\V2\FinanceRefundRecord;
use App\Models\V2\Refund;
use App\Services\V2\Finance\CashLedgerService;
use App\Services\V2\Finance\CashReceiptService;
use App\Services\V2\Finance\CashTransferService;
use App\Services\V2\Finance\CustomerAdvanceService;
use App\Services\V2\Finance\FinanceAdjustmentService;
use App\Services\V2\Finance\FinanceRefundService;
use App\Services\V2\Finance\ProfitLossService;
use App\Services\V2\Finance\ReceivableService;
use App\Services\V2\Finance\RevenueRecognitionService;
use App\Services\V2\Finance\CashFlowService;
use Tests\V2TestCase;

class FinanceP2HardeningTest extends V2TestCase
{
    private function cash(string $name = 'Kas', string $type = 'tunai'): CashAccount
    {
        return CashAccount::create([
            'kode_akun' => 'H2-' . strtoupper(bin2hex(random_bytes(3))),
            'nama_akun' => $name,
            'tipe_akun' => $type,
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    public function test_dp_from_order_payment_and_cash_receipt_are_not_double_counted(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $account = $this->cash();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);

        // Payment attempt before selesai -> advance liability
        $payment = $this->successfulPayment($order, 30000, $master['cash']);
        app(CustomerAdvanceService::class)->recordFromPaymentAttempt($payment, $owner);
        app(CustomerAdvanceService::class)->recordFromPaymentAttempt($payment, $owner); // idempotent

        $this->assertSame(1, FinanceCustomerAdvance::where('id_pesanan', $order->id_pesanan)->where('source_type', 'payment_attempt')->count());
        $this->assertMoney(30000, FinanceCustomerAdvance::where('id_pesanan', $order->id_pesanan)->sum('amount_remaining'));

        // DP cash receipt explicitly linked to same payment must not create duplicate
        $dpCat = FinanceCategory::where('kode_kategori', 'CIN-DP')->firstOrFail();
        $receipt = app(CashReceiptService::class)->create([
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $dpCat->id_finance_category,
            'amount' => 30000,
            'received_at' => '2026-12-02 10:00:00',
            'source_type' => 'order',
            'source_id' => $order->id_pesanan,
            'metadata' => ['id_pembayaran' => $payment->id_pembayaran],
        ], $owner);
        $this->assertSame(0, FinanceCustomerAdvance::where('cash_receipt_id', $receipt->id_cash_receipt)->count());

        // Separate DP cash receipt (not same payment) is allowed
        $receipt2 = app(CashReceiptService::class)->create([
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $dpCat->id_finance_category,
            'amount' => 20000,
            'received_at' => '2026-12-02 11:00:00',
            'source_type' => 'order',
            'source_id' => $order->id_pesanan,
        ], $owner);
        $this->assertSame(1, FinanceCustomerAdvance::where('cash_receipt_id', $receipt2->id_cash_receipt)->count());
        $this->assertMoney(50000, FinanceCustomerAdvance::where('id_pesanan', $order->id_pesanan)->sum('amount_remaining'));
    }

    public function test_refund_paid_posts_cash_out_idempotently_and_retry_does_not_duplicate(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $account = $this->cash('Refund Cash');

        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => now(), 'tanggal_selesai' => now(),
        ]);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        $refund = Refund::create([
            'kode_refund' => 'RF-H2-001',
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 25000,
            'metode' => 'tunai',
            'status' => 'disetujui',
            'alasan' => 'uji',
            'requested_by' => $owner->id,
            'approved_by' => $owner->id,
            'approved_at' => now(),
        ]);
        app(FinanceRefundService::class)->syncApproved($refund, $owner);

        $resp = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'REF-H2-PAY-001',
            'cash_account_id' => $account->id_cash_account,
            'idempotency_key' => 'refund-pay-h2-1',
        ])->assertOk();

        $this->assertDatabaseHas('cash_ledger_entries', [
            'source_type' => 'refund_payment',
            'source_id' => $refund->id_refund,
            'direction' => 'out',
        ]);
        $this->assertSame(1, \App\Models\V2\CashLedgerEntry::where('source_type', 'refund_payment')->where('source_id', $refund->id_refund)->count());

        // retry same pay should fail as already dibayarkan, no duplicate cash out
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'REF-H2-PAY-001',
            'cash_account_id' => $account->id_cash_account,
            'idempotency_key' => 'refund-pay-h2-1',
        ])->assertStatus(409);
        $this->assertSame(1, \App\Models\V2\CashLedgerEntry::where('source_type', 'refund_payment')->where('source_id', $refund->id_refund)->count());

        $cf = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-31');
        $this->assertMoney(25000, $cf['totals']['cash_out']);
    }

    public function test_approved_unpaid_refund_does_not_create_cash_out(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $account = $this->cash();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => now(), 'tanggal_selesai' => now(),
        ]);
        $refund = Refund::create([
            'kode_refund' => 'RF-H2-002',
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 10000,
            'metode' => 'tunai',
            'status' => 'disetujui',
            'alasan' => 'uji',
            'requested_by' => $owner->id,
            'approved_by' => $owner->id,
            'approved_at' => now(),
        ]);
        app(FinanceRefundService::class)->syncApproved($refund, $owner);
        $this->assertSame(0, \App\Models\V2\CashLedgerEntry::where('source_type', 'refund_payment')->count());
        $cf = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-31');
        $this->assertMoney(0, $cf['totals']['cash_out']);
    }

    public function test_adjustments_affect_pnl_receivable_and_cash_in_correction_period(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $account = $this->cash('Adj Cash');

        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => '2026-11-15 10:00:00', 'tanggal_selesai' => '2026-11-15 10:00:00',
        ]);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        $adjSvc = app(FinanceAdjustmentService::class);
        $revAdj = $adjSvc->submit([
            'id_pesanan' => $order->id_pesanan,
            'source_period_date' => '2026-11-15',
            'correction_period_date' => '2026-12-05',
            'adjustment_type' => 'revenue',
            'before_value' => 100000,
            'after_value' => 90000,
            'affects_revenue' => true,
            'reason' => 'Koreksi pendapatan',
        ], $owner);
        $adjSvc->apply($revAdj, $owner, 'apply');

        $recAdj = $adjSvc->submit([
            'id_pesanan' => $order->id_pesanan,
            'source_period_date' => '2026-11-15',
            'correction_period_date' => '2026-12-05',
            'adjustment_type' => 'receivable',
            'before_value' => 100000,
            'after_value' => 80000,
            'affects_receivable' => true,
            'reason' => 'Koreksi piutang',
        ], $owner);
        $adjSvc->apply($recAdj, $owner, 'apply');

        $cashAdj = $adjSvc->submit([
            'id_pesanan' => $order->id_pesanan,
            'source_period_date' => '2026-11-15',
            'correction_period_date' => '2026-12-05',
            'adjustment_type' => 'cash',
            'before_value' => 0,
            'after_value' => 15000,
            'affects_cash' => true,
            'reason' => 'Koreksi kas masuk',
            'metadata' => ['cash_account_id' => $account->id_cash_account],
        ], $owner);
        $adjSvc->apply($cashAdj, $owner, 'apply');
        try {
            $adjSvc->apply($cashAdj->fresh(), $owner, 'apply');
            $this->fail('Second apply should not succeed');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $plNov = app(ProfitLossService::class)->summarize('2026-11-01', '2026-11-30');
        $this->assertMoney(100000, $plNov['pendapatan_jasa']); // source period untouched
        $plDec = app(ProfitLossService::class)->summarize('2026-12-01', '2026-12-31');
        $this->assertMoney(-10000, $plDec['adjustment_pendapatan']);
        $this->assertMoney(-10000, $plDec['pendapatan_jasa']);

        $aging = app(ReceivableService::class)->aging('2026-12-10 10:00:00');
        $item = $aging['items']->firstWhere('id_pesanan', $order->id_pesanan);
        $this->assertNotNull($item);
        $this->assertMoney(80000, $item['receivable']); // 100000 - 0 paid + (-20000 adj)

        $cf = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-31');
        $this->assertMoney(15000, $cf['totals']['cash_in']);
        $this->assertSame(1, \App\Models\V2\CashLedgerEntry::where('source_type', 'finance_adjustment')->count());
    }

    public function test_cashflow_opening_balance_carries_across_periods(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $owner = $this->userWithRole('owner');
        $account = $this->cash('Carry');
        $cat = FinanceCategory::where('kode_kategori', 'CIN-OTHER')->firstOrFail();

        app(CashReceiptService::class)->create([
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $cat->id_finance_category,
            'amount' => 100000,
            'received_at' => '2026-11-10 10:00:00',
        ], $owner);
        app(CashReceiptService::class)->create([
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $cat->id_finance_category,
            'amount' => 50000,
            'received_at' => '2026-12-05 10:00:00',
        ], $owner);

        $nov = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-11-01', '2026-11-30');
        $dec = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-31');

        $this->assertMoney(0, $nov['totals']['opening_balance']);
        $this->assertMoney(100000, $nov['totals']['cash_in']);
        $this->assertMoney(100000, $nov['totals']['ending_balance']);

        $this->assertMoney(100000, $dec['totals']['opening_balance']);
        $this->assertMoney(50000, $dec['totals']['cash_in']);
        $this->assertMoney(150000, $dec['totals']['ending_balance']);
    }
}
