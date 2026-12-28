<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretariatReportAnalysis extends Model
{
    protected $table='secretariat_report_analysis';
    protected $guarded=['*'];
    protected $hidden=['suggestion'];
    protected function casts(): array { return ['suggestion'=>'encrypted','claimed_at'=>'datetime','resolved_at'=>'datetime']; }
    public function run(): BelongsTo { return $this->belongsTo(SecretariatReportRun::class,'run_id'); }
}
