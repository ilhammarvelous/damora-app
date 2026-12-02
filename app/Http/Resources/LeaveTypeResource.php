<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\LeaveType */
class LeaveTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'counts_toward_quota' => $this->counts_toward_quota,
            'monthly_quota_days' => $this->monthly_quota_days === null ? null : (float) $this->monthly_quota_days,
            'is_paid' => $this->is_paid,
            'requires_attachment' => $this->requires_attachment,
            'is_active' => $this->is_active,
            'requests_count' => (int) ($this->leave_requests_count ?? 0),
        ];
    }
}
