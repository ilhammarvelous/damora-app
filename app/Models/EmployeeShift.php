<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Diisi lewat DecideShiftSubmission, tidak dari input. work_schedule_id kosong = libur.
class EmployeeShift extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['work_date' => 'date'];
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function workSchedule(): BelongsTo { return $this->belongsTo(WorkSchedule::class); }
    public function submission(): BelongsTo { return $this->belongsTo(ShiftSubmission::class, 'submission_id'); }
}
