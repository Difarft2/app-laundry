<?php

namespace Tests\Feature\V2;

use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\V2\BiAuditTrail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\V2TestCase;

final class OperationalIntegrationTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
    }

    public function test_expiry_command_expires_due_attempt_with_system_actor(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 30000, 'jumlah' => 1]]);

        $created = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 30000,
            'amount_received' => 30000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $paymentId = $created->json('data.id_pembayaran');

        $this->setClock('2026-11-29 09:01:00');
        $this->artisan('bi:payments:expire-due')->assertSuccessful();

        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertSame('kedaluwarsa', (string) $payment->status_pembayaran);
        $this->assertNull($payment->expired_by);

        $this->assertSame(1, BiAuditTrail::where('entity_type', 'pembayaran')
            ->where('entity_id', $paymentId)
            ->where('action', 'expire')
            ->where('actor_name', 'system')
            ->count());
    }

    public function test_scheduler_runs_every_five_minutes_with_overlap_and_single_server_protection(): void
    {
        // withSchedule() callbacks are registered on the Artisan starting event.
        $this->artisan('list')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->first(
            static fn ($scheduled): bool => str_contains((string) ($scheduled->command ?? ''), 'bi:payments:expire-due')
        );

        $this->assertNotNull($event, 'Scheduler expiry tidak terdaftar.');
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    public function test_manual_expiry_endpoint_is_throttled_without_losing_permission_guard(): void
    {
        $route = collect(Route::getRoutes())->first(
            static fn ($candidate): bool => $candidate->uri() === 'api/v2/payments/expire-due'
                && in_array('POST', $candidate->methods(), true)
        );

        $this->assertNotNull($route);
        $middleware = $route->gatherMiddleware();

        $this->assertContains('auth:sanctum', $middleware);
        $this->assertContains('permission:bi.payments.create', $middleware);
        $this->assertContains('throttle:60,1', $middleware);
    }

    public function test_v2_server_error_is_logged_with_request_id_without_exposing_body(): void
    {
        Route::get('api/v2/__operational_probe_error', function (): never {
            throw new \RuntimeException('rahasia-tidak-boleh-tampil');
        });

        Log::spy();

        $response = $this->getJson('/api/v2/__operational_probe_error', [
            'X-Request-Id' => 'ops-req-123',
        ]);

        $response->assertStatus(500)
            ->assertHeader('X-Request-Id', 'ops-req-123')
            ->assertJsonPath('success', false)
            ->assertJsonMissing(['message' => 'rahasia-tidak-boleh-tampil']);

        Log::shouldHaveReceived('error')->with(
            'bi.request.server_error',
            Mockery::on(static fn (array $context): bool => $context['request_id'] === 'ops-req-123'
                && $context['path'] === 'api/v2/__operational_probe_error'
                && ! isset($context['body']))
        );
    }
}
