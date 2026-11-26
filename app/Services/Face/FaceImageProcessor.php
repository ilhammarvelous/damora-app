<?php

namespace App\Services\Face;

use Illuminate\Http\UploadedFile;
use Intervention\Image\ImageManager;
use Throwable;

final class FaceImageProcessor
{
    public const MIN_SIDE = 200;          // piksel, sisi terpendek
    public const MAX_SIDE = 4000;         // piksel, sisi terpanjang (menjaga memori saat gambar didekode)
    public const OUTPUT_MAX_SIDE = 1280;  // piksel, ukuran hasil akhir
    public const JPEG_QUALITY = 85;

    private const ALLOWED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __construct(private readonly ImageManager $images) {}

    /**
     * Memeriksa jenis dan dimensi dari header berkas, tanpa mendekode seluruh gambar.
     *
     * @throws InvalidImageException
     */
    public function assertAcceptable(UploadedFile $file): void
    {
        $info = @getimagesize((string) $file->getRealPath());

        if ($info === false || ! in_array($info[2], self::ALLOWED_TYPES, true)) {
            throw new InvalidImageException('Berkas bukan gambar JPEG, PNG, atau WebP yang valid.');
        }

        [$width, $height] = $info;

        if (min($width, $height) < self::MIN_SIDE) {
            throw new InvalidImageException('Foto terlalu kecil. Minimal '.self::MIN_SIDE.' × '.self::MIN_SIDE.' piksel.');
        }

        if (max($width, $height) > self::MAX_SIDE) {
            throw new InvalidImageException('Dimensi foto terlalu besar. Maksimal '.self::MAX_SIDE.' × '.self::MAX_SIDE.' piksel.');
        }
    }

    /**
     * Mengubah foto menjadi JPEG baru: orientasi dikoreksi, metadata (termasuk lokasi GPS)
     * terbuang, dan ukuran diperkecil. Berkas asli tidak pernah disimpan.
     *
     * @throws InvalidImageException
     */
    public function process(UploadedFile $file): string
    {
        $this->assertAcceptable($file);

        try {
            $image = $this->images->read((string) $file->getRealPath());
            $image->orient();
            $image->scaleDown(self::OUTPUT_MAX_SIDE, self::OUTPUT_MAX_SIDE);

            return $image->toJpeg(self::JPEG_QUALITY)->toString();
        } catch (Throwable $e) {
            report($e);

            throw new InvalidImageException('Foto tidak dapat diproses. Coba foto lain.');
        }
    }
}
