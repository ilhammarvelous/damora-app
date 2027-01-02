<?php

namespace App\Services\Leave;

use App\Enums\LeaveEventAction;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LeaveEvents
{
    public function record(LeaveRequest $leave, User $user, LeaveEventAction $action, ?string $note = null): void
    {
        DB::table('leave_request_events')->insert([
            'leave_request_id' => $leave->id,
            'user_id' => $user->id,
            'action' => $action->value,
            'note' => $note === null || trim($note) === '' ? null : trim($note),
            'created_at' => now(),
        ]);
    }
}
