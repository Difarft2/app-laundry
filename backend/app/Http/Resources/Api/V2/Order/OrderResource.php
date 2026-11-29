<?php

namespace App\Http\Resources\Api\V2\Order;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->kode_pesanan,

            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id_customer' => $this->customer?->id_customer,
                'kode_customer' => $this->customer?->kode_customer,
                'nama_customer' => $this->customer?->nama_customer,
                'no_hp' => $this->customer?->no_hp,
                'status_validasi' => $this->customer?->status_validasi,
            ]),

            'pelanggan' => [
                'nama' => $this->nama_pelanggan,
                'no_hp' => $this->no_hp,
                'alamat' => $this->alamat,
            ],

            'wilayah' => [
                'provinsi_code' => $this->provinsi_code,
                'kota_kabupaten_code' => $this->kota_kabupaten_code,
                'kecamatan_code' => $this->kecamatan_code,
            ],

            'tanggal_masuk' => $this->tanggal_masuk?->toDateTimeString(),
            'estimasi_selesai' => $this->estimasi_selesai?->toDateTimeString(),
            'tanggal_selesai' => $this->tanggal_selesai?->toDateTimeString(),
            'dapat_dinilai_tepat_waktu' => $this->estimasi_selesai !== null && $this->tanggal_selesai !== null,
            'tepat_waktu' => ($this->estimasi_selesai !== null && $this->tanggal_selesai !== null)
                ? $this->tanggal_selesai->lessThanOrEqualTo($this->estimasi_selesai)
                : null,

            'status_pesanan' => $this->status_pesanan,
            'sub_status' => $this->sub_status,
            'fulfillment_type' => $this->fulfillment_type,

            'subtotal' => (float) $this->subtotal,
            'tipe_diskon' => $this->tipe_diskon,
            'nilai_diskon' => (float) $this->nilai_diskon,
            'diskon' => (float) $this->diskon,
            'total_harga' => (float) $this->total_harga,
            'total_alokasi_diskon' => $this->whenLoaded('discountAllocations', fn () => $this->numbers($this->discountAllocations->sum('nominal'))),

            'nama_penerima' => $this->nama_penerima,
            'bukti_serah_terima' => $this->bukti_serah_terima,
            'completed_at' => $this->completed_at?->toDateTimeString(),
            'completed_by' => $this->completed_by,

            'void' => [
                'void_at' => $this->void_at?->toDateTimeString(),
                'void_by' => $this->void_by,
                'void_reason' => $this->void_reason,
                'deleted_at' => $this->deleted_at?->toDateTimeString(),
            ],

            'catatan' => $this->catatan,

            'detail_pesanan' => $this->whenLoaded('detailPesanan', fn () => $this->detailPesanan
                ->map(fn ($detail) => [
                    'id_detail_pesanan' => $detail->id_detail_pesanan,
                    'id_layanan' => $detail->id_layanan,
                    'nama_layanan' => $detail->nama_layanan,
                    'harga_satuan' => (float) $detail->harga_satuan,
                    'jumlah' => (float) $detail->jumlah,
                    'satuan' => $detail->satuan,
                    'subtotal' => (float) $detail->subtotal,
                    'alokasi_diskon' => (float) $detail->alokasi_diskon,
                    'netto' => (float) $detail->netto,
                    'catatan' => $detail->catatan,
                ])
                ->values()
                ->all()),

            'discount_allocations' => $this->whenLoaded('discountAllocations', fn () => $this->discountAllocations
                ->map(fn ($allocation) => [
                    'id_alokasi_diskon' => $allocation->id_alokasi_diskon,
                    'id_detail_pesanan' => $allocation->id_detail_pesanan,
                    'nominal' => (float) $allocation->nominal,
                ])
                ->values()
                ->all()),

            'pembayaran' => $this->whenLoaded('pembayaran', fn () => $this->pembayaran
                ->map(fn ($payment) => [
                    'id_pembayaran' => $payment->id_pembayaran,
                    'id_percobaan' => $payment->id_percobaan,
                    'parent_attempt_id' => $payment->parent_attempt_id,
                    'attempt_no' => $payment->attempt_no,
                    'is_latest_attempt' => (bool) $payment->is_latest_attempt,
                    'status_pembayaran' => $payment->status_pembayaran,
                    'jumlah_bayar' => (float) $payment->jumlah_bayar,
                    'amount_received' => (float) $payment->amount_received,
                    'amount_applied' => (float) $payment->amount_applied,
                    'change_amount' => (float) $payment->change_amount,
                    'events' => isset($payment->attemptEvents)
                        ? $payment->attemptEvents->map(fn ($event) => [
                            'action' => $event->action,
                            'status_sebelumnya' => $event->status_sebelumnya,
                            'status_selanjutnya' => $event->status_selanjutnya,
                            'actor_id' => $event->actor_id,
                            'actor_name' => $event->actor_name,
                            'reason' => $event->reason,
                            'occurred_at' => $event->occurred_at?->toDateTimeString(),
                        ])->values()->all()
                        : null,
                ])
                ->values()
                ->all()),

            'riwayat_status' => $this->whenLoaded('riwayatStatus', fn () => $this->riwayatStatus
                ->sortBy('tanggal_perubahan')
                ->map(fn ($history) => [
                    'id_riwayat_status_pesanan' => $history->id_riwayat_status_pesanan,
                    'status_sebelumnya' => $history->status_sebelumnya,
                    'status_selanjutnya' => $history->status_selanjutnya,
                    'keterangan' => $history->keterangan,
                    'actor_id' => $history->id_user,
                    'actor_name' => $history->user?->name,
                    'tanggal_perubahan' => $history->tanggal_perubahan?->toDateTimeString(),
                ])
                ->values()
                ->all()),

            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }

    private function numbers(mixed $value): float
    {
        return round((float) $value, 2);
    }
}
