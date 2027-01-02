<?php

namespace App\Models;

use App\Enums\LeaveKind;
use App\Enums\LeaveRequestStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Kolom lain diisi lewat Action, tidak dari input
#[Fillable(['reason'])]
class LeaveRequest extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => LeaveKind::class,
            'status' => LeaveRequestStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'total_days' => 'float',
            'decided_at' => 'datetime',
        ];
    }

    // Pengajuan yang tanggalnya bersinggungan dengan rentang ini
    public function scopeOverlapping(Builder $query, string $from, string $to): Builder
    {
        return $query->where('start_date', '<=', $to)->where('end_date', '>=', $from);
    }

    public function isPending(): bool
    {
        return $this->status === LeaveRequestStatus::PENDING;
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'employee_id' => $this->employee_id,
            'kind' => $this->kind->value,
            'leave_type_id' => $this->leave_type_id,
            'absence_label' => $this->absence_label,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'total_days' => $this->total_days,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'attachment_file_id' => $this->attachment_file_id,
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function leaveType(): BelongsTo { return $this->belongsTo(LeaveType::class); }
    public function attachment(): BelongsTo { return $this->belongsTo(File::class, 'attachment_file_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
    public function events(): HasMany { return $this->hasMany(LeaveRequestEvent::class)->orderBy('created_at')->orderBy('id'); }
}
