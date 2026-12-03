<?php

namespace App\Services\V2\Order;

use App\Models\Layanan;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\DiscountAllocation;
use App\Services\Order\OrderStatusFlow;
use App\Services\V2\Customer\CustomerService;
use App\Services\V2\Payment\PaymentAttemptService;
use App\Services\V2\Region\RegionService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use App\Services\V2\Shared\DiscountAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * V2 order lifecycle: multi-line orders, auditable status transitions and
 * soft-delete/void semantics. Payment and customer rules are delegated to
 * their own V2 modules; no money math is duplicated here for payments.
 */
final class OrderService
{
    /**
     * Authenticated roles allowed to confirm dropoff and outlet pickups.
     * Owner supervises/corrects, Admin and Karyawan operate the outlet;
     * legacy kasir/outlet roles are not part of the V1/V2 matrix.
     */
    private const OUTLET_ROLES = ['owner', 'admin', 'karyawan'];

    public function __construct(
        private readonly OrderStatusFlow $flow,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly DiscountAllocator $allocator,
        private readonly BiAuditService $audit,
        private readonly RegionService $regions,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Pesanan
    {
        $lines = $data['detail_pesanan'] ?? $data['details'] ?? null;

        if (! is_array($lines) || $lines === []) {
            throw new OrderException('Pesanan V2 harus memiliki minimal satu baris layanan.');
        }

        $this->assertRegionChain($data);

        $lines = array_values($lines);

        $layananIds = collect($lines)
            ->pluck('id_layanan')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $layanans = Layanan::with('waktuLayanan')
            ->whereIn('id_layanan', $layananIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('id_layanan');

        if ($layanans->count() !== count($layananIds)) {
            throw new OrderException('Ada layanan yang tidak aktif atau tidak ditemukan.');
        }

        $lineSubtotals = [];

        foreach ($lines as $index => $line) {
            $layanan = $layanans->get($line['id_layanan'] ?? null);
            $quantity = (float) ($line['jumlah'] ?? 0);

            if (! $layanan || $quantity <= 0) {
                throw new OrderException('Jumlah tiap baris layanan harus lebih dari nol.');
            }

            $lineSubtotals[$index] = $this->numbers->money((float) $layanan->harga * $quantity);
        }

        $subtotal = $this->numbers->money(array_sum($lineSubtotals));
        [$tipeDiskon, $nilaiDiskon, $diskon] = $this->resolveDiscount($data, $subtotal);
        $totalHarga = $this->numbers->money($subtotal - $diskon);

        // Largest-remainder allocations, capped per line and exact in cents.
        $allocations = $this->allocate($lineSubtotals, $diskon);

        $tanggalMasuk = $this->toDatabaseMoment($data['tanggal_masuk'] ?? null);
        $estimasiSelesai = $this->resolveEstimasi(
            $data['estimasi_selesai'] ?? null,
            $tanggalMasuk,
            $lines,
            $layanans
        );

        $customerData = [
            'nama_customer' => $data['nama_customer'] ?? $data['nama_pelanggan'] ?? null,
            'nama_pelanggan' => $data['nama_pelanggan'] ?? null,
            'no_hp' => $data['no_hp'] ?? null,
            'alamat' => $data['alamat'] ?? null,
            'provinsi_code' => $data['provinsi_code'] ?? null,
            'kota_kabupaten_code' => $data['kota_kabupaten_code'] ?? null,
            'kecamatan_code' => $data['kecamatan_code'] ?? null,
        ];

        $paymentData = $this->extractPaymentData($data);
        $fulfillmentType = $data['fulfillment_type'] ?? null;

        $order = DB::transaction(function () use (
            $data,
            $actor,
            $lines,
            $layanans,
            $lineSubtotals,
            $allocations,
            $subtotal,
            $diskon,
            $totalHarga,
            $tipeDiskon,
            $nilaiDiskon,
            $tanggalMasuk,
            $estimasiSelesai,
            $customerData,
            $paymentData,
            $fulfillmentType,
        ) {
            $order = Pesanan::create([
                'id_user' => $actor->id,
                'kode_pesanan' => 'ORD-' . $this->clock->now()->format('Ymd') . '-' . Str::upper(Str::random(8)),
                'nama_pelanggan' => $data['nama_pelanggan'] ?? ($data['nama_customer'] ?? null),
                'no_hp' => $data['no_hp'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'tanggal_masuk' => $tanggalMasuk,
                'estimasi_selesai' => $estimasiSelesai,
                'status_pesanan' => 'menunggu',
                'sub_status' => null,
                'subtotal' => $subtotal,
                'diskon' => $diskon,
                'tipe_diskon' => $tipeDiskon,
                'nilai_diskon' => $nilaiDiskon,
                'total_harga' => $totalHarga,
                'catatan' => $data['catatan'] ?? null,
                'customer_id' => null,
                'provinsi_code' => $data['provinsi_code'] ?? null,
                'kota_kabupaten_code' => $data['kota_kabupaten_code'] ?? null,
                'kecamatan_code' => $data['kecamatan_code'] ?? null,
                'fulfillment_type' => $fulfillmentType,
                'nama_penerima' => $data['nama_penerima'] ?? null,
                'bukti_serah_terima' => $data['bukti_serah_terima'] ?? null,
            ]);

            // Called with the persisted order so an ambiguous mapping review
            // can reference id_pesanan. Ambiguity never auto-merges customers.
            $customer = app(CustomerService::class)
                ->resolveOrCreateForOrder($customerData, $order, $actor);

            if ($customer !== null) {
                $order->update([
                    'customer_id' => $customer->id_customer,
                    'provinsi_code' => $order->provinsi_code ?? $customer->provinsi_code,
                    'kota_kabupaten_code' => $order->kota_kabupaten_code ?? $customer->kota_kabupaten_code,
                    'kecamatan_code' => $order->kecamatan_code ?? $customer->kecamatan_code,
                ]);
            }

            $details = [];

            foreach ($lines as $index => $line) {
                $layanan = $layanans->get($line['id_layanan']);

                $detail = $order->detailPesanan()->create([
                    'id_layanan' => $layanan->id_layanan,
                    'nama_layanan' => $line['nama_layanan'] ?? $layanan->nama_layanan,
                    'harga_satuan' => $layanan->harga,
                    'jumlah' => (float) $line['jumlah'],
                    'satuan' => $line['satuan'] ?? ($layanan->jenis_layanan === 'kiloan' ? 'kg' : 'pcs'),
                    'subtotal' => $lineSubtotals[$index],
                    'catatan' => $line['catatan'] ?? null,
                    'alokasi_diskon' => 0,
                    'netto' => $lineSubtotals[$index],
                ]);

                $details[$index] = $detail;
            }

            foreach ($details as $index => $detail) {
                $allocated = $allocations[$index];
                $lineSubtotal = $lineSubtotals[$index];

                $detail->update([
                    'alokasi_diskon' => $allocated,
                    'netto' => $this->numbers->money($lineSubtotal - $allocated),
                ]);

                DiscountAllocation::create([
                    'id_pesanan' => $order->id_pesanan,
                    'id_detail_pesanan' => $detail->id_detail_pesanan,
                    'nominal' => $allocated,
                ]);
            }

            $allocatedCents = 0;

            foreach ($details as $detail) {
                $allocatedCents += $this->numbers->cents($detail->alokasi_diskon);
            }

            if ($allocatedCents !== $this->numbers->cents($diskon)) {
                throw new OrderException('Total alokasi diskon tidak sama dengan diskon pesanan.');
            }

            $this->recordStatus($order, null, 'menunggu', $actor, 'Pesanan V2 dibuat.');

            $this->audit->record(
                'pesanan',
                $order->id_pesanan,
                'order_created',
                $actor,
                null,
                [],
                [
                    'kode_pesanan' => $order->kode_pesanan,
                    'status_pesanan' => 'menunggu',
                    'customer_id' => $order->customer_id,
                    'subtotal' => $this->numbers->money($order->subtotal),
                    'tipe_diskon' => $order->tipe_diskon,
                    'nilai_diskon' => $this->numbers->money($order->nilai_diskon),
                    'diskon' => $this->numbers->money($order->diskon),
                    'total_harga' => $this->numbers->money($order->total_harga),
                    'discount_allocations' => $allocations,
                ],
            );

            if ($paymentData !== null) {
                app(PaymentAttemptService::class)
                    ->createAttempt($order, $paymentData, $actor);
            }

            return $order;
        });

        $order->load([
            'detailPesanan',
            'discountAllocations',
            'customer',
            'riwayatStatus.user',
            'pembayaran.attemptEvents',
        ]);

        return $order;
    }

    /**
     * Move the order through the V2 main flow. `siap_diambil` is stored as a
     * finishing sub-status; `selesai` is routed through complete() so proof,
     * receiver and actor rules cannot be bypassed.
     *
     * @param  array<string, mixed>  $data
     */
    public function transition(Pesanan $order, string $status, User $actor, array $data = []): Pesanan
    {
        $target = strtolower(trim($status));

        if ($target === 'selesai') {
            return $this->complete($order, $actor, $data);
        }

        return DB::transaction(function () use ($order, $actor, $target, $data) {
            $locked = $this->lockOrder($order);
            $current = $locked->status_pesanan;
            $reason = $this->reason($data);

            if ($target === 'siap_diambil') {
                if ($current !== 'finishing') {
                    throw new OrderException('Sub-status siap_diambil hanya berlaku pada pesanan finishing.');
                }

                if ($locked->sub_status === 'siap_diambil') {
                    throw new OrderException('Pesanan sudah ber-sub-status siap_diambil.');
                }

                $before = $this->snapshot($locked);
                $locked->update(['sub_status' => 'siap_diambil']);
                $this->recordStatus(
                    $locked,
                    $current,
                    $current,
                    $actor,
                    'Sub-status diubah menjadi siap_diambil (status utama tetap finishing).'
                );
                $this->audit->record(
                    'pesanan',
                    $locked->id_pesanan,
                    'order_sub_status',
                    $actor,
                    $reason,
                    $before,
                    $this->snapshot($locked)
                );

                return $locked->refresh();
            }

            if (! $this->flow->canChangeMain($current, $target)) {
                throw new OrderException("Transisi status {$current} ke {$target} tidak diizinkan.");
            }

            $before = $this->snapshot($locked);
            $changes = ['status_pesanan' => $target];

            if ($target === 'finishing' && ($data['sub_status'] ?? null) === 'siap_diambil') {
                $changes['sub_status'] = 'siap_diambil';
            }

            if ($target === 'dibatalkan') {
                $changes['sub_status'] = null;
            }

            $locked->update($changes);

            $keterangan = $reason ?: ($target === 'dibatalkan'
                ? 'Pesanan dibatalkan pada status menunggu.'
                : "Status diubah menjadi {$target}.");

            if (($changes['sub_status'] ?? null) === 'siap_diambil') {
                $keterangan .= ' Sub-status: siap_diambil.';
            }

            $this->recordStatus($locked, $current, $target, $actor, $keterangan);
            $this->audit->record(
                'pesanan',
                $locked->id_pesanan,
                $target === 'dibatalkan' ? 'order_cancelled' : 'order_status_transition',
                $actor,
                $reason,
                $before,
                $this->snapshot($locked)
            );

            return $locked->refresh();
        });
    }

    /**
     * Confirm handover. Couriers confirm deliveries; outlet/cashier staff
     * confirm dropoff and outlet pickups.
     *
     * @param  array<string, mixed>  $data
     */
    public function complete(Pesanan $order, User $actor, array $data): Pesanan
    {
        $bukti = trim((string) ($data['bukti_serah_terima'] ?? $order->bukti_serah_terima ?? ''));
        $penerima = trim((string) ($data['nama_penerima'] ?? $order->nama_penerima ?? $order->nama_pelanggan ?? ''));

        if ($bukti === '') {
            throw new OrderException('Bukti serah terima wajib diisi untuk menyelesaikan pesanan.');
        }

        if ($penerima === '') {
            throw new OrderException('Nama penerima wajib diisi untuk menyelesaikan pesanan.');
        }

        return DB::transaction(function () use ($order, $actor, $data, $bukti, $penerima) {
            $locked = $this->lockOrder($order);

            if ($locked->status_pesanan !== 'finishing') {
                throw new OrderException('Hanya pesanan dengan status finishing yang dapat diselesaikan.');
            }

            // The stored fulfillment type is authoritative; request data is
            // only a fallback for legacy orders without the field populated.
            $fulfillmentType = strtolower(trim((string) ($locked->fulfillment_type ?? $data['fulfillment_type'] ?? 'pickup_outlet')));
            $this->assertCompletionActor($fulfillmentType, $actor);

            $before = $this->snapshot($locked);
            $now = $this->clock->nowForDatabase();
            $reason = $this->reason($data);

            $locked->update([
                'status_pesanan' => 'selesai',
                'sub_status' => null,
                'tanggal_selesai' => $now,
                'completed_at' => $now,
                'completed_by' => $actor->id,
                'bukti_serah_terima' => $bukti,
                'nama_penerima' => $penerima,
            ]);

            $this->recordStatus(
                $locked,
                'finishing',
                'selesai',
                $actor,
                $reason ?: "Selesai. Bukti serah terima: {$bukti}. Penerima: {$penerima}."
            );

            $this->audit->record(
                'pesanan',
                $locked->id_pesanan,
                'order_completed',
                $actor,
                $reason,
                $before,
                $this->snapshot($locked)
            );

            $completed = $locked->refresh();
            app(\App\Services\V2\Finance\RevenueRecognitionService::class)->recognizeForCompletedOrder($completed, $actor);
            app(\App\Services\V2\Finance\CustomerAdvanceService::class)->allocateForCompletedOrder($completed, $actor);

            return $completed;
        });
    }

    /**
     * Void keeps all financial rows and only marks/soft-deletes the order.
     */
    public function void(Pesanan $order, User $actor, string $reason): Pesanan
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new OrderException('Alasan void wajib diisi.');
        }

        return DB::transaction(function () use ($order, $actor, $reason) {
            $locked = $this->lockOrder($order);

            if ($locked->void_at !== null || $locked->trashed()) {
                throw new OrderException('Pesanan ini sudah di-void.');
            }

            $before = $this->snapshot($locked);
            $now = $this->clock->nowForDatabase();

            $locked->update([
                'void_at' => $now,
                'void_by' => $actor->id,
                'void_reason' => $reason,
            ]);

            $locked->delete();

            $this->audit->record(
                'pesanan',
                $locked->id_pesanan,
                'order_voided',
                $actor,
                $reason,
                $before,
                $this->snapshot($locked)
            );

            app(\App\Services\V2\Finance\RevenueRecognitionService::class)->voidForOrder($locked, $actor, $reason);

            return $locked;
        });
    }

    /**
     * @param  array<int|string, float>  $lineSubtotals
     * @return array<int|string, float>
     */
    private function allocate(array $lineSubtotals, float $discount): array
    {
        $raw = $this->allocator->allocate(
            $this->numbers->money(array_sum($lineSubtotals)),
            $discount,
            $lineSubtotals
        );

        $targetCents = $this->numbers->cents($discount);
        $keys = array_keys($lineSubtotals);
        $allocated = [];
        $used = 0;

        foreach ($keys as $key) {
            $cents = max(0, min(
                $this->numbers->cents($lineSubtotals[$key]),
                $this->numbers->cents($raw[$key] ?? 0)
            ));
            $allocated[$key] = $cents;
            $used += $cents;
        }

        // Deterministic cent-level correction: give back/remove from the last
        // lines first so the signed sum stays exactly equal to the discount.
        if ($used < $targetCents) {
            do {
                $progress = false;

                foreach (array_reverse($keys) as $key) {
                    if ($used >= $targetCents) {
                        break;
                    }

                    if ($allocated[$key] < $this->numbers->cents($lineSubtotals[$key])) {
                        $allocated[$key]++;
                        $used++;
                        $progress = true;
                    }
                }
            } while ($progress && $used < $targetCents);
        }

        if ($used > $targetCents) {
            do {
                $progress = false;

                foreach (array_reverse($keys) as $key) {
                    if ($used <= $targetCents) {
                        break;
                    }

                    if ($allocated[$key] > 0) {
                        $allocated[$key]--;
                        $used--;
                        $progress = true;
                    }
                }
            } while ($progress && $used > $targetCents);
        }

        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $this->numbers->fromCents($allocated[$key]);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: float, 2: float}  type, raw value, final discount
     */
    private function resolveDiscount(array $data, float $subtotal): array
    {
        $tipe = $data['tipe_diskon'] ?? null;
        $nilai = $data['nilai_diskon'] ?? $data['diskon'] ?? 0;

        if ($tipe === null && $this->numbers->cents($nilai) > 0) {
            $tipe = 'nominal';
        }

        if ($tipe !== null && ! in_array($tipe, ['persen', 'nominal'], true)) {
            throw new OrderException('tipe_diskon harus persen atau nominal.');
        }

        $nilai = $this->numbers->money($nilai);

        if ($nilai < 0) {
            throw new OrderException('Nilai diskon tidak boleh negatif.');
        }

        $diskon = $tipe === 'persen'
            ? $this->numbers->money($subtotal * $nilai / 100)
            : $nilai;

        if ($tipe === 'persen' && $nilai > 100) {
            throw new OrderException('Diskon persen tidak boleh lebih dari 100.');
        }

        if ($tipe === 'nominal' && $nilai > $subtotal) {
            throw new OrderException('Diskon nominal tidak boleh melebihi subtotal pesanan.');
        }

        $diskon = $this->numbers->money(min($diskon, $subtotal));

        return [$tipe, $nilai, $diskon];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractPaymentData(array $data): ?array
    {
        foreach (['pembayaran', 'payment'] as $key) {
            if (isset($data[$key]) && is_array($data[$key]) && $data[$key] !== []) {
                return $data[$key];
            }
        }

        // `catatan` at order level belongs to the order, not the payment attempt.
        $keys = [
            'id_metode_pembayaran',
            'jumlah_bayar',
            'amount_received',
            'jenis_pembayaran',
            'idempotency_key',
            'parent_attempt_id',
        ];

        $legacy = array_intersect_key($data, array_flip($keys));

        if (($data['cara_bayar'] ?? null) === 'now' || $legacy !== []) {
            return $legacy === [] ? null : $legacy;
        }

        return null;
    }

    private function lockOrder(Pesanan $order): Pesanan
    {
        /** @var Pesanan $locked */
        $locked = Pesanan::withTrashed()
            ->whereKey($order->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($locked->trashed() || $locked->void_at !== null) {
            throw new OrderException('Pesanan yang sudah di-void tidak dapat diubah.');
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function reason(array $data): ?string
    {
        foreach (['keterangan', 'reason', 'alasan'] as $key) {
            if (isset($data[$key]) && trim((string) $data[$key]) !== '') {
                return trim((string) $data[$key]);
            }
        }

        return null;
    }

    private function recordStatus(
        Pesanan $order,
        ?string $from,
        string $to,
        User $actor,
        string $keterangan,
    ): void {
        $order->riwayatStatus()->create([
            'id_user' => $actor->id,
            'status_sebelumnya' => $from,
            'status_selanjutnya' => $to,
            'keterangan' => $keterangan,
            'tanggal_perubahan' => $this->clock->nowForDatabase(),
        ]);
    }

    private function assertCompletionActor(string $fulfillmentType, User $actor): void
    {
        if ($fulfillmentType === 'delivery') {
            if (! $actor->hasRole('kurir')) {
                throw new OrderException('Konfirmasi pengantaran hanya dapat dilakukan oleh kurir.', 403);
            }

            return;
        }

        if (! in_array($fulfillmentType, ['dropoff', 'pickup_outlet'], true)) {
            throw new OrderException('Jenis pemenuhan pesanan tidak dikenali.');
        }

        foreach (self::OUTLET_ROLES as $role) {
            if ($actor->hasRole($role)) {
                return;
            }
        }

        throw new OrderException('Konfirmasi dropoff/pengambilan di outlet hanya dapat dilakukan oleh petugas outlet atau kasir.', 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Pesanan $order): array
    {
        return [
            'status_pesanan' => $order->status_pesanan,
            'sub_status' => $order->sub_status,
            'tanggal_selesai' => $order->tanggal_selesai?->toDateTimeString(),
            'completed_at' => $order->completed_at?->toDateTimeString(),
            'completed_by' => $order->completed_by,
            'bukti_serah_terima' => $order->bukti_serah_terima,
            'nama_penerima' => $order->nama_penerima,
            'void_at' => $order->void_at?->toDateTimeString(),
            'void_by' => $order->void_by,
            'void_reason' => $order->void_reason,
            'deleted_at' => $order->deleted_at?->toDateTimeString(),
            'total_harga' => $this->numbers->money($order->total_harga),
        ];
    }

    private function toDatabaseMoment(mixed $value): string
    {
        if ($value === null || $value === '') {
            return $this->clock->nowForDatabase();
        }

        return $this->clock->toDatabase(
            CarbonImmutable::parse((string) $value, BiClock::TIMEZONE)
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  \Illuminate\Support\Collection<int|string, Layanan>  $layanans
     */
    private function resolveEstimasi(
        mixed $value,
        string $tanggalMasuk,
        array $lines,
        $layanans,
    ): ?string {
        if ($value !== null && $value !== '') {
            return $this->toDatabaseMoment($value);
        }

        $hours = collect($lines)
            ->map(function (array $line) use ($layanans) {
                $waktu = $layanans->get($line['id_layanan'] ?? null)?->waktuLayanan;

                if (! $waktu) {
                    return null;
                }

                $max = (int) ($waktu->estimasi_max_jam ?? 0);
                $min = (int) ($waktu->estimasi_min_jam ?? 0);

                return $max > 0 ? $max : ($min > 0 ? $min : null);
            })
            ->filter(fn ($hour) => $hour !== null && $hour > 0)
            ->max();

        if (! $hours) {
            return null;
        }

        $masuk = CarbonImmutable::parse($tanggalMasuk, (string) config('app.timezone'));

        return $this->clock->toDatabase($masuk->addHours((int) $hours));
    }

    /**
     * Region codes on an order must reference the same active chain used by
     * customer master data. Validation runs even when an existing customer is
     * reused, so an invalid order payload can never bypass the master.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertRegionChain(array $data): void
    {
        $provinsi = $this->regionCode($data['provinsi_code'] ?? null);
        $kota = $this->regionCode($data['kota_kabupaten_code'] ?? null);
        $kecamatan = $this->regionCode($data['kecamatan_code'] ?? null);

        if ($provinsi === null && $kota === null && $kecamatan === null) {
            return;
        }

        if (! $this->regions->validateChain($provinsi, $kota, $kecamatan)) {
            throw ValidationException::withMessages([
                'region' => 'Rantai provinsi, kota/kabupaten, dan kecamatan harus sesuai master wilayah aktif.',
            ]);
        }
    }

    private function regionCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
