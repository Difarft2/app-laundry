<?php

namespace Tests\Feature\V2;

use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\V2\BiAuditTrail;
use App\Models\V2\CashAccount;
use App\Models\V2\PaymentReconciliation;
use App\Models\V2\Refund;
use App\Models\V2\RefundEvent;
use App\Services\V2\Kpi\KpiSnapshot;
use Tests\V2TestCase;

class RefundTest extends V2TestCase
{
    private CashAccount $refundCashAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
        $this->refundCashAccount = CashAccount::create([
            'kode_akun' => 'TEST-RFD-001',
            'nama_akun' => 'Kas Refund Test',
            'tipe_akun' => 'tunai',
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    public function test_expired_funds_refund_requires_owner_approval_and_respects_attempt_cap(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 100000,
            'amount_received' => 100000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $paymentId = $create->json('data.id_pembayaran');

        $this->setClock('2026-11-29 09:01:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')->assertOk();
        $payment = Pembayaran::findOrFail($paymentId);
        $this->assertSame('kedaluwarsa', $payment->status_pembayaran);

        $requestRefund = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'id_pembayaran' => $paymentId,
            'jenis_refund' => 'expired_funds',
            'nominal' => 100000,
            'metode' => 'tunai',
            'alasan' => 'Dana transfer diterima tetapi attempt kedaluwarsa',
            'evidence_type' => 'mutasi_rekening',
            'evidence_reference' => 'MUTASI-20261129-001',
            'evidence_detail' => 'Mutasi bank menunjukkan dana masuk 100000',
        ]);

        $requestRefund->assertCreated()
            ->assertJsonPath('data.status', 'diajukan')
            ->assertJsonPath('data.jenis_refund', 'expired_funds')
            ->assertJsonPath('data.id_pembayaran', $paymentId)
            ->assertJsonPath('data.nominal', 100000)
            ->assertJsonPath('data.metode', 'tunai')
            ->assertJsonPath('data.evidence_type', 'mutasi_rekening')
            ->assertJsonPath('data.evidence_reference', 'MUTASI-20261129-001');

        $refundId = $requestRefund->json('data.id_refund');
        $refund = Refund::findOrFail($refundId);
        $this->assertSame('diajukan', $refund->status);
        $this->assertSame('expired_funds', $refund->jenis_refund);
        $this->assertMoney(100000, $refund->nominal);
        $this->assertSame('tunai', $refund->metode);
        $this->assertSame($karyawan->id, $refund->requested_by);
        $this->assertSame('MUTASI-20261129-001', $refund->evidence_reference);
        $this->assertNull($refund->verified_amount);
        $this->assertNull($refund->approved_at);
        $this->assertNull($refund->paid_at);

        $this->assertDatabaseHas('refund_events', [
            'id_refund' => $refundId,
            'action' => 'requested',
            'status_selanjutnya' => 'diajukan',
            'actor_id' => $karyawan->id,
        ]);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'refund',
            'entity_id' => $refundId,
            'action' => 'request',
            'actor_id' => $karyawan->id,
        ]);

        $approve = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refundId}/approve", [
            'verified_amount' => 100000,
            'evidence_confirmation' => true,
        ]);
        $approve->assertOk()
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.approved_by', $owner->id)
            ->assertJsonPath('data.verified_by', $owner->id)
            ->assertJsonPath('data.verified_amount', 100000);

        $approved = Refund::findOrFail($refundId);
        $this->assertSame('disetujui', $approved->status);
        $this->assertSame($owner->id, $approved->approved_by);
        $this->assertNotNull($approved->approved_at);
        $this->assertSame($owner->id, $approved->verified_by);
        $this->assertNotNull($approved->verified_at);
        $this->assertMoney(100000, $approved->verified_amount);
        $this->assertStringEndsWith('Z', (string) $approve->json('data.verified_at'));

        $this->assertDatabaseHas('refund_events', [
            'id_refund' => $refundId,
            'action' => 'approved',
            'status_sebelumnya' => 'diajukan',
            'status_selanjutnya' => 'disetujui',
            'actor_id' => $owner->id,
        ]);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'refund',
            'entity_id' => $refundId,
            'action' => 'approve',
            'actor_id' => $owner->id,
        ]);
        $approveAudit = BiAuditTrail::query()
            ->where('entity_type', 'refund')
            ->where('entity_id', $refundId)
            ->where('action', 'approve')
            ->firstOrFail();
        $this->assertSame('MUTASI-20261129-001', $approveAudit->after['evidence_reference']);
        $this->assertMoney(100000, $approveAudit->after['verified_amount']);
        $this->assertSame($owner->id, $approveAudit->after['verified_by']);

        $pay = $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refundId}/pay", [
            'reference_number' => 'REFUND-EXPIRED-001',
            'cash_account_id' => $this->refundCashAccount->id_cash_account,
        ]);
        $pay->assertOk()
            ->assertJsonPath('data.status', 'dibayarkan')
            ->assertJsonPath('data.reference_number', 'REFUND-EXPIRED-001')
            ->assertJsonPath('data.paid_by', $owner->id);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            (string) $pay->json('data.paid_at')
        );
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            (string) $pay->json('data.approved_at')
        );

        $paid = Refund::findOrFail($refundId);
        $this->assertSame('dibayarkan', $paid->status);
        $this->assertSame($owner->id, $paid->paid_by);
        $this->assertNotNull($paid->paid_at);
        $this->assertSame('REFUND-EXPIRED-001', $paid->reference_number);

        $this->assertDatabaseHas('refund_events', [
            'id_refund' => $refundId,
            'action' => 'paid',
            'status_sebelumnya' => 'disetujui',
            'status_selanjutnya' => 'dibayarkan',
            'actor_id' => $owner->id,
        ]);
        $this->assertDatabaseHas('payment_attempt_events', [
            'id_pembayaran' => $paymentId,
            'action' => 'refunded',
        ]);
        $paidEvent = RefundEvent::query()
            ->where('id_refund', $refundId)
            ->where('action', 'paid')
            ->firstOrFail();
        $this->assertSame('REFUND-EXPIRED-001', $paidEvent->metadata['reference_number']);
        $this->assertSame($owner->id, $paidEvent->metadata['paid_by']);
        $this->assertNotNull($paidEvent->metadata['paid_at']);

        $payAudit = BiAuditTrail::query()
            ->where('entity_type', 'refund')
            ->where('entity_id', $refundId)
            ->where('action', 'pay')
            ->firstOrFail();
        $this->assertSame($owner->id, $payAudit->actor_id);
        $this->assertSame('REFUND-EXPIRED-001', $payAudit->after['reference_number']);
        $this->assertNotNull($payAudit->occurred_at);

        $overCap = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'id_pembayaran' => $paymentId,
            'jenis_refund' => 'expired_funds',
            'nominal' => 1,
            'metode' => 'tunai',
            'alasan' => 'Melebihi sisa dana expired attempt',
            'evidence_type' => 'bukti_transfer',
            'evidence_reference' => 'TRF-002',
            'evidence_detail' => 'Transfer kedua melebihi dana terverifikasi',
        ]);
        $overCap->assertStatus(422);
    }

    public function test_pembayaran_refund_is_capped_by_successful_non_void_amount_applied(): void
    {
        $this->setClock('2026-11-29 10:00:00');
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 50000,
            'amount_received' => 50000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $over = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 60000,
            'metode' => 'tunai',
            'alasan' => 'Mencoba refund melebihi pembayaran berhasil',
        ]);
        $over->assertStatus(422);

        $ok = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 30000,
            'metode' => 'tunai',
            'alasan' => 'Refund sebagian yang sah',
        ])->assertCreated();

        $refundId = $ok->json('data.id_refund');
        $this->assertMoney(30000, Refund::findOrFail($refundId)->nominal);

        $overRemaining = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 25000,
            'metode' => 'tunai',
            'alasan' => 'Melebihi sisa cap pembayaran',
        ]);
        $overRemaining->assertStatus(422);

        $remaining = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 20000,
            'metode' => 'tunai',
            'alasan' => 'Sisa cap pembayaran masih cukup',
        ])->assertCreated();

        $this->assertDatabaseHas('refunds', [
            'id_refund' => $remaining->json('data.id_refund'),
            'id_pesanan' => $order->id_pesanan,
            'jenis_refund' => 'pembayaran',
            'status' => 'diajukan',
        ]);
    }

    public function test_paid_refund_uses_paid_at_period_basis_and_f12_may_go_negative(): void
    {
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();

        // Payment received in October; refund paid in November => F-11 is November-based.
        $this->setClock('2026-10-10 09:00:00');
        $order = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], [
            'tanggal_masuk' => '2026-10-10 08:00:00',
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 50000,
            'amount_received' => 50000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $refundInNov = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 50000,
            'metode' => 'tunai',
            'alasan' => 'Refund dibayar di periode November',
        ])->assertCreated()->json('data.id_refund');

        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refundInNov}/approve")->assertOk();
        $this->setClock('2026-11-15 10:00:00');
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refundInNov}/pay", [
            'reference_number' => 'REF-NOV',
            'cash_account_id' => $this->refundCashAccount->id_cash_account,
        ])->assertOk();

        $paidRefund = Refund::findOrFail($refundInNov);
        $this->assertSame('dibayarkan', $paidRefund->status);
        $this->assertSame('2026-11-15', $paidRefund->paid_at->copy()->timezone('Asia/Jakarta')->toDateString());

        // Another refund paid in December should not count in November.
        $this->setClock('2026-10-11 09:00:00');
        $order2 = $this->orderWithLines([['harga' => 30000, 'jumlah' => 1]], [
            'tanggal_masuk' => '2026-10-11 08:00:00',
        ]);
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order2->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 30000,
            'amount_received' => 30000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated();

        $refundDec = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order2->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 10000,
            'metode' => 'tunai',
            'alasan' => 'Refund dibayar di Desember',
        ])->assertCreated()->json('data.id_refund');
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refundDec}/approve")->assertOk();
        $this->setClock('2026-12-05 10:00:00');
        $this->actingAs($owner, 'sanctum')->postJson("/api/v2/refunds/{$refundDec}/pay", [
            'reference_number' => 'REF-DEC',
            'cash_account_id' => $this->refundCashAccount->id_cash_account,
        ])->assertOk();

        $this->setClock('2026-11-30 23:59:59');

        $novF11 = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/kpi/F-11?period=custom&from=2026-11-01&to=2026-11-30&code=F-11');
        $novF11->assertOk();
        $this->assertMoney(50000, $novF11->json('data.metric.value'));

        $decF11 = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/kpi/F-11?period=custom&from=2026-12-01&to=2026-12-31&code=F-11');
        $decF11->assertOk();
        $this->assertMoney(10000, $decF11->json('data.metric.value'));

        $novF12 = $this->actingAs($owner, 'sanctum')->getJson('/api/v2/kpi/F-12?period=custom&from=2026-11-01&to=2026-11-30&code=F-12');
        $novF12->assertOk();
        $this->assertSame('F-12', $novF12->json('data.metric.code'));
        $this->assertLessThan(0, (float) $novF12->json('data.metric.value'), 'F-12 harus boleh negatif ketika refund dibayarkan melebihi pendapatan pada periode yang sama.');
    }

    public function test_expired_funds_refund_without_evidence_is_rejected(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        [$owner, $order, $paymentId] = $this->expiredPayment(30000);
        $karyawan = $this->userWithRole('karyawan');

        $response = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'id_pembayaran' => $paymentId,
            'jenis_refund' => 'expired_funds',
            'nominal' => 30000,
            'metode' => 'tunai',
            'alasan' => 'Dana masuk tetapi attempt kedaluwarsa',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['evidence_type', 'evidence_reference', 'evidence_detail']);
        $this->assertSame(0, Refund::query()->count());
    }

    public function test_owner_verification_is_required_and_caps_expired_funds_refund(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        [$owner, $order, $paymentId] = $this->expiredPayment(50000);
        $karyawan = $this->userWithRole('karyawan');

        $refundId = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'id_pembayaran' => $paymentId,
            'jenis_refund' => 'expired_funds',
            'nominal' => 50000,
            'metode' => 'tunai',
            'alasan' => 'Mutasi dana diterima setelah attempt kedaluwarsa',
            'evidence_type' => 'referensi_transaksi',
            'evidence_reference' => 'TXN-88441',
            'evidence_detail' => 'Referensi bank showing dana masuk 50000',
        ])->assertCreated()->json('data.id_refund');

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$refundId}/approve")
            ->assertStatus(422)
            ->assertJsonValidationErrors('verified_amount');

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$refundId}/approve", ['verified_amount' => 30000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('verified_amount');

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$refundId}/approve", [
                'verified_amount' => 50000,
                'evidence_confirmation' => 'Mutasi cocok dengan bukti transfer',
            ])
            ->assertOk()
            ->assertJsonPath('data.verified_by', $owner->id);

        $refund = Refund::findOrFail($refundId);
        $this->assertSame($owner->id, $refund->verified_by);
        $this->assertNotNull($refund->verified_at);
        $this->assertMoney(50000, $refund->verified_amount);

        $approvedEvent = RefundEvent::query()
            ->where('id_refund', $refundId)
            ->where('action', 'approved')
            ->firstOrFail();
        $this->assertSame($owner->id, $approvedEvent->metadata['verified_by']);
        $this->assertSame('TXN-88441', $approvedEvent->metadata['evidence_reference']);
        $this->assertSame('Mutasi cocok dengan bukti transfer', $approvedEvent->metadata['evidence_confirmation']);

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'id_pembayaran' => $paymentId,
            'jenis_refund' => 'expired_funds',
            'nominal' => 1,
            'metode' => 'tunai',
            'alasan' => 'Mencoba melebihi nominal terverifikasi',
            'evidence_type' => 'mutasi_rekening',
            'evidence_reference' => 'TXN-88442',
            'evidence_detail' => 'Referensi tambahan',
        ])->assertStatus(422);
    }

    public function test_pay_before_owner_verification_is_rejected(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        [$owner, $order, $paymentId] = $this->expiredPayment(25000);

        $refund = Refund::factory()->expiredFunds()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_pembayaran' => $paymentId,
            'status' => 'disetujui',
            'nominal' => 25000,
            'evidence_type' => 'lainnya',
            'evidence_reference' => 'MANUAL-01',
            'evidence_detail' => 'Bukti diterima dari bank',
        ]);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/refunds/{$refund->id_refund}/pay", [
                'reference_number' => 'REF-BELUM-VERIF',
                'cash_account_id' => $this->refundCashAccount->id_cash_account,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('verified_amount');

        $this->assertSame('disetujui', $refund->fresh()->status);
        $this->assertNull($refund->fresh()->paid_at);
    }

    /**
     * @return array{0: \App\Models\User, 1: Pesanan, 2: int}
     */
    private function expiredPayment(float $amount): array
    {
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => $amount, 'jumlah' => 1]]);

        $paymentId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => $amount,
            'amount_received' => $amount,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $this->setClock('2026-11-29 09:01:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')->assertOk();

        return [$owner, $order, (int) $paymentId];
    }
}
