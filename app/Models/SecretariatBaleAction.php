<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecretariatBaleAction extends Model
{
    protected $guarded=['*'];
    protected $hidden=['code_hash','payload'];
    protected function casts(): array { return ['payload'=>'encrypted:array','expires_at'=>'datetime','consumed_at'=>'datetime']; }
}
