<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecretariatNotificationSetting extends Model
{
    protected $guarded=['*'];
    protected function casts(): array
    {
        return ['is_enabled'=>'boolean','database_enabled'=>'boolean','push_enabled'=>'boolean','sms_enabled'=>'boolean','sms_daily_cap'=>'integer','working_days'=>'array','escalation_hours'=>'integer'];
    }
}
