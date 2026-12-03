<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceSummarySnapshot extends Model
{
    protected $table = 'finance_summary_snapshots';
    protected $primaryKey = 'id_finance_summary_snapshot';
    protected $fillable = ['run_id','window_id','logical_window_identity','summary_type','period_start','period_end','timezone','schema_version','source_version','snapshot_version','is_current','supersedes_snapshot_id','trigger_type','status','payload','checksum','source_refs','data_quality','generated_by','generated_by_name','generated_at','reason'];
    protected function casts(): array
    {
        return [
            'period_start' => 'date', 'period_end' => 'date', 'snapshot_version' => 'integer', 'is_current' => 'bool',
            'payload' => 'array', 'source_refs' => 'array', 'data_quality' => 'array', 'generated_at' => 'datetime',
        ];
    }
    public function run(): BelongsTo { return $this->belongsTo(FinanceSummaryRun::class, 'run_id', 'id_finance_summary_run'); }
    public function window(): BelongsTo { return $this->belongsTo(FinanceSummaryWindow::class, 'window_id', 'id_finance_summary_window'); }
    public function supersedes(): BelongsTo { return $this->belongsTo(self::class, 'supersedes_snapshot_id', 'id_finance_summary_snapshot'); }
}
