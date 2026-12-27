<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecretariatBaleSetting extends Model
{
    protected $guarded=['*'];
    protected $hidden=['token','token_fingerprint'];
    protected function casts(): array { return ['token'=>'encrypted','is_enabled'=>'boolean','directory_enabled'=>'boolean','directive_details_enabled'=>'boolean','next_offset'=>'integer','last_checked_at'=>'datetime']; }
}
