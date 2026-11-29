<?php

namespace App\Http\Requests;

class UpdateHolidayRequest extends HolidayRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('holiday'));
    }
}
