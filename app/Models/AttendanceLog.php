<?php

namespace App\Models;

use App\Enums\AttendanceLogType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

// server_time (default now() di database) sengaja tidak fillable
#[Fillable([
    'idempotency_key', 'attendance_day_id', 'employee_id', 'log_type', 'location_id',
    'device_time', 'latitude', 'longitude', 'gps_accuracy_m',
    'distance_m', 'geofence_radius_m', 'within_geofence',
    'photo_file_id', 'exception_id', 'device_info', 'ip_address',
])]
class AttendanceLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'log_type' => AttendanceLogType::class,
            'server_time' => 'datetime',
            'device_time' => 'datetime',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'gps_accuracy_m' => 'decimal:2',
            'distance_m' => 'decimal:2',
            'geofence_radius_m' => 'integer',
            'within_geofence' => 'boolean',
        ];
    }

    // Log absensi adalah bukti: tidak boleh diubah atau dihapus lewat model
    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Log absensi tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Log absensi tidak boleh dihapus.');
        });
    }

    public function attendanceDay(): BelongsTo { return $this->belongsTo(AttendanceDay::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
    public function photo(): BelongsTo { return $this->belongsTo(File::class, 'photo_file_id'); }
    public function exception(): BelongsTo { return $this->belongsTo(AttendanceException::class, 'exception_id'); }

    // Log mulai_lembur yang dipakai oleh satu catatan lembur
    public function overtimeRecord(): HasOne { return $this->hasOne(OvertimeRecord::class, 'overtime_start_log_id'); }
}
