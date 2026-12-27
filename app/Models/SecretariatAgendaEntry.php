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

    public function directive(): BelongsTo { return $this->belongsTo(ManagementDirective::class, 'directive_id'); }
    public function commission(): BelongsTo { return $this->belongsTo(SecretariatCommission::class, 'commission_id'); }
    public function submission(): BelongsTo { return $this->belongsTo(FormSubmission::class, 'form_submission_id'); }
}
