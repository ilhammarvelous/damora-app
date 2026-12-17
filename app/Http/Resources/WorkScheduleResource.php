<?php

namespace App\Http\Resources;

use App\Support\WorkTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WorkSchedule */
class WorkScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $minutes = $this->totalMinutes();
        $blocked = $this->deleteBlockedReason();

        if ($blocked === null && (bool) ($this->getAttributes()['used_by_shifts'] ?? false)) {
            $blocked = 'Jam kerja sudah dipakai jadwal shift atau pengajuan jadwal sehingga riwayatnya harus tetap ada.';
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'total_minutes' => $minutes,
            // Office: total per minggu (contoh "48 Jam"); Shift: total per hari
            'total_label' => $minutes % 60 === 0 ? intdiv($minutes, 60).' Jam' : WorkTime::format($minutes),
            'total_unit' => $this->isShift() ? 'per hari' : 'per minggu',
            'employees_count' => (int) ($this->employees_count ?? 0),
            'can_delete' => $blocked === null,
            'delete_blocked_reason' => $blocked,
            'days' => $this->days->map(fn ($day) => $day->toDetail() + ['work_label' => WorkTime::format((int) $day->work_minutes)])->values(),
        ];
    }
}
