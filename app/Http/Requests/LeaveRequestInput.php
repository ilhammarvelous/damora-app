<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class LeaveRequestInput extends FormRequest
{
    public const MAX_SPAN_DAYS = 366;
    public const MAX_ATTACHMENT_KB = 2048;

    /** 'cuti', 'izin', atau null bila belum diketahui */
    abstract protected function kind(): ?string;

    protected function prepareForValidation(): void
    {
        foreach (['absence_label', 'reason'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $kind = $this->kind();

        return [
            'leave_type_id' => [$kind === 'cuti' ? 'required' : 'nullable', 'integer', 'min:1'],
            'absence_label' => [$kind === 'izin' ? 'required' : 'nullable', 'string', 'max:100'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:2100-01-01'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp', 'max:'.self::MAX_ATTACHMENT_KB],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $errors = $validator->errors();

            if ($errors->hasAny(['start_date', 'end_date'])) {
                return;
            }

            $days = (new \DateTimeImmutable((string) $this->input('start_date')))->diff(new \DateTimeImmutable((string) $this->input('end_date')))->days;

            if ($days >= self::MAX_SPAN_DAYS) {
                $errors->add('end_date', 'Rentang tanggal maksimal '.self::MAX_SPAN_DAYS.' hari.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_id' => 'karyawan', 'kind' => 'jenis pengajuan', 'leave_type_id' => 'jenis cuti',
            'absence_label' => 'jenis izin', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal akhir',
            'reason' => 'catatan', 'attachment' => 'lampiran',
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
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak wajar atau lebih awal dari tanggal mulai.',
            'before' => ':attribute tidak wajar.',
            'attachment.file' => 'Lampiran harus berupa berkas.',
            'attachment.uploaded' => 'Lampiran gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
            'attachment.mimetypes' => 'Lampiran harus berformat PDF, JPG, PNG, atau WebP.',
            'attachment.max' => 'Ukuran lampiran maksimal 2 MB.',
        ];
    }
}
