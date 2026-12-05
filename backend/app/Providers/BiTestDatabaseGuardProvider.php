<?php

namespace App\Providers;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class BiTestDatabaseGuardProvider extends ServiceProvider
{
    /**
     * Commands that can create, mutate, or seed schema/data.
     */
    private const PROTECTED_COMMANDS = [
        'db:seed',
        'db:wipe',
        'migrate',
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'migrate:status',
        'phpunit',
        'test',
    ];

    private const TEST_CONNECTION = 'mysql';

    private const TEST_DATABASE = 'laundry_phase1_test';

    /**
     * Explicit, auditable confirmation required outside APP_ENV=testing.
     */
    private const CONFIRMATION_ENV = 'BI_DB_MIGRATION_TARGET';

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $command = (string) $event->command;

            if (! in_array($command, self::PROTECTED_COMMANDS, true)) {
                return;
            }

            // Tidak semua command Laravel (mis. `test`) mendefinisikan opsi
            // `database`. Hanya baca opsi jika command benar-benar menyediakannya;
            // proteksi database tidak dilemahkan, tetap pakai koneksi default.
            $requestedConnection = $event->input->hasOption('database')
                ? $event->input->getOption('database')
                : null;
            $connection = is_string($requestedConnection) && $requestedConnection !== ''
                ? $requestedConnection
                : (string) config('database.default');

            $database = (string) config("database.connections.{$connection}.database");

            if ($this->app->environment('testing')) {
                if ($connection !== self::TEST_CONNECTION || $database !== self::TEST_DATABASE) {
                    throw new RuntimeException(
                        "BI database guard: '{$command}' hanya boleh dijalankan pada mysql/laundry_phase1_test. "
                        ."Koneksi terdeteksi: {$connection}/{$database}."
                    );
                }

                return;
            }

            $confirmedTarget = $this->confirmedTarget();

            if ($confirmedTarget === null) {
                throw new RuntimeException(
                    "BI database guard: '{$command}' menolak koneksi non-testing {$connection}/{$database} "
                    .'tanpa konfirmasi target eksplisit. Tetapkan '.self::CONFIRMATION_ENV
                    ." tepat sama dengan nama database target sebelum melanjutkan."
                );
            }

            if (! hash_equals($confirmedTarget, $database)) {
                throw new RuntimeException(
                    "BI database guard: konfirmasi '".self::CONFIRMATION_ENV."' ({$confirmedTarget}) "
                    ."tidak cocok dengan database terkonfigurasi ({$database}). Perintah dibatalkan."
                );
            }

            Log::warning('bi.database_guard.non_testing_confirmed', [
                'command' => $command,
                'connection' => $connection,
                'database' => $database,
                'environment' => $this->app->environment(),
            ]);
        });
    }

    private function confirmedTarget(): ?string
    {
        $value = env(self::CONFIRMATION_ENV);

        if (! is_string($value) || $value === '') {
            $fromEnvironment = getenv(self::CONFIRMATION_ENV);
            $value = $fromEnvironment === false ? '' : $fromEnvironment;
        }

        return $value !== '' ? $value : null;
    }
}
