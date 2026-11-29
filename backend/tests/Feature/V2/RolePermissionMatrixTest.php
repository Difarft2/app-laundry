<?php

namespace Tests\Feature\V2;

use App\Models\AntarJemput;
use App\Models\MetodePembayaran;
use App\Models\User;
use App\Models\V2\Customer;
use App\Models\V2\CustomerMappingReview;
use App\Models\V2\Refund;
use App\Models\V2\Region;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\V2TestCase;

/**
 * Matriks otorisasi lengkap untuk seluruh permukaan BI V2 (62 route).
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
        'bi.refunds.request' => ['owner', 'admin'],
        'bi.refunds.approve' => ['owner'],
        'bi.refunds.view' => ['owner', 'admin'],
        'bi.expenses.view' => ['owner', 'admin'],
        'bi.expenses.create' => ['owner', 'admin'],
        'bi.expenses.manage' => ['owner', 'admin'],
        'bi.expense-categories.manage' => ['owner'],
        'bi.customers.view' => ['owner', 'admin'],
        'bi.customers.manage' => ['owner', 'admin'],
        'bi.customers.review' => ['owner', 'admin'],
        'bi.regions.view' => ['owner', 'admin'],
        'bi.regions.manage' => ['owner'],
        'bi.logistics.view' => ['owner', 'admin', 'karyawan', 'kurir'],
        'bi.logistics.update' => ['owner', 'admin', 'karyawan', 'kurir'],
        'bi.logistics.manage' => ['owner', 'admin', 'karyawan'],
        'bi.orders.view' => ['owner', 'admin', 'karyawan'],
        'bi.orders.manage' => ['owner', 'admin', 'karyawan'],
        'bi.audit.view' => ['owner', 'admin'],
        'bi.void.manage' => ['owner', 'admin'],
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
            'POST api/v2/orders/{order}/complete' => 'bi.orders.manage|bi.logistics.update',
            'POST api/v2/orders/{order}/status' => 'bi.orders.manage',
            'POST api/v2/orders/{order}/void' => 'bi.void.manage',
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
            'POST api/v2/refunds' => 'bi.refunds.request',
            'POST api/v2/refunds/{refund}/approve' => 'bi.refunds.approve',
            'POST api/v2/refunds/{refund}/pay' => 'bi.refunds.approve',
            'POST api/v2/refunds/{refund}/reject' => 'bi.refunds.approve',
            'POST api/v2/refunds/{refund}/void' => 'bi.refunds.approve',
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
            'POST api/v2/tasks/{task}/status' => 'bi.logistics.update',
            'POST api/v2/tasks/{task}/verify' => 'bi.logistics.update',
            'POST api/v2/tasks/{task}/void' => 'bi.logistics.manage',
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

    public function test_all_sixty_two_routes_have_the_expected_permissions_and_roles(): void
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

        $this->assertSame(62, count($seen));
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
