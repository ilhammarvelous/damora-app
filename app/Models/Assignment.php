<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToCompany;

#[Fillable([
    'title', 'description', 'address', 'latitude', 'longitude',
    'radius_m', 'start_at', 'end_at',
])]

class Assignment extends Model
{
    use BelongsToCompany;

    // Fase untuk tampilan dan filter (diturunkan dari status dan waktu)
    public const PHASE_UPCOMING = 'akan_datang';
    public const PHASE_RUNNING = 'berjalan';
    public const PHASE_ENDED = 'berakhir';
    public const PHASE_CANCELLED = 'dibatalkan';

    public const PHASES = [self::PHASE_UPCOMING, self::PHASE_RUNNING, self::PHASE_ENDED, self::PHASE_CANCELLED];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => AssignmentStatus::class,
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'radius_m' => 'integer',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    public function phaseAt(CarbonInterface $now): string
    {
        if ($this->status === AssignmentStatus::CANCELLED) {
            return self::PHASE_CANCELLED;
        }

        if ($this->status === AssignmentStatus::COMPLETED || $now->gt($this->end_at)) {
            return self::PHASE_ENDED;
        }

        return $now->lt($this->start_at) ? self::PHASE_UPCOMING : self::PHASE_RUNNING;
    }

    // Boleh diubah atau dibatalkan: belum selesai, belum dibatalkan, dan belum berakhir
    public function canBeChanged(CarbonInterface $now): bool
    {
        return $this->status->isOpen() && $this->end_at->gt($now);
    }

    public function scopeInPhase(Builder $query, string $phase, CarbonInterface $now): Builder
    {
        $open = AssignmentStatus::openValues();

        return match ($phase) {
            self::PHASE_UPCOMING => $query->whereIn('status', $open)->where('start_at', '>', $now),
            self::PHASE_RUNNING => $query->whereIn('status', $open)->where('start_at', '<=', $now)->where('end_at', '>=', $now),
            self::PHASE_ENDED => $query->where(fn (Builder $q) => $q
                ->where('status', AssignmentStatus::COMPLETED->value)
                ->orWhere(fn (Builder $w) => $w->whereIn('status', $open)->where('end_at', '<', $now))),
            self::PHASE_CANCELLED => $query->where('status', AssignmentStatus::CANCELLED->value),
            default => $query,
        };
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'radius_m' => $this->radius_m,
            'start_at' => $this->start_at->toIso8601String(),
            'end_at' => $this->end_at->toIso8601String(),
            'status' => $this->status->value,
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'assignment_employees', 'assignment_id', 'employee_id')
            ->using(AssignmentEmployee::class)
            ->withPivot('status', 'arrived_at', 'completed_at')
            ->withTimestamps();
    }

    public function attendanceLogs(): HasMany { return $this->hasMany(AttendanceLog::class); }
}
