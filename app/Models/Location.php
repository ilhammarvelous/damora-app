<?php

namespace App\Models;

use App\Enums\LocationGpsMode;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// company_id dan is_active diisi lewat Action, tidak dari input
#[Fillable(['name', 'gps_mode', 'landmark', 'address', 'latitude', 'longitude', 'radius_m'])]
class Location extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'gps_mode' => LocationGpsMode::class,
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'radius_m' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isFlexible(): bool
    {
        return $this->gps_mode === LocationGpsMode::FLEXIBLE;
    }

    /**
     * Mengubah isian formulir menjadi kolom yang konsisten dengan modenya:
     * mode Fleksibel selalu mengosongkan titik, radius, alamat, dan patokan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributesFromInput(array $data): array
    {
        $flexible = ($data['gps_mode'] ?? null) === LocationGpsMode::FLEXIBLE->value;
        $text = fn (string $key) => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        return [
            'name' => $data['name'],
            'gps_mode' => $data['gps_mode'],
            'landmark' => $flexible ? null : $text('landmark'),
            'address' => $flexible ? null : $text('address'),
            'latitude' => $flexible ? null : number_format((float) $data['latitude'], 6, '.', ''),
            'longitude' => $flexible ? null : number_format((float) $data['longitude'], 6, '.', ''),
            'radius_m' => $flexible ? null : (int) $data['radius_m'],
        ];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'gps_mode' => $this->gps_mode->value,
            'landmark' => $this->landmark,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'radius_m' => $this->radius_m,
            'is_active' => $this->is_active,
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function attendanceLogs(): HasMany { return $this->hasMany(AttendanceLog::class); }
    public function attendanceExceptions(): HasMany { return $this->hasMany(AttendanceException::class); }

    // Karyawan yang ditempatkan di kantor ini
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'location_employees', 'location_id', 'employee_id')
            ->using(LocationEmployee::class)
            ->withTimestamps();
    }
}
