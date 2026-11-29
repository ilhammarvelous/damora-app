<?php

namespace App\Http\Requests;

use App\Models\Holiday;

class StoreHolidayRequest extends HolidayRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Holiday::class);
    }
}
