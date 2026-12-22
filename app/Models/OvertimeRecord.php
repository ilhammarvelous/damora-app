<?php

namespace App\Models;

use App\Enums\OvertimeStatus;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Kolom lain diisi lewat Action, tidak dari input
#[Fillable(['reason'])]
class OvertimeRecord extends Model
{
    use BelongsToCompany;

    public const MAX_MINUTES = 1440; // 24 jam

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => OvertimeStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'duration_minutes' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    // Lembur yang waktunya bersinggungan dengan rentang ini (batas akhir tidak ikut dihitung)
    public function scopeOverlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    public function isPending(): bool
    {
        return $this->status === OvertimeStatus::PENDING;
    }

    // Contoh: LMB-20261218-00012 (tanggal pembuatan menurut zona waktu perusahaan, lalu id)
    public function requestNumber(string $timezone): string
    {
        return 'LMB-'.$this->created_at->toImmutable()->setTimezone($timezone)->format('Ymd').'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'employee_id' => $this->employee_id,
            'starts_at' => $this->starts_at?->utc()->toIso8601String(),
            'ends_at' => $this->ends_at?->utc()->toIso8601String(),
            'duration_minutes' => $this->duration_minutes,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'attachment_file_id' => $this->attachment_file_id,
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function attachment(): BelongsTo { return $this->belongsTo(File::class, 'attachment_file_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
    public function payrollItem(): BelongsTo { return $this->belongsTo(PayrollItem::class); }
}
