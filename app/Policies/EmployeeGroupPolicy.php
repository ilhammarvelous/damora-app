<?php

namespace App\Policies;

// Syarat penghapusan (tanpa anggota dan belum pernah dipakai penerapan) diperiksa di Action
class EmployeeGroupPolicy extends CompanyOwnerPolicy {}
