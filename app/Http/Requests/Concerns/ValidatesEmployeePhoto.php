<?php

namespace App\Http\Requests\Concerns;

use App\Services\Face\FaceImageProcessor;
use App\Services\Face\InvalidImageException;
use Illuminate\Validation\Validator;

trait ValidatesEmployeePhoto
{
    /** @return list<string> */
    protected function photoRules(): array
    {
        return ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'];
    }

    /** @return array<string, string> */
    protected function photoMessages(): array
    {
        return [
            'photo.file' => 'Foto harus berupa berkas gambar.',
            'photo.uploaded' => 'Foto gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
            'photo.mimetypes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
        ];
    }

    // Memeriksa dimensi dari header berkas, sehingga galatnya tampil bersama galat isian lain
    protected function checkPhoto(Validator $validator): void
    {
        if ($validator->errors()->has('photo') || ! $this->hasFile('photo')) {
            return;
        }

        try {
            app(FaceImageProcessor::class)->assertAcceptable($this->file('photo'));
        } catch (InvalidImageException $e) {
            $validator->errors()->add('photo', $e->getMessage());
        }
    }
}
