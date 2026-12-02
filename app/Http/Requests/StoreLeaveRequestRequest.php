<?php

namespace App\Http\Requests;

use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreLeaveRequestRequest extends FormRequest
{
    public const MAX_SPAN_DAYS = 120;
    public const MAX_ATTACHMENT_KB = 2048;

    public function authorize(): bool
    {
        return $this->user()->can('create', LeaveRequest::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'min:1'],
            'leave_type_id' => ['required', 'integer', 'min:1'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:2100-01-01'],
            'reason' => ['required', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp', 'max:'.self::MAX_ATTACHMENT_KB],
            'approve_now' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['start_date', 'end_date'])) {
                return;
            }

            $days = Carbon::parse((string) $this->input('start_date'))->diffInDays(Carbon::parse((string) $this->input('end_date'))) + 1;

            if ($days > self::MAX_SPAN_DAYS) {
                $validator->errors()->add('end_date', 'Rentang izin maksimal '.self::MAX_SPAN_DAYS.' hari.');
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
            'leave_type_id' => 'jenis izin',
            'start_date' => 'tanggal mulai',
            'end_date' => 'tanggal selesai',
            'reason' => 'alasan',
            'attachment' => 'lampiran',
            'approve_now' => 'status pengajuan',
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
            'boolean' => ':attribute tidak valid.',
            'date_format' => ':attribute harus berformat tahun-bulan-tanggal.',
            'after_or_equal' => ':attribute tidak boleh sebelum tanggal mulai.',
            'before' => ':attribute tidak wajar.',
            'start_date.after_or_equal' => 'Tanggal mulai tidak wajar.',
            'attachment.file' => 'Lampiran harus berupa berkas.',
            'attachment.uploaded' => 'Lampiran gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
            'attachment.mimetypes' => 'Lampiran harus berformat PDF, JPG, PNG, atau WebP.',
            'attachment.max' => 'Ukuran lampiran maksimal 2 MB.',
        ];
    }
}
