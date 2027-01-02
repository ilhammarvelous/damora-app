<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DecideLeaveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('leaveRequest'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('decision_note'))) {
            $this->merge(['decision_note' => trim($this->input('decision_note'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $needsNote = $this->routeIs('leave-requests.reject') || $this->routeIs('leave-requests.cancel');

        return ['decision_note' => [$needsNote ? 'required' : 'nullable', 'string', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision_note.required' => $this->routeIs('leave-requests.cancel') ? 'Alasan pembatalan wajib diisi.' : 'Alasan penolakan wajib diisi.',
            'decision_note.max' => 'Catatan maksimal :max karakter.',
        ];
    }
}
