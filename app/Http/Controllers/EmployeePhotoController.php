<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\FileStorage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeePhotoController extends Controller
{
    public function __invoke(Employee $employee): StreamedResponse
    {
        Gate::authorize('view', $employee);

        $file = $employee->facePhoto;
        abort_if($file === null, 404);

        $disk = Storage::disk(FileStorage::DISK);
        abort_unless($disk->exists($file->storage_key), 404);

        return $disk->response($file->storage_key, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=300', // data biometrik: jangan disimpan cache bersama
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
