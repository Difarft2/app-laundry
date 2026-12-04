<?php

namespace Tests\Feature\V2;

use App\Models\AntarJemput;
use App\Models\MetodePembayaran;
use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\CashAccountOpeningBalance;
use App\Models\V2\Customer;
use App\Models\V2\CustomerMappingReview;
use App\Models\V2\FinanceExpenseApproval;
use App\Models\V2\FinanceReconciliation;
use App\Models\V2\Refund;
use App\Models\V2\Region;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\V2TestCase;

/**
 * Matriks otorisasi lengkap untuk seluruh permukaan BI V2 (75 route).
 * Daftar di bawah adalah kontrak: bila ada route baru, test ini gagal sampai
 * matriksnya diperbarui secara sadar.
 */
final class RolePermissionMatrixTest extends V2TestCase
{
    /** @var array<string, list<string>> */
    private const PERMISSION_ROLES = [
        'bi.dashboard.view' => ['owner', 'admin', 'karyawan', 'kurir'],
        'bi.finance.view' => ['owner', 'admin'],
        'bi.reports.view' => ['owner', 'admin'],
        'bi.reports.operational.view' => ['owner', 'admin', 'karyawan'],
        'bi.export' => ['owner', 'admin'],
        'bi.payments.view' => ['owner', 'admin', 'karyawan'],
        'bi.payments.create' => ['owner', 'admin', 'karyawan'],
        'bi.payments.verify' => ['owner', 'admin'],
        'bi.payments.reopen' => ['owner'],
        'bi.payments.audit' => ['owner', 'admin'],
        // Requirement 1 Refund: Alur Karyawan → Owner.
        // Karyawan boleh REQUEST (ajukan) dan VIEW (mengecek status).
        // Owner boleh view/approve/reject/pay/void. Tidak boleh REQUEST.
        // Admin dan Kurir dilarang total.
        'bi.refunds.request' => ['karyawan'],
        'bi.refunds.view' => ['karyawan', 'owner'],
        'bi.refunds.approve' => ['owner'],
        'bi.refunds.pay' => ['owner'],
        'bi.refunds.reject' => ['owner'],
        'bi.refunds.void' => ['owner'],
        // Requirement 5: Admin tidak boleh membuka halaman Pengeluaran melalui URL
        // langsung atau memanggil aksi pengelolaan melalui API.
        'bi.expenses.view' => ['owner'],
        'bi.expenses.create' => ['owner'],
        'bi.expenses.manage' => ['owner'],
        // NOTE: bi.expense-categories.manage remains owner-only.
        'bi.expense-categories.manage' => ['owner'],
        // Requirement 1: Modul Pelanggan operasional hanya untuk Karyawan.
        // Owner/Admin/Kurir tidak memiliki akses ke modul Pelanggan.
        // Pengecualian: review pemetaan pelanggan (governance) tetap Owner-only.
        'bi.customers.view' => ['karyawan'],
        'bi.customers.manage' => ['karyawan'],
        'bi.customers.review' => ['owner'],
        // Requirement 3: Sistem Wilayah dihapus dari navigasi; hanya Owner yang
        // tetap memiliki akses view di backend untuk integrasi yang tetap diperlukan.
        'bi.regions.view' => ['owner'],
        'bi.regions.manage' => ['owner'],
        // Logistics/Kurir tetap dapat diakses Owner/Admin/Karyawan sesuai kebutuhan.
        'bi.logistics.view' => ['owner', 'admin', 'karyawan', 'kurir'],
        'bi.logistics.update' => ['owner', 'admin', 'karyawan', 'kurir'],
        'bi.delivery.update-status' => ['karyawan', 'kurir'],
        'bi.logistics.manage' => ['owner', 'admin', 'karyawan'],
        'bi.orders.view' => ['owner', 'admin', 'karyawan'],
        'bi.orders.manage' => ['owner', 'admin', 'karyawan'],
        'bi.orders.update-status' => ['karyawan'],
        // Requirement 4: Audit Log menu/diakses dihilangkan untuk semua role;
        // audit trail backend & database tetap dippertahankan.
        'bi.audit.view' => ['owner'],
        'bi.void.manage' => ['owner'],
        // Phase 1 BI Finance (A8/P1): Owner full access; Admin boleh melihat
        // seluruh laporan keuangan (view) tetapi aksi finansial tetap granular.
        'bi.finance.dashboard.view' => ['owner', 'admin'],
        'bi.finance.reports.view' => ['owner', 'admin'],
        'bi.finance.transactions.view' => ['owner', 'admin'],
        'bi.finance.cash_in.create' => ['owner'],
        'bi.finance.cash_out.create' => ['owner'],
        'bi.finance.categories.manage' => ['owner'],
        'bi.finance.cash_accounts.manage' => ['owner'],
        'bi.finance.opening_balance.create' => ['owner'],
        'bi.finance.opening_balance.correct' => ['owner'],
        'bi.finance.transfer.create' => ['owner'],
        'bi.finance.expense_payment.manage' => ['owner'],
        'bi.finance.adjustment.submit' => ['owner'],
        'bi.finance.adjustment.approve' => ['owner'],
        'bi.finance.legacy.view' => ['owner'],
        // P4 Financial Controls (A1/A2/A4/A5): Owner full; Admin view-only per A8.
        'bi.finance.budget.view' => ['owner', 'admin'],
        'bi.finance.budget.manage' => ['owner'],
        'bi.finance.target.view' => ['owner', 'admin'],
        'bi.finance.target.manage' => ['owner'],
        'bi.finance.reconciliation.view' => ['owner', 'admin'],
        'bi.finance.reconciliation.manage' => ['owner'],
        'bi.finance.expense_approval.view' => ['owner', 'admin'],
        'bi.finance.expense_approval.request' => ['owner', 'admin'],
        'bi.finance.expense_approval.decide' => ['owner'],
        // P5 — Alerts, Service Performance, Periodic Summaries
        'bi.finance.alerts.view' => ['owner', 'admin'],
        'bi.finance.alerts.acknowledge' => ['owner'],
        'bi.finance.alerts.dismiss' => ['owner'],
        'bi.finance.alerts.configure' => ['owner'],
        'bi.finance.summaries.view' => ['owner', 'admin'],
        'bi.finance.summaries.manage' => ['owner'],
    ];

    /** @var array<string, string> */
    private const ROUTE_PERMISSIONS = [
            'GET api/v2/audit' => 'bi.audit.view',
            'GET api/v2/audit/expense-status' => 'bi.audit.view',
            'GET api/v2/audit/payment-attempts' => 'bi.audit.view',
            'GET api/v2/audit/refunds' => 'bi.audit.view',
            'GET api/v2/audit/void' => 'bi.audit.view',
            'GET api/v2/customers' => 'bi.customers.view',
            'POST api/v2/customers' => 'bi.customers.manage',
            'GET api/v2/customers/mapping-reviews' => 'bi.customers.review',
            'POST api/v2/customers/mapping-reviews/{review}/review' => 'bi.customers.review',
            'GET api/v2/customers/{customer}' => 'bi.customers.view',
            'GET api/v2/dashboard/courier' => 'bi.logistics.view',
            'GET api/v2/dashboard/operational' => 'bi.reports.operational.view',
            'GET api/v2/dashboard/owner' => 'bi.finance.view',
            'GET api/v2/expense-categories' => 'bi.expenses.view',
            'POST api/v2/expense-categories' => 'bi.expense-categories.manage',
            'GET api/v2/expenses' => 'bi.expenses.view',
            'POST api/v2/expenses' => 'bi.expenses.create',
            'POST api/v2/expenses/{expense}/correct' => 'bi.expenses.manage',
            'GET api/v2/expenses/{expense}/history' => 'bi.expenses.view',
            'POST api/v2/expenses/{expense}/status' => 'bi.expenses.manage',
            'POST api/v2/expenses/{expense}/void' => 'bi.expenses.manage',
            'GET api/v2/kpi' => 'bi.dashboard.view',
            'GET api/v2/kpi/definitions' => 'bi.dashboard.view',
            'GET api/v2/kpi/{code}' => 'bi.dashboard.view',
            'GET api/v2/orders' => 'bi.orders.view',
            'POST api/v2/orders' => 'bi.orders.manage',
            'GET api/v2/orders/{order}' => 'bi.orders.view',
            'POST api/v2/orders/{order}/complete' => 'bi.orders.manage',
            'POST api/v2/orders/{order}/status' => 'bi.orders.update-status',
            'POST api/v2/orders/{order}/void' => 'bi.orders.manage',
            'GET api/v2/payments' => 'bi.payments.view',
            'POST api/v2/payments' => 'bi.payments.create',
            'GET api/v2/payments/attempts/{order}' => 'bi.payments.view',
            'POST api/v2/payments/expire-due' => 'bi.payments.create',
            'POST api/v2/payments/{payment}/expire' => 'bi.payments.create',
            'GET api/v2/payments/{payment}/history' => 'bi.payments.view',
            'POST api/v2/payments/{payment}/reject' => 'bi.payments.verify',
            'POST api/v2/payments/{payment}/reopen' => 'bi.payments.reopen',
            'POST api/v2/payments/{payment}/retry' => 'bi.payments.create',
            'POST api/v2/payments/{payment}/verify' => 'bi.payments.verify',
            'GET api/v2/refunds' => 'bi.refunds.view',
            'GET api/v2/refunds/cash-accounts' => 'bi.refunds.pay',
            'GET api/v2/refunds/remaining' => 'bi.refunds.view',
            'POST api/v2/refunds' => 'bi.refunds.request',
            'POST api/v2/refunds/{refund}/approve' => 'bi.refunds.approve',
            'POST api/v2/refunds/{refund}/pay' => 'bi.refunds.pay',
            'POST api/v2/refunds/{refund}/reject' => 'bi.refunds.reject',
            'POST api/v2/refunds/{refund}/void' => 'bi.refunds.void',
            'GET api/v2/regions' => 'bi.regions.view',
            'POST api/v2/regions/import' => 'bi.regions.manage',
            'GET api/v2/regions/lookup' => 'bi.regions.view',
            'GET api/v2/regions/{region}' => 'bi.regions.view',
            'GET api/v2/reports' => 'bi.reports.operational.view',
            'GET api/v2/reports/{report}' => 'bi.reports.operational.view',
            'GET api/v2/reports/{report}/drilldown' => 'bi.reports.operational.view',
            'GET api/v2/reports/{report}/export' => 'bi.export',
            'GET api/v2/tasks' => 'bi.logistics.view',
            'POST api/v2/tasks' => 'bi.logistics.manage',
            'GET api/v2/tasks/{task}' => 'bi.logistics.view',
            'POST api/v2/tasks/{task}/assign' => 'bi.logistics.manage',
            'POST api/v2/tasks/{task}/link-order' => 'bi.logistics.manage',
            'POST api/v2/tasks/{task}/status' => 'bi.delivery.update-status',
            'POST api/v2/tasks/{task}/verify' => 'bi.logistics.update',
            'POST api/v2/tasks/{task}/void' => 'bi.logistics.manage',

            'GET api/v2/finance/cash-accounts' => 'bi.finance.transactions.view|bi.finance.cash_accounts.manage',
            'POST api/v2/finance/cash-accounts' => 'bi.finance.cash_accounts.manage',
            'PATCH api/v2/finance/cash-accounts/{cashAccount}' => 'bi.finance.cash_accounts.manage',
            'POST api/v2/finance/cash-accounts/{cashAccount}/opening-balance' => 'bi.finance.opening_balance.create',
            'POST api/v2/finance/opening-balances/{openingBalance}/correct' => 'bi.finance.opening_balance.correct',
            'GET api/v2/finance/ledger' => 'bi.finance.transactions.view',
            'GET api/v2/finance/transfers' => 'bi.finance.transactions.view',
            'POST api/v2/finance/transfers' => 'bi.finance.transfer.create',
            'GET api/v2/finance/cash-receipts' => 'bi.finance.transactions.view',
            'POST api/v2/finance/cash-receipts' => 'bi.finance.cash_in.create',
            'GET api/v2/finance/categories' => 'bi.finance.transactions.view|bi.finance.categories.manage|bi.finance.cash_in.create|bi.finance.cash_out.create',
            'GET api/v2/finance/expenses/{expense}/payments' => 'bi.expenses.view',
            'POST api/v2/finance/expenses/{expense}/payments' => 'bi.finance.expense_payment.manage',

            'GET api/v2/finance/p3/dashboard' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/revenue' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/expenses' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/profit-loss' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/cash-flow' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/reports' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/reports/{report}/drilldown' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/reports/{report}/export' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',
            'GET api/v2/finance/p3/reports/{report}' => 'bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view',

            'GET api/v2/finance/p4/budgets' => 'bi.finance.budget.view',
            'POST api/v2/finance/p4/budgets' => 'bi.finance.budget.manage',
            'GET api/v2/finance/p4/targets' => 'bi.finance.target.view',
            'POST api/v2/finance/p4/targets' => 'bi.finance.target.manage',
            'GET api/v2/finance/p4/reconciliations' => 'bi.finance.reconciliation.view',
            'POST api/v2/finance/p4/reconciliations' => 'bi.finance.reconciliation.manage',
            'PATCH api/v2/finance/p4/reconciliations/{reconciliation}/status' => 'bi.finance.reconciliation.manage',
            'GET api/v2/finance/p4/expense-approvals' => 'bi.finance.expense_approval.view',
            'POST api/v2/finance/p4/expense-approvals/{expense}/submit' => 'bi.finance.expense_approval.request',
            'POST api/v2/finance/p4/expense-approvals/{approval}/decide' => 'bi.finance.expense_approval.decide',

            // P5 — Alerts, Service Performance, Periodic Summaries
            'GET api/v2/finance/p5/alerts' => 'bi.finance.alerts.view',
            'GET api/v2/finance/p5/alerts/rules' => 'bi.finance.alerts.view',
            'PATCH api/v2/finance/p5/alerts/rules/{rule}' => 'bi.finance.alerts.configure',
            'GET api/v2/finance/p5/alerts/{alert}' => 'bi.finance.alerts.view',
            'POST api/v2/finance/p5/alerts/{alert}/read' => 'bi.finance.alerts.view',
            'POST api/v2/finance/p5/alerts/{alert}/acknowledge' => 'bi.finance.alerts.acknowledge',
            'POST api/v2/finance/p5/alerts/{alert}/dismiss' => 'bi.finance.alerts.dismiss',
            'GET api/v2/finance/p5/service-performance' => 'bi.finance.reports.view',
            'GET api/v2/finance/p5/service-performance/drilldown' => 'bi.finance.reports.view',
            'GET api/v2/finance/p5/summaries' => 'bi.finance.summaries.view',
            'POST api/v2/finance/p5/summaries/generate' => 'bi.finance.summaries.manage',
            'GET api/v2/finance/p5/summaries/{snapshot}' => 'bi.finance.summaries.view',
            'POST api/v2/finance/p5/summaries/{snapshot}/regenerate' => 'bi.finance.summaries.manage',
    ];

    private const ROLES = ['owner', 'admin', 'karyawan', 'kurir'];

    /** @var array<string, int|string> */
    private array $routeParameters = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();

        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]]);
        $payment = $this->successfulPayment(
            $order,
            10000,
            MetodePembayaran::where('kode', 'tunai')->firstOrFail()
        );
        $expense = $this->validExpense(1000);
        $refund = $this->paidRefund($order, 1000);
        $customer = Customer::factory()->create();
        $region = Region::factory()->level('kecamatan')->create();
        $task = AntarJemput::factory()->create(['id_pesanan' => $order->id_pesanan]);
        $review = CustomerMappingReview::create([
            'id_pesanan' => $order->id_pesanan,
            'no_hp' => $order->no_hp,
            'nama_sumber' => $order->nama_pelanggan,
            'status' => 'perlu_ditinjau',
        ]);
        $cashAccount = CashAccount::create([
            'kode_akun' => 'TEST-CA-001',
            'nama_akun' => 'Test Cash',
            'tipe_akun' => 'tunai',
            'is_default' => false,
            'is_active' => true,
        ]);
        $openingBalance = CashAccountOpeningBalance::create([
            'cash_account_id' => $cashAccount->id_cash_account,
            'amount' => 100000,
            'effective_date' => '2026-12-01',
            'status' => 'active',
            'reason' => 'test',
            'created_by' => User::factory()->create()->id,
            'created_by_name' => 'Test',
            'recorded_at' => now(),
        ]);
        $reconciliation = FinanceReconciliation::create([
            'cash_account_id' => $cashAccount->id_cash_account,
            'scope' => 'ad_hoc',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-01',
            'system_balance' => 100000,
            'actual_balance' => 100000,
            'difference_amount' => 0,
            'status' => 'open',
            'created_by_name' => 'Test',
        ]);
        $approval = FinanceExpenseApproval::create([
            'id_pengeluaran' => $expense->id_pengeluaran,
            'status' => 'pending',
            'amount' => 1000,
            'category_name' => 'Operasional',
            'is_sensitive_category' => false,
            'threshold_amount' => 500000,
            'requested_by_name' => 'Test',
            'requested_at' => now(),
        ]);

        $alertRule = \App\Models\V2\FinanceAlertRule::create([
            'rule_key' => 'budget.near_limit', 'category' => 'Budget', 'default_priority' => 'medium', 'is_enabled' => true,
        ]);
        $alert = \App\Models\V2\FinanceAlert::create([
            'rule_id' => $alertRule->id_finance_alert_rule, 'rule_key' => 'budget.near_limit', 'category' => 'Budget', 'priority' => 'medium',
            'condition_status' => 'active', 'condition_state' => 'near_limit', 'episode_group_key' => 'g1', 'active_dedup_key' => 'g1|near_limit',
            'title' => 'Test', 'detected_at' => now(), 'last_observed_at' => now(),
        ]);
        $window = \App\Models\V2\FinanceSummaryWindow::create([
            'logical_window_identity' => 'daily|2026-12-01|2026-12-01|Asia/Jakarta|p5-summary-v1|p3p4p5-v1',
            'summary_type' => 'daily', 'period_start' => '2026-12-01', 'period_end' => '2026-12-01',
            'timezone' => 'Asia/Jakarta', 'schema_version' => 'p5-summary-v1', 'source_version' => 'p3p4p5-v1',
        ]);
        $snapshot = \App\Models\V2\FinanceSummarySnapshot::create([
            'window_id' => $window->id_finance_summary_window, 'logical_window_identity' => $window->logical_window_identity,
            'summary_type' => 'daily', 'period_start' => '2026-12-01', 'period_end' => '2026-12-01', 'timezone' => 'Asia/Jakarta',
            'schema_version' => 'p5-summary-v1', 'source_version' => 'p3p4p5-v1', 'snapshot_version' => 1, 'is_current' => true,
            'trigger_type' => 'manual_generate', 'status' => 'completed', 'payload' => ['ok' => true], 'checksum' => hash('sha256','{}'),
            'generated_at' => now(), 'generated_by_name' => 'Test',
        ]);
        $window->update(['current_snapshot_id' => $snapshot->id_finance_summary_snapshot, 'current_snapshot_version' => 1]);

        $this->routeParameters = [
            'code' => 'F-04',
            'report' => 'RPT-01',
            'customer' => $customer->id_customer,
            'expense' => $expense->id_pengeluaran,
            'order' => $order->id_pesanan,
            'payment' => $payment->id_pembayaran,
            'refund' => $refund->id_refund,
            'region' => $region->id_region,
            'review' => $review->id_mapping_review,
            'task' => $task->id_antar_jemput,
            'cashAccount' => $cashAccount->id_cash_account,
            'openingBalance' => $openingBalance->id_opening_balance,
            'reconciliation' => $reconciliation->id_finance_reconciliation,
            'approval' => $approval->id_finance_expense_approval,
            'alert' => $alert->id_finance_alert,
            'rule' => $alertRule->id_finance_alert_rule,
            'snapshot' => $snapshot->id_finance_summary_snapshot,
        ];
    }

    public function test_database_role_grants_match_the_documented_matrix(): void
    {
        foreach (self::ROLES as $roleName) {
            $role = Role::findByName($roleName, 'web');
            $expected = [];

            foreach (self::PERMISSION_ROLES as $permission => $roleNames) {
                if (in_array($roleName, $roleNames, true)) {
                    $expected[] = $permission;
                }
            }
            sort($expected);

            $this->assertSame(
                $expected,
                $role->permissions->pluck('name')
                    ->filter(static fn (string $name): bool => str_starts_with($name, 'bi.'))
                    ->sort()->values()->all(),
                "Hak akses BI V2 peran {$roleName} tidak sesuai matriks."
            );
        }
    }

    public function test_all_seventy_five_routes_have_the_expected_permissions_and_roles(): void
    {
        $seen = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v2')) {
                continue;
            }

            $method = in_array('GET', $route->methods(), true) ? 'GET' : $route->methods()[0];
            $key = $method.' '.$route->uri();
            $seen[$key] = true;

            $this->assertArrayHasKey($key, self::ROUTE_PERMISSIONS, "Route {$key} tidak ada di matriks.");
            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), "Route {$key} tanpa auth:sanctum.");

            $middlewarePermissions = collect($route->gatherMiddleware())
                ->first(static fn (string $value): bool => str_starts_with($value, 'permission:'));

            $this->assertSame(
                'permission:'.self::ROUTE_PERMISSIONS[$key],
                $middlewarePermissions,
                "Middleware permission route {$key} berubah."
            );

            foreach (explode('|', self::ROUTE_PERMISSIONS[$key]) as $permission) {
                $this->assertArrayHasKey($permission, self::PERMISSION_ROLES);
            }
        }

        $expectedKeys = array_keys(self::ROUTE_PERMISSIONS);
        $actualKeys = array_keys($seen);
        sort($expectedKeys);
        sort($actualKeys);

        $this->assertSame(109, count($seen));
        $this->assertSame($expectedKeys, $actualKeys);
    }

    public function test_http_denies_guests_and_every_role_outside_the_matrix(): void
    {
        foreach (self::ROUTE_PERMISSIONS as $key => $permissions) {
            $this->app['auth']->forgetGuards();

            [$method, $uri] = explode(' ', $key, 2);
            $parameters = $this->routeParameters;

            $concreteUri = '/'.preg_replace_callback(
                '/\{([a-zA-Z_]+)\}/',
                static fn (array $match): string => (string) $parameters[$match[1]],
                $uri
            );

            $guestResponse = $this->json($method, $concreteUri);
            $this->assertSame(
                401,
                $guestResponse->status(),
                "Guest di {$key} harus 401. Body: ".substr((string) $guestResponse->getContent(), 0, 300)
            );

            foreach (self::ROLES as $roleName) {
                if ($this->roleIsAllowed($roleName, $permissions)) {
                    continue;
                }

                $user = $this->userWithRole($roleName);

                $this->assertSame(
                    403,
                    $this->actingAs($user, 'sanctum')->json($method, $concreteUri)->status(),
                    "Peran {$roleName} tidak boleh mengakses {$key}."
                );
            }
        }
    }

    private function roleIsAllowed(string $roleName, string $permissions): bool
    {
        foreach (explode('|', $permissions) as $permission) {
            if (in_array($roleName, self::PERMISSION_ROLES[$permission], true)) {
                return true;
            }
        }

        return false;
    }
}
