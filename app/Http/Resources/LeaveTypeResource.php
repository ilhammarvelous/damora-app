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
        $blocked = $this->deleteBlockedReason();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'days' => $this->days,
            'requests_count' => (int) ($this->leave_requests_count ?? 0),
            'can_delete' => $blocked === null,
            'delete_blocked_reason' => $blocked,
        ];
    }
}
