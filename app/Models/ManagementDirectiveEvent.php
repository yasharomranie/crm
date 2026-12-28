<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ManagementDirectiveEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['directive_id', 'actor_id', 'event_type', 'note', 'metadata', 'occurred_at'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Directive history is append-only.'));
        static::deleting(fn () => throw new LogicException('Directive history is append-only.'));
    }

    public function directive(): BelongsTo { return $this->belongsTo(ManagementDirective::class, 'directive_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}
