<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Customer\IndexCustomerMappingReviewRequest;
use App\Http\Requests\Api\V2\Customer\ReviewCustomerMappingRequest;
use App\Http\Resources\Api\V2\Customer\CustomerMappingReviewResource;
use App\Models\V2\CustomerMappingReview;
use App\Services\V2\Customer\CustomerService;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CustomerMappingReviewController extends V2Controller
{
    public function __construct(private readonly CustomerService $customers)
    {
    }

    public function index(IndexCustomerMappingReviewRequest $request)
    {
        $query = CustomerMappingReview::query()
            ->with('candidate')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('no_hp'), fn ($query) => $query->where('no_hp', $request->input('no_hp')))
            ->orderByDesc('id_mapping_review');

        $reviews = $query->paginate($request->integer('per_page', 15));

        return $this->success(
            CustomerMappingReviewResource::collection($reviews)->response()->getData(true),
            'Daftar tinjauan pemetaan pelanggan berhasil dimuat.',
        );
    }

    public function review(ReviewCustomerMappingRequest $request, CustomerMappingReview $review)
    {
        $data = $request->validated();
        $actor = $this->actor($request);
        $reason = (string) $data['alasan'];

        try {
            $correction = Arr::only($data, ['candidate_customer_id', 'nama_sumber', 'no_hp']);

            if ($correction !== []) {
                $this->customers->correct((int) $review->id_mapping_review, $correction, $actor, $reason);
            }

            $review = $this->customers->review(
                (int) $review->id_mapping_review,
                (string) $data['status'],
                $actor,
                $reason,
            );
        } catch (ValidationException $exception) {
            return $this->error('Validasi gagal.', 422, $exception->errors());
        }

        return $this->success(
            new CustomerMappingReviewResource($review->load('candidate')),
            'Tinjauan pemetaan pelanggan berhasil disimpan.',
        );
    }
}
