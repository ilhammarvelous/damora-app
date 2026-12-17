<?php

namespace App\Models;

use App\Enums\WorkScheduleType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

// company_id dan is_active diisi lewat Action, tidak dari input
#[Fillable(['name', 'type'])]
class WorkSchedule extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['type' => WorkScheduleType::class, 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isShift(): bool
    {
        return $this->type === WorkScheduleType::SHIFT;
    }

    public function isOffice(): bool
    {
        return $this->type === WorkScheduleType::OFFICE;
    }

    // Total menit kerja per minggu (office) atau per hari (shift)
    public function totalMinutes(): int
    {
        $days = $this->relationLoaded('days') ? $this->days : $this->days()->get();

        return $this->isShift()
            ? (int) ($days->first()?->work_minutes ?? 0)
            : (int) $days->where('is_active', true)->sum('work_minutes');
    }

    public function deleteBlockedReason(): ?string
    {
        $count = array_key_exists('employees_count', $this->attributes)
            ? (int) $this->attributes['employees_count']
            : $this->employees()->count();

        return $count > 0
            ? "Jam kerja masih dipakai {$count} karyawan. Keluarkan semua karyawan lewat tombol \"Daftar karyawan\" terlebih dahulu."
            : null;
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        $days = DB::table('work_schedule_days')->where('work_schedule_id', $this->id)->orderBy('day_of_week')->get()
            ->map(fn ($d) => [
                'day' => (int) $d->day_of_week,
                'active' => (bool) $d->is_active,
                'open' => (int) $d->check_in_open_minutes,
                'start' => substr((string) $d->start_time, 0, 5),
                'late' => (int) $d->late_tolerance_minutes,
                'end' => substr((string) $d->end_time, 0, 5),
                'break' => $d->break_start_time === null ? null : substr((string) $d->break_start_time, 0, 5).'-'.substr((string) $d->break_end_time, 0, 5),
            ])->all();

        return ['name' => $this->name, 'type' => $this->type->value, 'is_active' => $this->is_active, 'days' => $days];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function days(): HasMany { return $this->hasMany(WorkScheduleDay::class)->orderBy('day_of_week'); }
    public function employees(): HasMany { return $this->hasMany(Employee::class, 'work_schedule_id'); }
}
