<?php

namespace App\Http\Resources;

use App\Enums\FileMimeType;
use App\Enums\LeaveRequestStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\LeaveRequest */
class LeaveRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = $request->user()->company->timezone;

        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'absence_label' => $this->absence_label,
            'leave_type_id' => $this->leave_type_id,
            'leave_type_days' => $this->leaveType?->days,
            'employee' => $this->employee === null ? null : [
                'id' => $this->employee->id,
                'full_name' => $this->employee->full_name,
                'employee_code' => $this->employee->employee_code,
                'photo_url' => $this->employee->photo_file_id === null ? null : route('employees.photo', $this->employee->id).'?v='.$this->employee->photo_file_id,
            ],
            'created_date' => $this->created_at->toImmutable()->setTimezone($timezone)->toDateString(),
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'total_days' => $this->total_days,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_pending' => $this->isPending(),
            // Yang masih diajukan bisa diputuskan, diubah, dan dihapus; yang disetujui bisa dibatalkan
            'can_decide' => $this->isPending(),
            'can_edit' => $this->isPending(),
            'can_delete' => $this->isPending(),
            'can_cancel' => $this->status === LeaveRequestStatus::APPROVED,
            'requested_by' => $this->requester?->email,
            'decided_by' => $this->decider?->email,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_note' => $this->decision_note,
            'attachment_url' => $this->attachment_file_id === null ? null : route('leave-requests.attachment', $this->id),
            'attachment_type' => $this->attachment === null ? null : ($this->attachment->mime_type === FileMimeType::PDF ? 'pdf' : 'image'),
        ];
    }
}
