<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceSummaryRun extends Model
{
    protected $table = 'finance_summary_runs';
    protected $primaryKey = 'id_finance_summary_run';
    protected $fillable = ['window_id','logical_window_identity','summary_type','period_start','period_end','timezone','schema_version','source_version','trigger_type','status','snapshot_id','requested_by','requested_by_name','reason','metadata','error_message','started_at','finished_at'];
    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'metadata' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
    public function window(): BelongsTo { return $this->belongsTo(FinanceSummaryWindow::class, 'window_id', 'id_finance_summary_window'); }
    public function snapshot(): BelongsTo { return $this->belongsTo(FinanceSummarySnapshot::class, 'snapshot_id', 'id_finance_summary_snapshot'); }
}
