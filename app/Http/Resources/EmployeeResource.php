<?php

namespace App\Http\Resources;

use App\Enums\AccountStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Employee */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasFace = $this->hasFaceReference();

        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'job_title' => $this->job_title,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'status' => $this->status->value,
            'is_active' => $this->status === AccountStatus::ACTIVE,
            'has_face' => $hasFace,
            'face_enrolled_at' => $this->face_enrolled_at?->toIso8601String(),
            // Alamat lewat rute yang memeriksa hak akses; parameter v memaksa muat ulang setelah foto diganti
            'photo_url' => $hasFace
                ? route('employees.photo', $this->id).'?v='.$this->face_enrolled_at?->timestamp
                : null,
        ];
    }
}
