<?php

namespace App\Http\Resources;

use App\Enums\FileMimeType;
use App\Enums\LeaveRequestStatus;
use App\Support\CompanyTime;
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
        $local = fn ($at) => $at === null ? null : CompanyTime::format($at, $timezone);
        $employee = $this->employee;
        $type = $this->leaveType;
        $file = $this->attachment;

        return [
            'id' => $this->id,
            'employee' => $employee === null ? null : [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
            ],
            'leave_type' => $type === null ? null : [
                'id' => $type->id,
                'name' => $type->name,
                'category' => $type->category->value,
                'category_label' => $type->category->label(),
                'is_paid' => $type->is_paid,
                'counts_toward_quota' => $type->counts_toward_quota,
            ],
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'total_days' => (float) $this->total_days,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            // Alamat lewat rute yang memeriksa hak akses; storage_key tidak pernah dikirim
            'attachment' => $file === null ? null : [
                'url' => route('leave-requests.attachment', $this->id),
                'is_pdf' => $file->mime_type === FileMimeType::PDF,
            ],
            'requested_by_self' => $employee !== null && (int) $this->requested_by === (int) $employee->user_id,
            'requester_email' => $this->requester?->email,
            'decider_email' => $this->decider?->email,
            'decided_at' => $local($this->decided_at),
            'decision_note' => $this->decision_note,
            'created_at' => $local($this->created_at),
            'can_decide' => $this->status === LeaveRequestStatus::PENDING,
            'can_cancel' => $this->status->isActive(),
        ];
    }
}
