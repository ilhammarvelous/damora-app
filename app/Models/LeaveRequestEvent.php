<?php

namespace App\Models;

use App\Enums\LeaveEventAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Diisi lewat LeaveEvents, tidak dari input
class LeaveRequestEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['action' => LeaveEventAction::class, 'created_at' => 'datetime'];
    }

    public function leaveRequest(): BelongsTo { return $this->belongsTo(LeaveRequest::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
