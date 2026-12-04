<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\CashAccount;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CashAccountService
{
    public function __construct(
        private readonly BiAuditService $audit,
        private readonly BiAccessService $access,
    ) {
    }

    public function list()
    {
        return CashAccount::query()->orderBy('is_default', 'desc')->orderBy('nama_akun')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): CashAccount
    {
        $this->access->allow($actor, 'bi.finance.cash_accounts.manage');

        return DB::transaction(function () use ($data, $actor): CashAccount {
            $name = trim((string) ($data['nama_akun'] ?? ''));
            if ($name === '') {
                throw ValidationException::withMessages(['nama_akun' => 'Nama akun kas wajib diisi.']);
            }

            $type = (string) ($data['tipe_akun'] ?? 'other');
            if (! in_array($type, ['tunai', 'bank', 'e_wallet', 'other'], true)) {
                throw ValidationException::withMessages(['tipe_akun' => 'Tipe akun kas tidak valid.']);
            }

            $account = CashAccount::create([
                'kode_akun' => $this->generateCode($type),
                'nama_akun' => $name,
                'tipe_akun' => $type,
                'deskripsi' => $data['deskripsi'] ?? null,
                'is_default' => false,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'metadata' => $data['metadata'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->audit->record('cash_account', $account->id_cash_account, 'create', $actor, null, [], $account->toArray());

            return $account;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CashAccount $account, array $data, User $actor): CashAccount
    {
        $this->access->allow($actor, 'bi.finance.cash_accounts.manage');

        return DB::transaction(function () use ($account, $data, $actor): CashAccount {
            $before = $account->toArray();

            if (array_key_exists('nama_akun', $data)) {
                $name = trim((string) $data['nama_akun']);
                if ($name === '') {
                    throw ValidationException::withMessages(['nama_akun' => 'Nama akun kas wajib diisi.']);
                }
                $account->nama_akun = $name;
            }
            if (array_key_exists('tipe_akun', $data)) {
                $type = (string) $data['tipe_akun'];
                if (! in_array($type, ['tunai', 'bank', 'e_wallet', 'other'], true)) {
                    throw ValidationException::withMessages(['tipe_akun' => 'Tipe akun kas tidak valid.']);
                }
                $account->tipe_akun = $type;
            }
            if (array_key_exists('deskripsi', $data)) {
                $account->deskripsi = $data['deskripsi'];
            }
            if (array_key_exists('is_active', $data)) {
                $account->is_active = (bool) $data['is_active'];
            }
            if (array_key_exists('metadata', $data)) {
                $account->metadata = $data['metadata'];
            }

            $account->updated_by = $actor->id;
            $account->save();

            $this->audit->record('cash_account', $account->id_cash_account, 'update', $actor, $data['reason'] ?? null, $before, $account->fresh()->toArray());

            return $account->fresh();
        });
    }

    private function generateCode(string $type): string
    {
        $prefix = match ($type) {
            'tunai' => 'CASH-T',
            'bank' => 'CASH-B',
            'e_wallet' => 'CASH-E',
            default => 'CASH-O',
        };

        do {
            $code = $prefix . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        } while (CashAccount::where('kode_akun', $code)->exists());

        return $code;
    }
}
