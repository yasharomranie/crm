<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecretariatReportRun extends Model
{
    protected $guarded=['*'];
    protected function casts(): array { return ['metrics'=>'array','slot_date'=>'date']; }
}
