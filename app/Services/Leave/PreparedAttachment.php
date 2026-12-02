<?php

namespace App\Services\Leave;

use App\Enums\FileMimeType;

final readonly class PreparedAttachment
{
    public function __construct(
        public string $binary,
        public FileMimeType $mime,
        public string $originalName,
    ) {}
}
