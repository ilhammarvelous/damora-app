<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Location */
class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $employees = (int) ($this->employees_count ?? 0);
        $usedByAttendance = (bool) ($this->attendance_logs_exists ?? false) || (bool) ($this->attendance_exceptions_exists ?? false);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'gps_mode' => $this->gps_mode->value,
            'gps_mode_label' => $this->gps_mode->label(),
            'landmark' => $this->landmark,
            'address' => $this->address,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'radius_m' => $this->radius_m,
            'is_active' => $this->is_active,
            'employees_count' => $employees,
            // Hanya kantor tanpa karyawan dan belum pernah dipakai absensi yang bisa dihapus
            'used_by_attendance' => $usedByAttendance,
            'can_delete' => $employees === 0 && ! $usedByAttendance,
        ];
    }
}
