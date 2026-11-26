<?php

namespace App\Services\Face;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class FacePhotoPreparer
{
    public function __construct(
        private readonly FaceImageProcessor $images,
        private readonly FaceRecognizer $recognizer,
    ) {}

    /**
     * @throws ValidationException dengan pesan berbahasa Indonesia pada isian face_photo
     */
    public function prepare(UploadedFile $photo): PreparedFacePhoto
    {
        try {
            $binary = $this->images->process($photo);
        } catch (InvalidImageException $e) {
            throw ValidationException::withMessages(['face_photo' => $e->getMessage()]);
        }

        try {
            $embedding = $this->recognizer->embed($binary);
        } catch (FaceNotDetectedException) {
            throw ValidationException::withMessages([
                'face_photo' => 'Wajah tidak terdeteksi. Gunakan foto yang menghadap kamera dengan wajah terlihat jelas.',
            ]);
        } catch (FaceServiceUnavailableException) {
            throw ValidationException::withMessages([
                'face_photo' => 'Layanan pengenalan wajah sedang tidak tersedia. Coba lagi beberapa saat lagi.',
            ]);
        }

        return new PreparedFacePhoto($binary, $embedding);
    }
}
