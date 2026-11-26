<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

// company_id, role, status, must_change_password, dan last_login_at sengaja tidak fillable:
// diisi lewat Action atau forceFill, tidak pernah dari input request.
#[Fillable(['email', 'password_hash'])]
#[Hidden(['password_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'role' => UserRole::class,
            'status' => AccountStatus::class,
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    // Email selalu huruf kecil, sesuai indeks unik lower(email)
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => Str::lower(trim($value)));
    }

    // Kolom password bernama password_hash
    public function getAuthPassword(): string { return $this->password_hash; }
    public function getAuthPasswordName(): string { return 'password_hash'; }

    // Fitur "ingat saya" tidak dipakai
    public function getRememberTokenName(): string { return ''; }

    public function isOwner(): bool { return $this->role === UserRole::OWNER; }
    public function isEmployee(): bool { return $this->role === UserRole::EMPLOYEE; }
    public function isActive(): bool { return $this->status === AccountStatus::ACTIVE; }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function employee(): HasOne { return $this->hasOne(Employee::class); }
    public function notifications(): HasMany { return $this->hasMany(Notification::class); }
    public function actedAuditLogs(): HasMany { return $this->hasMany(AuditLog::class, 'actor_user_id'); }
}
