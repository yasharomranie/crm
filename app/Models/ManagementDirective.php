<?php

namespace App\Models;

use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ManagementDirective extends Model
{
    // Only the domain service may force-fill validated transitions.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'issuer_role' => SecretariatRole::class,
            'status' => ManagementDirectiveStatus::class,
            'confidential' => 'boolean',
            'progress' => 'integer',
            'due_at' => 'datetime',
            'issued_at' => 'datetime',
            'received_at' => 'datetime',
            'submitted_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $directive): void {
            $directive->public_id ??= (string) Str::uuid();
        });
    }

    public function issuer(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function supervisor(): BelongsTo { return $this->belongsTo(User::class, 'supervisor_id'); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function task(): BelongsTo { return $this->belongsTo(Task::class); }
    public function items(): HasMany { return $this->hasMany(ManagementDirectiveItem::class,'directive_id'); }
    public function attachments(): HasMany { return $this->hasMany(ManagementDirectiveAttachment::class,'directive_id'); }
    public function events(): HasMany { return $this->hasMany(ManagementDirectiveEvent::class, 'directive_id'); }

    public function isOverdue(): bool
    {
        return $this->status !== ManagementDirectiveStatus::Draft
            && ! $this->status->isTerminal() && $this->due_at !== null && $this->due_at->isPast();
    }
}
