<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\EmergencyRelationship;
use App\Enums\EmployeeCategory;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

// company_id, user_id, status, end_date, dan photo_file_id diisi lewat Action, tidak dari input.
// Kolom relasi (department_id dan seterusnya) divalidasi milik perusahaan yang sama
// dan dijaga ulang oleh kunci tamu komposit di basis data.
#[Fillable([
    'employee_code', 'full_name', 'phone', 'email', 'category', 'level',
    'department_id', 'division_id', 'position_id', 'employment_status_id', 'work_schedule_id',
    'start_date', 'position_start_date', 'contract_start_date', 'contract_end_date',
    'birth_place', 'birth_date', 'gender', 'religion', 'blood_type',
    'family_card_number', 'national_id_number', 'address', 'domicile_city', 'id_card_city',
    'marital_status', 'last_education', 'school_name', 'major', 'gpa', 'entry_year', 'graduation_year',
    'tax_number', 'bank_name', 'bank_account_number', 'bank_account_holder',
])]
#[Hidden(['family_card_number', 'national_id_number', 'tax_number', 'bank_account_number'])]
class Employee extends Model
{
    use BelongsToCompany;

    // Masa simpan foto lama setelah diganti atau dihapus
    public const PHOTO_RETENTION_MONTHS = 12;

    // Batas hari untuk tab "Baru" dan "Akan Berakhir"
    public const NEW_WITHIN_DAYS = 30;
    public const ENDING_WITHIN_DAYS = 30;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'category' => EmployeeCategory::class,
            'status' => AccountStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'position_start_date' => 'date',
            'contract_start_date' => 'date',
            'contract_end_date' => 'date',
            'birth_date' => 'date',
            'gpa' => 'decimal:2',
            'entry_year' => 'integer',
            'graduation_year' => 'integer',
            'family_card_number' => 'encrypted',
            'national_id_number' => 'encrypted',
            'tax_number' => 'encrypted',
            'bank_account_number' => 'encrypted',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('employees.status', AccountStatus::ACTIVE->value);
    }

    /**
     * Kolom untuk daftar dan modul lain. Sengaja tanpa data pribadi sensitif
     * (KTP, KK, NPWP, rekening) agar tidak ikut terambil dari basis data.
     */
    public function scopeListing(Builder $query): Builder
    {
        return $query->select([
            'employees.id', 'employees.company_id', 'employees.user_id', 'employees.photo_file_id',
            'employees.department_id', 'employees.division_id', 'employees.position_id',
            'employees.employment_status_id', 'employees.work_schedule_id',
            'employees.employee_code', 'employees.full_name', 'employees.phone', 'employees.email',
            'employees.category', 'employees.start_date', 'employees.end_date',
            'employees.contract_start_date', 'employees.contract_end_date',
            'employees.status', 'employees.created_at',
        ]);
    }

    // Tab daftar karyawan: aktif, nonaktif, baru, akan_berakhir
    public function scopeInTab(Builder $query, string $tab, string $today): Builder
    {
        $date = CarbonImmutable::parse($today);
        $active = AccountStatus::ACTIVE->value;

        return match ($tab) {
            'nonaktif' => $query->where('employees.status', '<>', $active),
            'baru' => $query->where('employees.status', $active)
                ->where('employees.start_date', '>=', $date->subDays(self::NEW_WITHIN_DAYS)->toDateString()),
            // termasuk kontrak yang sudah lewat tanggal berakhirnya
            'akan_berakhir' => $query->where('employees.status', $active)
                ->whereNotNull('employees.contract_end_date')
                ->where('employees.contract_end_date', '<=', $date->addDays(self::ENDING_WITHIN_DAYS)->toDateString()),
            default => $query->where('employees.status', $active),
        };
    }

    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    public function isFieldSales(): bool
    {
        return $this->category === EmployeeCategory::FIELD_SALES;
    }

    // Boleh absen hanya bila aktif dan belum berhenti
    public function canAttend(): bool
    {
        return $this->status === AccountStatus::ACTIVE
            && ($this->end_date === null || ! $this->end_date->isBefore(today()));
    }

    /** @return list<int> */
    public function locationIds(): array
    {
        return DB::table('location_employees')->where('employee_id', $this->id)->orderBy('location_id')
            ->pluck('location_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<string, string> hubungan => nomor telepon, hanya yang terisi, urut sesuai enum */
    public function emergencyContactMap(): array
    {
        $rows = DB::table('employee_emergency_contacts')->where('employee_id', $this->id)->pluck('phone', 'relationship');
        $map = [];

        foreach (EmergencyRelationship::cases() as $case) {
            if ($rows->has($case->value)) {
                $map[$case->value] = (string) $rows[$case->value];
            }
        }

        return $map;
    }

    /**
     * Salinan untuk catatan audit. Data sensitif hanya berupa sidik singkat,
     * cukup untuk mendeteksi perubahan tanpa membuka isinya.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        $mask = fn ($value) => $value === null || $value === '' ? null : substr(hash_hmac('sha256', (string) $value, (string) config('app.key')), 0, 10);
        $date = fn ($value) => $value?->toDateString();

        return [
            'employee_code' => $this->employee_code,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'category' => $this->category->value,
            'level' => $this->level,
            'employment_status_id' => $this->employment_status_id,
            'department_id' => $this->department_id,
            'division_id' => $this->division_id,
            'position_id' => $this->position_id,
            'work_schedule_id' => $this->work_schedule_id,
            'start_date' => $date($this->start_date),
            'position_start_date' => $date($this->position_start_date),
            'contract_start_date' => $date($this->contract_start_date),
            'contract_end_date' => $date($this->contract_end_date),
            'birth_place' => $this->birth_place,
            'birth_date' => $date($this->birth_date),
            'gender' => $this->gender,
            'religion' => $this->religion,
            'blood_type' => $this->blood_type,
            'family_card_number' => $mask($this->family_card_number),
            'national_id_number' => $mask($this->national_id_number),
            'address' => $this->address,
            'domicile_city' => $this->domicile_city,
            'id_card_city' => $this->id_card_city,
            'marital_status' => $this->marital_status,
            'last_education' => $this->last_education,
            'school_name' => $this->school_name,
            'major' => $this->major,
            'gpa' => $this->gpa === null ? null : (float) $this->gpa,
            'entry_year' => $this->entry_year,
            'graduation_year' => $this->graduation_year,
            'tax_number' => $mask($this->tax_number),
            'bank_name' => $this->bank_name,
            'bank_account_number' => $mask($this->bank_account_number),
            'bank_account_holder' => $this->bank_account_holder,
            'photo_file_id' => $this->photo_file_id,
            'location_ids' => $this->locationIds(),
            'emergency_contacts' => $this->emergencyContactMap(),
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function photo(): BelongsTo { return $this->belongsTo(File::class, 'photo_file_id'); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function division(): BelongsTo { return $this->belongsTo(Division::class); }
    public function position(): BelongsTo { return $this->belongsTo(Position::class); }
    public function workSchedule(): BelongsTo { return $this->belongsTo(WorkSchedule::class); }
    public function employmentStatus(): BelongsTo { return $this->belongsTo(EmploymentStatus::class); }
    public function emergencyContacts(): HasMany { return $this->hasMany(EmployeeEmergencyContact::class); }
    public function employeeShifts(): HasMany { return $this->hasMany(EmployeeShift::class); }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_employees', 'employee_id', 'location_id')
            ->using(LocationEmployee::class)
            ->withTimestamps();
    }

    public function attendanceDays(): HasMany { return $this->hasMany(AttendanceDay::class); }
    public function attendanceLogs(): HasMany { return $this->hasMany(AttendanceLog::class); }
    public function attendanceExceptions(): HasMany { return $this->hasMany(AttendanceException::class); }
    public function leaveRequests(): HasMany { return $this->hasMany(LeaveRequest::class); }
    public function payRates(): HasMany { return $this->hasMany(EmployeePayRate::class); }
    public function overtimeRecords(): HasMany { return $this->hasMany(OvertimeRecord::class); }
    public function payrollItems(): HasMany { return $this->hasMany(PayrollItem::class); }
}
