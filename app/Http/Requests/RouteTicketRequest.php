<?php

namespace App\Http\Requests;

use App\Support\StaffAccess;
use Illuminate\Foundation\Http\FormRequest;

class RouteTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        $access = StaffAccess::for($this->route('ws'), $this->user());

        $access->tickets()->findOrFail($this->route('id'), ['id']);

        return $access->canRoute;
    }

    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', 'min:1'],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'routing_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
