<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UniqueNamePerCompany implements ValidationRule
{
    public function __construct(
        private readonly string $table,
        private readonly int $companyId,
        private readonly string $message,
        private readonly ?int $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = DB::table($this->table)
            ->where('company_id', $this->companyId)
            ->whereRaw('lower(name) = ?', [Str::lower((string) $value)])
            ->when($this->ignoreId, fn ($query) => $query->where('id', '!=', $this->ignoreId))
            ->exists();

        if ($taken) {
            $fail($this->message);
        }
    }
}
