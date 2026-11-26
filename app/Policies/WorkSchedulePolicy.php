<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class WorkSchedulePolicy extends CompanyOwnerPolicy
{
    // Shift tidak dihapus, hanya dinonaktifkan: absensi dan roster merujuk shift ini
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
