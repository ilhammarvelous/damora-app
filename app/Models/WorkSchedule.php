<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

// company_id, crosses_midnight, is_default, dan is_active sengaja tidak fillable: diisi lewat Action
#[Fillable([
    'name', 'shift_code', 'clock_in_time', 'break_start_time', 'break_end_time',
    'clock_out_time', 'late_tolerance_minutes', 'clock_in_opens_minutes_before',
])]
class WorkSchedule extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'crosses_midnight' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'late_tolerance_minutes' => 'integer',
            'clock_in_opens_minutes_before' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Mengubah input formulir (jam 'H:i') menjadi atribut tabel.
     * crosses_midnight dihitung di sini, sesuai CHECK work_schedules_midnight_chk.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributesFromInput(array $data): array
    {
        $time = fn (?string $value) => $value === null ? null : (strlen($value) === 5 ? $value.':00' : $value);

        return [
            'name' => $data['name'],
            'shift_code' => $data['shift_code'] ?? null,
            'clock_in_time' => $time($data['clock_in_time']),
            'break_start_time' => $time($data['break_start_time'] ?? null),
            'break_end_time' => $time($data['break_end_time'] ?? null),
            'clock_out_time' => $time($data['clock_out_time']),
            'crosses_midnight' => $data['clock_out_time'] < $data['clock_in_time'],
            'late_tolerance_minutes' => (int) $data['late_tolerance_minutes'],
            'clock_in_opens_minutes_before' => (int) $data['clock_in_opens_minutes_before'],
        ];
    }

    /**
     * Menyimpan tujuh baris hari (Senin = 1 sampai Minggu = 7).
     * Memakai query builder karena ScheduleDay berkunci komposit.
     *
     * @param  list<int>  $workDays  nomor hari yang merupakan hari kerja
     */
    public function syncWorkDays(array $workDays): void
    {
        $workDays = array_map('intval', $workDays);
        $now = now();

        $rows = array_map(fn (int $day) => [
            'schedule_id' => $this->id,
            'day_of_week' => $day,
            'is_work_day' => in_array($day, $workDays, true),
            'created_at' => $now,
            'updated_at' => $now,
        ], range(1, 7));

        DB::table('schedule_days')->upsert($rows, ['schedule_id', 'day_of_week'], ['is_work_day', 'updated_at']);
    }

    /** @return list<int> */
    public function workDayNumbers(): array
    {
        return $this->days
            ->where('is_work_day', true)
            ->pluck('day_of_week')
            ->map(fn ($day) => (int) $day)
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Menjadikan shift ini default perusahaannya. Shift default lama dilepas lebih dulu
     * karena indeks unik hanya mengizinkan satu default per perusahaan.
     */
    public function makeDefault(): void
    {
        static::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $this->company_id)
            ->where('is_default', true)
            ->whereKeyNot($this->getKey())
            ->update(['is_default' => false]);

        $this->forceFill(['is_default' => true])->save();
    }

    /**
     * Ringkasan data yang dicatat di audit log.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        $this->load('days');
        $hm = fn (?string $time) => $time === null ? null : substr($time, 0, 5);

        return [
            'name' => $this->name,
            'shift_code' => $this->shift_code,
            'clock_in_time' => $hm($this->clock_in_time),
            'break_start_time' => $hm($this->break_start_time),
            'break_end_time' => $hm($this->break_end_time),
            'clock_out_time' => $hm($this->clock_out_time),
            'late_tolerance_minutes' => $this->late_tolerance_minutes,
            'clock_in_opens_minutes_before' => $this->clock_in_opens_minutes_before,
            'is_default' => $this->is_default,
            'work_days' => $this->workDayNumbers(),
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function days(): HasMany { return $this->hasMany(ScheduleDay::class, 'schedule_id'); }
    public function assignments(): HasMany { return $this->hasMany(ScheduleAssignment::class, 'schedule_id'); }
    public function rosters(): HasMany { return $this->hasMany(ShiftRoster::class, 'schedule_id'); }
    public function attendanceDays(): HasMany { return $this->hasMany(AttendanceDay::class, 'schedule_id'); }
}
