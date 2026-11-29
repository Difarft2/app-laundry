<?php

namespace App\Services\V2\Customer;

use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\Customer;
use App\Models\V2\CustomerMappingReview;
use App\Services\V2\Region\RegionService;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CustomerService
{
    public function __construct(
        private readonly BiClock $clock,
        private readonly BiAuditService $audit,
        private readonly BiAccessService $access,
        private readonly RegionService $regions,
    ) {
    }

    /**
     * Resolve a customer for the orders.create flow.
     *
     * Phone matching is exact. A single active, non-void customer with the same
     * phone and a compatible name is reused. Any ambiguity or conflict opens a
     * review and leaves the order without customer_id; candidates are never
     * merged automatically.
     */
    public function resolveOrCreateForOrder(array $data, ?Pesanan $order, User $actor): ?Customer
    {
        $phone = $this->extractPhone($data);
        $name = $this->extractName($data);

        $active = Customer::query()
            ->where('no_hp', $phone)
            ->where('status_validasi', 'aktif')
            ->whereNull('void_at')
            ->get();

        if ($active->count() > 1) {
            $this->openReview(
                $phone,
                $name,
                $order,
                null,
                'Ditemukan beberapa pelanggan aktif dengan nomor telepon yang sama; data ambigu tidak digabung otomatis.',
                $actor,
                $active->pluck('id_customer')->map(fn ($id) => (int) $id)->all(),
            );

            return null;
        }

        if ($active->isNotEmpty()) {
            /** @var Customer $customer */
            $customer = $active->first();

            if (! $this->namesMatch($customer->nama_customer, $name)) {
                $this->openReview(
                    $phone,
                    $name,
                    $order,
                    (int) $customer->id_customer,
                    'Nama pada transaksi berbeda dengan pelanggan aktif yang cocok berdasarkan nomor telepon.',
                    $actor,
                    [(int) $customer->id_customer],
                );

                return null;
            }

            return $customer;
        }

        // A soft-deleted or void customer with the same phone is ambiguous.
        // It must be reviewed, never silently reused or merged.
        $existing = Customer::withTrashed()->where('no_hp', $phone)->first();

        if ($existing !== null) {
            $this->openReview(
                $phone,
                $name,
                $order,
                (int) $existing->id_customer,
                'Nomor telepon sudah digunakan oleh pelanggan nonverbal atau terhapus; diperlukan tinjauan.',
                $actor,
                [(int) $existing->id_customer],
            );

            return null;
        }

        return DB::transaction(fn (): Customer => $this->createCustomerRecord($data, $name, $phone, 'v2', $actor));
    }

    /**
     * Create a master customer from the customer endpoint.
     */
    public function create(array $data, User $actor): Customer
    {
        $this->access->allow($actor, 'bi.customers.manage');

        $phone = $this->extractPhone($data);
        $name = $this->extractName($data);

        $existingIds = Customer::withTrashed()
            ->where('no_hp', $phone)
            ->pluck('id_customer')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($existingIds !== []) {
            $this->openReview(
                $phone,
                $name,
                null,
                null,
                'Nomor telepon sudah terdaftar; kandidat pelanggan dikirim untuk ditinjau.',
                $actor,
                $existingIds,
            );

            throw ValidationException::withMessages([
                'no_hp' => 'Nomor telepon sudah terdaftar; pemetaan dikirim untuk ditinjau.',
            ]);
        }

        return DB::transaction(fn (): Customer => $this->createCustomerRecord($data, $name, $phone, 'v2', $actor));
    }

    /**
     * Approve or reject a mapping review. Owner/Admin only.
     */
    public function review(int $reviewId, string $status, User $actor, ?string $reason): CustomerMappingReview
    {
        $this->access->allow($actor, 'bi.customers.review');

        $status = mb_strtolower(trim($status));

        if (! in_array($status, ['disetujui', 'ditolak'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Status tinjauan harus disetujui atau ditolak.',
            ]);
        }

        if ($this->isBlank($reason)) {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan tinjauan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($reviewId, $status, $actor, $reason): CustomerMappingReview {
            /** @var CustomerMappingReview $review */
            $review = CustomerMappingReview::query()->findOrFail($reviewId);

            if ($review->status !== 'perlu_ditinjau') {
                throw ValidationException::withMessages([
                    'status' => 'Tinjauan ini sudah diproses.',
                ]);
            }

            $before = $this->snapshot($review);

            if ($status === 'ditolak') {
                $review->status = 'ditolak';
                $review->reviewed_by = $actor->id;
                $review->reviewed_at = $this->clock->nowForDatabase();
                $review->alasan = trim((string) $reason);
                $review->save();

                $this->audit->record(
                    'customer_mapping_review',
                    (int) $review->id_mapping_review,
                    'rejected',
                    $actor,
                    $reason,
                    $before,
                    $this->snapshot($review),
                );

                return $review->refresh()->load('candidate');
            }

            $customer = null;

            if ($review->candidate_customer_id !== null) {
                /** @var Customer|null $customer */
                $customer = Customer::query()
                    ->whereKey($review->candidate_customer_id)
                    ->where('status_validasi', 'aktif')
                    ->whereNull('void_at')
                    ->first();

                if ($customer === null) {
                    throw ValidationException::withMessages([
                        'candidate_customer_id' => 'Pelanggan kandidat tidak aktif atau tidak ditemukan.',
                    ]);
                }

                if ($customer->no_hp !== $review->no_hp) {
                    throw ValidationException::withMessages([
                        'candidate_customer_id' => 'Nomor telepon kandidat tidak sama dengan nomor pada tinjauan.',
                    ]);
                }
            } else {
                if (Customer::withTrashed()->where('no_hp', $review->no_hp)->exists()) {
                    throw ValidationException::withMessages([
                        'candidate_customer_id' => 'Nomor telepon sudah digunakan; pilih pelanggan kandidat terlebih dahulu.',
                    ]);
                }

                $name = trim((string) ($review->nama_sumber ?? ''));

                if ($name === '') {
                    $name = 'Pelanggan '.$review->no_hp;
                }

                $customer = $this->createCustomerRecord([], $name, (string) $review->no_hp, 'mapping', $actor);
                $review->candidate_customer_id = $customer->id_customer;
            }

            if ($review->id_pesanan !== null) {
                /** @var Pesanan|null $order */
                $order = Pesanan::query()->find($review->id_pesanan);

                if ($order !== null) {
                    $order->customer_id = $customer->id_customer;
                    $order->save();
                }
            }

            $review->status = 'disetujui';
            $review->reviewed_by = $actor->id;
            $review->reviewed_at = $this->clock->nowForDatabase();
            $review->alasan = trim((string) $reason);
            $review->save();

            $this->audit->record(
                'customer_mapping_review',
                (int) $review->id_mapping_review,
                'approved',
                $actor,
                $reason,
                $before,
                $this->snapshot($review),
            );

            return $review->refresh()->load('candidate');
        });
    }

    /**
     * Correct review data before approval/rejection. Owner/Admin only.
     *
     * @param  array<string, mixed>  $data
     */
    public function correct(int $reviewId, array $data, User $actor, ?string $reason): CustomerMappingReview
    {
        $this->access->allow($actor, 'bi.customers.review');

        if ($this->isBlank($reason)) {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan koreksi wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($reviewId, $data, $actor, $reason): CustomerMappingReview {
            /** @var CustomerMappingReview $review */
            $review = CustomerMappingReview::query()->findOrFail($reviewId);

            if ($review->status !== 'perlu_ditinjau') {
                throw ValidationException::withMessages([
                    'status' => 'Tinjauan ini sudah diproses dan tidak dapat dikoreksi.',
                ]);
            }

            $before = $this->snapshot($review);

            if (array_key_exists('no_hp', $data)) {
                $phone = trim((string) $data['no_hp']);

                if ($phone === '') {
                    throw ValidationException::withMessages(['no_hp' => 'Nomor telepon tidak boleh kosong.']);
                }

                $taken = Customer::withTrashed()
                    ->where('no_hp', $phone)
                    ->where('id_customer', '!=', $review->candidate_customer_id)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages([
                        'no_hp' => 'Nomor telepon digunakan oleh pelanggan lain.',
                    ]);
                }

                $review->no_hp = $phone;
            }

            if (array_key_exists('nama_sumber', $data)) {
                $name = trim((string) $data['nama_sumber']);

                if ($name === '') {
                    throw ValidationException::withMessages(['nama_sumber' => 'Nama tidak boleh kosong.']);
                }

                $review->nama_sumber = $name;
            }

            if (array_key_exists('candidate_customer_id', $data)) {
                $candidateId = $data['candidate_customer_id'];

                if ($candidateId === null || $candidateId === '') {
                    $review->candidate_customer_id = null;
                } else {
                    /** @var Customer|null $candidate */
                    $candidate = Customer::query()->find((int) $candidateId);

                    if (
                        $candidate === null
                        || $candidate->status_validasi !== 'aktif'
                        || $candidate->void_at !== null
                    ) {
                        throw ValidationException::withMessages([
                            'candidate_customer_id' => 'Pelanggan kandidat tidak aktif atau tidak ditemukan.',
                        ]);
                    }

                    if ($candidate->no_hp !== $review->no_hp) {
                        throw ValidationException::withMessages([
                            'candidate_customer_id' => 'Nomor telepon kandidat tidak sama dengan nomor pada tinjauan.',
                        ]);
                    }

                    $review->candidate_customer_id = (int) $candidateId;
                }
            }

            $review->alasan = trim((string) $reason);
            $review->save();

            $this->audit->record(
                'customer_mapping_review',
                (int) $review->id_mapping_review,
                'corrected',
                $actor,
                $reason,
                $before,
                $this->snapshot($review),
            );

            return $review->refresh()->load('candidate');
        });
    }

    private function openReview(
        string $phone,
        string $name,
        ?Pesanan $order,
        ?int $candidateId,
        string $reason,
        User $actor,
        array $candidateIds = [],
    ): CustomerMappingReview {
        // One unresolved review per phone/order (or phone/candidate for manual
        // customer creation). Repeated order/customer lookups must not flood
        // the review queue with identical records.
        $duplicate = CustomerMappingReview::query()
            ->where('status', 'perlu_ditinjau')
            ->where('no_hp', $phone);

        if ($order !== null) {
            $duplicate->where('id_pesanan', $order->getKey());
        } else {
            $duplicate->whereNull('id_pesanan');

            if ($candidateId !== null) {
                $duplicate->where('candidate_customer_id', $candidateId);
            }
        }

        $existing = $duplicate->first();

        if ($existing !== null) {
            return $existing;
        }

        $review = CustomerMappingReview::create([
            'id_pesanan' => $order?->id_pesanan,
            'no_hp' => $phone,
            'nama_sumber' => $name,
            'candidate_customer_id' => $candidateId,
            'status' => 'perlu_ditinjau',
            'alasan' => $reason,
            'created_by' => $actor->id,
        ]);

        $this->audit->record(
            'customer_mapping_review',
            (int) $review->id_mapping_review,
            'created',
            $actor,
            $reason,
            [],
            [
                'no_hp' => $phone,
                'nama_sumber' => $name,
                'candidate_customer_id' => $candidateId,
                'candidate_ids' => array_values($candidateIds),
                'id_pesanan' => $order?->id_pesanan,
            ],
        );

        return $review;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createCustomerRecord(array $data, string $name, string $phone, string $source, User $actor): Customer
    {
        $this->assertRegionChain($data);

        $code = $this->nextCustomerCode();

        $customer = Customer::create([
            'kode_customer' => $code,
            'nama_customer' => $name,
            'no_hp' => $phone,
            'alamat' => $this->nullableString($data['alamat'] ?? null),
            'provinsi_code' => $this->regionCode($data, 'provinsi'),
            'kota_kabupaten_code' => $this->regionCode($data, 'kota_kabupaten'),
            'kecamatan_code' => $this->regionCode($data, 'kecamatan'),
            'status_validasi' => 'aktif',
            'sumber' => $source,
        ]);

        $this->audit->record(
            'customer',
            (int) $customer->id_customer,
            'created',
            $actor,
            null,
            [],
            $customer->toArray(),
        );

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertRegionChain(array $data): void
    {
        $provinsi = $this->regionCode($data, 'provinsi');
        $kota = $this->regionCode($data, 'kota_kabupaten');
        $kecamatan = $this->regionCode($data, 'kecamatan');

        if ($provinsi === null && $kota === null && $kecamatan === null) {
            return;
        }

        if (! $this->regions->validateChain($provinsi, $kota, $kecamatan)) {
            throw ValidationException::withMessages([
                'region' => 'Rantai provinsi, kota/kabupaten, dan kecamatan harus sesuai master wilayah aktif.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function regionCode(array $data, string $key): ?string
    {
        $fields = match ($key) {
            'provinsi' => ['provinsi_code', 'provinsi'],
            'kota_kabupaten' => ['kota_kabupaten_code', 'kota_code', 'kabupaten_code', 'kota_kabupaten'],
            'kecamatan' => ['kecamatan_code', 'kecamatan'],
            default => [],
        };

        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $this->nullableString($data[$field]);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractPhone(array $data): string
    {
        foreach (['no_hp', 'phone', 'telepon'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = trim((string) $data[$field]);

                if ($value !== '') {
                    return $value;
                }
            }
        }

        throw ValidationException::withMessages(['no_hp' => 'Nomor telepon pelanggan wajib diisi.']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractName(array $data): string
    {
        foreach (['nama_customer', 'nama_pelanggan', 'name'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = trim((string) $data[$field]);

                if ($value !== '') {
                    return $value;
                }
            }
        }

        throw ValidationException::withMessages(['nama_customer' => 'Nama pelanggan wajib diisi.']);
    }

    private function namesMatch(string $stored, string $incoming): bool
    {
        return mb_strtolower(trim($stored)) === mb_strtolower(trim($incoming));
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function isBlank(?string $value): bool
    {
        return trim((string) $value) === '';
    }

    private function nextCustomerCode(): string
    {
        do {
            $code = 'CUS-'.$this->clock->now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Customer::withTrashed()->where('kode_customer', $code)->exists());

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(CustomerMappingReview $review): array
    {
        return [
            'id_mapping_review' => $review->id_mapping_review,
            'id_pesanan' => $review->id_pesanan,
            'no_hp' => $review->no_hp,
            'nama_sumber' => $review->nama_sumber,
            'candidate_customer_id' => $review->candidate_customer_id,
            'status' => $review->status,
            'alasan' => $review->alasan,
            'created_by' => $review->created_by,
            'reviewed_by' => $review->reviewed_by,
            'reviewed_at' => $review->reviewed_at?->toDateTimeString(),
        ];
    }
}
