<?php

namespace App\Http\Resources;

use App\Enums\AccountStatus;
use App\Models\EmployeePayRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Employee */
class PayRateRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $format = fn (?EmployeePayRate $rate) => $rate === null ? null : [
            'id' => $rate->id,
            'pay_method' => $rate->pay_method->value,
            'pay_method_label' => $rate->pay_method->label(),
            'unit_label' => $rate->pay_method->unitLabel(),
            'base_rate' => (int) $rate->base_rate,
            'overtime_rate_per_hour' => (int) $rate->overtime_rate_per_hour,
            'effective_from' => $rate->effective_from->toDateString(),
            'effective_until' => $rate->effective_until?->toDateString(),
            'can_delete' => (bool) $rate->getAttribute('can_delete'),
        ];

        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'category_label' => $this->category->label(),
            'start_date' => $this->start_date->toDateString(),
            'is_active' => $this->status === AccountStatus::ACTIVE,
            // diisi controller
            'current' => $format($this->current_rate),
            'upcoming' => $format($this->upcoming_rate),
            'history' => collect($this->pay_rates)->map($format)->values(),
        ];
    }
}
