<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DecideShiftSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('shiftSubmission'));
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
        return [
            'decision_note' => [$this->routeIs('shift-submissions.reject') ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision_note.required' => 'Alasan penolakan wajib diisi.',
            'decision_note.max' => 'Alasan maksimal :max karakter.',
        ];
    }
}
