<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->kode_pesanan,

            'pelanggan' => [
                'nama' => $this->nama_pelanggan,
                'no_hp' => $this->no_hp,
                'alamat' => $this->alamat,
            ],

            'tanggal_masuk' => $this->tanggal_masuk,
            'estimasi_selesai' => $this->estimasi_selesai,
            'tanggal_selesai' => $this->tanggal_selesai,

            'status_pesanan' => $this->status_pesanan,

            'subtotal' => (float) $this->subtotal,
            'diskon' => (float) $this->diskon,
            'total_harga' => (float) $this->total_harga,

            'total_terbayar' => (float) $this->pembayaran
                ->where('status_pembayaran', 'berhasil')
                ->sum('jumlah_bayar'),

            'sisa_pembayaran' => max(
                0,
                (float) $this->total_harga - (float) $this->pembayaran
                    ->where('status_pembayaran', 'berhasil')
                    ->sum('jumlah_bayar')
            ),

            // Refund: dasar amount_applied, tidak ubah kontrak total_terbayar.
            'total_pembayaran_applied' => round((float) $this->pembayaran
                ->where('status_pembayaran', 'berhasil')
                ->where('void_at', null)
                ->sum('amount_applied'), 2),
            'total_refund_aktif' => round((float) $this->refunds
                ->whereNotIn('status', ['ditolak', 'void'])
                ->sum('nominal'), 2),
            'sisa_nominal_refund' => round(max(0, (float) $this->pembayaran
                ->where('status_pembayaran', 'berhasil')
                ->where('void_at', null)
                ->sum('amount_applied') - (float) $this->refunds
                ->whereNotIn('status', ['ditolak', 'void'])
                ->sum('nominal')), 2),
            'refund_aktif' => $this->refunds
                ->whereNotIn('status', ['ditolak', 'void'])
                ->sortByDesc('created_at')
                ->values()
                ->map(fn ($refund) => [
                    'id_refund' => $refund->id_refund,
                    'kode_refund' => $refund->kode_refund,
                    'id_pesanan' => $refund->id_pesanan,
                    'id_pembayaran' => $refund->id_pembayaran,
                    'jenis_refund' => $refund->jenis_refund,
                    'nominal' => round((float) $refund->nominal, 2),
                    'metode' => $refund->metode,
                    'status' => $refund->status,
                    'alasan' => $refund->alasan,
                    'requested_by' => $refund->requested_by,
                    'approved_at' => $refund->approved_at?->toDateTimeString(),
                    'paid_at' => $refund->paid_at?->toDateTimeString(),
                    'created_at' => $refund->created_at?->toDateTimeString(),
                ])->all(),

            'catatan' => $this->catatan,

            'pembayaran' => $this->whenLoaded(
                'pembayaran',
                fn () => PaymentResource::collection(
                    $this->pembayaran->sortByDesc('tanggal_pembayaran')->values()
                )
            ),

            'detail_pesanan' => $this->whenLoaded(
                'detailPesanan',
                fn () => $this->detailPesanan->map(fn ($detail) => [
                    'id_detail_pesanan' => $detail->id_detail_pesanan,
                    'id_layanan' => $detail->id_layanan,
                    'nama_layanan' => $detail->nama_layanan,
                    'harga_satuan' => (float) $detail->harga_satuan,
                    'jumlah' => (float) $detail->jumlah,
                    'satuan' => $detail->satuan,
                    'subtotal' => (float) $detail->subtotal,
                    'catatan' => $detail->catatan,
                    'jenis_finishing' => $detail->layanan?->jenis_finishing,

                    'proses_laundry' => $detail->prosesLaundry ? [
                        'id_proses_laundry' => $detail->prosesLaundry->id_proses_laundry,
                        'status_proses' => $detail->prosesLaundry->status_proses,
                        'mulai_proses' => $detail->prosesLaundry->mulai_proses,
                        'selesai_proses' => $detail->prosesLaundry->selesai_proses,
                        'petugas' => $detail->prosesLaundry->user?->name,
                        'riwayat_proses' => $detail->prosesLaundry->relationLoaded('riwayatProses')
                            ? $detail->prosesLaundry->riwayatProses
                                ->sortBy('tanggal_perubahan')
                                ->values()
                                ->map(fn ($riwayat) => [
                                    'status_sebelumnya' => $riwayat->status_sebelumnya,
                                    'status_selanjutnya' => $riwayat->status_selanjutnya,
                                    'keterangan' => $riwayat->keterangan,
                                    'tanggal_perubahan' => $riwayat->tanggal_perubahan,
                                    'user' => $riwayat->user?->name,
                                ])
                            : [],
                    ] : null,
                ])
            ),

            'riwayat_status' => $this->whenLoaded(
                'riwayatStatus',
                fn () => $this->riwayatStatus->map(fn ($riwayat) => [
                    'status_sebelumnya' => $riwayat->status_sebelumnya,
                    'status_selanjutnya' => $riwayat->status_selanjutnya,
                    'keterangan' => $riwayat->keterangan,
                    'tanggal_perubahan' => $riwayat->tanggal_perubahan,
                    'user' => $riwayat->user?->name,
                ])
            ),

            'antar_jemput' => $this->whenLoaded(
                'antarJemput',
                fn () => $this->antarJemput->map(fn ($task) => [
                    'id_antar_jemput' => $task->id_antar_jemput,
                    'jenis_antar_jemput' => $task->jenis_antar_jemput,
                    'status_antar_jemput' => $task->status_antar_jemput,
                    'jadwal' => $task->jadwal,
                    'alamat_tujuan' => $task->alamat_tujuan,
                    'kurir' => $task->kurir?->name,
                ])
            ),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
