<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\OvertimeRule */
class OvertimeRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rounding_mode' => $this->rounding_mode->value,
            'rounding_mode_label' => $this->rounding_mode->label(),
            'rounding_interval_minutes' => $this->rounding_interval_minutes,
            'minimum_minutes' => $this->minimum_minutes,
            'effective_from' => $this->effective_from->toDateString(),
            // diisi controller: akan_datang, berlaku, atau lama
            'phase' => $this->phase,
            'can_delete' => (bool) $this->can_delete,
        ];
    }
}
