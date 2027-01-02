<?php

namespace App\Http\Requests;

class UpdateLeaveRequestRequest extends LeaveRequestInput
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('leaveRequest'));
    }

    // Jenis pengajuan (cuti atau izin) mengikuti pengajuannya dan tidak bisa diganti
    protected function kind(): ?string
    {
        return $this->route('leaveRequest')?->kind->value;
    }

    public function rules(): array
    {
        return [...parent::rules(), 'remove_attachment' => ['nullable', 'boolean']];
    }
}
