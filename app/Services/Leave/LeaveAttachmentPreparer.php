<?php

namespace App\Services\Leave;

use App\Enums\FileMimeType;
use App\Services\Face\FaceImageProcessor;
use App\Services\Face\InvalidImageException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class LeaveAttachmentPreparer
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(private readonly FaceImageProcessor $images) {}

    /**
     * PDF disimpan apa adanya. Gambar disimpan ulang sebagai JPEG baru (orientasi dikoreksi,
     * metadata termasuk lokasi GPS dibuang, ukuran diperkecil).
     *
     * @throws ValidationException dengan pesan pada isian attachment
     */
    public function prepare(UploadedFile $file): PreparedAttachment
    {
        $path = (string) $file->getRealPath();
        $name = $file->getClientOriginalName();

        if (@filesize($path) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['attachment' => 'Ukuran lampiran maksimal 2 MB.']);
        }

        if (@file_get_contents($path, false, null, 0, 5) === '%PDF-') {
            return new PreparedAttachment((string) file_get_contents($path), FileMimeType::PDF, $name);
        }

        if (@getimagesize($path) === false) {
            throw ValidationException::withMessages(['attachment' => 'Lampiran harus berupa PDF, JPG, PNG, atau WebP yang valid.']);
        }

        try {
            return new PreparedAttachment($this->images->process($file), FileMimeType::JPEG, $name);
        } catch (InvalidImageException $e) {
            throw ValidationException::withMessages(['attachment' => $e->getMessage()]);
        }
    }
}
