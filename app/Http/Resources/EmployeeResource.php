<?php

namespace App\Http\Resources;

use App\Enums\AccountStatus;
use App\Models\Employee;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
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
        $today = CarbonImmutable::parse(CompanyTime::today($request->user()->company->timezone));
        $end = $this->contract_end_date;

        // berakhir = sudah lewat, akan_berakhir = dalam batas hari, berlaku = masih lama
        $contractState = match (true) {
            $end === null => null,
            $end->toDateString() < $today->toDateString() => 'berakhir',
            $end->toDateString() <= $today->addDays(Employee::ENDING_WITHIN_DAYS)->toDateString() => 'akan_berakhir',
            default => 'berlaku',
        };

        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'position_name' => $this->position?->name,
            'department_name' => $this->department?->name,
            'division_name' => $this->division?->name,
            'employment_status_name' => $this->employmentStatus?->name,
            'start_date' => $this->start_date->toDateString(),
            'contract_end_date' => $end?->toDateString(),
            'contract_state' => $contractState,
            'status' => $this->status->value,
            'is_active' => $this->status === AccountStatus::ACTIVE,
            'locations_count' => (int) ($this->locations_count ?? 0),
            'photo_url' => $this->photo_file_id === null ? null : route('employees.photo', $this->id).'?v='.$this->photo_file_id,
        ];
    }
}
