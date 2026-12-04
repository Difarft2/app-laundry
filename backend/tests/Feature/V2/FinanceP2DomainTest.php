<?php

namespace Tests\Feature\V2;

use App\Models\Pengeluaran;
use App\Models\V2\CashAccount;
use App\Models\V2\FinanceAdjustment;
use App\Models\V2\FinanceCategory;
use App\Models\V2\FinanceCustomerAdvance;
use App\Models\V2\FinanceRefundRecord;
use App\Models\V2\FinanceRevenueRecognition;
use App\Models\V2\Refund;
use App\Services\V2\Finance\CashReceiptService;
use App\Services\V2\Finance\CustomerAdvanceService;
use App\Services\V2\Finance\FinanceAdjustmentService;
use App\Services\V2\Finance\FinanceRefundService;
use App\Services\V2\Finance\ProfitLossService;
use App\Services\V2\Finance\ReceivableService;
use App\Services\V2\Finance\RevenueRecognitionService;
use Tests\V2TestCase;

class FinanceP2DomainTest extends V2TestCase
{
    private function cash(string $name = 'Tunai Test', string $type = 'tunai'): CashAccount
    {
        return CashAccount::create([
            'kode_akun' => 'P2-' . strtoupper(bin2hex(random_bytes(3))),
            'nama_akun' => $name,
            'tipe_akun' => $type,
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    public function test_revenue_recognized_on_selesai_with_final_amount_after_discount(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], ['diskon' => 10000]);
        $order->update(['status_pesanan' => 'selesai', 'completed_at' => now(), 'tanggal_selesai' => now()]);

        $svc = app(RevenueRecognitionService::class);
        $rec = $svc->recognizeForCompletedOrder($order, $owner);

        $this->assertSame('posted', $rec->status);
        $this->assertMoney(100000, $rec->gross_amount);
        $this->assertMoney(10000, $rec->discount_amount);
        $this->assertMoney(90000, $rec->net_amount);
        $this->assertSame(1, FinanceRevenueRecognition::where('id_pesanan', $order->id_pesanan)->count());

        // idempotent
        $svc->recognizeForCompletedOrder($order, $owner);
        $this->assertSame(1, FinanceRevenueRecognition::where('id_pesanan', $order->id_pesanan)->count());
    }

    public function test_dp_before_selesai_is_liability_not_revenue(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $account = $this->cash();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $dpCat = FinanceCategory::where('kode_kategori', 'CIN-DP')->firstOrFail();

        $receipt = app(CashReceiptService::class)->create([
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $dpCat->id_finance_category,
            'amount' => 30000,
            'received_at' => '2026-12-02 10:00:00',
            'source_type' => 'order',
            'source_id' => $order->id_pesanan,
        ], $owner);

        $advance = FinanceCustomerAdvance::where('cash_receipt_id', $receipt->id_cash_receipt)->first();
        $this->assertNotNull($advance);
        $this->assertSame('outstanding', $advance->status);
        $this->assertMoney(30000, $advance->amount_remaining);
        $this->assertSame(0, FinanceRevenueRecognition::where('id_pesanan', $order->id_pesanan)->count());

        // complete order -> revenue recognized, advance allocated
        $order->update(['status_pesanan' => 'selesai', 'completed_at' => now(), 'tanggal_selesai' => now()]);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);
        app(CustomerAdvanceService::class)->allocateForCompletedOrder($order, $owner);

        $advance->refresh();
        $this->assertSame('allocated', $advance->status);
        $this->assertMoney(0, $advance->amount_remaining);
        $this->assertSame(1, FinanceRevenueRecognition::where('id_pesanan', $order->id_pesanan)->where('status', 'posted')->count());
    }

    public function test_receivable_aging_buckets_from_completion_date(): void
    {
        $this->setClock('2026-12-10 10:00:00');
        $master = $this->seedMasterData();
        $method = $master['cash'];

        $order1 = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => '2026-12-08 10:00:00', 'tanggal_selesai' => '2026-12-08 10:00:00'
        ]); // 2 days, unpaid
        $order2 = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => '2026-11-25 10:00:00', 'tanggal_selesai' => '2026-11-25 10:00:00'
        ]); // 15 days
        $order3 = $this->orderWithLines([['harga' => 70000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => '2026-10-01 10:00:00', 'tanggal_selesai' => '2026-10-01 10:00:00'
        ]); // >30
        $this->successfulPayment($order2, 20000, $method); // partial, remaining 30000

        $svc = app(ReceivableService::class);
        $aging = $svc->aging('2026-12-10 10:00:00');
        $this->assertMoney(100000, $aging['summary']['bucket_0_7']);
        $this->assertMoney(30000, $aging['summary']['bucket_8_30']);
        $this->assertMoney(70000, $aging['summary']['bucket_over_30']);
        $this->assertMoney(200000, $aging['summary']['total_receivable']);
    }

    public function test_refund_approved_is_liability_paid_reduces_net_revenue_and_is_idempotent(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => now(), 'tanggal_selesai' => now()
        ]);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        $refund = Refund::create([
            'kode_refund' => 'RF-P2-001',
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 20000,
            'metode' => 'tunai',
            'status' => 'disetujui',
            'alasan' => 'uji',
            'requested_by' => $owner->id,
            'approved_by' => $owner->id,
            'approved_at' => now(),
        ]);

        $fin = app(FinanceRefundService::class);
        $rec = $fin->syncApproved($refund, $owner);
        $this->assertSame('approved_unpaid', $rec->status);
        $this->assertMoney(20000, $fin->totalOutstandingLiability());

        $plBefore = app(ProfitLossService::class)->summarize('2026-12-01', '2026-12-31');
        $this->assertMoney(100000, $plBefore['pendapatan_jasa']);
        $this->assertMoney(0, $plBefore['refund_dibayar']);
        $this->assertMoney(100000, $plBefore['pendapatan_bersih']);

        $refund->update(['status' => 'dibayarkan', 'paid_at' => now(), 'paid_by' => $owner->id]);
        $fin->markPaid($refund->fresh(), $owner);
        $fin->markPaid($refund->fresh(), $owner); // idempotent

        $this->assertSame(1, FinanceRefundRecord::where('id_refund', $refund->id_refund)->count());
        $plAfter = app(ProfitLossService::class)->summarize('2026-12-01', '2026-12-31');
        $this->assertMoney(20000, $plAfter['refund_dibayar']);
        $this->assertMoney(80000, $plAfter['pendapatan_bersih']);
    }

    public function test_expense_valid_is_beban_kas_out_only_when_paid(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => now(), 'tanggal_selesai' => now()
        ]);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        Pengeluaran::create([
            'kode_pengeluaran' => 'EXP-P2-001',
            'kategori' => 'Operasional',
            'deskripsi' => 'Beban valid',
            'jumlah' => 30000,
            'tanggal' => '2026-12-02',
            'id_user' => $owner->id,
            'status_pengeluaran' => 'berlaku',
            'payment_status' => 'unpaid',
            'paid_amount' => 0,
            'is_automatic' => false,
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => false,
        ]);

        $pl = app(ProfitLossService::class)->summarize('2026-12-01', '2026-12-31');
        $this->assertMoney(30000, $pl['beban_usaha']);
        $this->assertMoney(70000, $pl['laba_bersih']);
    }

    public function test_adjustment_records_delta_without_rewriting_source_period(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], [
            'status_pesanan' => 'selesai', 'completed_at' => '2026-11-15 10:00:00', 'tanggal_selesai' => '2026-11-15 10:00:00'
        ]);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        $svc = app(FinanceAdjustmentService::class);
        $adj = $svc->submit([
            'id_pesanan' => $order->id_pesanan,
            'source_period_date' => '2026-11-15',
            'correction_period_date' => '2026-12-02',
            'adjustment_type' => 'revenue',
            'before_value' => 100000,
            'after_value' => 90000,
            'delta_value' => -10000,
            'affects_revenue' => true,
            'reason' => 'Koreksi diskon',
        ], $owner);
        $this->assertSame('submitted', $adj->status);

        $applied = $svc->apply($adj, $owner, 'Konfirmasi owner');
        $this->assertSame('applied', $applied->status);
        $this->assertSame('2026-11-15', $applied->source_period_date->toDateString());
        $this->assertSame('2026-12-02', $applied->correction_period_date->toDateString());
        $this->assertMoney(-10000, $applied->delta_value);

        // source revenue recognition remains untouched
        $rec = FinanceRevenueRecognition::where('id_pesanan', $order->id_pesanan)->first();
        $this->assertSame('posted', $rec->status);
        $this->assertMoney(100000, $rec->net_amount);
    }

    public function test_margin_na_when_net_revenue_zero(): void
    {
        $pl = app(ProfitLossService::class)->summarize('2026-12-01', '2026-12-31');
        $this->assertMoney(0, $pl['pendapatan_bersih']);
        $this->assertSame('N/A', $pl['margin_label']);
        $this->assertNull($pl['margin_persen']);
    }

    public function test_transfer_is_neutral_to_total_cash_and_not_pnl_revenue(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $owner = $this->userWithRole('owner');
        $a = $this->cash('A', 'tunai');
        $b = $this->cash('B', 'bank');

        app(\App\Services\V2\Finance\CashTransferService::class)->transfer([
            'from_account_id' => $a->id_cash_account,
            'to_account_id' => $b->id_cash_account,
            'amount' => 50000,
            'occurred_at' => '2026-12-02 10:00:00',
            'idempotency_key' => 'p2-trf-1',
        ], $owner);
        app(\App\Services\V2\Finance\CashTransferService::class)->transfer([
            'from_account_id' => $a->id_cash_account,
            'to_account_id' => $b->id_cash_account,
            'amount' => 50000,
            'occurred_at' => '2026-12-02 10:00:00',
            'idempotency_key' => 'p2-trf-1',
        ], $owner); // idempotent

        $cf = app(\App\Services\V2\Finance\CashFlowService::class)->summarize(null, '2026-12-01', '2026-12-31');
        $this->assertMoney(50000, $cf['totals']['transfer_in']);
        $this->assertMoney(50000, $cf['totals']['transfer_out']);
        $this->assertMoney(0, $cf['totals']['cash_in']);
        $this->assertMoney(0, $cf['totals']['cash_out']);
        $this->assertMoney(0, $cf['totals']['ending_balance']);

        $pl = app(ProfitLossService::class)->summarize('2026-12-01', '2026-12-31');
        $this->assertMoney(0, $pl['pendapatan_jasa']);
        $this->assertMoney(0, $pl['pendapatan_bersih']);
    }

    public function test_modal_owner_and_pinjaman_are_cash_in_not_revenue(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $owner = $this->userWithRole('owner');
        $account = $this->cash();
        $modal = FinanceCategory::where('kode_kategori', 'CIN-CAPITAL')->firstOrFail();
        $pinjaman = FinanceCategory::where('kode_kategori', 'CIN-LOAN')->firstOrFail();

        app(CashReceiptService::class)->create([
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $modal->id_finance_category,
            'amount' => 1000000,
            'received_at' => '2026-12-02 10:00:00',
        ], $owner);
        app(CashReceiptService::class)->create([
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $pinjaman->id_finance_category,
            'amount' => 500000,
            'received_at' => '2026-12-02 10:00:00',
        ], $owner);

        $cf = app(\App\Services\V2\Finance\CashFlowService::class)->summarize(null, '2026-12-01', '2026-12-31');
        $this->assertMoney(1500000, $cf['totals']['cash_in']);
        $this->assertMoney(1500000, $cf['totals']['ending_balance']);

        $pl = app(ProfitLossService::class)->summarize('2026-12-01', '2026-12-31');
        $this->assertMoney(0, $pl['pendapatan_jasa']);
        $this->assertMoney(0, $pl['pendapatan_bersih']);
        $this->assertMoney(0, $pl['laba_bersih']);
    }

    public function test_order_completion_event_integration_recognizes_revenue_idempotently(): void
    {
        $this->setClock('2026-12-02 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/orders', [
            'nama_pelanggan' => 'P2 Customer',
            'no_hp' => '081234567890',
            'tanggal_masuk' => '2026-12-02 09:00:00',
            'detail_pesanan' => [[
                'id_layanan' => $master['layanan']->id_layanan,
                'jumlah' => 2,
            ]],
        ])->assertCreated();

        $orderId = $response->json('data.id_pesanan');
        $this->actingAs($karyawan, 'sanctum')->postJson("/api/v2/orders/{$orderId}/status", ['status_pesanan' => 'diproses'])->assertOk();
        $this->actingAs($karyawan, 'sanctum')->postJson("/api/v2/orders/{$orderId}/status", ['status_pesanan' => 'finishing'])->assertOk();
        $this->actingAs($karyawan, 'sanctum')->postJson("/api/v2/orders/{$orderId}/complete", [
            'bukti_serah_terima' => 'FOTO-001',
            'nama_penerima' => 'P2 Customer',
            'fulfillment_type' => 'pickup_outlet',
        ])->assertOk();

        $this->assertSame(1, FinanceRevenueRecognition::where('id_pesanan', $orderId)->where('status', 'posted')->count());
        $rec = FinanceRevenueRecognition::where('id_pesanan', $orderId)->first();
        $this->assertMoney(20000, $rec->net_amount);

        // replay completion via service should be idempotent at recognition level
        $order = \App\Models\Pesanan::find($orderId);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);
        $this->assertSame(1, FinanceRevenueRecognition::where('id_pesanan', $orderId)->count());
    }
}
