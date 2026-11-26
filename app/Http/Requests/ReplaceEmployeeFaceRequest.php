<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFacePhoto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReplaceEmployeeFaceRequest extends FormRequest
{
    use ValidatesFacePhoto;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('employee'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['face_photo' => $this->facePhotoRules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->facePhotoMessages();
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkFacePhoto($validator)];
    }
}
