<?php

namespace App\Services\Employees;

use App\Enums\FilePurpose;
use App\Models\File;
use App\Models\User;
use App\Services\Face\FaceImageProcessor;
use App\Services\Face\InvalidImageException;
use App\Services\FileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class EmployeePhoto
{
    public function __construct(
        private readonly FaceImageProcessor $images,
        private readonly FileStorage $files,
    ) {}

    /**
     * Foto menjadi JPEG baru: orientasi dikoreksi, metadata (termasuk lokasi GPS) terbuang, ukuran diperkecil.
     *
     * @throws ValidationException
     */
    public function prepare(UploadedFile $photo): string
    {
        try {
            return $this->images->process($photo);
        } catch (InvalidImageException $e) {
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        }
    }

    public function store(User $uploader, string $jpegBinary, string $originalName): File
    {
        return $this->files->storeImage($uploader, FilePurpose::FACE_REFERENCE, $jpegBinary, $originalName);
    }
}
