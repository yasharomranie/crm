<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManagementDirectiveAttachment extends Model
{
    protected $guarded=['*'];
    protected $hidden=['file_path','sha256'];
    protected function casts(): array { return ['size'=>'integer']; }
    public function directive(): BelongsTo { return $this->belongsTo(ManagementDirective::class,'directive_id'); }
}
