<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretariatBaleReportOutbox extends Model
{
    protected $table='secretariat_bale_report_outbox';
    protected $guarded=['*'];
    protected function casts(): array { return ['claimed_at'=>'datetime','resolved_at'=>'datetime']; }
    public function run(): BelongsTo { return $this->belongsTo(SecretariatReportRun::class,'run_id'); }
}
