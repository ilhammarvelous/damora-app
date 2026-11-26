<?php

namespace App\Services\Face;

final class FakeFaceRecognizer implements FaceRecognizer
{
    public function embed(string $jpegBinary): FaceEmbedding
    {
        // Embedding palsu yang tetap sama untuk foto yang sama, dan berbeda untuk foto berbeda
        $state = crc32(hash('sha256', $jpegBinary));
        $vector = [];

        for ($i = 0; $i < 128; $i++) {
            $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
            $vector[] = round(($state / 0x7FFFFFFF) * 2 - 1, 6);
        }

        return new FaceEmbedding($vector, (string) config('face.model_version', 'fake-1'));
    }
}
