<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Customer\IndexCustomerRequest;
use App\Http\Requests\Api\V2\Customer\StoreCustomerRequest;
use App\Http\Resources\Api\V2\Customer\CustomerResource;
use App\Models\V2\Customer;
use App\Services\V2\Customer\CustomerService;
use Illuminate\Validation\ValidationException;

class CustomerController extends V2Controller
{
    public function __construct(private readonly CustomerService $customers)
    {
    }

    public function index(IndexCustomerRequest $request)
    {
        $search = $request->input('search');

        $query = Customer::query()
            ->when($request->filled('no_hp'), fn ($query) => $query->where('no_hp', $request->input('no_hp')))
            ->when($request->filled('status_validasi'), fn ($query) => $query->where('status_validasi', $request->input('status_validasi')))
            ->when($search, function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('nama_customer', 'like', "%{$search}%")
                        ->orWhere('no_hp', 'like', "%{$search}%")
                        ->orWhere('kode_customer', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id_customer');

        $customers = $query->paginate($request->integer('per_page', 15));

        return $this->success(
            CustomerResource::collection($customers)->response()->getData(true),
            'Daftar pelanggan berhasil dimuat.',
        );
    }

    public function show(Customer $customer)
    {
        return $this->success(
            new CustomerResource($customer),
            'Detail pelanggan berhasil dimuat.',
        );
    }

    public function store(StoreCustomerRequest $request)
    {
        try {
            $customer = $this->customers->create($request->validated(), $this->actor($request));
        } catch (ValidationException $exception) {
            return $this->error('Validasi gagal.', 422, $exception->errors());
        }

        return $this->success(
            new CustomerResource($customer),
            'Pelanggan berhasil dibuat.',
            201,
        );
    }
}
