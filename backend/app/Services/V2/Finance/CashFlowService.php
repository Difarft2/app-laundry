<?php

namespace App\Services\V2\Finance;

use App\Models\V2\CashAccount;
use App\Models\V2\CashLedgerEntry;
use App\Services\V2\Shared\BiNumberService;

final class CashFlowService
{
    public function __construct(
        private readonly BiNumberService $numbers,
        private readonly CashLedgerService $ledger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function summarize(?int $cashAccountId = null, ?string $from = null, ?string $to = null): array
    {
        $accounts = CashAccount::query()
            ->when($cashAccountId, fn ($q) => $q->where('id_cash_account', $cashAccountId))
            ->orderBy('nama_akun')
            ->get();

        $rows = [];
        $totals = ['opening_balance' => 0.0, 'cash_in' => 0.0, 'cash_out' => 0.0, 'transfer_in' => 0.0, 'transfer_out' => 0.0, 'ending_balance' => 0.0];

        foreach ($accounts as $account) {
            $baseOpening = $this->numbers->money($this->ledger->activeOpeningBalanceAmount($account));
            $prePeriodNet = 0.0;
            if ($from) {
                $before = CashLedgerEntry::query()
                    ->where('cash_account_id', $account->id_cash_account)
                    ->where('status', 'posted')
                    ->whereDate('occurred_at', '<', $from)
                    ->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='external_in' THEN amount ELSE 0 END),0) as cash_in")
                    ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='external_out' THEN amount ELSE 0 END),0) as cash_out")
                    ->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='transfer_in' THEN amount ELSE 0 END),0) as transfer_in")
                    ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='transfer_out' THEN amount ELSE 0 END),0) as transfer_out")
                    ->first();
                $prePeriodNet = $this->numbers->money(
                    (float) ($before->cash_in ?? 0) - (float) ($before->cash_out ?? 0)
                    + (float) ($before->transfer_in ?? 0) - (float) ($before->transfer_out ?? 0)
                );
            }
            $opening = $this->numbers->money($baseOpening + $prePeriodNet);

            $query = CashLedgerEntry::query()
                ->where('cash_account_id', $account->id_cash_account)
                ->where('status', 'posted');
            if ($from) $query->whereDate('occurred_at', '>=', $from);
            if ($to) $query->whereDate('occurred_at', '<=', $to);
            $posted = $query->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='external_in' THEN amount ELSE 0 END),0) as cash_in")
                ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='external_out' THEN amount ELSE 0 END),0) as cash_out")
                ->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='transfer_in' THEN amount ELSE 0 END),0) as transfer_in")
                ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='transfer_out' THEN amount ELSE 0 END),0) as transfer_out")
                ->first();

            $cashIn = $this->numbers->money($posted->cash_in ?? 0);
            $cashOut = $this->numbers->money($posted->cash_out ?? 0);
            $transferIn = $this->numbers->money($posted->transfer_in ?? 0);
            $transferOut = $this->numbers->money($posted->transfer_out ?? 0);
            $ending = $this->numbers->money($opening + $cashIn - $cashOut + $transferIn - $transferOut);

            $row = [
                'cash_account_id' => $account->id_cash_account,
                'nama_akun' => $account->nama_akun,
                'opening_balance' => $opening,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'transfer_in' => $transferIn,
                'transfer_out' => $transferOut,
                'ending_balance' => $ending,
            ];
            $rows[] = $row;
            foreach ($totals as $k => $v) $totals[$k] = $this->numbers->money($v + $row[$k]);
        }

        return [
            'period' => ['from' => $from, 'to' => $to],
            'accounts' => $rows,
            'totals' => $totals,
            'formula' => 'Saldo Akhir = Saldo Awal + Kas Masuk - Kas Keluar + Transfer Masuk - Transfer Keluar',
        ];
    }
}
