<?php

namespace App\Http\Requests\Concerns;

use App\Services\Face\FaceImageProcessor;
use App\Services\Face\InvalidImageException;
use Illuminate\Validation\Validator;

trait ValidatesFacePhoto
{
    /** @return list<string> */
    protected function facePhotoRules(): array
    {
        return ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'];
    }

    /** @return array<string, string> */
    protected function facePhotoMessages(): array
    {
        return [
            'face_photo.required' => 'Foto wajah wajib diunggah.',
            'face_photo.file' => 'Foto wajah harus berupa berkas gambar.',
            'face_photo.uploaded' => 'Foto gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
            'face_photo.mimetypes' => 'Foto wajah harus berformat JPG, PNG, atau WebP.',
            'face_photo.max' => 'Ukuran foto wajah maksimal 2 MB.',
        ];
    }

    // Memeriksa dimensi dari header berkas, sehingga galatnya tampil bersama galat isian lain
    protected function checkFacePhoto(Validator $validator): void
    {
        if ($validator->errors()->has('face_photo') || ! $this->hasFile('face_photo')) {
            return;
        }

        try {
            app(FaceImageProcessor::class)->assertAcceptable($this->file('face_photo'));
        } catch (InvalidImageException $e) {
            $validator->errors()->add('face_photo', $e->getMessage());
        }
    }
}
