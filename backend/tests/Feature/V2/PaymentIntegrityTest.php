<?php

namespace Tests\Feature\V2;

use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\V2\BiAuditTrail;
use App\Models\V2\PaymentAttemptEvent;
use App\Models\V2\PaymentReconciliation;
use App\Services\V2\Payment\PaymentAttemptService;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\V2TestCase;

class PaymentIntegrityTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
    }

    public function test_cash_payment_with_change_records_applied_change_and_audit(): void
    {
        $this->setClock('2026-11-29 09:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([
            ['harga' => 25000, 'jumlah' => 2],
        ]);

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 50000,
            'amount_received' => 60000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
            'catatan' => 'Bayar tunai dengan kembalian',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_pembayaran', 'berhasil')
            ->assertJsonPath('data.kode_metode', 'tunai')
            ->assertJsonPath('data.change_amount', 10000);

        $paymentId = $response->json('data.id_pembayaran');
        $payment = Pembayaran::findOrFail($paymentId);

        $this->assertMoney(50000, $payment->amount_applied);
        $this->assertMoney(60000, $payment->amount_received);
        $this->assertMoney(10000, $payment->change_amount);
        $this->assertMoney(50000, $payment->jumlah_bayar);
        $this->assertSame('berhasil', $payment->status_pembayaran);
        $this->assertNull($payment->expires_at);
        $this->assertSame((int) $order->id_pesanan, (int) $payment->id_pesanan);
        $this->assertSame($owner->id, $payment->id_user);
        $this->assertNotNull($payment->id_percobaan);

        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $paymentId,
            'action' => 'created',
            'status_selanjutnya' => 'berhasil',
            'actor_id' => $owner->id,
        ]);

        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'pembayaran',
            'entity_id' => $paymentId,
            'action' => 'create_attempt',
            'actor_id' => $owner->id,
        ]);

        $this->assertDatabaseHas('payment_reconciliations', [
            'id_pesanan' => $order->id_pesanan,
            'total_harga' => 50000.00,
            'total_applied' => 50000.00,
            'piutang' => 0.00,
            'status' => 'seimbang',
        ]);
    }

    public function test_transfer_payment_is_pending_then_verified_with_audit_trail(): void
    {
        $this->setClock('2026-11-29 10:00:00');
        $owner = $this->userWithRole('owner');
        $admin = $this->userWithRole('admin');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 75000, 'jumlah' => 1]]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 75000,
            'amount_received' => 75000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.status_pembayaran', 'menunggu')
            ->assertJsonPath('data.kode_metode', 'transfer_bank')
            ->assertJsonPath('data.amount_applied', 75000);

        $paymentId = $create->json('data.id_pembayaran');
        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertNotNull($payment->expires_at);
        $this->assertSame('2026-11-29 11:00:00', $payment->expires_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));

        $reconPending = PaymentReconciliation::where('id_pesanan', $order->id_pesanan)->firstOrFail();
        $this->assertMoney(0, $reconPending->total_applied);
        $this->assertMoney(75000, $reconPending->piutang);

        $verify = $this->actingAs($admin, 'sanctum')->postJson("/api/v2/payments/{$paymentId}/verify", [
            'catatan' => 'Bukti mutasi cocok',
        ]);

        $verify->assertOk()
            ->assertJsonPath('data.status_pembayaran', 'berhasil')
            ->assertJsonPath('data.verified_by', $admin->id);

        $verified = Pembayaran::findOrFail($paymentId);
        $this->assertSame('berhasil', $verified->status_pembayaran);
        $this->assertNotNull($verified->verified_at);
        $this->assertSame($admin->id, $verified->verified_by);
        $this->assertMoney(75000, $verified->amount_applied);

        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $paymentId,
            'action' => 'verified',
            'status_sebelumnya' => 'menunggu',
            'status_selanjutnya' => 'berhasil',
            'actor_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'pembayaran',
            'entity_id' => $paymentId,
            'action' => 'verify',
            'actor_id' => $admin->id,
        ]);

        $recon = PaymentReconciliation::where('id_pesanan', $order->id_pesanan)->firstOrFail();
        $this->assertMoney(75000, $recon->total_applied);
        $this->assertMoney(0, $recon->piutang);
        $this->assertSame('seimbang', $recon->status);
    }

    public function test_non_cash_payment_can_be_rejected_with_reason_and_audit(): void
    {
        $this->setClock('2026-11-29 10:30:00');
        $owner = $this->userWithRole('owner');
        $qris = MetodePembayaran::where('kode', 'qris')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 40000, 'jumlah' => 1]]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $qris->id_metode_pembayaran,
            'jumlah_bayar' => 40000,
            'amount_received' => 40000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $paymentId = $create->json('data.id_pembayaran');

        $reject = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/payments/{$paymentId}/reject", [
            'reason' => 'Bukti QRIS tidak valid',
        ]);

        $reject->assertOk()
            ->assertJsonPath('data.status_pembayaran', 'dibatalkan')
            ->assertJsonPath('data.rejected_by', $owner->id)
            ->assertJsonPath('data.rejection_reason', 'Bukti QRIS tidak valid');

        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertSame('dibatalkan', $payment->status_pembayaran);
        $this->assertSame($owner->id, $payment->rejected_by);
        $this->assertSame('Bukti QRIS tidak valid', $payment->rejection_reason);
        $this->assertNotNull($payment->rejected_at);

        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $paymentId,
            'action' => 'rejected',
            'status_sebelumnya' => 'menunggu',
            'status_selanjutnya' => 'dibatalkan',
            'actor_id' => $owner->id,
            'reason' => 'Bukti QRIS tidak valid',
        ]);

        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'pembayaran',
            'entity_id' => $paymentId,
            'action' => 'reject',
            'actor_id' => $owner->id,
        ]);
    }

    public function test_non_cash_attempt_expires_after_one_hour_and_does_not_auto_cancel_order(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 30000, 'jumlah' => 1]], [
            'status_pesanan' => 'menunggu',
        ]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 30000,
            'amount_received' => 30000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $paymentId = $create->json('data.id_pembayaran');
        $this->assertSame('2026-11-29 09:00:00', Pembayaran::findOrFail($paymentId)->expires_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));

        $this->setClock('2026-11-29 09:00:01');

        $expire = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due');
        $expire->assertOk()->assertJsonPath('data.expired_count', 1);

        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertSame('kedaluwarsa', $payment->status_pembayaran);
        $this->assertNotNull($payment->expired_at);
        $this->assertSame($owner->id, $payment->expired_by);

        $order->refresh();
        $this->assertSame('menunggu', $order->status_pesanan);
        $this->assertNull($order->void_at);
        $this->assertNotSame('dibatalkan', $order->status_pesanan);

        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $paymentId,
            'action' => 'expired',
            'status_sebelumnya' => 'menunggu',
            'status_selanjutnya' => 'kedaluwarsa',
        ]);

        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'pembayaran',
            'entity_id' => $paymentId,
            'action' => 'expire',
        ]);
    }

    public function test_normal_verification_of_expired_attempt_is_rejected_and_marks_expired(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 45000, 'jumlah' => 1]]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 45000,
            'amount_received' => 45000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $paymentId = $create->json('data.id_pembayaran');

        $this->setClock('2026-11-29 09:05:00');

        $verify = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/payments/{$paymentId}/verify", [
            'catatan' => 'Coba verifikasi terlambat',
        ]);

        $verify->assertStatus(409);

        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertSame('kedaluwarsa', $payment->status_pembayaran);
        $this->assertNull($payment->verified_at);
        $this->assertNotNull($payment->expired_at);
        $this->assertSame($owner->id, $payment->expired_by);

        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $paymentId,
            'action' => 'expired',
        ]);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'pembayaran',
            'entity_id' => $paymentId,
            'action' => 'expire',
            'actor_id' => $owner->id,
        ]);

        $recon = PaymentReconciliation::where('id_pesanan', $order->id_pesanan)->firstOrFail();
        $this->assertMoney(0, $recon->total_applied);
        $this->assertMoney(45000, $recon->piutang);
    }

    public function test_owner_can_reopen_expired_attempt_with_audit_and_new_window(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $qris = MetodePembayaran::where('kode', 'qris')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 55000, 'jumlah' => 1]]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $qris->id_metode_pembayaran,
            'jumlah_bayar' => 55000,
            'amount_received' => 55000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();
        $paymentId = $create->json('data.id_pembayaran');

        $this->setClock('2026-11-29 09:01:00');
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/payments/{$paymentId}/expire")->assertOk();

        $this->setClock('2026-11-29 09:10:00');
        $reopen = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/payments/{$paymentId}/reopen", [
            'reason' => 'Pelanggan mengirim bukti terlambat namun dana valid',
        ]);

        $reopen->assertOk()
            ->assertJsonPath('data.status_pembayaran', 'menunggu')
            ->assertJsonPath('data.reopened_by', $owner->id)
            ->assertJsonPath('data.reopen_count', 1);

        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertSame('menunggu', $payment->status_pembayaran);
        $this->assertSame($owner->id, $payment->reopened_by);
        $this->assertSame('Pelanggan mengirim bukti terlambat namun dana valid', $payment->reopen_reason);
        $this->assertNotNull($payment->reopened_at);
        $this->assertSame(1, (int) $payment->reopen_count);
        $this->assertSame('2026-11-29 10:10:00', $payment->expires_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));

        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $paymentId,
            'action' => 'reopened',
            'status_sebelumnya' => 'kedaluwarsa',
            'status_selanjutnya' => 'menunggu',
            'actor_id' => $owner->id,
        ]);

        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'pembayaran',
            'entity_id' => $paymentId,
            'action' => 'reopen',
            'actor_id' => $owner->id,
        ]);
    }

    public function test_cash_payment_has_no_expiry_window(): void
    {
        $this->setClock('2026-11-29 11:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 20000, 'jumlah' => 1]]);

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 20000,
            'amount_received' => 20000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $payment = Pembayaran::findOrFail($response->json('data.id_pembayaran'));
        $this->assertSame('tunai', $payment->kode_metode);
        $this->assertSame('berhasil', $payment->status_pembayaran);
        $this->assertNull($payment->expires_at);
        $this->assertNull($payment->expired_at);
    }

    public function test_retry_creates_new_attempt_on_same_order_and_keeps_history(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $qris = MetodePembayaran::where('kode', 'qris')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 60000, 'jumlah' => 1]]);

        $first = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 60000,
            'amount_received' => 60000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $firstId = $first->json('data.id_pembayaran');

        $this->setClock('2026-11-29 09:01:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')->assertOk();

        $this->setClock('2026-11-29 09:05:00');
        $retry = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/payments/{$firstId}/retry", [
            'id_metode_pembayaran' => $qris->id_metode_pembayaran,
            'jumlah_bayar' => 60000,
            'amount_received' => 60000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ]);

        $retry->assertCreated()
            ->assertJsonPath('data.status_pembayaran', 'menunggu')
            ->assertJsonPath('data.kode_metode', 'qris')
            ->assertJsonPath('data.parent_attempt_id', $firstId)
            ->assertJsonPath('data.attempt_no', 2)
            ->assertJsonPath('data.is_latest_attempt', true);

        $secondId = $retry->json('data.id_pembayaran');
        $this->assertNotSame($firstId, $secondId);

        $firstPayment = Pembayaran::findOrFail($firstId);
        $secondPayment = Pembayaran::findOrFail($secondId);

        $this->assertSame('kedaluwarsa', $firstPayment->status_pembayaran);
        $this->assertFalse((bool) $firstPayment->is_latest_attempt);
        $this->assertTrue((bool) $secondPayment->is_latest_attempt);
        $this->assertSame((int) $order->id_pesanan, (int) $secondPayment->id_pesanan);
        $this->assertSame($firstId, (int) $secondPayment->parent_attempt_id);
        $this->assertSame('2026-11-29 10:05:00', $secondPayment->expires_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));

        $this->assertSame(2, Pembayaran::withTrashed()->where('id_pesanan', $order->id_pesanan)->count());

        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $secondId,
            'action' => 'retried',
            'actor_id' => $owner->id,
        ]);

        $history = $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v2/payments/attempts/{$order->id_pesanan}")
            ->assertOk();

        $history->assertJsonPath('data.id_pesanan', $order->id_pesanan);
        $this->assertCount(2, $history->json('data.attempts'));
    }

    public function test_two_successful_attempts_do_not_double_count_receivable(): void
    {
        $this->setClock('2026-11-29 12:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);

        $dp = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 40000,
            'amount_received' => 40000,
            'jenis_pembayaran' => 'dp',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $pelunasan = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 60000,
            'amount_received' => 60000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $this->assertNotSame($dp->json('data.id_pembayaran'), $pelunasan->json('data.id_pembayaran'));

        $successful = Pembayaran::where('id_pesanan', $order->id_pesanan)
            ->where('status_pembayaran', 'berhasil')
            ->get();
        $this->assertCount(2, $successful);
        $this->assertMoney(100000, $successful->sum('amount_applied'));

        $recon = PaymentReconciliation::where('id_pesanan', $order->id_pesanan)->firstOrFail();
        $this->assertMoney(100000, $recon->total_harga);
        $this->assertMoney(100000, $recon->total_applied);
        $this->assertMoney(0, $recon->piutang);
        $this->assertSame('seimbang', $recon->status);

        $third = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 10000,
            'amount_received' => 10000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ]);

        $third->assertStatus(422);
        $this->assertSame(2, Pembayaran::where('id_pesanan', $order->id_pesanan)->where('status_pembayaran', 'berhasil')->count());
    }

    public function test_expired_attempt_does_not_reduce_receivable(): void
    {
        $this->setClock('2026-11-29 13:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 80000, 'jumlah' => 1]]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 80000,
            'amount_received' => 80000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $paymentId = $create->json('data.id_pembayaran');

        $reconBeforeExpiry = PaymentReconciliation::where('id_pesanan', $order->id_pesanan)->firstOrFail();
        $this->assertMoney(0, $reconBeforeExpiry->total_applied);
        $this->assertMoney(80000, $reconBeforeExpiry->piutang);

        $this->setClock('2026-11-29 14:01:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')->assertOk();

        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertSame('kedaluwarsa', $payment->status_pembayaran);

        $recon = PaymentReconciliation::where('id_pesanan', $order->id_pesanan)->firstOrFail();
        $this->assertMoney(80000, $recon->total_harga);
        $this->assertMoney(0, $recon->total_applied);
        $this->assertMoney(80000, $recon->piutang);
        $this->assertSame('kurang', $recon->status);
    }

    public function test_idempotency_same_key_same_payload_returns_same_attempt_different_payload_conflicts(): void
    {
        $this->setClock('2026-11-29 15:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]]);
        $key = $this->uuid();

        $payload = [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 50000,
            'amount_received' => 50000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $key,
            'catatan' => 'Pembayaran pertama',
        ];

        $first = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', $payload)
            ->assertCreated();
        $firstId = $first->json('data.id_pembayaran');

        $second = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', $payload)
            ->assertOk();
        $this->assertSame($firstId, $second->json('data.id_pembayaran'));

        $this->assertSame(1, Pembayaran::where('id_pesanan', $order->id_pesanan)->count());
        $this->assertSame(1, BiAuditTrail::where('entity_type', 'pembayaran')
            ->where('entity_id', $firstId)
            ->where('action', 'create_attempt')
            ->count());

        $differentPayload = $payload;
        $differentPayload['jumlah_bayar'] = 40000;
        $differentPayload['amount_received'] = 40000;

        $conflict = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', $differentPayload);
        $conflict->assertStatus(409);

        $this->assertSame(1, Pembayaran::where('id_pesanan', $order->id_pesanan)->count());
        $this->assertMoney(50000, Pembayaran::findOrFail($firstId)->amount_applied);
    }

    public function test_over_allocation_is_prevented_and_cash_change_is_capped_to_outstanding(): void
    {
        $this->setClock('2026-11-29 16:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 70000, 'jumlah' => 1]]);

        $cashPayment = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 70000,
            'amount_received' => 100000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $cashPayment->assertJsonPath('data.status_pembayaran', 'berhasil');
        $payment = Pembayaran::findOrFail($cashPayment->json('data.id_pembayaran'));
        $this->assertMoney(70000, $payment->amount_applied);
        $this->assertMoney(100000, $payment->amount_received);
        $this->assertMoney(30000, $payment->change_amount);

        $order2 = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]]);
        $nonCashOver = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order2->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 60000,
            'amount_received' => 60000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ]);

        $nonCashOver->assertStatus(422);
        $this->assertSame(0, Pembayaran::where('id_pesanan', $order2->id_pesanan)->count());
    }

    public function test_client_cannot_supply_change_amount_or_parent_attempt_id_on_generic_endpoint(): void
    {
        $this->setClock('2026-11-29 17:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 20000, 'jumlah' => 1]]);

        $payload = [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 20000,
            'amount_received' => 25000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ];

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v2/payments', $payload + ['change_amount' => 9999])
            ->assertStatus(422)
            ->assertJsonValidationErrors('change_amount');

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v2/payments', $payload + ['parent_attempt_id' => 1])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_attempt_id');

        $this->assertSame(0, Pembayaran::where('id_pesanan', $order->id_pesanan)->count());
    }

    public function test_retry_rejects_ineligible_parents_and_uses_server_supplied_parent(): void
    {
        $this->setClock('2026-11-29 18:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $qris = MetodePembayaran::where('kode', 'qris')->firstOrFail();

        $successfulOrder = $this->orderWithLines([['harga' => 60000, 'jumlah' => 1]]);
        $successfulId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $successfulOrder->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 60000,
            'amount_received' => 60000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $retryPayload = [
            'id_metode_pembayaran' => $qris->id_metode_pembayaran,
            'jumlah_bayar' => 10000,
            'amount_received' => 10000,
            'jenis_pembayaran' => 'angsuran',
            'idempotency_key' => $this->uuid(),
        ];

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$successfulId}/retry", $retryPayload)
            ->assertStatus(409);

        $pendingOrder = $this->orderWithLines([['harga' => 30000, 'jumlah' => 1]]);
        $pendingId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $pendingOrder->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 30000,
            'amount_received' => 30000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$pendingId}/retry", $retryPayload)
            ->assertStatus(409);

        $order = $this->orderWithLines([['harga' => 40000, 'jumlah' => 1]]);
        $expiredId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 40000,
            'amount_received' => 40000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $this->setClock('2026-11-29 19:01:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')->assertOk();

        $retry = $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$expiredId}/retry", $retryPayload + [
                'parent_attempt_id' => $successfulId,
            ])
            ->assertCreated()
            ->assertJsonPath('data.parent_attempt_id', $expiredId);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$expiredId}/retry", $retryPayload)
            ->assertOk()
            ->assertJsonPath('data.id_pembayaran', $retry->json('data.id_pembayaran'));

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$expiredId}/retry", array_merge($retryPayload, [
                'idempotency_key' => $this->uuid(),
            ]))
            ->assertStatus(409);

        $this->assertSame(1, Pembayaran::where('parent_attempt_id', $expiredId)->count());
        $this->assertNotSame($successfulId, (int) $retry->json('data.parent_attempt_id'));

        try {
            app(PaymentAttemptService::class)->createAttempt(
                $pendingOrder,
                array_merge($retryPayload, [
                    'id_pesanan' => $pendingOrder->id_pesanan,
                    'idempotency_key' => $this->uuid(),
                ]),
                $owner,
                Pembayaran::findOrFail($expiredId)
            );
            $this->fail('Percobaan induk dari pesanan lain tidak boleh dipakai.');
        } catch (ConflictHttpException $exception) {
            $this->assertStringContainsString('pesanan yang sama', $exception->getMessage());
        }
    }

    public function test_retry_idempotency_is_scoped_to_the_internal_parent(): void
    {
        $this->setClock('2026-11-29 20:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $qris = MetodePembayaran::where('kode', 'qris')->firstOrFail();

        $firstOrder = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]]);
        $firstId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $firstOrder->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 50000,
            'amount_received' => 50000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $secondOrder = $this->orderWithLines([['harga' => 20000, 'jumlah' => 1]]);
        $secondId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $secondOrder->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 20000,
            'amount_received' => 20000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $this->setClock('2026-11-29 21:01:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')->assertOk();

        $key = $this->uuid();
        $payload = [
            'id_metode_pembayaran' => $qris->id_metode_pembayaran,
            'jumlah_bayar' => 10000,
            'amount_received' => 10000,
            'jenis_pembayaran' => 'angsuran',
            'idempotency_key' => $key,
        ];

        $firstRetry = $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$firstId}/retry", $payload)
            ->assertCreated()
            ->json('data.id_pembayaran');

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$firstId}/retry", $payload)
            ->assertOk()
            ->assertJsonPath('data.id_pembayaran', $firstRetry);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$secondId}/retry", $payload)
            ->assertStatus(409);

        $this->assertSame(1, Pembayaran::where('parent_attempt_id', $firstId)->count());
        $this->assertSame(0, Pembayaran::where('parent_attempt_id', $secondId)->count());
        $this->assertCount(3, Pembayaran::withTrashed()->get());
    }

    public function test_expires_at_is_explicit_utc_iso8601_and_expiry_boundary_is_honoured(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 30000, 'jumlah' => 1]]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 30000,
            'amount_received' => 30000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $expiresAt = $create->json('data.expires_at');
        $this->assertSame('2026-11-29T02:00:00Z', $expiresAt);
        $parsed = CarbonImmutable::parse($expiresAt);
        $this->assertSame('+00:00', $parsed->format('P'));
        $this->assertSame('2026-11-29 02:00:00', $parsed->toDateTimeString());

        $this->setClock('2026-11-29 08:59:59');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')
            ->assertOk()
            ->assertJsonPath('data.expired_count', 0);

        $this->setClock('2026-11-29 09:00:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')
            ->assertOk()
            ->assertJsonPath('data.expired_count', 1);

        $history = $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v2/payments/attempts/{$order->id_pesanan}")
            ->assertOk();

        $history->assertJsonPath('data.attempts.0.status_pembayaran', 'kedaluwarsa')
            ->assertJsonPath('data.attempts.0.expires_at', '2026-11-29T02:00:00Z')
            ->assertJsonPath('data.attempts.0.expired_at', '2026-11-29T02:00:00Z');

        $paymentId = $create->json('data.id_pembayaran');
        $this->setClock('2026-11-29 09:10:00');
        $reopen = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/payments/{$paymentId}/reopen", [
            'reason' => 'Bukti diterima setelah batas waktu',
        ])->assertOk();

        $reopen->assertJsonPath('data.expires_at', '2026-11-29T03:10:00Z')
            ->assertJsonPath('data.reopened_at', '2026-11-29T02:10:00Z');
        $this->assertSame(
            '2026-11-29T03:10:00Z',
            CarbonImmutable::parse((string) $reopen->json('data.expires_at'))->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z')
        );
    }
}
