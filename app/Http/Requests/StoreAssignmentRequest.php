<?php

namespace App\Http\Requests;

use App\Models\Assignment;
use App\Support\CompanyTime;
use Illuminate\Validation\Validator;

class StoreAssignmentRequest extends AssignmentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Assignment::class);
    }

    public function after(): array
    {
        return [
            ...parent::after(),

            // Keputusan 6: penugasan untuk tanggal yang sudah lewat ditolak
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['start_at', 'end_at'])) {
                    return;
                }

                $timezone = $this->user()->company->timezone;
                $start = CompanyTime::parse((string) $this->input('start_at'), $timezone);
                $end = CompanyTime::parse((string) $this->input('end_at'), $timezone);

                if ($start === null || $end === null) {
                    return;
                }

                if ($start->toDateString() < CompanyTime::today($timezone)) {
                    $validator->errors()->add('start_at', 'Tanggal mulai tidak boleh sebelum hari ini.');
                }

                if ($end->lte(now())) {
                    $validator->errors()->add('end_at', 'Waktu selesai harus di masa depan.');
                }
            },
        ];
    }
}
