<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['department_id', 'customer_id', 'reference', 'opening_key', 'subject', 'last_activity_at'])]
class Ticket extends Model
{
    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'first_reply_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }
}
