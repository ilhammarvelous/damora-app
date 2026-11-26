<?php

namespace App\Services\Face;

final readonly class PreparedFacePhoto
{
    public function __construct(
        public string $binary,
        public FaceEmbedding $embedding,
    ) {}
}
