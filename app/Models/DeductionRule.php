<?php

namespace App\Models;

use App\Enums\DeductionAmountType;
use App\Enums\DeductionRuleType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// company_id dan created_by diisi lewat Action, tidak dari input
#[Fillable(['rule_type', 'is_active', 'interval_minutes', 'tolerance_minutes', 'amount_type', 'amount', 'effective_from'])]
class DeductionRule extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'rule_type' => DeductionRuleType::class,
            'amount_type' => DeductionAmountType::class,
            'is_active' => 'boolean',
            'interval_minutes' => 'integer',
            'tolerance_minutes' => 'integer',
            'amount' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    // Versi yang berlaku pada tanggal tertentu untuk satu jenis aturan
    public function scopeApplicableOn(Builder $query, DeductionRuleType $type, string $date): Builder
    {
        return $query->where('rule_type', $type->value)->where('effective_from', '<=', $date)->orderByDesc('effective_from')->limit(1);
    }

    // Nominal tetap selalu bulat; persen boleh dua angka di belakang koma
    public function amountValue(): int|float
    {
        return $this->amount_type === DeductionAmountType::FIXED ? (int) $this->amount : (float) $this->amount;
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'rule_type' => $this->rule_type->value,
            'is_active' => $this->is_active,
            'interval_minutes' => $this->interval_minutes,
            'tolerance_minutes' => $this->tolerance_minutes,
            'amount_type' => $this->amount_type->value,
            'amount' => $this->amountValue(),
            'effective_from' => $this->effective_from->toDateString(),
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
