<?php

namespace App\Models;

use App\Enums\LeaveCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToCompany;

#[Fillable(['name', 'category', 'counts_toward_quota', 'monthly_quota_days', 'is_paid', 'requires_attachment'])]

class LeaveType extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'category' => LeaveCategory::class,
            'counts_toward_quota' => 'boolean',
            'monthly_quota_days' => 'decimal:1',
            'is_paid' => 'boolean',
            'requires_attachment' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'category' => $this->category->value,
            'counts_toward_quota' => $this->counts_toward_quota,
            'monthly_quota_days' => $this->monthly_quota_days === null ? null : (float) $this->monthly_quota_days,
            'is_paid' => $this->is_paid,
            'requires_attachment' => $this->requires_attachment,
            'is_active' => $this->is_active,
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function leaveRequests(): HasMany { return $this->hasMany(LeaveRequest::class); }
}
