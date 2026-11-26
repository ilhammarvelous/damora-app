<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum EmployeeCategory: string
{
    use HasOptions;

    case OFFICE_STAFF = 'staf_kantor';
    case FIELD_SALES = 'sales_lapangan';

    public function label(): string
    {
        return match ($this) {
            self::OFFICE_STAFF => 'Staf Kantor',
            self::FIELD_SALES => 'Sales Lapangan',
        };
    }
}
