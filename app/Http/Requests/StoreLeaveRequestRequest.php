<?php

namespace App\Http\Requests;

use App\Enums\LeaveKind;
use App\Models\LeaveRequest;
use Illuminate\Validation\Rule;

class StoreLeaveRequestRequest extends LeaveRequestInput
{
    public function authorize(): bool
    {
        return $this->user()->can('create', LeaveRequest::class);
    }

    protected function kind(): ?string
    {
        return LeaveKind::tryFrom((string) $this->input('kind'))?->value;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(LeaveKind::class)],
            'employee_id' => ['required', 'integer', 'min:1'],
            ...parent::rules(),
        ];
    }
}
