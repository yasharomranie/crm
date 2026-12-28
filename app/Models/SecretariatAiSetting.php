<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecretariatAiSetting extends Model
{
    protected $guarded=['*'];
    protected function casts(): array { return ['is_enabled'=>'boolean','daily_limit'=>'integer']; }
}
