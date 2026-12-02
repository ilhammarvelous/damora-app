<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class LeaveTypePolicy extends CompanyOwnerPolicy
{
    // Jenis izin tidak dihapus, hanya dinonaktifkan: pengajuan lama merujuknya
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
