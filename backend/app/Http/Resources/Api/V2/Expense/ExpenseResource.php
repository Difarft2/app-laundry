<?php

namespace App\Http\Resources\Api\V2\Expense;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $jumlah = (float) $this->jumlah;
        $paidAmount = (float) ($this->paid_amount ?? 0);
        $remaining = round(max(0, $jumlah - $paidAmount), 2);

        return [
            'id_pengeluaran' => $this->id_pengeluaran,
            'kode_pengeluaran' => $this->kode_pengeluaran,
            'kategori_id' => $this->kategori_id,
            'kategori' => $this->whenLoaded('kategoriBi', fn () => $this->kategoriBi?->nama_kategori, $this->kategori),
            'deskripsi' => $this->deskripsi,
            'jumlah' => $jumlah,
            'tanggal' => $this->tanggal?->toDateString(),
            'id_user' => $this->id_user,
            'dicatat_oleh' => $this->whenLoaded('user', fn () => $this->user?->name),
            'status_pengeluaran' => $this->status_pengeluaran,
            'payment_status' => $this->payment_status ?? 'unverified_historical',
            'paid_amount' => $paidAmount,
            'remaining_amount' => $remaining,
            'paid_at' => $this->paid_at?->toDateTimeString(),
            'payment_verified' => (bool) ($this->payment_verified ?? false),
            'payment_verified_at' => $this->payment_verified_at?->toDateTimeString(),
            'payment_verified_by' => $this->payment_verified_by,
            'payment_evidence' => $this->payment_evidence,
            'payment_note' => $this->payment_note,
            'last_payment_at' => $this->last_payment_at?->toDateTimeString(),
            'is_automatic' => (bool) $this->is_automatic,
            'biaya_benar_dikeluarkan' => (bool) $this->biaya_benar_dikeluarkan,
            'tidak_dapat_dikembalikan' => (bool) $this->tidak_dapat_dikembalikan,
            'bukti_biaya' => $this->bukti_biaya,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source_component' => $this->source_component,
            'duplicate_key' => $this->duplicate_key,
            'status_changed_at' => $this->status_changed_at?->toDateTimeString(),
            'status_changed_by' => $this->status_changed_by,
            'status_reason' => $this->status_reason,
            'void_at' => $this->void_at?->toDateTimeString(),
            'void_by' => $this->void_by,
            'void_reason' => $this->void_reason,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
