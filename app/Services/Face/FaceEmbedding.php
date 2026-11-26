<?php

namespace App\Services\Face;

final readonly class FaceEmbedding
{
    /**
     * @param  list<float>  $vector
     */
    public function __construct(
        public array $vector,
        public string $modelVersion,
    ) {}
}
