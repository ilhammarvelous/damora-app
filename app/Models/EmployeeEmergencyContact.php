<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Diisi lewat EmployeeRelationSync, tidak dari input
class EmployeeEmergencyContact extends Model
{
    use BelongsToCompany;

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
