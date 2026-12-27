<?php

namespace App\Models;

use App\Support\DeviceInfo;
use App\Enums\AttendanceAdjustment;
use App\Enums\AttendanceStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Diisi lewat Action dan LeaveAttendanceMarker, tidak dari input
class AttendanceDay extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'status' => AttendanceStatus::class,
            'adjustment' => AttendanceAdjustment::class,
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'work_minutes' => 'integer',
            'late_minutes' => 'integer',
            'early_leave_minutes' => 'integer',
            'scheduled_tolerance_minutes' => 'integer',
        ];
    }

    public function isLeave(): bool
    {
        return $this->status->value === 'izin';
    }

    /** @return array<string, mixed> salinan untuk audit, termasuk catatan masuk dan pulang */
    public function auditSnapshot(): array
    {
        return [
            'employee_id' => $this->employee_id,
            'work_date' => $this->work_date->toDateString(),
            'status' => $this->status->value,
            'adjustment' => $this->adjustment->value,
            'clock_in_at' => $this->clock_in_at?->utc()->toIso8601String(),
            'clock_out_at' => $this->clock_out_at?->utc()->toIso8601String(),
            'late_minutes' => $this->late_minutes,
            'early_leave_minutes' => $this->early_leave_minutes,
            'work_minutes' => $this->work_minutes,
            'logs' => $this->logs()->get()->map(fn (AttendanceLog $log) => [
                'type' => $log->log_type->value,
                'platform' => DeviceInfo::platform($log->device_info),
                'location_id' => $log->location_id,
                'occurred_at' => $log->occurred_at->utc()->toIso8601String(),
                'photo_file_id' => $log->photo_file_id,
            ])->all(),
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function schedule(): BelongsTo { return $this->belongsTo(WorkSchedule::class, 'schedule_id'); }
    public function leaveRequest(): BelongsTo { return $this->belongsTo(LeaveRequest::class); }
    public function logs(): HasMany { return $this->hasMany(AttendanceLog::class)->orderBy('occurred_at'); }
    public function checkIn(): HasOne { return $this->hasOne(AttendanceLog::class)->where('log_type', 'masuk'); }
    public function checkOut(): HasOne { return $this->hasOne(AttendanceLog::class)->where('log_type', 'pulang'); }
}
