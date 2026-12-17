<?php

namespace App\Models;

use App\Enums\OvertimeRoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'rounding_mode', 'rounding_interval_minutes',
    'minimum_minutes', 'effective_from',
])]
class OvertimeRule extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'rounding_mode' => OvertimeRoundingMode::class,
            'rounding_interval_minutes' => 'integer',
            'minimum_minutes' => 'integer',
            'effective_from' => 'date',
        ];
    }

    // Aturan yang berlaku pada tanggal tertentu: versi dengan effective_from terbaru yang tidak melewati tanggal itu
    public function scopeApplicableOn(Builder $query, string $date): Builder
    {
        return $query->where('effective_from', '<=', $date)->orderByDesc('effective_from')->limit(1);
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'rounding_mode' => $this->rounding_mode->value,
            'rounding_interval_minutes' => $this->rounding_interval_minutes,
            'minimum_minutes' => $this->minimum_minutes,
            'effective_from' => $this->effective_from->toDateString(),
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function overtimeRecords(): HasMany { return $this->hasMany(OvertimeRecord::class); }
}
