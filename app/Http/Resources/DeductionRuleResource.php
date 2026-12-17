<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DeductionRule */
class DeductionRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rule_type' => $this->rule_type->value,
            'rule_type_label' => $this->rule_type->label(),
            'is_active' => $this->is_active,
            'interval_minutes' => $this->interval_minutes,
            'tolerance_minutes' => $this->tolerance_minutes,
            'amount_type' => $this->amount_type->value,
            'amount_type_label' => $this->amount_type->label(),
            'amount' => $this->amountValue(),
            'effective_from' => $this->effective_from->toDateString(),
            // diisi controller: akan_datang, berlaku, atau lama (dihitung per jenis aturan)
            'phase' => $this->phase,
            'can_delete' => (bool) $this->can_delete,
        ];
    }
}
