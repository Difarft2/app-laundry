<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Expense\IndexExpenseCategoryRequest;
use App\Http\Requests\Api\V2\Expense\StoreExpenseCategoryRequest;
use App\Http\Resources\Api\V2\Expense\ExpenseCategoryResource;
use App\Models\V2\ExpenseCategory;
use App\Services\V2\Expense\ExpenseCategoryService;
use Illuminate\Http\JsonResponse;

class ExpenseCategoryController extends V2Controller
{
    public function __construct(private readonly ExpenseCategoryService $categories)
    {
    }

    public function index(IndexExpenseCategoryRequest $request): JsonResponse
    {
        $query = ExpenseCategory::query()
            ->when(! $request->boolean('include_nonactive'), fn ($query) => $query->where('aktif', true))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($query) use ($search): void {
                    $query->where('kode_kategori', 'like', "%{$search}%")
                        ->orWhere('nama_kategori', 'like', "%{$search}%");
                });
            });

        return $this->success([
            'items' => ExpenseCategoryResource::collection(
                $query->orderBy('id_kategori')->get()
            )->resolve(),
        ]);
    }

    public function store(StoreExpenseCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request->validated(), $this->actor($request));

        return $this->success(new ExpenseCategoryResource($category), 'Kategori pengeluaran berhasil dibuat.', 201);
    }
}
