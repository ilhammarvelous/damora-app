<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFacePhoto;
use App\Models\Employee;
use Illuminate\Validation\Validator;

class StoreEmployeeRequest extends EmployeeRequest
{
    use ValidatesFacePhoto;

    public function authorize(): bool
    {
        return $this->user()->can('create', Employee::class);
    }

    public function rules(): array
    {
        return [...parent::rules(), 'face_photo' => $this->facePhotoRules()];
    }

    public function messages(): array
    {
        return [...parent::messages(), ...$this->facePhotoMessages()];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'face_photo' => 'foto wajah'];
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkFacePhoto($validator)];
    }
}
