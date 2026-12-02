<?php

namespace App\Http\Requests;

class UpdateAssignmentRequest extends AssignmentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('assignment'));
    }
}
