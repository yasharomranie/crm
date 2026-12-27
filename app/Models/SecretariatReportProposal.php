<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretariatReportProposal extends Model
{
    protected $guarded=['*'];
    protected $hidden=['payload'];
    protected function casts(): array { return ['payload'=>'encrypted:array','expires_at'=>'datetime','resolved_at'=>'datetime']; }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function proposer(): BelongsTo { return $this->belongsTo(User::class,'proposer_id'); }
    public function recipient(): BelongsTo { return $this->belongsTo(User::class,'recipient_id'); }
}
