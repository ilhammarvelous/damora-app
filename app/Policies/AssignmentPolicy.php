<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AssignmentPolicy extends CompanyOwnerPolicy
{
    // Penugasan tidak dihapus, hanya dibatalkan: riwayat absensi merujuk penugasan ini
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
