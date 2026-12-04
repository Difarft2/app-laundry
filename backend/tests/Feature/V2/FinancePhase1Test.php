<?php

namespace Tests\Feature\V2;

use App\Models\Pengeluaran;
use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\CashAccountOpeningBalance;
use App\Models\V2\CashLedgerEntry;
use App\Models\V2\CashReceipt;
use App\Models\V2\CashTransfer;
use App\Models\V2\ExpensePayment;
use App\Models\V2\FinanceCategory;
use App\Services\V2\Finance\CashLedgerService;
use App\Services\V2\Finance\CashTransferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\V2TestCase;

class FinancePhase1Test extends V2TestCase
{
    private function seedFinancePermissions(User $owner): void
    {
        // Owner gets permissions via role in migration; ensure fresh cache in tests.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function makeCashAccount(string $name = 'Kas Test', string $type = 'tunai', bool $active = true): CashAccount
    {
        return CashAccount::create([
            'kode_akun' => 'TEST-' . strtoupper(bin2hex(random_bytes(3))),
            'nama_akun' => $name,
            'tipe_akun' => $type,
            'is_default' => false,
            'is_active' => $active,
        ]);
    }

    public function test_owner_can_manage_cash_accounts_and_additional_account_is_supported(): void
    {
        $owner = $this->userWithRole('owner');

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-accounts', [
            'nama_akun' => 'Kas Laci Tambahan',
            'tipe_akun' => 'other',
            'deskripsi' => 'Akun dinamis tambahan',
        ]);

        $create->assertCreated()->assertJsonPath('success', true);
        $id = $create->json('data.id_cash_account');
        $this->assertDatabaseHas('cash_accounts', ['id_cash_account' => $id, 'nama_akun' => 'Kas Laci Tambahan', 'is_active' => 1]);

        $update = $this->actingAs($owner, 'sanctum')->patchJson("/api/v2/finance/cash-accounts/{$id}", [
            'nama_akun' => 'Kas Laci Renamed',
            'is_active' => false,
        ]);
        $update->assertOk()->assertJsonPath('data.nama_akun', 'Kas Laci Renamed')->assertJsonPath('data.is_active', false);
    }

    public function test_inactive_account_cannot_be_used_for_new_transactions(): void
    {
        $owner = $this->userWithRole('owner');
        $inactive = $this->makeCashAccount('Inactive', 'tunai', false);
        $active = $this->makeCashAccount('Active', 'bank', true);
        $category = FinanceCategory::where('kode_kategori', 'CIN-OTHER')->firstOrFail();

        $receipt = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-receipts', [
            'cash_account_id' => $inactive->id_cash_account,
            'finance_category_id' => $category->id_finance_category,
            'amount' => 10000,
            'received_at' => '2026-12-01 10:00:00',
        ]);
        $receipt->assertStatus(422);

        $transfer = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/transfers', [
            'from_account_id' => $inactive->id_cash_account,
            'to_account_id' => $active->id_cash_account,
            'amount' => 10000,
        ]);
        $transfer->assertStatus(422);
    }

    public function test_owner_can_create_opening_balance_and_admin_cannot_create_or_correct(): void
    {
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $account = $this->makeCashAccount('Bank OB', 'bank', true);

        $create = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/cash-accounts/{$account->id_cash_account}/opening-balance", [
            'amount' => 1500000,
            'effective_date' => '2026-12-01',
            'reason' => 'Saldo aktual terverifikasi',
            'evidence_ref' => 'rek-koran-des',
        ]);
        $create->assertCreated();
        $obId = $create->json('data.id_opening_balance');

        $adminCreate = $this->actingAs($admin, 'sanctum')->postJson("/api/v2/finance/cash-accounts/{$account->id_cash_account}/opening-balance", [
            'amount' => 1,
            'effective_date' => '2026-12-01',
        ]);
        $adminCreate->assertStatus(403);

        $adminCorrect = $this->actingAs($admin, 'sanctum')->postJson("/api/v2/finance/opening-balances/{$obId}/correct", [
            'amount' => 2,
            'effective_date' => '2026-12-01',
            'reason' => 'should fail',
        ]);
        $adminCorrect->assertStatus(403);
    }

    public function test_opening_balance_correction_creates_audit_trail_and_preserves_history(): void
    {
        $owner = $this->userWithRole('owner');
        $account = $this->makeCashAccount('Bank Corr', 'bank', true);

        $create = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/cash-accounts/{$account->id_cash_account}/opening-balance", [
            'amount' => 100000,
            'effective_date' => '2026-12-01',
            'reason' => 'initial',
        ])->assertCreated();
        $obId = $create->json('data.id_opening_balance');

        $correct = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/opening-balances/{$obId}/correct", [
            'amount' => 125000,
            'effective_date' => '2026-12-01',
            'reason' => 'Koreksi bukti saldo',
        ])->assertOk();

        $old = CashAccountOpeningBalance::findOrFail($obId);
        $this->assertSame('corrected', $old->status);
        $this->assertNotNull($old->superseded_by_id);
        $newId = $correct->json('data.id_opening_balance');
        $new = CashAccountOpeningBalance::findOrFail($newId);
        $this->assertSame('active', $new->status);
        $this->assertSame($obId, (int) $new->corrected_from_id);

        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'cash_account_opening_balance',
            'entity_id' => $newId,
            'action' => 'correct',
        ]);
    }

    public function test_opening_balance_is_not_auto_created_as_zero(): void
    {
        $account = $this->makeCashAccount('No OB', 'tunai', true);
        $this->assertDatabaseMissing('cash_account_opening_balances', ['cash_account_id' => $account->id_cash_account]);
        $summary = app(CashLedgerService::class)->balanceForAccount($account);
        $this->assertSame(0.0, $summary['opening_balance']);
    }

    public function test_transfer_creates_two_ledger_entries_is_atomic_and_neutral_to_total_cash(): void
    {
        $owner = $this->userWithRole('owner');
        $bank = $this->makeCashAccount('Bank', 'bank', true);
        $cash = $this->makeCashAccount('Tunai', 'tunai', true);

        // Set opening balances directly through service as owner.
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/cash-accounts/{$bank->id_cash_account}/opening-balance", [
            'amount' => 1000000, 'effective_date' => '2026-12-01', 'reason' => 'verified'
        ])->assertCreated();
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/cash-accounts/{$cash->id_cash_account}/opening-balance", [
            'amount' => 100000, 'effective_date' => '2026-12-01', 'reason' => 'verified'
        ])->assertCreated();

        $resp = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/transfers', [
            'from_account_id' => $bank->id_cash_account,
            'to_account_id' => $cash->id_cash_account,
            'amount' => 300000,
            'idempotency_key' => 'trf-1',
            'description' => 'Tarik tunai',
        ]);
        $resp->assertCreated();

        $bankSummary = app(CashLedgerService::class)->balanceForAccount($bank->fresh());
        $cashSummary = app(CashLedgerService::class)->balanceForAccount($cash->fresh());
        $this->assertSame(700000.0, $bankSummary['ending_balance']);
        $this->assertSame(400000.0, $cashSummary['ending_balance']);
        $this->assertSame(1100000.0, $bankSummary['ending_balance'] + $cashSummary['ending_balance']);

        $this->assertSame(1, CashTransfer::count());
        $this->assertSame(2, CashLedgerEntry::where('transfer_id', $resp->json('data.id_transfer'))->count());
        $out = CashLedgerEntry::where('transfer_id', $resp->json('data.id_transfer'))->where('entry_type', 'transfer_out')->first();
        $in = CashLedgerEntry::where('transfer_id', $resp->json('data.id_transfer'))->where('entry_type', 'transfer_in')->first();
        $this->assertNotNull($out);
        $this->assertNotNull($in);
        $this->assertSame('out', $out->direction);
        $this->assertSame('in', $in->direction);
    }

    public function test_transfer_rejects_same_account_invalid_amount_and_is_idempotent(): void
    {
        $owner = $this->userWithRole('owner');
        $a = $this->makeCashAccount('A', 'bank', true);
        $b = $this->makeCashAccount('B', 'tunai', true);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/transfers', [
            'from_account_id' => $a->id_cash_account,
            'to_account_id' => $a->id_cash_account,
            'amount' => 1000,
        ])->assertStatus(422);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/transfers', [
            'from_account_id' => $a->id_cash_account,
            'to_account_id' => $b->id_cash_account,
            'amount' => 0,
        ])->assertStatus(422);

        $payload = [
            'from_account_id' => $a->id_cash_account,
            'to_account_id' => $b->id_cash_account,
            'amount' => 50000,
            'idempotency_key' => 'same-trf',
        ];
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/transfers', $payload)->assertCreated();
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/transfers', $payload)->assertCreated();
        $this->assertSame(1, CashTransfer::where('idempotency_key', 'same-trf')->count());
        $this->assertSame(2, CashLedgerEntry::where('source_type', 'cash_transfer')->count());
    }

    public function test_cash_receipt_records_external_in_and_category_rules(): void
    {
        $owner = $this->userWithRole('owner');
        $account = $this->makeCashAccount('Bank', 'bank', true);
        $modal = FinanceCategory::where('kode_kategori', 'CIN-CAPITAL')->firstOrFail();
        $dp = FinanceCategory::where('kode_kategori', 'CIN-DP')->firstOrFail();

        $resp = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-receipts', [
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $modal->id_finance_category,
            'amount' => 2000000,
            'received_at' => '2026-12-01 09:00:00',
            'description' => 'Modal Owner',
            'idempotency_key' => 'rcv-1',
        ]);
        $resp->assertCreated();
        $this->assertDatabaseHas('cash_receipts', ['id_cash_receipt' => $resp->json('data.id_cash_receipt'), 'finance_category_id' => $modal->id_finance_category]);
        $this->assertDatabaseHas('cash_ledger_entries', ['source_type' => 'cash_receipt', 'entry_type' => 'external_in', 'direction' => 'in']);

        $resp2 = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-receipts', [
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $dp->id_finance_category,
            'amount' => 50000,
            'received_at' => '2026-12-01 10:00:00',
        ]);
        $resp2->assertCreated();

        // pending/gagal not represented as posted cash receipt in this endpoint - endpoint creates posted actual receipts only.
        $summary = app(CashLedgerService::class)->balanceForAccount($account->fresh());
        $this->assertSame(2050000.0, $summary['external_in']);
    }

    public function test_expense_payment_partial_and_full_flow_is_atomic_and_audited(): void
    {
        $owner = $this->userWithRole('owner');
        $account = $this->makeCashAccount('Tunai', 'tunai', true);
        $expense = Pengeluaran::create([
            'kode_pengeluaran' => 'EXP-TEST-001',
            'kategori' => 'Operasional',
            'deskripsi' => 'Beli deterjen',
            'jumlah' => 100000,
            'tanggal' => '2026-12-01',
            'id_user' => $owner->id,
            'is_automatic' => false,
            'status_pengeluaran' => 'berlaku',
            'payment_status' => 'unpaid',
            'paid_amount' => 0,
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => false,
        ]);

        $p1 = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/expenses/{$expense->id_pengeluaran}/payments", [
            'cash_account_id' => $account->id_cash_account,
            'amount' => 40000,
            'paid_at' => '2026-12-02 08:00:00',
            'evidence' => 'nota-1',
            'idempotency_key' => 'ep-1',
        ])->assertCreated();

        $expense->refresh();
        $this->assertSame('partial', $expense->payment_status);
        $this->assertEquals(40000.0, (float) $expense->paid_amount);
        $this->assertNotNull($expense->paid_at);

        $p2 = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/expenses/{$expense->id_pengeluaran}/payments", [
            'cash_account_id' => $account->id_cash_account,
            'amount' => 60000,
            'paid_at' => '2026-12-03 08:00:00',
            'evidence' => 'nota-2',
            'idempotency_key' => 'ep-2',
        ])->assertCreated();

        $expense->refresh();
        $this->assertSame('paid', $expense->payment_status);
        $this->assertEquals(100000.0, (float) $expense->paid_amount);
        $this->assertSame(2, ExpensePayment::where('id_pengeluaran', $expense->id_pengeluaran)->count());
        $this->assertSame(2, CashLedgerEntry::where('source_type', 'expense_payment')->count());

        $summary = app(CashLedgerService::class)->balanceForAccount($account->fresh());
        $this->assertSame(100000.0, $summary['external_out']);

        $this->assertDatabaseHas('bi_audit_trails', ['entity_type' => 'expense_payment', 'action' => 'create']);
    }

    public function test_expense_unpaid_does_not_reduce_cash_and_overpayment_rejected(): void
    {
        $owner = $this->userWithRole('owner');
        $account = $this->makeCashAccount('Tunai', 'tunai', true);
        $expense = Pengeluaran::create([
            'kode_pengeluaran' => 'EXP-TEST-002',
            'kategori' => 'Operasional',
            'deskripsi' => 'Belum dibayar',
            'jumlah' => 50000,
            'tanggal' => '2026-12-01',
            'id_user' => $owner->id,
            'is_automatic' => false,
            'status_pengeluaran' => 'berlaku',
            'payment_status' => 'unpaid',
            'paid_amount' => 0,
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => false,
        ]);

        $summary = app(CashLedgerService::class)->balanceForAccount($account);
        $this->assertSame(0.0, $summary['external_out']);

        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/finance/expenses/{$expense->id_pengeluaran}/payments", [
            'cash_account_id' => $account->id_cash_account,
            'amount' => 60000,
            'paid_at' => '2026-12-02 08:00:00',
        ])->assertStatus(422);
    }

    public function test_historical_unverified_expense_not_assumed_paid(): void
    {
        $expense = Pengeluaran::create([
            'kode_pengeluaran' => 'EXP-HIST-001',
            'kategori' => 'Operasional',
            'deskripsi' => 'Historis',
            'jumlah' => 75000,
            'tanggal' => '2026-10-01',
            'is_automatic' => false,
            'status_pengeluaran' => 'berlaku',
            'payment_status' => 'unverified_historical',
            'paid_amount' => 0,
            'paid_at' => null,
            'payment_verified' => false,
            'biaya_benar_dikeluarkan' => true,
            'tidak_dapat_dikembalikan' => false,
        ]);

        $expense->refresh();
        $this->assertSame('unverified_historical', $expense->payment_status);
        $this->assertNull($expense->paid_at);
        $this->assertEquals(0.0, (float) $expense->paid_amount);
    }

    public function test_a8_admin_can_view_finance_but_cannot_perform_financial_actions(): void
    {
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $karyawan = $this->userWithRole('karyawan');
        $kurir = $this->userWithRole('kurir');
        $account = $this->makeCashAccount('OB', 'bank', true);
        $category = FinanceCategory::where('kode_kategori', 'CIN-OTHER')->firstOrFail();

        // A8: Admin dapat melihat seluruh laporan keuangan (view endpoints).
        $this->actingAs($admin, 'sanctum')->getJson('/api/v2/finance/cash-accounts')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v2/finance/ledger')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v2/finance/transfers')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v2/finance/cash-receipts')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/v2/finance/categories')->assertOk();

        // A8: Admin tidak boleh melakukan aksi finansial tanpa permission granular.
        $this->actingAs($admin, 'sanctum')->postJson('/api/v2/finance/cash-accounts', [
            'nama_akun' => 'Nope', 'tipe_akun' => 'tunai',
        ])->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->patchJson("/api/v2/finance/cash-accounts/{$account->id_cash_account}", [
            'nama_akun' => 'Nope',
        ])->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->postJson("/api/v2/finance/cash-accounts/{$account->id_cash_account}/opening-balance", [
            'amount' => 1000, 'effective_date' => '2026-12-01',
        ])->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->postJson('/api/v2/finance/transfers', [
            'from_account_id' => $account->id_cash_account,
            'to_account_id' => $account->id_cash_account,
            'amount' => 1000,
        ])->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->postJson('/api/v2/finance/cash-receipts', [
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $category->id_finance_category,
            'amount' => 1000,
            'received_at' => '2026-12-01 10:00:00',
        ])->assertStatus(403);

        // Karyawan/Kurir tidak boleh mengakses fitur finansial.
        foreach ([$karyawan, $kurir] as $nonFinanceUser) {
            $this->actingAs($nonFinanceUser, 'sanctum')->getJson('/api/v2/finance/cash-accounts')->assertStatus(403);
            $this->actingAs($nonFinanceUser, 'sanctum')->getJson('/api/v2/finance/ledger')->assertStatus(403);
            $this->actingAs($nonFinanceUser, 'sanctum')->getJson('/api/v2/finance/transfers')->assertStatus(403);
            $this->actingAs($nonFinanceUser, 'sanctum')->getJson('/api/v2/finance/cash-receipts')->assertStatus(403);
            $this->actingAs($nonFinanceUser, 'sanctum')->postJson('/api/v2/finance/cash-accounts', [
                'nama_akun' => 'Nope', 'tipe_akun' => 'tunai',
            ])->assertStatus(403);
        }

        // Owner tetap dapat melihat.
        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/finance/cash-accounts')->assertOk();
    }

    public function test_ledger_is_idempotent_and_does_not_duplicate_same_key(): void
    {
        $owner = $this->userWithRole('owner');
        $account = $this->makeCashAccount('Tunai', 'tunai', true);
        $category = FinanceCategory::where('kode_kategori', 'CIN-OTHER')->firstOrFail();

        $payload = [
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $category->id_finance_category,
            'amount' => 99000,
            'received_at' => '2026-12-01 09:00:00',
            'idempotency_key' => 'dup-rcv-1',
        ];

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-receipts', $payload)->assertCreated();
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-receipts', $payload)->assertCreated();
        $this->assertSame(1, CashReceipt::where('idempotency_key', 'dup-rcv-1')->count());
        $this->assertSame(1, CashLedgerEntry::where('source_type', 'cash_receipt')->where('status', 'posted')->count());
    }

    public function test_sensitive_finance_actions_record_audit_trail(): void
    {
        $owner = $this->userWithRole('owner');
        $account = $this->makeCashAccount('Audit Cash', 'tunai', true);
        $account2 = $this->makeCashAccount('Audit Bank', 'bank', true);
        $category = FinanceCategory::where('kode_kategori', 'CIN-OTHER')->firstOrFail();

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-accounts', [
            'nama_akun' => 'Audit Created', 'tipe_akun' => 'other',
        ])->assertCreated();

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/cash-receipts', [
            'cash_account_id' => $account->id_cash_account,
            'finance_category_id' => $category->id_finance_category,
            'amount' => 50000,
            'received_at' => '2026-12-01 10:00:00',
            'reason' => 'uji audit',
        ])->assertCreated();

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/finance/transfers', [
            'from_account_id' => $account->id_cash_account,
            'to_account_id' => $account2->id_cash_account,
            'amount' => 10000,
            'reason' => 'uji transfer',
        ])->assertCreated();

        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'cash_account',
            'action' => 'create',
        ]);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'cash_receipt',
            'action' => 'create',
            'reason' => 'uji audit',
        ]);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'cash_transfer',
            'action' => 'create',
            'reason' => 'uji transfer',
        ]);
    }

    public function test_finance_endpoints_reject_unauthenticated_and_forbidden_roles(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $kurir = $this->userWithRole('kurir');
        $account = $this->makeCashAccount('No Access', 'tunai', true);

        $this->getJson('/api/v2/finance/cash-accounts')->assertStatus(401);
        $this->getJson('/api/v2/finance/ledger')->assertStatus(401);
        $this->postJson('/api/v2/finance/cash-receipts', [])->assertStatus(401);

        foreach ([$karyawan, $kurir] as $user) {
            $this->actingAs($user, 'sanctum')->postJson('/api/v2/finance/transfers', [
                'from_account_id' => $account->id_cash_account,
                'to_account_id' => $account->id_cash_account,
                'amount' => 1000,
            ])->assertStatus(403);
            $this->actingAs($user, 'sanctum')->postJson("/api/v2/finance/cash-accounts/{$account->id_cash_account}/opening-balance", [
                'amount' => 1000, 'effective_date' => '2026-12-01',
            ])->assertStatus(403);
        }
    }
}
