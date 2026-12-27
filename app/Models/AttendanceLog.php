<?php

namespace App\Models;

use App\Enums\AttendanceLogType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Diisi lewat Action (forceFill), tidak dari input. Setiap perubahan dan penghapusan tercatat di audit.
class AttendanceLog extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'log_type' => AttendanceLogType::class,
            'occurred_at' => 'datetime',
            'device_time' => 'datetime',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'gps_accuracy_m' => 'decimal:2',
            'distance_m' => 'decimal:2',
            'geofence_radius_m' => 'integer',
            'within_geofence' => 'boolean',
        ];
    }

    public function attendanceDay(): BelongsTo { return $this->belongsTo(AttendanceDay::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
    public function photo(): BelongsTo { return $this->belongsTo(File::class, 'photo_file_id'); }
    public function exception(): BelongsTo { return $this->belongsTo(AttendanceException::class, 'exception_id'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
