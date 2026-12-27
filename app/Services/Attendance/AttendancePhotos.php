<?php

namespace App\Services\Attendance;

use App\Enums\FilePurpose;
use App\Models\File;
use App\Models\User;
use App\Services\Face\FaceImageProcessor;
use App\Services\Face\InvalidImageException;
use App\Services\FileStorage;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class AttendancePhotos
{
    public const RETENTION_MONTHS = 12;

    public function __construct(
        private readonly FaceImageProcessor $images,
        private readonly FileStorage $files,
    ) {}

    /**
     * JPEG baru: orientasi dikoreksi, metadata (termasuk lokasi GPS) terbuang, ukuran diperkecil.
     *
     * @throws ValidationException
     */
    public function prepare(UploadedFile $photo, string $field): string
    {
        try {
            return $this->images->process($photo);
        } catch (InvalidImageException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    public function store(User $uploader, string $jpegBinary, string $originalName, CarbonInterface $retainUntil): File
    {
        return $this->files->storeImage($uploader, FilePurpose::from('attendance_photo'), $jpegBinary, $originalName, $retainUntil);
    }
}
