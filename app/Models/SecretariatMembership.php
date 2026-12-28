<?php

namespace App\Models;

use App\Enums\SecretariatRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretariatMembership extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['role' => SecretariatRole::class, 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
