<?php

namespace Tests\Concerns;

use App\Enums\AccountStatus;
use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;

trait CreatesTenants
{
    protected function createCompany(string $name): Company
    {
        return Company::create([
            'name' => $name,
            'timezone' => 'Asia/Jakarta',
            'initial_geofence_radius_m' => 50,
            'status' => CompanyStatus::ACTIVE,
        ]);
    }

    protected function createUser(Company $company, UserRole $role, string $email): User
    {
        $user = new User();
        $user->forceFill([
            'company_id' => $company->id,
            'role' => $role,
            'email' => $email,
            'password_hash' => 'rahasia-uji',
            'status' => AccountStatus::ACTIVE,
            'must_change_password' => false,
        ])->save();

        return $user;
    }
}
