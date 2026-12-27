<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecretariatNotificationOutbox extends Model
{
    protected $table='secretariat_notification_outbox';
    protected $guarded=['*'];

    protected function casts(): array { return ['claimed_at'=>'datetime','resolved_at'=>'datetime']; }
    public function directive(): BelongsTo { return $this->belongsTo(ManagementDirective::class,'directive_id'); }
    public function recipient(): BelongsTo { return $this->belongsTo(User::class,'recipient_id'); }
}
