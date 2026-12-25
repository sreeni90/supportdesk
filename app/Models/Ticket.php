<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['department_id', 'customer_id', 'reference', 'opening_key', 'subject', 'last_activity_at', 'created_at', 'priority', 'first_reply_due_at', 'sla_department_id'])]
class Ticket extends Model
{
    public const STATES = [
        'open' => 'Open',
        'pending_customer' => 'Pending customer',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ];

    public const PRIORITIES = [
        'low' => 'Low',
        'normal' => 'Normal',
        'high' => 'High',
        'urgent' => 'Urgent',
    ];

    public function nextStates(): array
    {
        return match ($this->state) {
            'open' => ['pending_customer', 'resolved'],
            'pending_customer' => ['open', 'resolved'],
            'resolved' => ['open', 'closed'],
            default => [],
        };
    }

    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'first_reply_at' => 'datetime',
            'first_reply_due_at' => 'datetime',
            'department_id' => 'integer',
            'assignee_id' => 'integer',
            'routing_version' => 'integer',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }
}
