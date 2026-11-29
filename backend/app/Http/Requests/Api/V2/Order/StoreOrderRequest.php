<?php

namespace App\Http\Requests\Api\V2\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama_pelanggan' => ['required', 'string', 'max:150'],
            'no_hp' => ['required', 'string', 'max:20'],
            'alamat' => ['nullable', 'string'],
            'tanggal_masuk' => ['sometimes', 'date'],
            'estimasi_selesai' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string'],

            'provinsi_code' => ['nullable', 'string', 'max:50'],
            'kota_kabupaten_code' => ['nullable', 'string', 'max:50'],
            'kecamatan_code' => ['nullable', 'string', 'max:50'],

            'fulfillment_type' => ['sometimes', 'nullable', Rule::in(['delivery', 'dropoff', 'pickup_outlet'])],
            'nama_penerima' => ['nullable', 'string', 'max:150'],
            'bukti_serah_terima' => ['nullable', 'string', 'max:255'],

            'tipe_diskon' => ['sometimes', 'nullable', Rule::in(['persen', 'nominal'])],
            'nilai_diskon' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'diskon' => ['sometimes', 'nullable', 'numeric', 'min:0'],

            'detail_pesanan' => ['required', 'array', 'min:1'],
            'detail_pesanan.*.id_layanan' => [
                'required',
                'integer',
                Rule::exists('layanan', 'id_layanan')->where('is_active', true),
            ],
            'detail_pesanan.*.jumlah' => ['required', 'numeric', 'gt:0'],
            'detail_pesanan.*.satuan' => ['nullable', 'string', 'max:20'],
            'detail_pesanan.*.nama_layanan' => ['nullable', 'string', 'max:150'],
            'detail_pesanan.*.catatan' => ['nullable', 'string'],

            'pembayaran' => ['sometimes', 'array'],
            'pembayaran.id_metode_pembayaran' => [
                'required_with:pembayaran',
                'integer',
                'exists:metode_pembayaran,id_metode_pembayaran',
            ],
            'pembayaran.jumlah_bayar' => ['required_with:pembayaran', 'numeric', 'min:0'],
            'pembayaran.amount_received' => ['nullable', 'numeric', 'min:0'],
            'pembayaran.jenis_pembayaran' => ['nullable', 'string', 'max:50'],
            'pembayaran.catatan' => ['nullable', 'string'],
            'pembayaran.idempotency_key' => ['nullable', 'uuid'],
            // Owner decision #5/#19: retry parent is internal only.
            'pembayaran.parent_attempt_id' => ['prohibited'],

            // Legacy/top-level payment keys are accepted and forwarded to
            // PaymentAttemptService without recalculating any payment amount.
            'cara_bayar' => ['sometimes', Rule::in(['now', 'later'])],
            'id_metode_pembayaran' => ['nullable', 'integer', 'exists:metode_pembayaran,id_metode_pembayaran'],
            'jumlah_bayar' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pembayaran.parent_attempt_id.prohibited' => 'Pembayaran ulang hanya melalui endpoint pembayaran ulang.',
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('tipe_diskon') === 'persen' && (float) $this->input('nilai_diskon', 0) > 100) {
                    $validator->errors()->add('nilai_diskon', 'Diskon persen tidak boleh lebih dari 100.');
                }

                if ($this->filled('tipe_diskon') && ! $this->filled('nilai_diskon') && ! $this->filled('diskon')) {
                    $validator->errors()->add('nilai_diskon', 'Nilai diskon wajib diisi ketika tipe diskon ditentukan.');
                }

                if ($this->input('cara_bayar') === 'now' && ! $this->filled('pembayaran')) {
                    if (! $this->filled('id_metode_pembayaran')) {
                        $validator->errors()->add('id_metode_pembayaran', 'Metode pembayaran wajib dipilih saat bayar sekarang.');
                    }

                    $jumlah = $this->input('jumlah_bayar');

                    if ($jumlah === null || (float) $jumlah <= 0) {
                        $validator->errors()->add('jumlah_bayar', 'Jumlah bayar wajib lebih dari nol saat bayar sekarang.');
                    }
                }

                foreach ($this->input('detail_pesanan', []) as $index => $line) {
                    if (! is_array($line) || ! isset($line['id_layanan'])) {
                        continue;
                    }

                    $layanan = \App\Models\Layanan::find($line['id_layanan']);
                    $jumlah = $line['jumlah'] ?? null;

                    if (! $layanan || ! is_numeric($jumlah)) {
                        continue;
                    }

                    if ($layanan->jenis_layanan === 'satuan' && (float) $jumlah != (int) $jumlah) {
                        $validator->errors()->add(
                            "detail_pesanan.$index.jumlah",
                            'Jumlah layanan satuan harus bilangan bulat.'
                        );
                    }
                }
            },
        ];
    }
}
