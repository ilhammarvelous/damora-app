<?php

namespace App\Http\Requests;

use App\Models\OvertimeRecord;
use App\Support\CompanyTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreOvertimeRecordRequest extends FormRequest
{
    public const MAX_ATTACHMENT_KB = 2048;

    public function authorize(): bool
    {
        return $this->user()->can('create', OvertimeRecord::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp', 'max:'.self::MAX_ATTACHMENT_KB],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $errors = $validator->errors();

            if ($errors->hasAny(['starts_at', 'ends_at'])) {
                return;
            }

            $timezone = $this->user()->company->timezone;
            $start = CompanyTime::parse((string) $this->input('starts_at'), $timezone);
            $end = CompanyTime::parse((string) $this->input('ends_at'), $timezone);

            foreach (['starts_at' => $start, 'ends_at' => $end] as $key => $value) {
                if ($value === null) {
                    $errors->add($key, 'Waktu tidak valid.');
                } elseif ($value->year < 2000 || $value->year > 2099) {
                    $errors->add($key, 'Waktu tidak wajar.');
                }
            }

            if ($errors->hasAny(['starts_at', 'ends_at'])) {
                return;
            }

            if ($end <= $start) {
                $errors->add('ends_at', 'Waktu selesai harus setelah waktu mulai.');
            } elseif ($start->diffInMinutes($end) > OvertimeRecord::MAX_MINUTES) {
                $errors->add('ends_at', 'Durasi lembur maksimal 24 jam.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_id' => 'karyawan',
            'starts_at' => 'waktu mulai lembur',
            'ends_at' => 'waktu selesai lembur',
            'reason' => 'tugas atau alasan lembur',
            'attachment' => 'lampiran',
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
            'date_format' => ':attribute harus berformat tanggal dan jam yang valid.',
            'attachment.file' => 'Lampiran harus berupa berkas.',
            'attachment.uploaded' => 'Lampiran gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
            'attachment.mimetypes' => 'Lampiran harus berformat PDF, JPG, PNG, atau WebP.',
            'attachment.max' => 'Ukuran lampiran maksimal 2 MB.',
        ];
    }
}
