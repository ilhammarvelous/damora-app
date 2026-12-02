<?php

namespace App\Http\Resources;

use App\Support\CompanyTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Assignment */
class AssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = $request->user()->company->timezone;
        $now = now();
        $employees = $this->relationLoaded('employees') ? $this->employees : collect();
        $counts = $employees->countBy(fn ($employee) => $employee->pivot->status->value);
        $local = fn ($at) => $at === null ? null : CompanyTime::format($at, $timezone);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'address' => $this->address,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'radius_m' => $this->radius_m,
            // Waktu lokal perusahaan (Y-m-d\TH:i), siap dipakai isian datetime-local
            'start_at' => $local($this->start_at),
            'end_at' => $local($this->end_at),
            'status' => $this->status->value,
            'phase' => $this->phaseAt($now),
            // Titik lokasi, radius, dan waktu dikunci setelah ada sales yang absen di sana
            'is_locked' => $employees->contains(fn ($employee) => $employee->pivot->status->hasAttended()),
            'can_edit' => $this->canBeChanged($now),
            'can_cancel' => $this->canBeChanged($now),
            'employees' => $employees->map(fn ($employee) => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'status' => $employee->pivot->status->value,
                'status_label' => $employee->pivot->status->label(),
                'arrived_at' => $local($employee->pivot->arrived_at),
                'completed_at' => $local($employee->pivot->completed_at),
            ])->values(),
            'counts' => [
                'total' => $employees->count(),
                'assigned' => $counts->get('ditugaskan', 0),
                'arrived' => $counts->get('tiba', 0),
                'completed' => $counts->get('selesai', 0),
                'missed' => $counts->get('terlewat', 0),
            ],
        ];
    }
}
