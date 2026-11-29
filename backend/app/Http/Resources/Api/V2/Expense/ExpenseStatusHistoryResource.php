<?php

namespace App\Http\Resources\Api\V2\Expense;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseStatusHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_expense_status_history' => $this->id_expense_status_history,
            'id_pengeluaran' => $this->id_pengeluaran,
            'status_sebelumnya' => $this->status_sebelumnya,
            'status_selanjutnya' => $this->status_selanjutnya,
            'biaya_benar_dikeluarkan' => (bool) $this->biaya_benar_dikeluarkan,
            'tidak_dapat_dikembalikan' => (bool) $this->tidak_dapat_dikembalikan,
            'bukti_biaya' => $this->bukti_biaya,
            'reason' => $this->reason,
            'actor_id' => $this->actor_id,
            'actor_name' => $this->actor_name,
            'occurred_at' => $this->occurred_at?->toDateTimeString(),
        ];
    }
}
