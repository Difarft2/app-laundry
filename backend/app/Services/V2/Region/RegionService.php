<?php

namespace App\Services\V2\Region;

use App\Models\User;
use App\Models\V2\Region;
use App\Models\V2\RegionImport;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegionService
{
    private const LEVEL_RANK = [
        'provinsi' => 0,
        'kota_kabupaten' => 1,
        'kecamatan' => 2,
        'desa' => 3,
    ];

    private const LEVEL_ALIASES = [
        'provinsi' => 'provinsi',
        'province' => 'provinsi',
        'kota_kabupaten' => 'kota_kabupaten',
        'kota' => 'kota_kabupaten',
        'kabupaten' => 'kota_kabupaten',
        'city' => 'kota_kabupaten',
        'kecamatan' => 'kecamatan',
        'district' => 'kecamatan',
        'desa' => 'desa',
        'kelurahan' => 'desa',
        'village' => 'desa',
    ];

    private const ALLOWED_SOURCES = [
        'kemendagri',
        'big',
        'kemendagri/big',
        'kemendagri-big',
    ];

    public function __construct(
        private readonly BiClock $clock,
        private readonly BiAuditService $audit,
        private readonly BiAccessService $access,
    ) {
    }

    /**
     * Import a local region master from an official source. Owner only.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $meta
     */
    public function import(array $rows, array $meta, User $actor): RegionImport
    {
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.regions.manage');

        $source = $this->stringValue($meta['source'] ?? $meta['sumber'] ?? null);
        $version = $this->stringValue($meta['version'] ?? $meta['versi'] ?? null);

        $errors = [];

        if ($source === null) {
            $errors['source'] = ['Sumber data wilayah wajib diisi.'];
        } elseif (! in_array(mb_strtolower($source), self::ALLOWED_SOURCES, true)) {
            $errors['source'] = ['Sumber data wilayah harus Kemendagri atau BIG.'];
        }

        if ($version === null) {
            $errors['version'] = ['Versi data wilayah wajib diisi.'];
        }

        if ($rows === []) {
            $errors['rows'] = ['Baris data wilayah wajib diisi.'];
        }

        $normalized = $this->normalizeRows($rows, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->validateParentChains($normalized, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($normalized, $source, $version, $meta, $actor): RegionImport {
            $sorted = collect($normalized)
                ->sortBy(fn (array $row): array => [self::LEVEL_RANK[$row['level']], $row['_index']])
                ->values();

            foreach ($sorted as $row) {
                $parentId = null;

                if ($row['parent_code'] !== null) {
                    /** @var Region $parent */
                    $parent = Region::query()->where('code', $row['parent_code'])->firstOrFail();

                    if (! $parent->aktif) {
                        throw ValidationException::withMessages([
                            "rows.{$row['_index']}.parent_code" => ['Wilayah induk tidak aktif.'],
                        ]);
                    }

                    $parentId = (int) $parent->id_region;
                }

                $existing = Region::query()->where('code', $row['code'])->first();

                if (
                    $existing !== null
                    && self::LEVEL_RANK[$existing->level] !== self::LEVEL_RANK[$row['level']]
                ) {
                    throw ValidationException::withMessages([
                        "rows.{$row['_index']}.level" => ['Level wilayah tidak dapat diubah untuk kode yang sudah ada.'],
                    ]);
                }

                Region::query()->updateOrCreate(
                    ['code' => $row['code']],
                    [
                        'nama' => $row['nama'],
                        'level' => $row['level'],
                        'parent_id' => $parentId,
                        'source' => $source,
                        'version' => $version,
                        'aktif' => $row['aktif'],
                        'imported_at' => $this->clock->nowForDatabase(),
                    ],
                );
            }

            // Explicit chains on a row must agree with the persisted hierarchy.
            foreach ($normalized as $row) {
                $provinsi = $row['provinsi_code'];
                $kota = $row['kota_kabupaten_code'];
                $kecamatan = $row['kecamatan_code'];

                if ($row['level'] === 'kecamatan' && $provinsi !== null && $kota !== null && $kecamatan === null) {
                    $kecamatan = $row['code'];
                }

                if ($provinsi !== null && $kota !== null && $kecamatan !== null) {
                    if (! $this->validateChain($provinsi, $kota, $kecamatan)) {
                        throw ValidationException::withMessages([
                            "rows.{$row['_index']}.code" => [
                                'Rantai provinsi/kota/kecamatan tidak sesuai dengan master wilayah aktif.',
                            ],
                        ]);
                    }
                }
            }

            $metadata = array_merge($meta, [
                'row_count' => count($normalized),
                'levels' => collect($normalized)->countBy('level')->all(),
                'imported_at' => $this->clock->nowForDatabase(),
            ]);

            $import = RegionImport::query()->updateOrCreate(
                ['source' => $source, 'version' => $version],
                [
                    'imported_by' => $actor->id,
                    'row_count' => count($normalized),
                    'metadata' => $metadata,
                ],
            );

            $this->audit->record(
                'region_import',
                (int) $import->id_region_import,
                'imported',
                $actor,
                null,
                [],
                [
                    'source' => $source,
                    'version' => $version,
                    'row_count' => count($normalized),
                ],
            );

            return $import;
        });
    }

    /**
     * Validate a provinsi -> kota/kabupaten -> kecamatan chain against the
     * active local master. All three levels are required.
     */
    public function validateChain(?string $provinsi, ?string $kota, ?string $kecamatan): bool
    {
        $provinsi = $this->stringValue($provinsi);
        $kota = $this->stringValue($kota);
        $kecamatan = $this->stringValue($kecamatan);

        if ($provinsi === null || $kota === null || $kecamatan === null) {
            return false;
        }

        /** @var Region|null $provinsiModel */
        $provinsiModel = Region::query()
            ->where('code', $provinsi)
            ->where('level', 'provinsi')
            ->where('aktif', true)
            ->first();

        if ($provinsiModel === null) {
            return false;
        }

        /** @var Region|null $kotaModel */
        $kotaModel = Region::query()
            ->where('code', $kota)
            ->where('level', 'kota_kabupaten')
            ->where('parent_id', $provinsiModel->id_region)
            ->where('aktif', true)
            ->first();

        if ($kotaModel === null) {
            return false;
        }

        return Region::query()
            ->where('code', $kecamatan)
            ->where('level', 'kecamatan')
            ->where('parent_id', $kotaModel->id_region)
            ->where('aktif', true)
            ->exists();
    }

    /**
     * Build a lookup hierarchy. Codes that cannot be mapped are flagged, not
     * guessed or seeded.
     *
     * @param  array<string, mixed>  $codes
     * @return array<string, mixed>
     */
    public function lookup(array $codes): array
    {
        $provinsiCode = $this->stringValue($codes['provinsi_code'] ?? $codes['provinsi'] ?? null);
        $kotaCode = $this->stringValue(
            $codes['kota_kabupaten_code'] ?? $codes['kota_code'] ?? $codes['kabupaten_code'] ?? null
        );
        $kecamatanCode = $this->stringValue($codes['kecamatan_code'] ?? $codes['kecamatan'] ?? null);
        $desaCode = $this->stringValue($codes['desa_code'] ?? $codes['desa'] ?? null);

        $unmapped = [];
        $hierarchy = [];

        $provinsi = $this->lookupNode($provinsiCode, 'provinsi', null, $unmapped);
        $kota = $this->lookupNode($kotaCode, 'kota_kabupaten', $provinsi, $unmapped);
        $kecamatan = $this->lookupNode($kecamatanCode, 'kecamatan', $kota, $unmapped);
        $desa = $this->lookupNode($desaCode, 'desa', $kecamatan, $unmapped);

        if ($provinsi !== null) {
            $hierarchy['provinsi'] = $provinsi;
        }

        if ($kota !== null) {
            $hierarchy['provinsi']['kota_kabupaten'] = $kota;
        }

        if ($kecamatan !== null) {
            $hierarchy['provinsi']['kota_kabupaten']['kecamatan'] = $kecamatan;
        }

        if ($desa !== null) {
            $hierarchy['provinsi']['kota_kabupaten']['kecamatan']['desa'] = $desa;
        }

        $latest = RegionImport::query()
            ->orderByDesc('id_region_import')
            ->first();

        return [
            'hierarchy' => $hierarchy,
            'provinsi_options' => Region::query()
                ->where('level', 'provinsi')
                ->where('aktif', true)
                ->orderBy('nama')
                ->get()
                ->map(fn (Region $region): array => [
                    'id_region' => $region->id_region,
                    'code' => $region->code,
                    'nama' => $region->nama,
                ])
                ->all(),
            'unmapped_codes' => $unmapped,
            'unmapped' => $unmapped,
            'all_mapped' => $unmapped === [],
            'master' => $latest === null ? null : [
                'source' => $latest->source,
                'version' => $latest->version,
                'row_count' => $latest->row_count,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, list<string>>  $errors
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRows(array $rows, array &$errors): array
    {
        $normalized = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $errors["rows.$index"] = ['Baris wilayah harus berupa objek.'];

                continue;
            }

            $code = $this->stringValue($row['code'] ?? $row['kode'] ?? $row['kode_wilayah'] ?? null);
            $nama = $this->stringValue($row['nama'] ?? $row['nama_wilayah'] ?? null);
            $levelRaw = $this->stringValue($row['level'] ?? null);
            $level = $levelRaw === null ? null : (self::LEVEL_ALIASES[mb_strtolower($levelRaw)] ?? null);

            $parentRaw = $row['parent_code'] ?? $row['parent'] ?? null;

            if ($parentRaw === null) {
                $parentRaw = match ($level) {
                    'kota_kabupaten' => $row['provinsi_code'] ?? $row['provinsi'] ?? null,
                    'kecamatan' => $row['kota_kabupaten_code'] ?? $row['kota_code'] ?? $row['kabupaten_code'] ?? null,
                    'desa' => $row['kecamatan_code'] ?? null,
                    default => null,
                };
            }

            $parentCode = $this->stringValue($parentRaw);

            if ($code === null) {
                $errors["rows.$index.code"] = ['Kode wilayah wajib diisi.'];
            } elseif (isset($seen[$code])) {
                $errors["rows.$index.code"] = ['Kode wilayah duplikat dalam satu import.'];
            } else {
                $seen[$code] = true;
            }

            if ($nama === null) {
                $errors["rows.$index.nama"] = ['Nama wilayah wajib diisi.'];
            }

            if ($level === null) {
                $errors["rows.$index.level"] = ['Level wilayah tidak dikenal.'];
            }

            if ($code === null || $nama === null || $level === null) {
                continue;
            }

            $normalized[] = [
                '_index' => $index,
                'code' => $code,
                'nama' => $nama,
                'level' => $level,
                'parent_code' => $parentCode,
                'aktif' => $this->booleanValue($row['aktif'] ?? true),
                'provinsi_code' => $this->stringValue($row['provinsi_code'] ?? $row['provinsi'] ?? null),
                'kota_kabupaten_code' => $this->stringValue(
                    $row['kota_kabupaten_code'] ?? $row['kota_code'] ?? $row['kabupaten_code'] ?? null
                ),
                'kecamatan_code' => $this->stringValue($row['kecamatan_code'] ?? null),
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>  $normalized
     * @param  array<string, list<string>>  $errors
     */
    private function validateParentChains(array $normalized, array &$errors): void
    {
        /** @var Collection<string, array<string, mixed>> $byCode */
        $byCode = collect($normalized)->keyBy('code');

        foreach ($normalized as $row) {
            $rank = self::LEVEL_RANK[$row['level']];
            $index = $row['_index'];

            if ($rank === 0) {
                if ($row['parent_code'] !== null) {
                    $errors["rows.$index.parent_code"] = ['Provinsi tidak boleh memiliki induk.'];
                }

                continue;
            }

            if ($row['parent_code'] === null) {
                $errors["rows.$index.parent_code"] = ['Induk wilayah wajib diisi untuk level ini.'];

                continue;
            }

            $parentRow = $byCode->get($row['parent_code']);

            if ($parentRow !== null) {
                if (
                    ! $parentRow['aktif']
                    || self::LEVEL_RANK[$parentRow['level']] !== $rank - 1
                ) {
                    $errors["rows.$index.parent_code"] = ['Level induk tidak sesuai atau induk tidak aktif.'];
                }

                continue;
            }

            /** @var Region|null $parent */
            $parent = Region::query()->where('code', $row['parent_code'])->first();

            if ($parent === null) {
                $errors["rows.$index.parent_code"] = ['Kode induk tidak ditemukan pada master wilayah.'];

                continue;
            }

            if (
                ! $parent->aktif
                || self::LEVEL_RANK[$parent->level] !== $rank - 1
            ) {
                $errors["rows.$index.parent_code"] = ['Level induk tidak sesuai atau induk tidak aktif.'];
            }
        }
    }

    /**
     * @param  array<string, list<string>>  $unmapped
     * @return array<string, mixed>|null
     */
    private function lookupNode(?string $code, string $level, ?array $parent, array &$unmapped): ?array
    {
        if ($code === null) {
            return null;
        }

        /** @var Region|null $region */
        $region = Region::query()
            ->where('code', $code)
            ->where('level', $level)
            ->where('aktif', true)
            ->first();

        $parentMatches = $parent === null
            || ($region !== null && (int) $region->parent_id === (int) $parent['id_region']);

        if ($region === null || ! $parentMatches) {
            $unmapped[] = [
                'level' => $level,
                'code' => $code,
                'alasan' => 'Kode tidak ditemukan pada master wilayah aktif atau tidak sesuai rantai induknya.',
            ];

            return null;
        }

        return [
            'id_region' => $region->id_region,
            'code' => $region->code,
            'nama' => $region->nama,
            'level' => $region->level,
            'mapped' => true,
            'parent_code' => $parent['code'] ?? null,
        ];
    }

    private function stringValue(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value) || is_bool($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function booleanValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (float) $value !== 0.0;
        }

        return in_array(mb_strtolower(trim((string) $value)), ['1', 'true', 'ya', 'y', 'yes', 'aktif'], true);
    }
}
