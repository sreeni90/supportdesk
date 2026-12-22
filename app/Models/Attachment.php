<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['disk_key', 'display_name', 'media_type', 'bytes', 'scan_state'])]
class Attachment extends Model
{
    public function message(): BelongsTo
    {
        return $this->belongsTo(TicketMessage::class);
    }
}
