<?php

namespace App\Services\Order;

/**
 * Aturan transisi status yang dipakai bersama oleh alur V1 dan V2.
 *
 * Status utama pesanan sengaja disederhanakan menjadi menunggu → diproses →
 * finishing → selesai. Tahapan proses laundry tetap dipantau lebih rinci pada
 * tabel proses_laundry tanpa mengubah status utama Core.
 */
final class OrderStatusFlow
{
    /** Transisi status utama pesanan. */
    private const MAIN = [
        'menunggu' => ['diproses', 'dibatalkan'],
        'diproses' => ['finishing'],
        'finishing' => ['siap_diambil', 'selesai'],
        'siap_diambil' => ['selesai'],
        'selesai' => [],
        'dibatalkan' => [],
    ];

    /** Transisi tahapan proses laundry. */
    private const PROCESS = [
        'menunggu' => ['pencucian'],
        'pencucian' => ['pengeringan'],
        'pengeringan' => ['finishing'],
        'finishing' => ['selesai'],
        'selesai' => [],
    ];

    /** Status proses laundry yang setara dengan setiap status pesanan. */
    private const PROCESS_OF_MAIN = [
        'menunggu' => 'menunggu',
        'diproses' => 'pencucian',
        'finishing' => 'finishing',
        'siap_diambil' => 'finishing',
        'selesai' => 'selesai',
        'dibatalkan' => null,
    ];

    /** Status pesanan yang setara dengan setiap tahapan proses laundry. */
    private const MAIN_OF_PROCESS = [
        'menunggu' => 'menunggu',
        'pencucian' => 'diproses',
        'pengeringan' => 'diproses',
        'finishing' => 'finishing',
        'selesai' => 'selesai',
    ];

    /**
     * @return list<string>
     */
    public function processStatuses(): array
    {
        return array_keys(self::MAIN_OF_PROCESS);
    }

    /**
     * @return list<string>
     */
    public function mainTransitions(string $status): array
    {
        return self::MAIN[$status] ?? [];
    }

    public function canChangeMain(string $from, string $to): bool
    {
        return in_array($to, $this->mainTransitions($from), true);
    }

    /**
     * @return list<string>
     */
    public function processTransitions(string $status): array
    {
        return self::PROCESS[$status] ?? [];
    }

    public function canChangeProcess(string $from, string $to): bool
    {
        return in_array($to, $this->processTransitions($from), true);
    }

    public function processOfMain(string $status): ?string
    {
        return self::PROCESS_OF_MAIN[$status] ?? null;
    }

    public function mainOfProcess(string $status): ?string
    {
        return self::MAIN_OF_PROCESS[$status] ?? null;
    }
}
