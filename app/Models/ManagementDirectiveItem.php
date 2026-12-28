<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManagementDirectiveItem extends Model
{
    protected $guarded=['*'];
    protected function casts(): array { return ['due_at'=>'datetime','completed_at'=>'datetime']; }
    public function directive(): BelongsTo { return $this->belongsTo(ManagementDirective::class,'directive_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class,'assigned_to'); }
}
