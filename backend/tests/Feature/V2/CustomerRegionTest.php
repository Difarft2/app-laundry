<?php

namespace Tests\Feature\V2;

use App\Models\Pesanan;
use App\Models\V2\BiAuditTrail;
use App\Models\V2\Customer;
use App\Models\V2\CustomerMappingReview;
use App\Models\V2\Region;
use App\Models\V2\RegionImport;
use App\Services\V2\Customer\CustomerService;
use App\Services\V2\Region\RegionService;
use Illuminate\Validation\ValidationException;
use Tests\V2TestCase;

class CustomerRegionTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
    }

    public function test_exact_phone_with_single_active_name_match_is_reused(): void
    {
        $owner = $this->userWithRole('owner');
        $customer = Customer::factory()->create([
            'nama_customer' => 'Budi Santoso',
            'no_hp' => '081234567890',
        ]);

        $resolved = app(CustomerService::class)->resolveOrCreateForOrder([
            'nama_pelanggan' => 'Budi Santoso',
            'no_hp' => '081234567890',
        ], null, $owner);

        $this->assertNotNull($resolved);
        $this->assertSame($customer->id_customer, $resolved->id_customer);
        $this->assertSame(1, Customer::query()->where('no_hp', '081234567890')->count());
        $this->assertSame(0, CustomerMappingReview::query()->count());
    }

    public function test_ambiguous_phone_opens_review_and_never_auto_merges(): void
    {
        $owner = $this->userWithRole('owner');
        Customer::factory()->create(['nama_customer' => 'Budi A', 'no_hp' => '081111111111']);
        Customer::factory()->create(['nama_customer' => 'Budi B', 'no_hp' => '081111111111']);

        $order = Pesanan::factory()->create([
            'nama_pelanggan' => 'Budi',
            'no_hp' => '081111111111',
        ]);

        $resolved = app(CustomerService::class)->resolveOrCreateForOrder([
            'nama_pelanggan' => 'Budi',
            'no_hp' => '081111111111',
        ], $order, $owner);

        $this->assertNull($resolved);
        $this->assertNull($order->fresh()->customer_id);
        $this->assertSame(2, Customer::query()->where('no_hp', '081111111111')->count());

        $review = CustomerMappingReview::query()->firstOrFail();
        $this->assertSame('perlu_ditinjau', $review->status);
        $this->assertSame('081111111111', $review->no_hp);
        $this->assertSame($order->id_pesanan, $review->id_pesanan);
        $this->assertSame($owner->id, $review->created_by);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'customer_mapping_review',
            'entity_id' => $review->id_mapping_review,
            'action' => 'created',
            'actor_id' => $owner->id,
        ]);
    }

    public function test_same_phone_different_name_opens_review_without_linking_order(): void
    {
        $owner = $this->userWithRole('owner');
        Customer::factory()->create(['nama_customer' => 'Budi Santoso', 'no_hp' => '081234567890']);

        $order = Pesanan::factory()->create([
            'nama_pelanggan' => 'Agus Salim',
            'no_hp' => '081234567890',
        ]);

        $resolved = app(CustomerService::class)->resolveOrCreateForOrder([
            'nama_pelanggan' => 'Agus Salim',
            'no_hp' => '081234567890',
        ], $order, $owner);

        $this->assertNull($resolved);
        $this->assertNull($order->fresh()->customer_id);
        $this->assertSame('Agus Salim', CustomerMappingReview::query()->firstOrFail()->nama_sumber);
    }

    public function test_owner_approval_links_order_and_records_actor_time_and_reason(): void
    {
        $owner = $this->userWithRole('owner');
        $customer = Customer::factory()->create(['nama_customer' => 'Budi', 'no_hp' => '081234567890']);
        $order = Pesanan::factory()->create(['nama_pelanggan' => 'Budi', 'no_hp' => '081234567890']);

        $review = CustomerMappingReview::query()->create([
            'id_pesanan' => $order->id_pesanan,
            'no_hp' => '081234567890',
            'nama_sumber' => 'Budi',
            'candidate_customer_id' => $customer->id_customer,
            'status' => 'perlu_ditinjau',
            'created_by' => $owner->id,
        ]);

        $updated = app(CustomerService::class)->review(
            (int) $review->id_mapping_review,
            'disetujui',
            $owner,
            'Nama dan nomor sesuai bukti order.',
        );

        $this->assertSame('disetujui', $updated->status);
        $this->assertNotNull($updated->reviewed_at);
        $this->assertSame($owner->id, $updated->reviewed_by);
        $this->assertSame($customer->id_customer, $order->fresh()->customer_id);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'customer_mapping_review',
            'entity_id' => $review->id_mapping_review,
            'action' => 'approved',
            'actor_id' => $owner->id,
        ]);
    }

    public function test_karyawan_cannot_review_mapping_via_api(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $review = CustomerMappingReview::query()->create([
            'no_hp' => '081234567890',
            'nama_sumber' => 'Budi',
            'status' => 'perlu_ditinjau',
            'created_by' => $karyawan->id,
        ]);

        $this->actingAs($karyawan, 'sanctum')
            ->postJson('/api/v2/customers/mapping-reviews/'.$review->id_mapping_review.'/review', [
                'status' => 'disetujui',
                'alasan' => 'Dicoba oleh karyawan.',
            ])
            ->assertForbidden();

        $this->assertSame('perlu_ditinjau', $review->fresh()->status);
    }

    public function test_region_import_persists_versioned_hierarchy_and_audit(): void
    {
        $owner = $this->userWithRole('owner');

        $import = app(RegionService::class)->import([
            ['code' => '32', 'nama' => 'Jawa Tengah', 'level' => 'provinsi'],
            ['code' => '32.01', 'nama' => 'Kota Semarang', 'level' => 'kota_kabupaten', 'parent_code' => '32'],
            ['code' => '32.01.01', 'nama' => 'Candisari', 'level' => 'kecamatan', 'parent_code' => '32.01'],
        ], [
            'source' => 'Kemendagri',
            'version' => '2026-11',
        ], $owner);

        $this->assertSame('Kemendagri', $import->source);
        $this->assertSame('2026-11', $import->version);
        $this->assertSame(3, $import->row_count);
        $this->assertSame(1, RegionImport::query()->count());
        $this->assertTrue(app(RegionService::class)->validateChain('32', '32.01', '32.01.01'));
        $this->assertDatabaseHas('regions', [
            'code' => '32.01.01',
            'level' => 'kecamatan',
            'version' => '2026-11',
        ]);
        $this->assertDatabaseHas('bi_audit_trails', [
            'entity_type' => 'region_import',
            'entity_id' => $import->id_region_import,
            'action' => 'imported',
        ]);
    }

    public function test_region_import_rejects_incomplete_parent_chain(): void
    {
        $owner = $this->userWithRole('owner');

        try {
            app(RegionService::class)->import([
                ['code' => '33.01.01', 'nama' => 'Kecatan tanpa induk', 'level' => 'kecamatan'],
            ], ['source' => 'BIG', 'version' => '2026-11'], $owner);
            $this->fail('Import dengan rantai tidak lengkap harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.0.parent_code', $exception->errors());
            $this->assertSame(0, RegionImport::query()->count());
            $this->assertSame(0, Region::query()->where('code', '33.01.01')->count());
        }
    }

    public function test_region_lookup_flags_unmapped_codes(): void
    {
        $owner = $this->userWithRole('owner');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/regions/lookup?provinsi_code=31&kota_kabupaten_code=31.01&kecamatan_code=99.99.99')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.all_mapped', false)
            ->assertJsonPath('data.unmapped.0.code', '99.99.99');
    }

    public function test_region_chain_requires_all_required_levels(): void
    {
        $service = app(RegionService::class);

        $this->assertFalse($service->validateChain('31', '31.01', null));
        $this->assertFalse($service->validateChain('31', '99.99', '31.01.01'));
        $this->assertTrue($service->validateChain('31', '31.01', '31.01.01'));
    }

    public function test_karyawan_cannot_import_region_master(): void
    {
        $karyawan = $this->userWithRole('karyawan');

        $this->actingAs($karyawan, 'sanctum')
            ->postJson('/api/v2/regions/import', [
                'source' => 'Kemendagri',
                'version' => '2026-11',
                'rows' => [
                    ['code' => '32', 'nama' => 'Jawa Tengah', 'level' => 'provinsi'],
                ],
            ])
            ->assertForbidden();

        $this->assertSame(0, RegionImport::query()->count());
    }
}
