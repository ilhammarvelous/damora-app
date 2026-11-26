<?php

namespace App\Services;

use App\Enums\FileMimeType;
use App\Enums\FilePurpose;
use App\Models\File;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

final class FileStorage
{
    // Disk privat (storage/app/private): tidak bisa dibuka lewat alamat web
    public const DISK = 'local';

    /**
     * Menyimpan gambar JPEG ke penyimpanan privat dan mencatatnya di tabel files.
     * Bila pencatatan gagal, berkas fisiknya ikut dihapus.
     */
    public function storeImage(
        User $uploader,
        FilePurpose $purpose,
        string $jpegBinary,
        string $originalName,
        ?CarbonInterface $retainUntil = null,
    ): File {
        if ($purpose !== FilePurpose::FACE_REFERENCE && $retainUntil === null) {
            throw new LogicException('Tanggal simpan wajib diisi untuk berkas selain foto wajah referensi.');
        }

        $key = $this->makeKey($purpose, (int) $uploader->company_id, $originalName);
        $disk = Storage::disk(self::DISK);

        if (! $disk->put($key, $jpegBinary)) {
            throw new RuntimeException('Berkas gagal disimpan ke penyimpanan.');
        }

        try {
            $file = new File();
            $file->forceFill([
                'company_id' => $uploader->company_id,
                'purpose' => $purpose->value,
                'storage_key' => $key,
                'mime_type' => FileMimeType::JPEG->value,
                'size_bytes' => strlen($jpegBinary),
                'sha256' => hash('sha256', $jpegBinary),
                'uploaded_by' => $uploader->id,
                'retain_until' => $retainUntil?->toDateString(),
            ])->save();
        } catch (Throwable $e) {
            $disk->delete($key);

            throw $e;
        }

        return $file;
    }

    // Dipakai untuk membersihkan berkas fisik bila transaksi database dibatalkan
    public function deleteQuietly(?string $key): void
    {
        if ($key === null) {
            return;
        }

        try {
            Storage::disk(self::DISK)->delete($key);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Contoh: face-reference/12/eb521nc9q2xk_foto-budi.jpg
    private function makeKey(FilePurpose $purpose, int $companyId, string $originalName): string
    {
        $folder = str_replace('_', '-', $purpose->value);
        $prefix = Str::lower(Str::random(12));

        // Nama asli hanya dipakai setelah dibersihkan; ekstensi ditentukan server
        $slug = Str::slug(pathinfo(basename($originalName), PATHINFO_FILENAME));
        $slug = Str::limit($slug, 40, '');
        $slug = trim($slug, '-') ?: 'foto';

        return "{$folder}/{$companyId}/{$prefix}_{$slug}.jpg";
    }
}
