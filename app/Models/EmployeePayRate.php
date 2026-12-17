<?php

namespace App\Models;

use App\Enums\PayMethod;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// company_id, employee_id, effective_until, dan created_by diisi lewat Action, tidak dari input
#[Fillable(['pay_method', 'base_rate', 'overtime_rate_per_hour', 'effective_from'])]
class EmployeePayRate extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'pay_method' => PayMethod::class,
            'base_rate' => 'decimal:2',
            'overtime_rate_per_hour' => 'decimal:2',
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }

    // Tarif yang berlaku pada tanggal tertentu (rentang inklusif; effective_until kosong = tanpa batas)
    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query
            ->where('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $date));
    }

    // Bertumpuk dengan rentang [from, until]; until kosong = tanpa batas akhir
    public function scopeOverlapping(Builder $query, string $from, ?string $until): Builder
    {
        return $query
            ->where('effective_from', '<=', $until ?? '9999-12-31')
            ->where(fn (Builder $q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $from));
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'employee_id' => $this->employee_id,
            'pay_method' => $this->pay_method->value,
            'base_rate' => (int) $this->base_rate,
            'overtime_rate_per_hour' => (int) $this->overtime_rate_per_hour,
            'effective_from' => $this->effective_from->toDateString(),
            'effective_until' => $this->effective_until?->toDateString(),
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
