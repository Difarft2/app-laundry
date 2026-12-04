<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceSummaryWindow extends Model
{
    protected $table = 'finance_summary_windows';
    protected $primaryKey = 'id_finance_summary_window';
    protected $fillable = ['logical_window_identity','summary_type','period_start','period_end','timezone','schema_version','source_version','current_snapshot_id','current_snapshot_version'];
    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'current_snapshot_version' => 'integer'];
    }
    public function currentSnapshot(): BelongsTo { return $this->belongsTo(FinanceSummarySnapshot::class, 'current_snapshot_id', 'id_finance_summary_snapshot'); }
    public function snapshots(): HasMany { return $this->hasMany(FinanceSummarySnapshot::class, 'window_id', 'id_finance_summary_window'); }
    public function runs(): HasMany { return $this->hasMany(FinanceSummaryRun::class, 'window_id', 'id_finance_summary_window'); }
}
