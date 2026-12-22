<?php

namespace App\Actions\Overtime;

use App\Enums\AuditAction;
use App\Models\OvertimeRecord;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteOvertimeRecord
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FileStorage $files,
    ) {}

    /**
     * Hanya pengajuan yang masih menunggu. Lembur yang sudah diputuskan tetap sebagai riwayat.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, OvertimeRecord $record): void
    {
        $key = null;

        DB::transaction(function () use ($actor, $record, &$key) {
            $locked = OvertimeRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'overtime' => 'Hanya pengajuan yang masih menunggu yang bisa dihapus. Lembur yang sudah diputuskan harus tetap ada sebagai riwayat.',
                ]);
            }

            $snapshot = $locked->auditSnapshot();
            $file = $locked->attachment;

            $locked->delete();

            if ($file !== null) {
                $key = $file->storage_key;
                $file->delete();
            }

            $this->audit->record($actor, AuditAction::DELETE, $locked, old: $snapshot);
        });

        $this->files->deleteQuietly($key);
    }
}
