<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// company_id diisi lewat Action, tidak dari input
#[Fillable(['name'])]
class Department extends Model
{
    use BelongsToCompany;

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return ['name' => $this->name];
    }

    // Alasan departemen tidak boleh dihapus; null berarti boleh
    public function deleteBlockedReason(): ?string
    {
        $count = array_key_exists('employees_count', $this->attributes)
            ? (int) $this->attributes['employees_count']
            : $this->employees()->count();

        return $count > 0
            ? "Departemen masih dipakai {$count} karyawan. Ubah departemen karyawan tersebut terlebih dahulu."
            : null;
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }
}
