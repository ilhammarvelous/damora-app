<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Employee */
class EmployeeDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $date = fn ($value) => $value?->toDateString();
        $contacts = $this->emergencyContactMap();

        return [
            'id' => $this->id,
            'photo_url' => $this->photo_file_id === null ? null : route('employees.photo', $this->id).'?v='.$this->photo_file_id,
            'is_active' => $this->status->value === 'aktif',

            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'employee_code' => $this->employee_code,
            'location_ids' => $this->locationIds(),

            'birth_place' => $this->birth_place,
            'birth_date' => $date($this->birth_date),
            'age' => $this->age(),
            'gender' => $this->gender,
            'religion' => $this->religion,
            'blood_type' => $this->blood_type,
            'family_card_number' => $this->family_card_number,
            'national_id_number' => $this->national_id_number,
            'address' => $this->address,
            'domicile_city' => $this->domicile_city,
            'id_card_city' => $this->id_card_city,

            'marital_status' => $this->marital_status,
            'last_education' => $this->last_education,
            'school_name' => $this->school_name,
            'major' => $this->major,
            'gpa' => $this->gpa === null ? null : (float) $this->gpa,
            'entry_year' => $this->entry_year,
            'graduation_year' => $this->graduation_year,
            'emergency_contacts' => collect(\App\Enums\EmergencyRelationship::cases())
                ->mapWithKeys(fn ($case) => [$case->value => $contacts[$case->value] ?? ''])->all(),

            'employment_status_id' => $this->employment_status_id,
            'department_id' => $this->department_id,
            'division_id' => $this->division_id,
            'position_id' => $this->position_id,
            'work_schedule_id' => $this->work_schedule_id,
            'category' => $this->category->value,
            'level' => $this->level,
            'start_date' => $date($this->start_date),
            'position_start_date' => $date($this->position_start_date),
            'contract_start_date' => $date($this->contract_start_date),
            'contract_end_date' => $date($this->contract_end_date),

            'tax_number' => $this->tax_number,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_number,
            'bank_account_holder' => $this->bank_account_holder,
        ];
    }
}
