<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SecretariatReportSchedule extends Model
{
    protected $guarded=['*'];
    protected function casts(): array { return ['is_active'=>'boolean','bale_enabled'=>'boolean','include_ai'=>'boolean','day_of_week'=>'integer','jalali_day'=>'integer']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function runs(): HasMany { return $this->hasMany(SecretariatReportRun::class,'schedule_id'); }
}
