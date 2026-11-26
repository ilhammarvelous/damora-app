<?php

namespace App\Actions\Employees\Concerns;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

trait TranslatesUniqueViolations
{
    protected function translateUniqueViolation(UniqueConstraintViolationException $e): ValidationException
    {
        $message = $e->getMessage();

        if (str_contains($message, 'users_email_lower_unique')) {
            return ValidationException::withMessages(['email' => 'Email sudah dipakai akun lain.']);
        }

        if (str_contains($message, 'employees_company_id_employee_code_unique')) {
            return ValidationException::withMessages(['employee_code' => 'Kode karyawan sudah dipakai di perusahaan Anda.']);
        }

        return ValidationException::withMessages(['email' => 'Data bentrok dengan data yang sudah ada. Coba lagi.']);
    }
}
