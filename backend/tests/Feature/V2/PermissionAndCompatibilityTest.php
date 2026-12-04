<?php

namespace Tests\Feature\V2;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\BiAuditTrail;
use App\Models\V2\PaymentAttemptEvent;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Tests\V2TestCase;

final class PermissionAndCompatibilityTest extends V2TestCase
{
    public function test_every_v2_route_requires_sanctum_and_a_permission(): void
    {
        $v2Routes = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v2')) {
                continue;
            }

            $v2Routes += 1;
            $middleware = $route->gatherMiddleware();

            $this->assertContains('auth:sanctum', $middleware, $route->uri().' harus memakai auth:sanctum.');
            $this->assertTrue(
                collect($middleware)->contains(static fn (string $value): bool => str_starts_with($value, 'permission:')),
                $route->uri().' harus memiliki middleware permission.'
            );
        }

        $this->assertSame(109, $v2Routes);

        $expected = [
            ['GET', 'api/v2/kpi/definitions', 'permission:bi.dashboard.view'],
            ['GET', 'api/v2/kpi', 'permission:bi.dashboard.view'],
            ['GET', 'api/v2/kpi/{code}', 'permission:bi.dashboard.view'],
            ['GET', 'api/v2/dashboard/owner', 'permission:bi.finance.view'],
            ['GET', 'api/v2/dashboard/operational', 'permission:bi.reports.operational.view'],
            ['GET', 'api/v2/dashboard/courier', 'permission:bi.logistics.view'],

            ['GET', 'api/v2/payments', 'permission:bi.payments.view'],
            ['GET', 'api/v2/payments/attempts/{order}', 'permission:bi.payments.view'],
            ['POST', 'api/v2/payments/expire-due', 'permission:bi.payments.create'],
            ['POST', 'api/v2/payments', 'permission:bi.payments.create'],
            ['POST', 'api/v2/payments/{payment}/verify', 'permission:bi.payments.verify'],
            ['POST', 'api/v2/payments/{payment}/reject', 'permission:bi.payments.verify'],
            ['POST', 'api/v2/payments/{payment}/expire', 'permission:bi.payments.create'],
            ['POST', 'api/v2/payments/{payment}/reopen', 'permission:bi.payments.reopen'],
            ['POST', 'api/v2/payments/{payment}/retry', 'permission:bi.payments.create'],
            ['GET', 'api/v2/payments/{payment}/history', 'permission:bi.payments.view'],

            ['GET', 'api/v2/refunds', 'permission:bi.refunds.view'],
            ['GET', 'api/v2/refunds/remaining', 'permission:bi.refunds.view'],
            ['GET', 'api/v2/refunds/cash-accounts', 'permission:bi.refunds.pay'],
            ['POST', 'api/v2/refunds', 'permission:bi.refunds.request'],
            ['POST', 'api/v2/refunds/{refund}/approve', 'permission:bi.refunds.approve'],
            ['POST', 'api/v2/refunds/{refund}/reject', 'permission:bi.refunds.reject'],
            ['POST', 'api/v2/refunds/{refund}/pay', 'permission:bi.refunds.pay'],
            ['POST', 'api/v2/refunds/{refund}/void', 'permission:bi.refunds.void'],

            ['GET', 'api/v2/expenses', 'permission:bi.expenses.view'],
            ['POST', 'api/v2/expenses', 'permission:bi.expenses.create'],
            ['GET', 'api/v2/expenses/{expense}/history', 'permission:bi.expenses.view'],
            ['POST', 'api/v2/expenses/{expense}/status', 'permission:bi.expenses.manage'],
            ['POST', 'api/v2/expenses/{expense}/correct', 'permission:bi.expenses.manage'],
            ['POST', 'api/v2/expenses/{expense}/void', 'permission:bi.expenses.manage'],
            ['GET', 'api/v2/expense-categories', 'permission:bi.expenses.view'],
            ['POST', 'api/v2/expense-categories', 'permission:bi.expense-categories.manage'],

            ['GET', 'api/v2/customers/mapping-reviews', 'permission:bi.customers.review'],
            ['POST', 'api/v2/customers/mapping-reviews/{review}/review', 'permission:bi.customers.review'],
            ['GET', 'api/v2/customers', 'permission:bi.customers.view'],
            ['GET', 'api/v2/customers/{customer}', 'permission:bi.customers.view'],
            ['POST', 'api/v2/customers', 'permission:bi.customers.manage'],

            ['GET', 'api/v2/regions', 'permission:bi.regions.view'],
            ['GET', 'api/v2/regions/lookup', 'permission:bi.regions.view'],
            ['GET', 'api/v2/regions/{region}', 'permission:bi.regions.view'],
            ['POST', 'api/v2/regions/import', 'permission:bi.regions.manage'],

            ['GET', 'api/v2/orders', 'permission:bi.orders.view'],
            ['GET', 'api/v2/orders/{order}', 'permission:bi.orders.view'],
            ['POST', 'api/v2/orders', 'permission:bi.orders.manage'],
            ['POST', 'api/v2/orders/{order}/status', 'permission:bi.orders.update-status'],
            ['POST', 'api/v2/orders/{order}/complete', 'permission:bi.orders.manage|bi.logistics.update'],
            ['POST', 'api/v2/orders/{order}/void', 'permission:bi.void.manage'],

            ['GET', 'api/v2/tasks', 'permission:bi.logistics.view'],
            ['POST', 'api/v2/tasks', 'permission:bi.logistics.manage'],
            ['GET', 'api/v2/tasks/{task}', 'permission:bi.logistics.view'],
            ['POST', 'api/v2/tasks/{task}/verify', 'permission:bi.logistics.update'],
            ['POST', 'api/v2/tasks/{task}/assign', 'permission:bi.logistics.manage'],
            ['POST', 'api/v2/tasks/{task}/status', 'permission:bi.delivery.update-status'],
            ['POST', 'api/v2/tasks/{task}/link-order', 'permission:bi.logistics.manage'],
            ['POST', 'api/v2/tasks/{task}/void', 'permission:bi.logistics.manage'],

            ['GET', 'api/v2/audit', 'permission:bi.audit.view'],
            ['GET', 'api/v2/audit/payment-attempts', 'permission:bi.audit.view'],
            ['GET', 'api/v2/audit/expense-status', 'permission:bi.audit.view'],
            ['GET', 'api/v2/audit/refunds', 'permission:bi.audit.view'],
            ['GET', 'api/v2/audit/void', 'permission:bi.audit.view'],

            ['GET', 'api/v2/reports', 'permission:bi.reports.operational.view'],
            ['GET', 'api/v2/reports/{report}/drilldown', 'permission:bi.reports.operational.view'],
            ['GET', 'api/v2/reports/{report}', 'permission:bi.reports.operational.view'],
            ['GET', 'api/v2/reports/{report}/export', 'permission:bi.export'],

            ['GET', 'api/v2/finance/cash-accounts', 'permission:bi.finance.transactions.view|bi.finance.cash_accounts.manage'],
            ['POST', 'api/v2/finance/cash-accounts', 'permission:bi.finance.cash_accounts.manage'],
            ['PATCH', 'api/v2/finance/cash-accounts/{cashAccount}', 'permission:bi.finance.cash_accounts.manage'],
            ['POST', 'api/v2/finance/cash-accounts/{cashAccount}/opening-balance', 'permission:bi.finance.opening_balance.create'],
            ['POST', 'api/v2/finance/opening-balances/{openingBalance}/correct', 'permission:bi.finance.opening_balance.correct'],
            ['GET', 'api/v2/finance/ledger', 'permission:bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/transfers', 'permission:bi.finance.transactions.view'],
            ['POST', 'api/v2/finance/transfers', 'permission:bi.finance.transfer.create'],
            ['GET', 'api/v2/finance/cash-receipts', 'permission:bi.finance.transactions.view'],
            ['POST', 'api/v2/finance/cash-receipts', 'permission:bi.finance.cash_in.create'],
            ['GET', 'api/v2/finance/categories', 'permission:bi.finance.transactions.view|bi.finance.categories.manage|bi.finance.cash_in.create|bi.finance.cash_out.create'],
            ['GET', 'api/v2/finance/expenses/{expense}/payments', 'permission:bi.expenses.view'],
            ['POST', 'api/v2/finance/expenses/{expense}/payments', 'permission:bi.finance.expense_payment.manage'],

            ['GET', 'api/v2/finance/p3/dashboard', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/revenue', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/expenses', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/profit-loss', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/cash-flow', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/reports', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/reports/{report}/drilldown', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/reports/{report}/export', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],
            ['GET', 'api/v2/finance/p3/reports/{report}', 'permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view'],

            ['GET', 'api/v2/finance/p4/budgets', 'permission:bi.finance.budget.view'],
            ['POST', 'api/v2/finance/p4/budgets', 'permission:bi.finance.budget.manage'],
            ['GET', 'api/v2/finance/p4/targets', 'permission:bi.finance.target.view'],
            ['POST', 'api/v2/finance/p4/targets', 'permission:bi.finance.target.manage'],
            ['GET', 'api/v2/finance/p4/reconciliations', 'permission:bi.finance.reconciliation.view'],
            ['POST', 'api/v2/finance/p4/reconciliations', 'permission:bi.finance.reconciliation.manage'],
            ['PATCH', 'api/v2/finance/p4/reconciliations/{reconciliation}/status', 'permission:bi.finance.reconciliation.manage'],
            ['GET', 'api/v2/finance/p4/expense-approvals', 'permission:bi.finance.expense_approval.view'],
            ['POST', 'api/v2/finance/p4/expense-approvals/{expense}/submit', 'permission:bi.finance.expense_approval.request'],
            ['POST', 'api/v2/finance/p4/expense-approvals/{approval}/decide', 'permission:bi.finance.expense_approval.decide'],

            // P5 — Alerts, Service Performance, Periodic Summaries
            ['GET', 'api/v2/finance/p5/alerts', 'permission:bi.finance.alerts.view'],
            ['GET', 'api/v2/finance/p5/alerts/rules', 'permission:bi.finance.alerts.view'],
            ['PATCH', 'api/v2/finance/p5/alerts/rules/{rule}', 'permission:bi.finance.alerts.configure'],
            ['GET', 'api/v2/finance/p5/alerts/{alert}', 'permission:bi.finance.alerts.view'],
            ['POST', 'api/v2/finance/p5/alerts/{alert}/read', 'permission:bi.finance.alerts.view'],
            ['POST', 'api/v2/finance/p5/alerts/{alert}/acknowledge', 'permission:bi.finance.alerts.acknowledge'],
            ['POST', 'api/v2/finance/p5/alerts/{alert}/dismiss', 'permission:bi.finance.alerts.dismiss'],
            ['GET', 'api/v2/finance/p5/service-performance', 'permission:bi.finance.reports.view'],
            ['GET', 'api/v2/finance/p5/service-performance/drilldown', 'permission:bi.finance.reports.view'],
            ['GET', 'api/v2/finance/p5/summaries', 'permission:bi.finance.summaries.view'],
            ['POST', 'api/v2/finance/p5/summaries/generate', 'permission:bi.finance.summaries.manage'],
            ['GET', 'api/v2/finance/p5/summaries/{snapshot}', 'permission:bi.finance.summaries.view'],
            ['POST', 'api/v2/finance/p5/summaries/{snapshot}/regenerate', 'permission:bi.finance.summaries.manage'],
        ];

        foreach ($expected as [$method, $uri, $permission]) {
            $this->assertContains(
                $permission,
                $this->middlewareFor($method, $uri),
                "{$method} {$uri} harus memiliki {$permission}."
            );
        }
    }

    public function test_guests_and_permissionless_users_cannot_reach_any_v2_get_route(): void
    {
        $noRole = User::factory()->create(['status' => 'active']);
        $uris = [];
        $noRoleUris = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v2') || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $values = [
                'report' => 'RPT-01',
                'code' => 'F-04',
                'customer' => '1',
                'expense' => '1',
                'order' => '1',
                'payment' => '1',
                'region' => '1',
                'task' => '1',
            ];
            $uri = '/'.preg_replace_callback(
                '/\{([a-zA-Z_]+)\}/',
                static fn (array $match): string => $values[$match[1]] ?? '1',
                $route->uri()
            );
            $uris[] = $uri;

            $boundParameters = array_diff($route->parameterNames(), ['code', 'report']);
            if ($boundParameters === []) {
                $noRoleUris[] = $uri;
            }
        }

        foreach ($uris as $uri) {
            $guestResponse = $this->getJson($uri);
            $this->assertSame(401, $guestResponse->status(), "Guest tidak boleh mengakses {$uri}.");
        }

        foreach ($noRoleUris as $uri) {
            $noRoleResponse = $this->actingAs($noRole, 'sanctum')->getJson($uri);
            $this->assertSame(403, $noRoleResponse->status(), "Tanpa peran tidak boleh mengakses {$uri}.");
        }

        $this->assertGreaterThan(20, count($uris));
    }

    public function test_v2_json_endpoints_return_success_message_data_envelope(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $endpoints = [
            '/api/v2/kpi/definitions',
            '/api/v2/kpi?period=monthly&only[]=F-04',
            '/api/v2/kpi/F-04?period=monthly&code=F-04',
            '/api/v2/reports',
            '/api/v2/reports/RPT-01?period=monthly',
            '/api/v2/reports/RPT-01/drilldown?period=monthly',
            '/api/v2/audit?period=monthly',
            '/api/v2/audit/payment-attempts?period=monthly',
            '/api/v2/audit/expense-status?period=monthly',
            '/api/v2/audit/refunds?period=monthly',
            '/api/v2/audit/void?period=monthly',
        ];

        foreach ($endpoints as $endpoint) {
            $this->actingAs($owner, 'sanctum')
                ->getJson($endpoint)
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonStructure(['success', 'message', 'data']);
        }
    }

    public function test_report_visibility_and_export_rights_follow_role_permissions(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();

        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $karyawan = $this->userWithRole('karyawan');
        $kurir = $this->userWithRole('kurir');

        $staffReports = collect(
            $this->actingAs($karyawan, 'sanctum')->getJson('/api/v2/reports')->assertOk()->json('data')
        )->pluck('id')->sort()->values()->all();

        $this->assertSame(['RPT-07', 'RPT-09', 'RPT-10'], $staffReports);

        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/reports/RPT-10?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/reports/RPT-01?period=monthly')
            ->assertForbidden();

        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/reports/RPT-12?period=monthly')
            ->assertForbidden();

        $this->actingAs($kurir, 'sanctum')
            ->getJson('/api/v2/reports')
            ->assertForbidden();

        $this->actingAs($karyawan, 'sanctum')
            ->get('/api/v2/reports/RPT-10/export?period=monthly&format=pdf')
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->get('/api/v2/reports/RPT-10/export?period=monthly&format=xlsx')
            ->assertOk()
            ->assertHeader('X-Report-ID', 'RPT-10')
            ->assertHeader('X-Export-Format', 'xlsx');

        $this->actingAs($owner, 'sanctum')
            ->get('/api/v2/reports/RPT-10/export?period=monthly&format=xlsx')
            ->assertOk()
            ->assertHeader('X-Report-ID', 'RPT-10')
            ->assertHeader('X-Export-Format', 'xlsx');
    }

    public function test_only_owner_can_reopen_expired_attempt_and_audit_trail_is_written(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();

        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $karyawan = $this->userWithRole('karyawan');

        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 20]]);
        $order->pembayaran()->delete();

        $attempt = Pembayaran::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $master['transfer']->id_metode_pembayaran,
            'kode_metode' => 'transfer_bank',
            'status_pembayaran' => 'kedaluwarsa',
            'tanggal_pembayaran' => '2026-11-20 08:00:00',
            'jumlah_bayar' => 100000,
            'amount_received' => 100000,
            'amount_applied' => 0,
            'expires_at' => '2026-11-20 09:00:00',
            'expired_at' => '2026-11-20 09:05:00',
            'reopen_count' => 0,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v2/payments/'.$attempt->id_pembayaran.'/reopen', ['reason' => 'Admin mencoba membuka'])
            ->assertForbidden();

        $this->actingAs($karyawan, 'sanctum')
            ->postJson('/api/v2/payments/'.$attempt->id_pembayaran.'/reopen', ['reason' => 'Karyawan mencoba membuka'])
            ->assertForbidden();

        $this->assertSame('kedaluwarsa', $attempt->fresh()->status_pembayaran);
        $this->assertSame(0, BiAuditTrail::where('action', 'reopen')->count());

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v2/payments/'.$attempt->id_pembayaran.'/reopen', [
                'reason' => 'Kesalahan expiry gateway',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_pembayaran', 'menunggu')
            ->assertJsonPath('data.reopened_by', $owner->id)
            ->assertJsonPath('data.reopen_reason', 'Kesalahan expiry gateway')
            ->assertJsonPath('data.reopen_count', 1);

        $this->assertStringContainsString('Owner', $response->json('message'));

        $fresh = $attempt->fresh();
        $this->assertSame('menunggu', $fresh->status_pembayaran);
        $this->assertSame($owner->id, $fresh->reopened_by);
        $this->assertSame('Kesalahan expiry gateway', $fresh->reopen_reason);
        $this->assertSame(1, $fresh->reopen_count);
        $this->assertSame($order->id_pesanan, $fresh->id_pesanan);
        $this->assertTrue($fresh->expires_at->greaterThan(now()));

        $event = PaymentAttemptEvent::where('id_pembayaran', $attempt->id_pembayaran)
            ->where('action', 'reopened')
            ->firstOrFail();
        $this->assertSame('kedaluwarsa', $event->status_sebelumnya);
        $this->assertSame('menunggu', $event->status_selanjutnya);
        $this->assertSame($owner->id, $event->actor_id);
        $this->assertSame('Kesalahan expiry gateway', $event->reason);
        $this->assertSame(1, $event->metadata['reopen_count']);

        $audit = BiAuditTrail::where('entity_type', 'pembayaran')
            ->where('entity_id', $attempt->id_pembayaran)
            ->where('action', 'reopen')
            ->firstOrFail();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertSame('Kesalahan expiry gateway', $audit->reason);
        $this->assertSame('kedaluwarsa', $audit->before['status_pembayaran']);
        $this->assertSame('menunggu', $audit->after['status_pembayaran']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-19')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-19.value', 1);
    }

    public function test_v1_endpoints_remain_compatible_and_keep_legacy_revenue_semantics(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 20]]);
        $order->pembayaran()->delete();

        $payment = $this->successfulPayment($order, 100000, $master['cash'], 250000);
        $this->assertMoney(100000, $payment->amount_applied);
        $this->assertMoney(250000, $payment->jumlah_bayar);
        $this->assertMoney(150000, $payment->change_amount);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi/F-04?period=monthly&code=F-04')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metric.value', 100000);

        $this->seed(RolePermissionSeeder::class);

        // The additive V1 seeder must not strip V2 grants from the same roles.
        $this->assertTrue($owner->fresh()->hasPermissionTo('bi.finance.view'));
        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi/F-04?period=monthly&code=F-04')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', 'owner')
            ->assertJsonPath('data.metrics.revenue', 250000)
            ->assertJsonPath('data.metrics.totalOrders', 1);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/services')
            ->assertOk();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/payment-methods')
            ->assertOk();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('data.0.id_pesanan', $order->id_pesanan);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('data.0.jumlah_bayar', 250000);
    }

    /**
     * @return list<string>
     */
    private function middlewareFor(string $method, string $uri): array
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
                return $route->gatherMiddleware();
            }
        }

        $this->fail("Rute {$method} {$uri} tidak ditemukan.");

        return [];
    }
}
