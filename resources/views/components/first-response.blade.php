@props(['ticket', 'asOf'])
@php
    $label = \App\Support\FirstResponseSla::status($ticket, $asOf);
    $deadline = $ticket->first_reply_due_at;
@endphp
@if ($label)
    <span @class(['sla-badge', 'sla-overdue' => $label === 'Overdue' || $label === 'Answered late'])>
        <span>{{ $label }}</span>
        <time datetime="{{ $deadline->toAtomString() }}">{{ $deadline->copy()->setTimezone(auth()->user()->timezone ?? 'UTC')->format('M j, H:i T') }}</time>
    </span>
@endif
