<?php

namespace App\Services\V2\Report;

use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Register void yang dipakai bersama RPT-12 dan QD-13.
 *
 * Query ini sengaja mempertahankan perilaku audit: soft-deleted baris tetap
 * ikut dihitung, filter periodenya memakai void_at, dan jenis_data memakai
 * filter aktif laporan/KPI.
 */
final class VoidRegisterService
{
    public function __construct(private readonly BiNumberService $numbers)
    {
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function rows(array $period, array $filters): array
    {
        $types = $this->toList($filters['jenis_data'] ?? null);
        $rows = [];

        $sources = [
            'pesanan' => ['table' => 'pesanan', 'key' => 'id_pesanan', 'code' => 'kode_pesanan', 'value' => 'total_harga'],
            'pembayaran' => ['table' => 'pembayaran', 'key' => 'id_pembayaran', 'code' => 'kode_pembayaran', 'value' => 'amount_applied'],
            'pengeluaran' => ['table' => 'pengeluaran', 'key' => 'id_pengeluaran', 'code' => 'kode_pengeluaran', 'value' => 'jumlah'],
            'refund' => ['table' => 'refunds', 'key' => 'id_refund', 'code' => 'kode_refund', 'value' => 'nominal'],
            'tugas' => ['table' => 'antar_jemput', 'key' => 'id_antar_jemput', 'code' => null, 'value' => 'biaya_aktual'],
        ];

        foreach ($sources as $type => $source) {
            if ($types !== [] && ! in_array($type, $types, true)) {
                continue;
            }

            $q = DB::table($source['table'])
                ->select([
                    $source['key'].' as entity_id',
                    $source['code'] ? $source['code'].' as entity_code' : DB::raw('NULL as entity_code'),
                    $source['value'].' as nilai_asal',
                    'void_at',
                    'void_by',
                    'void_reason',
                ])
                ->whereNotNull('void_at')
                ->whereBetween('void_at', [$period['start_db'], $period['end_db']]);

            // Q-28: register void adalah jejak audit, bukan data KPI aktif.
            // Baris yang sudah soft-delete tetap wajib tampil/menghitung di sini.

            foreach ($q->get() as $row) {
                $rows[] = [
                    'jenis_data' => $type,
                    'id_data' => (int) $row->entity_id,
                    'kode_data' => $source['code'] ? (string) $row->entity_code : 'AJ-'.$row->entity_id,
                    'nilai_asal' => $this->numbers->money($row->nilai_asal),
                    'alasan' => (string) ($row->void_reason ?? ''),
                    'waktu_void' => $this->dateValue($row->void_at),
                    'id_pelaku' => $row->void_by === null ? null : (int) $row->void_by,
                    'pelaku' => '',
                ];
            }
        }

        $actorIds = array_values(array_unique(array_filter(array_column($rows, 'id_pelaku'))));
        $actors = [];

        if ($actorIds !== []) {
            foreach (DB::table('users')->whereIn('id', $actorIds)->select('id', 'name')->get() as $user) {
                $actors[(int) $user->id] = (string) $user->name;
            }
        }

        foreach ($rows as &$row) {
            $row['pelaku'] = $actors[$row['id_pelaku']] ?? '';
        }
        unset($row);

        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['waktu_void'], (string) $b['waktu_void']));

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     */
    public function count(array $period, array $filters): int
    {
        return count($this->rows($period, $filters));
    }

    private function dateValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value instanceof CarbonImmutable) {
            return $value->setTimezone(BiClock::TIMEZONE)->format('Y-m-d H:i:s');
        }

        return CarbonImmutable::parse((string) $value, (string) config('app.timezone'))
            ->setTimezone(BiClock::TIMEZONE)
            ->format('Y-m-d H:i:s');
    }

    /**
     * @return list<string>
     */
    private function toList(mixed $value): array
    {
        if (is_array($value)) {
            $items = $value;
        } else {
            $items = explode(',', (string) $value);
        }

        $result = [];

        foreach ($items as $item) {
            $item = trim((string) $item);

            if ($item !== '') {
                $result[] = $item;
            }
        }

        return $result;
    }
}
