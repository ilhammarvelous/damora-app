<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Employee */
class RosterRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'cells' => $this->roster_cells ?? [], // diisi controller: [Y-m-d => sel]
        ];
    }
}
