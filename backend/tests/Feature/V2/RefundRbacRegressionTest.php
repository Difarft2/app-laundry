<?php

namespace Tests\Feature\V2;

use App\Models\MetodePembayaran;
use App\Models\V2\CashAccount;
use App\Models\V2\Refund;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\V2TestCase;

/**
 * Regression coverage for the Owner-approved refund/expense RBAC contract.
 *
 * Refund:
 * - Karyawan: request + view
 * - Owner:    view + approve + reject + pay + void (NOT request)
 * - Admin:    no access
 * - Kurir:    no access
 *
 * Expenses:
 * - Owner only.
 */
final class RefundRbacRegressionTest extends V2TestCase
{
    private const REFUND_PERMISSIONS = [
        'bi.refunds.view',
        'bi.refunds.request',
        'bi.refunds.approve',
        'bi.refunds.reject',
        'bi.refunds.pay',
        'bi.refunds.void',
    ];

    private CashAccount $cashAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setClock('2026-12-01 10:00:00');
        $this->seedMasterData();

        $this->cashAccount = CashAccount::create([
            'kode_akun' => 'RBAC-RFD-001',
            'nama_akun' => 'Kas Refund RBAC',
            'tipe_akun' => 'tunai',
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    public function test_refund_pay_route_is_registered_exactly_once(): void
    {
        $matches = collect(Route::getRoutes())
            ->filter(static fn ($route): bool => $route->uri() === 'api/v2/refunds/{refund}/pay'
                && in_array('POST', $route->methods(), true))
            ->values();

        $this->assertCount(1, $matches, 'Route POST api/v2/refunds/{refund}/pay harus terdaftar tepat satu kali.');
    }

    public function test_reject_and_void_routes_use_their_dedicated_permissions(): void
    {
        $this->assertRoutePermission('POST', 'api/v2/refunds/{refund}/approve', 'permission:bi.refunds.approve');
        $this->assertRoutePermission('POST', 'api/v2/refunds/{refund}/reject', 'permission:bi.refunds.reject');
        $this->assertRoutePermission('POST', 'api/v2/refunds/{refund}/pay', 'permission:bi.refunds.pay');
        $this->assertRoutePermission('POST', 'api/v2/refunds/{refund}/void', 'permission:bi.refunds.void');
    }

    public function test_refund_permissions_exist_and_are_granted_to_the_approved_roles_only(): void
    {
        foreach (self::REFUND_PERMISSIONS as $permission) {
            $this->assertDatabaseHas('permissions', [
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $owner = Role::findByName('owner', 'web');
        $karyawan = Role::findByName('karyawan', 'web');
        $admin = Role::findByName('admin', 'web');
        $kurir = Role::findByName('kurir', 'web');

        foreach (['bi.refunds.view', 'bi.refunds.approve', 'bi.refunds.reject', 'bi.refunds.pay', 'bi.refunds.void'] as $permission) {
            $this->assertTrue($owner->hasPermissionTo($permission), "Owner harus memiliki {$permission}.");
        }
        $this->assertFalse($owner->hasPermissionTo('bi.refunds.request'), 'Owner tidak boleh mengajukan refund.');

        $this->assertTrue($karyawan->hasPermissionTo('bi.refunds.request'));
        $this->assertTrue($karyawan->hasPermissionTo('bi.refunds.view'));
        foreach (['bi.refunds.approve', 'bi.refunds.reject', 'bi.refunds.pay', 'bi.refunds.void'] as $permission) {
            $this->assertFalse($karyawan->hasPermissionTo($permission), "Karyawan tidak boleh memiliki {$permission}.");
        }

        foreach ([$admin, $kurir] as $role) {
            foreach (self::REFUND_PERMISSIONS as $permission) {
                $this->assertFalse($role->hasPermissionTo($permission), "{$role->name} tidak boleh memiliki {$permission}.");
            }
        }
    }

    public function test_admin_and_kurir_are_denied_every_refund_endpoint(): void
    {
        $refund = $this->paidRefund($this->orderWithLines([['harga' => 10000, 'jumlah' => 1]]), 1000);

        $endpoints = [
            ['GET', '/api/v2/refunds', []],
            ['POST', '/api/v2/refunds', []],
            ['POST', "/api/v2/refunds/{$refund->id_refund}/approve", []],
            ['POST', "/api/v2/refunds/{$refund->id_refund}/reject", ['reason' => 'tidak valid']],
            ['POST', "/api/v2/refunds/{$refund->id_refund}/pay", []],
            ['POST', "/api/v2/refunds/{$refund->id_refund}/void", ['reason' => 'tidak valid']],
        ];

        foreach (['admin', 'kurir'] as $role) {
            $user = $this->userWithRole($role);

            foreach ($endpoints as [$method, $uri, $payload]) {
                $response = $this->actingAs($user, 'sanctum')->json($method, $uri, $payload);
                $this->assertSame(
                    403,
                    $response->status(),
                    "Peran {$role} tidak boleh mengakses {$method} {$uri}. Body: ".substr((string) $response->getContent(), 0, 200)
                );
            }
        }
    }

    public function test_admin_and_kurir_are_denied_every_expense_endpoint(): void
    {
        $expense = $this->validExpense(1000);

        $endpoints = [
            ['GET', '/api/v2/expenses', []],
            ['POST', '/api/v2/expenses', []],
            ['GET', "/api/v2/expenses/{$expense->id_pengeluaran}/history", []],
            ['POST', "/api/v2/expenses/{$expense->id_pengeluaran}/status", []],
            ['POST', "/api/v2/expenses/{$expense->id_pengeluaran}/correct", []],
            ['POST', "/api/v2/expenses/{$expense->id_pengeluaran}/void", []],
            ['GET', '/api/v2/expense-categories', []],
            ['POST', '/api/v2/expense-categories', []],
            ['GET', "/api/v2/finance/expenses/{$expense->id_pengeluaran}/payments", []],
            ['POST', "/api/v2/finance/expenses/{$expense->id_pengeluaran}/payments", []],
        ];

        foreach (['admin', 'kurir'] as $role) {
            $user = $this->userWithRole($role);

            foreach ($endpoints as [$method, $uri, $payload]) {
                $response = $this->actingAs($user, 'sanctum')->json($method, $uri, $payload);
                $this->assertSame(
                    403,
                    $response->status(),
                    "Peran {$role} tidak boleh mengakses {$method} {$uri}. Body: ".substr((string) $response->getContent(), 0, 200)
                );
            }
        }
    }

    public function test_karyawan_can_view_and_request_but_not_manage_refunds(): void
    {
        [$order] = $this->orderWithPayment(20000);
        $karyawan = $this->userWithRole('karyawan');

        $this->actingAs($karyawan, 'sanctum')->getJson('/api/v2/refunds')->assertOk();

        $created = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 5000,
            'metode' => 'tunai',
            'alasan' => 'Permintaan refund oleh karyawan',
        ])->assertCreated();

        $refundId = $created->json('data.id_refund');

        foreach ([
            ["/api/v2/refunds/{$refundId}/approve", []],
            ["/api/v2/refunds/{$refundId}/reject", ['reason' => 'tidak berwenang']],
            ["/api/v2/refunds/{$refundId}/pay", []],
            ["/api/v2/refunds/{$refundId}/void", ['reason' => 'tidak berwenang']],
        ] as [$uri, $payload]) {
            $this->actingAs($karyawan, 'sanctum')
                ->postJson($uri, $payload)
                ->assertForbidden();
        }
    }

    public function test_owner_can_view_approve_reject_pay_and_void_but_cannot_request(): void
    {
        $owner = $this->userWithRole('owner');
        [$order] = $this->orderWithPayment(50000);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v2/refunds')->assertOk();

        // Owner must not be able to submit a refund request.
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 1000,
            'metode' => 'tunai',
            'alasan' => 'Owner tidak boleh mengajukan refund',
        ])->assertForbidden();

        // Approve + pay.
        $approvedId = $this->requestRefund($order, 5000);
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$approvedId}/approve")
            ->assertOk();

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$approvedId}/pay", [
                'reference_number' => 'RBAC-PAY-001',
                'cash_account_id' => $this->cashAccount->id_cash_account,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'dibayarkan');

        // Reject.
        $rejectId = $this->requestRefund($order, 1000);
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$rejectId}/reject", ['reason' => 'Bukti tidak lengkap'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ditolak');

        // Void.
        $voidId = $this->requestRefund($order, 1000);
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$voidId}/void", ['reason' => 'Refund dibatalkan Owner'])
            ->assertOk()
            ->assertJsonPath('data.status', 'void');
    }

    public function test_refund_cash_accounts_endpoint_is_owner_only_and_excludes_inactive(): void
    {
        $owner = $this->userWithRole('owner');
        $inactive = CashAccount::create([
            'kode_akun' => 'RBAC-RFD-OFF',
            'nama_akun' => 'Kas Refund Nonaktif',
            'tipe_akun' => 'tunai',
            'is_default' => false,
            'is_active' => false,
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/refunds/cash-accounts')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id_cash_account')->all();
        $this->assertContains($this->cashAccount->id_cash_account, $ids);
        $this->assertNotContains($inactive->id_cash_account, $ids);

        foreach (['karyawan', 'admin', 'kurir'] as $role) {
            $this->actingAs($this->userWithRole($role), 'sanctum')
                ->getJson('/api/v2/refunds/cash-accounts')
                ->assertForbidden();
        }
    }

    public function test_owner_cannot_request_even_when_request_permission_is_stale(): void
    {
        $owner = $this->userWithRole('owner');
        [$order] = $this->orderWithPayment(10000);

        // Simulasi database lama yang masih memberi grant request ke Owner.
        $owner->givePermissionTo('bi.refunds.request');
        $this->assertTrue($owner->fresh()->hasPermissionTo('bi.refunds.request'));

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 1000,
            'metode' => 'tunai',
            'alasan' => 'Owner tidak boleh request',
        ])->assertForbidden();

        $this->assertSame(0, Refund::where('id_pesanan', $order->id_pesanan)->count());
    }

    public function test_owner_list_exposes_order_payment_evidence_and_events(): void
    {
        $owner = $this->userWithRole('owner');
        [$order] = $this->orderWithPayment(20000);
        $refundId = $this->requestRefund($order, 5000);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$refundId}/approve")
            ->assertOk();

        $row = collect(
            $this->actingAs($owner, 'sanctum')
                ->getJson('/api/v2/refunds')
                ->assertOk()
                ->json('data')
        )->firstWhere('id_refund', $refundId);

        $this->assertNotNull($row);
        $this->assertSame($order->kode_pesanan, $row['kode_pesanan']);
        $this->assertSame('disetujui', $row['status']);
        $this->assertArrayHasKey('id_pembayaran', $row);
        $this->assertArrayHasKey('evidence_type', $row);
        $this->assertArrayHasKey('verified_amount', $row);
        $this->assertArrayHasKey('events', $row);
        $this->assertNotEmpty($row['events']);
    }

    public function test_only_owner_can_read_and_manage_expenses(): void
    {
        $expense = $this->validExpense(1000);

        $this->actingAs($this->userWithRole('owner'), 'sanctum')
            ->getJson('/api/v2/expenses')
            ->assertOk();

        foreach (['admin', 'karyawan', 'kurir'] as $role) {
            $this->actingAs($this->userWithRole($role), 'sanctum')
                ->getJson('/api/v2/expenses')
                ->assertForbidden();
            $this->actingAs($this->userWithRole($role), 'sanctum')
                ->getJson("/api/v2/expenses/{$expense->id_pengeluaran}/history")
                ->assertForbidden();
        }
    }

    /**
     * @return array{0: \App\Models\Pesanan, 1: \App\Models\Pembayaran}
     */
    private function orderWithPayment(float $amount): array
    {
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => $amount, 'jumlah' => 1]]);
        $payment = $this->successfulPayment($order, $amount, $cash);

        return [$order, $payment];
    }

    private function requestRefund($order, float $nominal): int
    {
        $karyawan = $this->userWithRole('karyawan');

        return (int) $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => $nominal,
            'metode' => 'tunai',
            'alasan' => 'Permintaan refund untuk pengujian RBAC',
        ])->assertCreated()->json('data.id_refund');
    }

    private function assertRoutePermission(string $method, string $uri, string $expected): void
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
                $this->assertContains($expected, $route->gatherMiddleware(), "{$method} {$uri} harus memakai {$expected}.");

                return;
            }
        }

        $this->fail("Rute {$method} {$uri} tidak ditemukan.");
    }
}
