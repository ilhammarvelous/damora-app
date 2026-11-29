<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

// company_id, schedule_id, employee_id, dan group_id diisi lewat Action, tidak dari input
#[Fillable(['effective_from', 'effective_until'])]
class ScheduleAssignment extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }

    // Berlaku pada tanggal tertentu (rentang inklusif; effective_until kosong = tanpa batas)
    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query
            ->where('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $date));
    }

    // Belum berakhir pada tanggal tertentu: sedang berlaku atau akan berlaku
    public function scopeNotEndedBefore(Builder $query, string $date): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $date));
    }

    // Bertumpuk dengan rentang [from, until]; until kosong = tanpa batas akhir
    public function scopeOverlapping(Builder $query, string $from, ?string $until): Builder
    {
        return $query
            ->where('effective_from', '<=', $until ?? '9999-12-31')
            ->where(fn (Builder $q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $from));
    }

    // akan_datang, berlaku, atau berakhir pada tanggal $today (Y-m-d)
    public function phaseOn(string $today): string
    {
        if ($this->effective_from->toDateString() > $today) {
            return 'akan_datang';
        }

        if ($this->effective_until !== null && $this->effective_until->toDateString() < $today) {
            return 'berakhir';
        }

        return 'berlaku';
    }

    /** @return list<int> karyawan yang jadwalnya dipengaruhi penerapan ini */
    public function affectedEmployeeIds(): array
    {
        if ($this->employee_id !== null) {
            return [(int) $this->employee_id];
        }

        return DB::table('employee_group_members')
            ->where('group_id', $this->group_id)
            ->pluck('employee_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'schedule_id' => $this->schedule_id,
            'employee_id' => $this->employee_id,
            'group_id' => $this->group_id,
            'effective_from' => $this->effective_from->toDateString(),
            'effective_until' => $this->effective_until?->toDateString(),
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function schedule(): BelongsTo { return $this->belongsTo(WorkSchedule::class, 'schedule_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function group(): BelongsTo { return $this->belongsTo(EmployeeGroup::class, 'group_id'); }
}
