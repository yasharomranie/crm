<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretariatBaleLink extends Model
{
    protected $guarded=['*'];
    protected $hidden=['code_hash'];
    protected function casts(): array { return ['expires_at'=>'datetime','confirmed_at'=>'datetime','reports_enabled'=>'boolean','details_consent'=>'boolean']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
