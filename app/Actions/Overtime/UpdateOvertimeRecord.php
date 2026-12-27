<?php

namespace App\Actions\Overtime;

use App\Enums\AuditAction;
use App\Enums\OvertimeStatus;
use App\Models\OvertimeRecord;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\CompanyTime;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateOvertimeRecord
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Mengubah waktu dan alasan lembur. Yang sudah masuk perhitungan gaji atau ditolak tidak bisa diubah.
     * Status dan keputusan tetap seperti semula.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, OvertimeRecord $record, string $startsAt, string $endsAt, ?string $reason): OvertimeRecord
    {
        $timezone = $actor->company->timezone;
        $start = CompanyTime::parse($startsAt, $timezone);
        $end = CompanyTime::parse($endsAt, $timezone);

        if ($start === null || $end === null || $start->year < 2000 || $end->year > 2099) {
            throw ValidationException::withMessages(['starts_at' => 'Waktu lembur tidak valid.']);
        }

        if ($end <= $start) {
            throw ValidationException::withMessages(['ends_at' => 'Waktu selesai harus setelah waktu mulai.']);
        }

        $minutes = (int) $start->diffInMinutes($end);

        if ($minutes > OvertimeRecord::MAX_MINUTES) {
            throw ValidationException::withMessages(['ends_at' => 'Durasi lembur maksimal 24 jam.']);
        }

        return DB::transaction(function () use ($actor, $record, $start, $end, $minutes, $reason, $timezone) {
            $locked = OvertimeRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            DB::table('employees')->where('id', $locked->employee_id)->lockForUpdate()->first();

            if ($locked->payroll_item_id !== null) {
                throw ValidationException::withMessages(['overtime' => 'Lembur ini sudah masuk perhitungan gaji sehingga tidak bisa diubah.']);
            }

            if ($locked->status === OvertimeStatus::REJECTED) {
                throw ValidationException::withMessages(['overtime' => 'Lembur yang ditolak tidak bisa diubah.']);
            }

            $overlap = OvertimeRecord::query()
                ->where('company_id', $locked->company_id)
                ->where('employee_id', $locked->employee_id)
                ->where('id', '!=', $locked->id)
                ->whereIn('status', [OvertimeStatus::PENDING->value, OvertimeStatus::APPROVED->value])
                ->overlapping($start->utc(), $end->utc())
                ->first();

            if ($overlap !== null) {
                throw ValidationException::withMessages([
                    'starts_at' => sprintf(
                        'Bertumpuk dengan lembur %s sampai %s yang masih menunggu atau disetujui.',
                        $overlap->starts_at->toImmutable()->setTimezone($timezone)->format('d/m/Y H:i'),
                        $overlap->ends_at->toImmutable()->setTimezone($timezone)->format('d/m/Y H:i'),
                    ),
                ]);
            }

            $before = $locked->auditSnapshot();

            $locked->forceFill([
                'starts_at' => $start->utc(),
                'ends_at' => $end->utc(),
                'duration_minutes' => $minutes,
                'reason' => filled($reason) ? trim((string) $reason) : $locked->reason,
            ])->save();

            $after = $locked->auditSnapshot();
            $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

            if ($changed !== []) {
                $this->audit->record($actor, AuditAction::UPDATE, $locked, Arr::only($before, $changed), Arr::only($after, $changed), 'Diubah owner.');
            }

            return $locked;
        });
    }
}
