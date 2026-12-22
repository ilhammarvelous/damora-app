<?php

namespace App\Http\Resources;

use App\Enums\FileMimeType;
use App\Support\CompanyTime;
use App\Support\WorkTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\OvertimeRecord */
class OvertimeRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = $request->user()->company->timezone;
        $start = $this->starts_at->toImmutable()->setTimezone($timezone);
        $end = $this->ends_at->toImmutable()->setTimezone($timezone);

        return [
            'id' => $this->id,
            'number' => $this->requestNumber($timezone),
            'date' => $start->toDateString(),
            'starts_at' => $start->format(CompanyTime::INPUT_FORMAT),
            'ends_at' => $end->format(CompanyTime::INPUT_FORMAT),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'end_date' => $end->toDateString() === $start->toDateString() ? null : $end->toDateString(), // lembur melewati tengah malam
            'duration_minutes' => $this->duration_minutes,
            'duration_label' => WorkTime::long($this->duration_minutes),
            'employee' => $this->employee === null ? null : [
                'id' => $this->employee->id,
                'full_name' => $this->employee->full_name,
                'employee_code' => $this->employee->employee_code,
                'photo_url' => $this->employee->photo_file_id === null ? null : route('employees.photo', $this->employee->id).'?v='.$this->employee->photo_file_id,
            ],
            'reason' => $this->reason,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_pending' => $this->isPending(),
            'can_delete' => $this->isPending(),
            'requested_by' => $this->requester?->email,
            'decided_by' => $this->decider?->email,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_note' => $this->decision_note,
            'attachment_url' => $this->attachment_file_id === null ? null : route('overtime.attachment', $this->id),
            'attachment_type' => $this->attachment === null ? null : ($this->attachment->mime_type === FileMimeType::PDF ? 'pdf' : 'image'),
        ];
    }
}
