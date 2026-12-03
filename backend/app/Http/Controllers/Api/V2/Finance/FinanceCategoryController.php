<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\V2\FinanceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceCategoryController extends V2Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = FinanceCategory::query()->orderBy('jenis')->orderBy('nama_kategori');
        if ($request->filled('jenis')) {
            $query->where('jenis', (string) $request->string('jenis'));
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return $this->success($query->get());
    }
}
