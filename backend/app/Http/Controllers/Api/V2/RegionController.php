<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Region\IndexRegionRequest;
use App\Http\Requests\Api\V2\Region\ImportRegionRequest;
use App\Http\Requests\Api\V2\Region\LookupRegionRequest;
use App\Http\Resources\Api\V2\Region\RegionImportResource;
use App\Http\Resources\Api\V2\Region\RegionLookupResource;
use App\Http\Resources\Api\V2\Region\RegionResource;
use App\Models\V2\Region;
use App\Services\V2\Region\RegionService;
use Illuminate\Validation\ValidationException;

class RegionController extends V2Controller
{
    public function __construct(private readonly RegionService $regions)
    {
    }

    public function index(IndexRegionRequest $request)
    {
        $search = $request->input('search');

        $query = Region::query()
            ->with('parent')
            ->when($request->filled('level'), fn ($query) => $query->where('level', $request->input('level')))
            ->when($request->has('aktif'), fn ($query) => $query->where('aktif', $request->boolean('aktif')))
            ->when($search, function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('nama', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('parent_code'), function ($query) use ($request): void {
                $parent = Region::query()->where('code', $request->input('parent_code'))->first();

                if ($parent === null) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->where('parent_id', $parent->id_region);
            })
            ->orderBy('level')
            ->orderBy('code');

        $regions = $query->paginate($request->integer('per_page', 15));

        return $this->success(
            RegionResource::collection($regions)->response()->getData(true),
            'Daftar master wilayah berhasil dimuat.',
        );
    }

    public function show(Region $region)
    {
        return $this->success(
            new RegionResource($region->load('parent')),
            'Detail wilayah berhasil dimuat.',
        );
    }

    public function lookup(LookupRegionRequest $request)
    {
        return $this->success(
            new RegionLookupResource($this->regions->lookup($request->validated())),
            'Lookup wilayah berhasil dimuat.',
        );
    }

    public function import(ImportRegionRequest $request)
    {
        $data = $request->validated();
        $rows = $data['rows'];
        unset($data['rows']);

        try {
            $import = $this->regions->import($rows, $data, $this->actor($request));
        } catch (ValidationException $exception) {
            return $this->error('Validasi gagal.', 422, $exception->errors());
        }

        return $this->success(
            new RegionImportResource($import),
            'Master wilayah berhasil diimpor.',
            201,
        );
    }
}
