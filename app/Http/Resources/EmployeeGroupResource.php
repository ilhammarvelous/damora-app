<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\EmployeeGroup */
class EmployeeGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $members = (int) $this->employees_count;
        $assignments = (int) $this->schedule_assignments_count;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'members_count' => $members,
            'member_ids' => $this->member_ids ?? [],
            'assignments_count' => $assignments,
            // Kelompok hanya bisa dihapus bila tanpa anggota dan belum pernah dipakai penerapan shift
            'can_delete' => $members === 0 && $assignments === 0,
        ];
    }
}
