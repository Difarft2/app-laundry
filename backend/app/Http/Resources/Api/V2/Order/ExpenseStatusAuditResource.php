<?php

namespace App\Http\Resources\Api\V2\Order;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseStatusAuditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_pengeluaran' => $this->id_pengeluaran,
            'kode_pengeluaran' => $this->kode_pengeluaran,
            'deskripsi' => $this->deskripsi,
            'kategori' => $this->kategori,
            'kategori_id' => $this->kategori_id,
            'nama_kategori' => $this->whenLoaded('kategoriBi', fn () => $this->kategoriBi?->nama_kategori),
            'jumlah' => (float) $this->jumlah,
            'tanggal' => $this->tanggal?->toDateString(),

            'source' => [
                'source_type' => $this->source_type,
                'source_id' => $this->source_id,
                'source_component' => $this->source_component,
                'is_automatic' => (bool) $this->is_automatic,
                'duplicate_key' => $this->duplicate_key,
            ],

            'status_pengeluaran' => $this->status_pengeluaran,
            'biaya_benar_dikeluarkan' => (bool) $this->biaya_benar_dikeluarkan,
            'tidak_dapat_dikembalikan' => (bool) $this->tidak_dapat_dikembalikan,
            'bukti_biaya' => $this->bukti_biaya,
            'status_changed_at' => $this->status_changed_at?->toDateTimeString(),
            'status_changed_by' => $this->status_changed_by,
            'status_reason' => $this->status_reason,

            'void' => [
                'void_at' => $this->void_at?->toDateTimeString(),
                'void_by' => $this->void_by,
                'void_reason' => $this->void_reason,
                'deleted_at' => $this->deleted_at?->toDateTimeString(),
            ],

            'actor' => [
                'id' => $this->whenLoaded('user', fn () => $this->user?->id),
                'name' => $this->whenLoaded('user', fn () => $this->user?->name),
            ],

            'source_reference' => [
                'entity_type' => 'pengeluaran',
                'entity_id' => $this->id_pengeluaran,
                'source_type' => $this->source_type,
                'source_id' => $this->source_id,
            ],

            'status_histories' => $this->whenLoaded('statusHistories', fn () => $this->statusHistories
                ->sortBy('occurred_at')
                ->map(fn ($history) => [
                    'id_expense_status_history' => $history->id_expense_status_history,
                    'status_sebelumnya' => $history->status_sebelumnya,
                    'status_selanjutnya' => $history->status_selanjutnya,
                    'biaya_benar_dikeluarkan' => (bool) $history->biaya_benar_dikeluarkan,
                    'tidak_dapat_dikembalikan' => (bool) $history->tidak_dapat_dikembalikan,
                    'bukti_biaya' => $history->bukti_biaya,
                    'reason' => $history->reason,
                    'actor_id' => $history->actor_id,
                    'actor_name' => $history->actor_name,
                    'occurred_at' => $history->occurred_at?->toDateTimeString(),
                ])
                ->values()
                ->all()),
        ];
    }
}
