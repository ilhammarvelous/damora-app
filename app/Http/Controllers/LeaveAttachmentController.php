<?php

namespace App\Http\Controllers;

use App\Enums\FileMimeType;
use App\Models\LeaveRequest;
use App\Services\FileStorage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveAttachmentController extends Controller
{
    public function __invoke(LeaveRequest $leaveRequest): StreamedResponse
    {
        Gate::authorize('view', $leaveRequest);

        $file = $leaveRequest->attachment;
        abort_if($file === null, 404);

        $disk = Storage::disk(FileStorage::DISK);
        abort_unless($disk->exists($file->storage_key), 404);

        $isPdf = $file->mime_type === FileMimeType::PDF;

        // PDF selalu diunduh (tidak dibuka di peramban); gambar boleh tampil langsung
        return $disk->response($file->storage_key, basename($file->storage_key), [
            'Content-Type' => $file->mime_type->value,
            'Cache-Control' => 'private, no-store', // bisa memuat keterangan kesehatan
            'X-Content-Type-Options' => 'nosniff',
        ], $isPdf ? 'attachment' : 'inline');
    }
}
