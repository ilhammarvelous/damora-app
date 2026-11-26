<?php

namespace App\Services\Face;

interface FaceRecognizer
{
    /**
     * Menghitung template wajah (embedding) dari foto JPEG.
     *
     * @throws FaceNotDetectedException bila wajah tidak terlihat jelas
     * @throws FaceServiceUnavailableException bila layanan pengenalan wajah tidak dapat dihubungi
     */
    public function embed(string $jpegBinary): FaceEmbedding;
}
