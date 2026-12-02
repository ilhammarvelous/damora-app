<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

// Saat ini hanya owner. Karyawan (mengajukan, melihat, dan membatalkan miliknya sendiri)
// ditambahkan bersama tampilan karyawan dengan menimpa metode di sini.
class LeaveRequestPolicy extends CompanyOwnerPolicy
{
    // Pengajuan tidak dihapus: dibatalkan, dan riwayatnya tetap ada
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
