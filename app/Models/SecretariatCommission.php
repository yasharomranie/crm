<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SecretariatCommission extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array { return ['is_active' => 'boolean']; }

    public function template(): BelongsTo { return $this->belongsTo(FormTemplate::class, 'form_template_id'); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function secretaries(): BelongsToMany { return $this->belongsToMany(User::class, 'secretariat_commission_secretaries', 'commission_id', 'user_id'); }
    public function agenda(): HasMany { return $this->hasMany(SecretariatAgendaEntry::class, 'commission_id'); }
}
