<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretariatAgendaEntry extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'proposed_due_at' => 'datetime', 'finalized_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function(self $entry): void {
            if (in_array($entry->getOriginal('state'),['finalized','cancelled_session','cancelled_directive'],true)) {
                throw new \LogicException('A finalized Secretariat agenda entry is immutable.');
            }
        });
        static::deleting(fn()=>throw new \LogicException('Secretariat agenda entries preserve history.'));
    }

    public function directive(): BelongsTo { return $this->belongsTo(ManagementDirective::class, 'directive_id'); }
    public function commission(): BelongsTo { return $this->belongsTo(SecretariatCommission::class, 'commission_id'); }
    public function submission(): BelongsTo { return $this->belongsTo(FormSubmission::class, 'form_submission_id'); }
}
