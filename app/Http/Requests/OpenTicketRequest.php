<?php

namespace App\Http\Requests;

use App\Models\Ticket;
use App\Support\PrivateAttachments;
use Illuminate\Foundation\Http\FormRequest;

class OpenTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Ticket::class);
    }

    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', 'min:1'],
            'subject' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:10000'],
            'request_key' => ['required', 'uuid'],
            ...PrivateAttachments::rules(),
        ];
    }
}
