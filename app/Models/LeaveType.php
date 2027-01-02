<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// company_id diisi lewat Action, tidak dari input
#[Fillable(['name', 'days'])]
class LeaveType extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['days' => 'integer'];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return ['name' => $this->name, 'days' => $this->days];
    }

    public function deleteBlockedReason(): ?string
    {
        $count = array_key_exists('leave_requests_count', $this->attributes)
            ? (int) $this->attributes['leave_requests_count']
            : $this->leaveRequests()->count();

        return $count > 0
            ? "Jenis cuti sudah dipakai {$count} pengajuan sehingga riwayatnya harus tetap ada."
            : null;
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function leaveRequests(): HasMany { return $this->hasMany(LeaveRequest::class); }
}
