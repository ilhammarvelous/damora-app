<?php

namespace App\Http\Requests;

use App\Enums\AttendanceAdjustment;
use App\Services\Face\FaceImageProcessor;
use App\Services\Face\InvalidImageException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class AttendanceRecordRequest extends FormRequest
{
    private const DATETIME = 'date_format:Y-m-d\TH:i';

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('overtime_reason'))) {
            $this->merge(['overtime_reason' => trim($this->input('overtime_reason'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $photo = ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'];

        return [
            'clock_in_at' => ['required', self::DATETIME],
            'clock_out_at' => ['nullable', self::DATETIME],
            'adjustment' => ['nullable', Rule::enum(AttendanceAdjustment::class)],
            'photo_in' => $photo,
            'photo_out' => $photo,
            'overtime_starts_at' => ['nullable', self::DATETIME],
            'overtime_ends_at' => ['nullable', self::DATETIME],
            'overtime_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $errors = $validator->errors();

            // Dimensi foto diperiksa dari header berkas, sehingga galatnya tampil bersama galat isian lain
            foreach (['photo_in', 'photo_out'] as $field) {
                if ($errors->has($field) || ! $this->hasFile($field)) {
                    continue;
                }

                try {
                    app(FaceImageProcessor::class)->assertAcceptable($this->file($field));
                } catch (InvalidImageException $e) {
                    $errors->add($field, $e->getMessage());
                }
            }

            if (filled($this->input('overtime_starts_at')) xor filled($this->input('overtime_ends_at'))) {
                $errors->add(filled($this->input('overtime_starts_at')) ? 'overtime_ends_at' : 'overtime_starts_at', 'Isi waktu mulai dan selesai lembur, atau kosongkan keduanya.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_id' => 'karyawan', 'location_id' => 'kantor',
            'clock_in_at' => 'waktu hadir', 'clock_out_at' => 'waktu pulang', 'adjustment' => 'status presensi',
            'photo_in' => 'foto masuk', 'photo_out' => 'foto pulang',
            'overtime_starts_at' => 'waktu mulai lembur', 'overtime_ends_at' => 'waktu selesai lembur', 'overtime_reason' => 'uraian lembur',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute tidak valid.',
            'min' => ':attribute tidak valid.',
            'max' => ':attribute maksimal :max karakter.',
            'enum' => ':attribute tidak valid.',
            'boolean' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tanggal dan jam yang valid.',
            'photo_in.file' => 'Foto masuk harus berupa berkas gambar.',
            'photo_in.uploaded' => 'Foto masuk gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
            'photo_in.mimetypes' => 'Foto masuk harus berformat JPG, PNG, atau WebP.',
            'photo_in.max' => 'Ukuran foto masuk maksimal 2 MB.',
            'photo_out.file' => 'Foto pulang harus berupa berkas gambar.',
            'photo_out.uploaded' => 'Foto pulang gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
            'photo_out.mimetypes' => 'Foto pulang harus berformat JPG, PNG, atau WebP.',
            'photo_out.max' => 'Ukuran foto pulang maksimal 2 MB.',
        ];
    }
}
