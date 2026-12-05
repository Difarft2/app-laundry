<?php

namespace Tests\Feature\V2;

use App\Models\V2\CashAccount;
use App\Models\V2\CashLedgerEntry;
use App\Models\V2\FinanceRefundRecord;
use App\Models\V2\Refund;
use App\Services\V2\Finance\FinanceRefundService;
use Tests\V2TestCase;

class RefundRemediationRegressionTest extends V2TestCase
{
    public function test_remaining_uses_amount_applied_and_active_statuses(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $master = $this->seedMasterData();
        $cash = $master['cash'];
        $order = $this->orderWithLines([['harga' => 150000, 'jumlah' => 1]]);
        // amount_applied = 150000, jumlah_bayar/amount_received bisa berbeda.
        $this->successfulPayment($order, 150000, $cash, received: 200000);

        // partial request reduces remaining
        $partial = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 50000,
            'metode' => 'tunai',
            'alasan' => 'partial',
        ])->assertCreated()->json('data.id_refund');

        $remaining = $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/refunds/remaining?'.http_build_query([
                'kode_pesanan' => $order->kode_pesanan,
                'jenis_refund' => 'pembayaran',
            ]))
            ->assertOk()
            ->json('data');

        $this->assertMoney(150000, $remaining['total_pembayaran_applied']);
        $this->assertMoney(50000, $remaining['total_refund_aktif']);
        $this->assertMoney(100000, $remaining['sisa_nominal_refund']);
        $this->assertCount(1, $remaining['refund_aktif']);
        $this->assertSame('diajukan', $remaining['refund_aktif'][0]['status']);

        // exceeding remaining rejected; no new refund
        $before = Refund::count();
        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 100001,
            'metode' => 'tunai',
            'alasan' => 'too much',
        ])->assertStatus(422)->assertJsonValidationErrors(['nominal']);
        $this->assertSame($before, Refund::count());

        // partial repeated up to remaining allowed; then no duplicate
        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 100000,
            'metode' => 'tunai',
            'alasan' => 'fill remaining',
        ])->assertCreated();
        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 1,
            'metode' => 'tunai',
            'alasan' => 'no sisa',
        ])->assertStatus(422)->assertJsonValidationErrors(['nominal']);

    }

    public function test_full_active_refund_blocks_second_request_like_order55(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $master = $this->seedMasterData();
        $cash = $master['cash'];
        $order = $this->orderWithLines([['harga' => 150000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 150000, $cash);

        Refund::create([
            'kode_refund' => 'RF-FULL',
            'id_pesanan' => $order->id_pesanan,
            'id_pembayaran' => null,
            'jenis_refund' => 'pembayaran',
            'nominal' => 150000,
            'metode' => 'tunai',
            'status' => 'diajukan',
            'alasan' => 'existing',
            'requested_by' => $karyawan->id,
        ]);

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 100000,
            'metode' => 'tunai',
            'alasan' => 'second',
        ])->assertStatus(422)->assertJsonValidationErrors(['nominal']);
        $this->assertSame(1, Refund::where('id_pesanan', $order->id_pesanan)->count());
    }

    public function test_disetujui_and_dibayarkan_reduce_cap_ditolak_void_do_not(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $master = $this->seedMasterData();
        $cash = $master['cash'];
        $order = $this->orderWithLines([['harga' => 150000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 150000, $cash);

        $mk = fn (string $status, float $nominal, string $kode) => Refund::create([
            'kode_refund' => $kode,
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => $nominal,
            'metode' => 'tunai',
            'status' => $status,
            'alasan' => 'tes',
            'requested_by' => $karyawan->id,
        ]);

        $mk('ditolak', 100000, 'RF-DITOLAK');
        $mk('void', 100000, 'RF-VOID');
        $ok = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 100000,
            'metode' => 'tunai',
            'alasan' => 'ditolak void not counted',
        ])->assertCreated()->json('data.id_refund');

        Refund::whereKey($ok)->update(['status' => 'disetujui']);
        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 50001,
            'metode' => 'tunai',
            'alasan' => 'disetujui counts',
        ])->assertStatus(422);

        Refund::whereKey($ok)->update(['status' => 'dibayarkan']);
        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 50001,
            'metode' => 'tunai',
            'alasan' => 'dibayarkan counts',
        ])->assertStatus(422);
    }

    public function test_pay_requires_active_cash_account_and_cannot_double_pay(): void
    {
        $owner = $this->userWithRole('owner');
        $this->seedMasterData();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $account = CashAccount::create([
            'kode_akun' => 'CASH-REFUND',
            'nama_akun' => 'Kas',
            'tipe_akun' => 'tunai',
            'is_active' => true,
        ]);
        $inactive = CashAccount::create([
            'kode_akun' => 'CASH-OFF',
            'nama_akun' => 'Kas mati',
            'tipe_akun' => 'tunai',
            'is_active' => false,
        ]);

        $refund = Refund::create([
            'kode_refund' => 'RF-PAY',
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 25000,
            'metode' => 'tunai',
            'status' => 'disetujui',
            'alasan' => 'tes',
            'requested_by' => $owner->id,
            'approved_by' => $owner->id,
            'approved_at' => now(),
        ]);
        app(FinanceRefundService::class)->syncApproved($refund, $owner);

        // missing account
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'REF',
        ])->assertStatus(422)->assertJsonValidationErrors(['cash_account_id']);

        // inactive account
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'REF',
            'cash_account_id' => $inactive->id_cash_account,
        ])->assertStatus(422)->assertJsonValidationErrors(['cash_account_id']);

        // active account once
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'REF',
            'cash_account_id' => $account->id_cash_account,
        ])->assertOk();
        $this->assertSame(1, CashLedgerEntry::where('source_type', 'refund_payment')->where('source_id', $refund->id_refund)->count());
        $this->assertMoney(25000, app(\App\Services\V2\Finance\CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-31')['totals']['cash_out']);

        // second pay no duplicate
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'REF',
            'cash_account_id' => $account->id_cash_account,
        ])->assertStatus(409);
        $this->assertSame(1, CashLedgerEntry::where('source_type', 'refund_payment')->where('source_id', $refund->id_refund)->count());
        $this->assertSame(1, FinanceRefundRecord::where('id_refund', $refund->id_refund)->where('status', 'paid')->count());
    }

    public function test_rejected_and_void_do_not_leave_refund_liability(): void
    {
        $owner = $this->userWithRole('owner');
        $master = $this->seedMasterData();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 100000, $master['cash']);
        $karyawan = $this->userWithRole('karyawan');

        // reject diajukan
        $reject = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 1000,
            'metode' => 'tunai',
            'alasan' => 'tes',
        ])->assertCreated()->json('data.id_refund');
        // ensure payment cap irrelevant for this finance test
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$reject}/reject", ['reason' => 'tidak'])->assertOk();
        $this->assertSame(0, FinanceRefundRecord::where('id_refund', $reject)->where('status', 'approved_unpaid')->count());
        $this->assertMoney(0, app(FinanceRefundService::class)->totalOutstandingLiability());

        // void diajukan
        $void = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 1000,
            'metode' => 'tunai',
            'alasan' => 'tes',
        ])->assertCreated()->json('data.id_refund');
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$void}/void", ['reason' => 'cancel'])->assertOk();
        $this->assertSame(0, FinanceRefundRecord::where('id_refund', $void)->where('status', 'approved_unpaid')->count());
        $this->assertMoney(0, app(FinanceRefundService::class)->totalOutstandingLiability());
    }

    public function test_void_paid_refund_reverses_cash_and_revenue_consistently(): void
    {
        $owner = $this->userWithRole('owner');
        $this->seedMasterData();
        $account = CashAccount::create([
            'kode_akun' => 'CASH-VOID',
            'nama_akun' => 'Kas',
            'tipe_akun' => 'tunai',
            'is_active' => true,
        ]);
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]], ['status_pesanan' => 'selesai', 'completed_at' => now(), 'tanggal_selesai' => now()]);
        app(\App\Services\V2\Finance\RevenueRecognitionService::class)->recognizeForCompletedOrder($order, $owner);

        $refund = Refund::create([
            'kode_refund' => 'RF-VOID-PAID',
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 25000,
            'metode' => 'tunai',
            'status' => 'disetujui',
            'alasan' => 'tes',
            'requested_by' => $owner->id,
            'approved_by' => $owner->id,
            'approved_at' => now(),
        ]);
        app(FinanceRefundService::class)->syncApproved($refund, $owner);
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
            'reference_number' => 'REF-V',
            'cash_account_id' => $account->id_cash_account,
        ])->assertOk();

        $ledger = app(\App\Services\V2\Finance\CashLedgerService::class);
        $before = $ledger->balanceForAccount($account);
        $paidBefore = app(FinanceRefundService::class)->totalPaidForPeriod('2026-12-01', '2026-12-31');

        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refund->id_refund}/void", [
            'reason' => 'cancel paid',
        ])->assertOk();

        $after = $ledger->balanceForAccount($account);
        $this->assertMoney($before['ending_balance'] + 25000, $after['ending_balance']);
        $this->assertMoney(0, app(FinanceRefundService::class)->totalPaidForPeriod('2026-12-01', '2026-12-31'));
        $this->assertSame(0, FinanceRefundRecord::where('id_refund', $refund->id_refund)->where('status', 'paid')->count());
        $this->assertSame(1, FinanceRefundRecord::where('id_refund', $refund->id_refund)->where('status', 'void')->count());
        $this->assertSame(1, CashLedgerEntry::where('source_type', 'refund_payment')->where('source_id', $refund->id_refund)->where('status', 'void')->count());
    }

    public function test_rbac_contract_unchanged(): void
    {
        // Owner manage; Karyawan request+view; Admin/Kurir no refund. No RBAC changes.
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $admin = $this->userWithRole('admin');
        $kurir = $this->userWithRole('kurir');

        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $master = $this->seedMasterData();
        $this->successfulPayment($order, 100000, $master['cash']);
        $payload = ['kode_pesanan' => $order->kode_pesanan, 'jenis_refund' => 'pembayaran', 'nominal' => 1000, 'metode' => 'tunai', 'alasan' => 'tes'];

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', $payload)->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson('/api/v2/refunds', $payload)->assertForbidden();
        $this->actingAs($kurir, 'sanctum')->postJson('/api/v2/refunds', $payload)->assertForbidden();

        // RBAC contract: Owner manage; Karyawan request+view; Admin/Kurir no refund.
        $this->assertTrue($owner->hasPermissionTo('bi.refunds.approve'));
        $this->assertTrue($karyawan->hasPermissionTo('bi.refunds.request'));
        $this->assertFalse($admin->hasPermissionTo('bi.refunds.request'));
        $this->assertFalse($kurir->hasPermissionTo('bi.refunds.request'));
    }
}
