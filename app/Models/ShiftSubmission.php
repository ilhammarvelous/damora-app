<?php

namespace App\Models;

use App\Enums\ShiftSubmissionStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Seluruh kolom diisi lewat Action, tidak dari input
class ShiftSubmission extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => ShiftSubmissionStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'manpower' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === ShiftSubmissionStatus::PENDING;
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
}
