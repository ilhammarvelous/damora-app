<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDay;
use App\Services\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendancePhotoController extends Controller
{
    // Foto masuk atau pulang; ?unduh=1 memaksa unduhan
    public function __invoke(Request $request, AttendanceDay $attendanceDay, string $type): StreamedResponse
    {
        Gate::authorize('view', $attendanceDay);

        $log = $attendanceDay->logs()->where('log_type', $type === 'pulang' ? 'pulang' : 'masuk')->first();
        $file = $log?->photo;
        abort_if($file === null, 404);

        $disk = Storage::disk(FileStorage::DISK);
        abort_unless($disk->exists($file->storage_key), 404);

        return $disk->response($file->storage_key, 'presensi-'.$type.'-'.$attendanceDay->work_date->toDateString().'.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('unduh') ? 'attachment' : 'inline');
    }
}
