<?php

namespace Tests\Feature\V2;

use App\Models\Pesanan;
use App\Models\V2\CashAccount;
use App\Models\V2\CashAccountOpeningBalance;
use App\Models\V2\CashLedgerEntry;
use App\Services\V2\Finance\CashFlowService;
use App\Services\V2\Finance\RevenueRecognitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinanceCashFlowOpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    private function makeAccount(string $name = 'Kas Utama'): CashAccount
    {
        return CashAccount::create([
            'kode_akun' => 'CASH-' . strtoupper(substr(md5($name . microtime()), 0, 6)),
            'nama_akun' => $name,
            'tipe_akun' => 'tunai',
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    private function makeOpening(CashAccount $account, string $date, float $amount): CashAccountOpeningBalance
    {
        return CashAccountOpeningBalance::create([
            'cash_account_id' => $account->id_cash_account,
            'amount' => $amount,
            'effective_date' => $date,
            'status' => 'active',
            'created_by' => 1,
            'created_by_name' => 'test',
            'recorded_at' => now(),
        ]);
    }

    private function postEntry(CashAccount $account, string $date, string $direction, string $type, float $amount): void
    {
        CashLedgerEntry::create([
            'cash_account_id' => $account->id_cash_account,
            'direction' => $direction,
            'entry_type' => $type,
            'source_type' => 'manual',
            'amount' => $amount,
            'occurred_at' => $date . ' 08:00:00',
            'status' => 'posted',
            'actor_name' => 'test',
        ]);
    }

    public function test_opening_balance_is_not_applied_before_cutover(): void
    {
        $account = $this->makeAccount();
        $this->makeOpening($account, '2026-12-10', 500000);
        $this->postEntry($account, '2026-12-01', 'in', 'external_in', 100000);

        $report = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-05');

        $this->assertSame(0.0, (float) $report['totals']['opening_balance']);
        $this->assertSame(100000.0, (float) $report['totals']['cash_in']);
        $this->assertSame(100000.0, (float) $report['totals']['ending_balance']);
    }

    public function test_opening_balance_applies_on_and_after_cutover(): void
    {
        $account = $this->makeAccount();
        $this->makeOpening($account, '2026-12-01', 500000);
        $this->postEntry($account, '2026-12-02', 'in', 'external_in', 100000);

        $report = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-31');

        $this->assertSame(500000.0, (float) $report['totals']['opening_balance']);
        $this->assertSame(100000.0, (float) $report['totals']['cash_in']);
        $this->assertSame(600000.0, (float) $report['totals']['ending_balance']);
    }

    public function test_opening_balance_inside_period_is_counted_correctly(): void
    {
        $account = $this->makeAccount();
        $this->makeOpening($account, '2026-12-10', 500000);
        $this->postEntry($account, '2026-12-15', 'out', 'external_out', 50000);

        $report = app(CashFlowService::class)->summarize($account->id_cash_account, '2026-12-01', '2026-12-31');

        $this->assertSame(500000.0, (float) $report['totals']['opening_balance']);
        $this->assertSame(50000.0, (float) $report['totals']['cash_out']);
        $this->assertSame(450000.0, (float) $report['totals']['ending_balance']);
    }

    public function test_revenue_recognition_rejects_completed_order_without_provable_completion_date(): void
    {
        $order = Pesanan::create([
            'kode_pesanan' => 'ORD-TEST-001',
            'nama_pelanggan' => 'Test',
            'no_hp' => '08123456789',
            'alamat' => 'Jl. Test',
            'tanggal_masuk' => now(),
            'status_pesanan' => 'selesai',
            'subtotal' => 100000,
            'diskon' => 0,
            'total_harga' => 100000,
            'completed_at' => null,
            'tanggal_selesai' => null,
        ]);

        $this->expectException(ValidationException::class);
        app(RevenueRecognitionService::class)->recognizeForCompletedOrder($order);
    }
}
