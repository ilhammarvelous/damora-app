<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EmployeePolicy extends CompanyOwnerPolicy
{
    // Karyawan tidak dihapus, hanya dinonaktifkan: riwayat absensi dan gaji merujuk karyawan ini
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
