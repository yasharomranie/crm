<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecretariatReportRun extends Model
{
    protected $guarded=['*'];
    public function schedule(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(SecretariatReportSchedule::class,'schedule_id'); }
    public function baleDelivery(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(SecretariatBaleReportOutbox::class,'run_id'); }
    public function analysis(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(SecretariatReportAnalysis::class,'run_id'); }
    protected function casts(): array { return ['metrics'=>'array','slot_date'=>'date']; }
}
