<?php

namespace Tests\Feature\V2;

use App\Models\V2\FinanceSummaryRun;
use App\Models\V2\FinanceSummarySnapshot;
use App\Models\V2\FinanceSummaryWindow;
use App\Services\V2\Finance\FinanceSummaryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Carbon\Carbon;

class FinanceP5ConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = [];

    protected function setClock(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function workerScriptPath(): string
    {
        $path = sys_get_temp_dir() . '/opencode_p5_summary_worker.php';
        $code = <<<'WORKER'
<?php
require __DIR__ . '/vendor/autoload.php';
// __DIR__ will be replaced
WORKER;
        return $path;
    }

    private function runWorker(array $payload): array
    {
        $base = base_path();
        $script = sys_get_temp_dir() . '/opencode_p5_summary_worker_' . getmypid() . '_' . uniqid() . '.php';
        $payloadB64 = base64_encode(json_encode($payload));
        $php = <<<'PHP'
<?php
$base = __BASE__;
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$payload = json_decode(base64_decode('__PAYLOAD__'), true);
$svc = app(App\Services\V2\Finance\FinanceSummaryService::class);
$barrierDir = $payload['barrier_dir'] ?? null;
$barrierCount = (int)($payload['barrier_count'] ?? 0);
if ($barrierDir) {
    @mkdir($barrierDir, 0777, true);
    file_put_contents($barrierDir . '/' . getmypid() . '.ready', '1');
    $deadline = microtime(true) + 30;
    while (count(glob($barrierDir . '/*.ready')) < $barrierCount) {
        if (microtime(true) > $deadline) { echo json_encode(['ok'=>false,'error'=>'barrier timeout']); exit(3); }
        usleep(10000);
    }
}
$action = $payload['action'];
try {
    if ($action === 'runWindow') {
        $r = $svc->runWindow($payload['summary_type'], $payload['start'], $payload['end'], $payload['trigger_type'], null, $payload['reason'] ?? null, (bool)($payload['is_regenerate'] ?? false), null);
        echo json_encode(['ok'=>true,'deduped'=>$r['deduped'],'snapshot_id'=>$r['snapshot']->id_finance_summary_snapshot,'snapshot_version'=>$r['snapshot']->snapshot_version,'run_id'=>$r['run']->id_finance_summary_run,'run_status'=>$r['run']->status]);
    } elseif ($action === 'regenerate') {
        $snapshot = App\Models\V2\FinanceSummarySnapshot::query()->findOrFail($payload['snapshot_id']);
        $r = $svc->regenerate($snapshot, ['reason' => $payload['reason'] ?? 'concurrency test'], App\Models\User::query()->first() ?? new App\Models\User(['name'=>'system']));
        echo json_encode(['ok'=>true,'snapshot_id'=>$r['snapshot_id'] ?? null,'snapshot_version'=>$r['snapshot_version'] ?? null]);
    } elseif ($action === 'regenerate_internal') {
        $snapshot = App\Models\V2\FinanceSummarySnapshot::query()->findOrFail($payload['snapshot_id']);
        $actor = App\Models\User::query()->first();
        $r = $svc->runWindow($snapshot->summary_type, $snapshot->period_start->toDateString(), $snapshot->period_end->toDateString(), 'regenerate', $actor, $payload['reason'] ?? 'concurrency', true, $snapshot);
        echo json_encode(['ok'=>true,'snapshot_id'=>$r['snapshot']->id_finance_summary_snapshot,'snapshot_version'=>$r['snapshot']->snapshot_version]);
    } else {
        echo json_encode(['ok'=>false,'error'=>'unknown action']);
    }
} catch (Throwable $e) {
    echo json_encode(['ok'=>false,'error'=>get_class($e).': '.$e->getMessage()]);
}
PHP;
        $php = str_replace('__BASE__', var_export($base, true), $php);
        $php = str_replace('__PAYLOAD__', $payloadB64, $php);
        file_put_contents($script, $php);
        $env = array_merge($_ENV, $_SERVER);
        $env['APP_ENV'] = 'testing';
        $env['DB_DATABASE'] = env('DB_DATABASE', 'laundry_phase1_test');
        $env['DB_CONNECTION'] = env('DB_CONNECTION', 'mysql');
        $env['DB_HOST'] = env('DB_HOST', '127.0.0.1');
        $env['DB_PORT'] = (string) env('DB_PORT', '3306');
        $env['DB_USERNAME'] = env('DB_USERNAME', 'laundry_user');
        $env['DB_PASSWORD'] = (string) env('DB_PASSWORD', 'password123');
        $descriptors = [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']];
        $proc = proc_open([PHP_BINARY, $script], $descriptors, $pipes, $base, $env);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        @unlink($script);
        $decoded = json_decode(trim($out), true);
        return ['code' => $code, 'out' => $out, 'err' => $err, 'json' => $decoded];
    }

    private function runWorkersConcurrently(array $payloads): array
    {
        $base = base_path();
        $barrierDir = sys_get_temp_dir() . '/opencode_p5_barrier_' . uniqid();
        @mkdir($barrierDir, 0777, true);
        $procs = [];
        foreach ($payloads as $i => $payload) {
            $payload['barrier_dir'] = $barrierDir;
            $payload['barrier_count'] = count($payloads);
            $script = sys_get_temp_dir() . '/opencode_p5_summary_worker_' . getmypid() . '_' . $i . '_' . uniqid() . '.php';
            $payloadB64 = base64_encode(json_encode($payload));
            $php = <<<'PHP'
<?php
$base = __BASE__;
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$payload = json_decode(base64_decode('__PAYLOAD__'), true);
$svc = app(App\Services\V2\Finance\FinanceSummaryService::class);
$barrierDir = $payload['barrier_dir'] ?? null;
$barrierCount = (int)($payload['barrier_count'] ?? 0);
if ($barrierDir) {
    @mkdir($barrierDir, 0777, true);
    file_put_contents($barrierDir . '/' . getmypid() . '_' . uniqid() . '.ready', '1');
    $deadline = microtime(true) + 30;
    while (count(glob($barrierDir . '/*.ready')) < $barrierCount) {
        if (microtime(true) > $deadline) { echo json_encode(['ok'=>false,'error'=>'barrier timeout']); exit(3); }
        usleep(10000);
    }
}
$action = $payload['action'];
try {
    if ($action === 'runWindow') {
        $r = $svc->runWindow($payload['summary_type'], $payload['start'], $payload['end'], $payload['trigger_type'], null, $payload['reason'] ?? null, (bool)($payload['is_regenerate'] ?? false), null);
        echo json_encode(['ok'=>true,'deduped'=>$r['deduped'],'snapshot_id'=>$r['snapshot']->id_finance_summary_snapshot,'snapshot_version'=>$r['snapshot']->snapshot_version,'run_id'=>$r['run']->id_finance_summary_run,'run_status'=>$r['run']->status]);
    } elseif ($action === 'regenerate_internal') {
        $snapshot = App\Models\V2\FinanceSummarySnapshot::query()->findOrFail($payload['snapshot_id']);
        $actor = App\Models\User::query()->first();
        $r = $svc->runWindow($snapshot->summary_type, $snapshot->period_start->toDateString(), $snapshot->period_end->toDateString(), 'regenerate', $actor, $payload['reason'] ?? 'concurrency', true, $snapshot);
        echo json_encode(['ok'=>true,'deduped'=>false,'snapshot_id'=>$r['snapshot']->id_finance_summary_snapshot,'snapshot_version'=>$r['snapshot']->snapshot_version,'run_id'=>$r['run']->id_finance_summary_run]);
    } else {
        echo json_encode(['ok'=>false,'error'=>'unknown action']);
    }
} catch (Throwable $e) {
    echo json_encode(['ok'=>false,'error'=>get_class($e).': '.$e->getMessage(),'class'=>get_class($e)]);
}
PHP;
            $php = str_replace('__BASE__', var_export($base, true), $php);
            $php = str_replace('__PAYLOAD__', base64_encode(json_encode($payload)), $php);
            file_put_contents($script, $php);
            $envBase = array_merge($_ENV, $_SERVER);
            $env = [];
            foreach ($envBase as $k => $v) {
                if (is_scalar($v) || $v === null) $env[(string)$k] = (string)($v ?? '');
            }
            $env['APP_ENV'] = 'testing';
            $env['DB_DATABASE'] = (string) env('DB_DATABASE', 'laundry_phase1_test');
            $env['DB_CONNECTION'] = (string) env('DB_CONNECTION', 'mysql');
            $env['DB_HOST'] = (string) env('DB_HOST', '127.0.0.1');
            $env['DB_PORT'] = (string) env('DB_PORT', '3306');
            $env['DB_USERNAME'] = (string) env('DB_USERNAME', 'laundry_user');
            $env['DB_PASSWORD'] = (string) env('DB_PASSWORD', 'password123');
            $env['P5_WINDOW_RACE_DIR'] = sys_get_temp_dir() . '/p5_window_race';
            $env['P5_WINDOW_RACE_COUNT'] = '2';
            $descriptors = [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']];
            $proc = proc_open([PHP_BINARY, $script], $descriptors, $pipes, $base, $env);
            fclose($pipes[0]);
            $procs[] = ['proc'=>$proc,'pipes'=>$pipes,'script'=>$script];
        }
        $results = [];
        foreach ($procs as $p) {
            $out = stream_get_contents($p['pipes'][1]);
            $err = stream_get_contents($p['pipes'][2]);
            fclose($p['pipes'][1]);
            fclose($p['pipes'][2]);
            $code = proc_close($p['proc']);
            @unlink($p['script']);
            $results[] = ['code'=>$code,'out'=>$out,'err'=>$err,'json'=>json_decode(trim($out), true)];
        }
        foreach (glob($barrierDir . '/*') ?: [] as $f) @unlink($f);
        @rmdir($barrierDir);
        return $results;
    }

    public function test_two_processes_create_same_logical_window_concurrently(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $identity = 'daily|2027-07-01|2027-07-01|Asia/Jakarta|p5-summary-v1|p3p4p5-v1';
        DB::table('finance_summary_runs')->where('logical_window_identity', $identity)->delete();
        DB::table('finance_summary_snapshots')->where('logical_window_identity', $identity)->delete();
        DB::table('finance_summary_windows')->where('logical_window_identity', $identity)->delete();

        $results = $this->runWorkersConcurrently([
            ['action'=>'runWindow','summary_type'=>'daily','start'=>'2027-07-01','end'=>'2027-07-01','trigger_type'=>'scheduled','reason'=>'race'],
            ['action'=>'runWindow','summary_type'=>'daily','start'=>'2027-07-01','end'=>'2027-07-01','trigger_type'=>'scheduled','reason'=>'race'],
        ]);

        foreach ($results as $r) {
            $this->assertTrue($r['json']['ok'] ?? false, 'Worker failed: ' . ($r['out'] ?? '') . ' ERR: ' . ($r['err'] ?? ''));
        }

        $windows = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->get();
        $this->assertCount(1, $windows);
        $window = $windows->first();
        $snapshots = FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->get();
        $this->assertCount(1, $snapshots);
        $snapshot = $snapshots->first();
        $this->assertSame(1, (int)$snapshot->snapshot_version);
        $this->assertTrue((bool)$snapshot->is_current);
        $this->assertSame($snapshot->id_finance_summary_snapshot, $window->current_snapshot_id);
        $this->assertSame(1, (int)$window->current_snapshot_version);

        $runStatuses = FinanceSummaryRun::query()->where('logical_window_identity', $identity)->pluck('status')->all();
        foreach ($runStatuses as $st) {
            $this->assertContains($st, ['completed','completed_with_warnings']);
        }
    }

    private function createV1Snapshot(string $start): array
    {
        $svc = app(FinanceSummaryService::class);
        $r = $svc->runWindow('daily', $start, $start, 'scheduled', null, 'seed', false);
        return ['snapshot' => $r['snapshot']->fresh(), 'run' => $r['run']->fresh()];
    }

    public function test_scheduler_concurrent_with_regenerate(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $start = '2027-08-01';
        $seed = $this->createV1Snapshot($start);
        $identity = $seed['snapshot']->logical_window_identity;

        $results = $this->runWorkersConcurrently([
            ['action'=>'runWindow','summary_type'=>'daily','start'=>$start,'end'=>$start,'trigger_type'=>'scheduled','reason'=>'sched'],
            ['action'=>'regenerate_internal','snapshot_id'=>$seed['snapshot']->id_finance_summary_snapshot,'reason'=>'regen concurrent'],
        ]);

        foreach ($results as $r) {
            $this->assertTrue($r['json']['ok'] ?? false, 'Worker failed: ' . ($r['out'] ?? '') . ' ERR: ' . ($r['err'] ?? ''));
        }

        $windows = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->get();
        $this->assertCount(1, $windows);
        $snapshots = FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->orderBy('snapshot_version')->get();
        $this->assertCount(2, $snapshots);
        $this->assertSame(1, (int)$snapshots[0]->snapshot_version);
        $this->assertFalse((bool)$snapshots[0]->is_current);
        $this->assertSame(2, (int)$snapshots[1]->snapshot_version);
        $this->assertTrue((bool)$snapshots[1]->is_current);
        $this->assertSame($snapshots[0]->id_finance_summary_snapshot, $snapshots[1]->supersedes_snapshot_id);
        $window = $windows->first()->fresh();
        $this->assertSame($snapshots[1]->id_finance_summary_snapshot, $window->current_snapshot_id);
        $this->assertSame(2, (int)$window->current_snapshot_version);
    }

    public function test_two_regenerates_concurrent(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $start = '2027-08-02';
        $seed = $this->createV1Snapshot($start);
        $identity = $seed['snapshot']->logical_window_identity;

        $results = $this->runWorkersConcurrently([
            ['action'=>'regenerate_internal','snapshot_id'=>$seed['snapshot']->id_finance_summary_snapshot,'reason'=>'regen 1'],
            ['action'=>'regenerate_internal','snapshot_id'=>$seed['snapshot']->id_finance_summary_snapshot,'reason'=>'regen 2'],
        ]);

        $oks = array_filter($results, fn($r) => ($r['json']['ok'] ?? false) === true);
        $fails = array_filter($results, fn($r) => ($r['json']['ok'] ?? false) !== true);
        $this->assertCount(1, $oks, 'Exactly one regenerate should succeed. Results: ' . json_encode($results));
        $this->assertCount(1, $fails);
        $failMsg = $fails[array_key_first($fails)]['json']['error'] ?? '';
        $this->assertStringContainsString('Hanya snapshot current yang dapat diregenerasi', $failMsg);

        $snapshots = FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->orderBy('snapshot_version')->get();
        $this->assertCount(2, $snapshots);
        $this->assertTrue((bool)$snapshots[1]->is_current);
        $this->assertFalse((bool)$snapshots[0]->is_current);
        $window = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->firstOrFail();
        $this->assertSame($snapshots[1]->id_finance_summary_snapshot, $window->current_snapshot_id);
        $this->assertSame(2, (int)$window->current_snapshot_version);
        $this->assertSame(1, FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->where('is_current', true)->count());
    }

    public function test_normal_retry_after_regenerate_returns_current_snapshot(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $start = '2027-08-03';
        $seed = $this->createV1Snapshot($start);
        $svc = app(FinanceSummaryService::class);
        $actor = \App\Models\User::factory()->create(['name'=>'Owner']);
        $regen = $svc->regenerate($seed['snapshot']->fresh(), ['reason' => 'regen'], $actor);

        $retry = $svc->runWindow('daily', $start, $start, 'scheduled', null, 'retry', false);
        $this->assertTrue($retry['deduped']);
        $this->assertSame($regen['snapshot_id'], $retry['snapshot']->id_finance_summary_snapshot);
        $this->assertSame(2, (int)$retry['snapshot']->snapshot_version);

        $identity = $seed['snapshot']->logical_window_identity;
        $this->assertSame(1, FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->count());
        $this->assertSame(2, FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->count());
        $this->assertSame(1, FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->where('is_current', true)->count());
    }

    public function test_injected_transaction_failure_then_retry_has_no_partial_state(): void
    {
        $this->setClock('2026-12-02 09:00:00');
        $start = '2027-08-04';
        $identity = 'daily|2027-08-04|2027-08-04|Asia/Jakarta|p5-summary-v1|p3p4p5-v1';

        $failing = new class(app(\App\Services\V2\Shared\BiClock::class), app(\App\Services\V2\Shared\BiPeriodService::class), app(\App\Services\V2\Shared\BiNumberService::class), app(\App\Services\V2\Shared\BiAuditService::class), app(\App\Services\V2\Finance\P3FinanceReportService::class), app(\App\Services\V2\Finance\FinanceBudgetService::class), app(\App\Services\V2\Finance\FinanceTargetService::class), app(\App\Services\V2\Finance\FinanceReconciliationService::class)) extends FinanceSummaryService {
            public bool $shouldFail = true;
            protected function buildPayload(string $summaryType, string $start, string $end, string $tz, string $triggerType, ?\App\Models\User $actor, FinanceSummaryRun $run, ?FinanceSummarySnapshot $current): array
            {
                if ($this->shouldFail) {
                    throw new \RuntimeException('Injected failure for concurrency test');
                }
                return parent::buildPayload($summaryType, $start, $end, $tz, $triggerType, $actor, $run, $current);
            }
        };
        $this->app->instance(FinanceSummaryService::class, $failing);

        try {
            $failing->runWindow('daily', $start, $start, 'scheduled', null, 'fail', false);
            $this->fail('Expected injected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Injected failure for concurrency test', $e->getMessage());
        }

        // Rollback should leave no partial snapshot/window pointer update for this failed run.
        $this->assertSame(0, FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->count());
        $window = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->first();
        // Window may exist (created in small tx) but must have no current snapshot.
        if ($window) {
            $this->assertNull($window->current_snapshot_id);
            $this->assertNull($window->current_snapshot_version);
        }
        // Run is in the same transaction as snapshot build; rollback means no partial run record.
        $this->assertSame(0, FinanceSummaryRun::query()->where('logical_window_identity', $identity)->where('status', 'running')->count());
        $this->assertSame(0, FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->whereNotNull('id_finance_summary_snapshot')->count());

        // Retry should succeed and produce consistent state.
        $failing->shouldFail = false;
        $retry = $failing->runWindow('daily', $start, $start, 'scheduled', null, 'retry after fail', false);
        $this->assertFalse($retry['deduped']);
        $this->assertSame(1, (int)$retry['snapshot']->snapshot_version);
        $this->assertTrue((bool)$retry['snapshot']->is_current);
        $window = FinanceSummaryWindow::query()->where('logical_window_identity', $identity)->firstOrFail();
        $this->assertSame($retry['snapshot']->id_finance_summary_snapshot, $window->current_snapshot_id);
        $this->assertSame(1, (int)$window->current_snapshot_version);
        $this->assertSame(1, FinanceSummarySnapshot::query()->where('logical_window_identity', $identity)->count());
    }
}
