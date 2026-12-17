<?php

namespace App\Http\Requests;

use App\Enums\LocationGpsMode;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

abstract class LocationRequest extends FormRequest
{
    // Batas radius absen (meter)
    public const MIN_RADIUS_M = 10;
    public const MAX_RADIUS_M = 1000;

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('name'))) {
            $merge['name'] = preg_replace('/\s+/', ' ', trim($this->input('name')));
        }

        // Mode Fleksibel: isian lokasi apa pun diabaikan
        if ($this->input('gps_mode') === LocationGpsMode::FLEXIBLE->value) {
            $merge += ['landmark' => null, 'address' => null, 'latitude' => null, 'longitude' => null, 'radius_m' => null];
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ignoreId = $this->route('location')?->id;

        return [
            'name' => [
                'required', 'string', 'max:100',
                // Nama unik per perusahaan tanpa memandang huruf besar kecil
                function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
                    $taken = DB::table('locations')
                        ->where('company_id', $this->user()->company_id)
                        ->whereRaw('lower(name) = ?', [Str::lower((string) $value)])
                        ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($taken) {
                        $fail('Nama kantor sudah dipakai di perusahaan Anda.');
                    }
                },
            ],
            'gps_mode' => ['required', Rule::enum(LocationGpsMode::class)],
            'landmark' => ['nullable', 'string', 'max:500'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['required_if:gps_mode,atur_lokasi', 'nullable', 'numeric', 'between:-90,90', 'decimal:0,6'],
            'longitude' => ['required_if:gps_mode,atur_lokasi', 'nullable', 'numeric', 'between:-180,180', 'decimal:0,6'],
            'radius_m' => ['required_if:gps_mode,atur_lokasi', 'nullable', 'integer', 'between:'.self::MIN_RADIUS_M.','.self::MAX_RADIUS_M],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama kantor',
            'gps_mode' => 'pengaturan GPS',
            'landmark' => 'patokan',
            'address' => 'alamat',
            'latitude' => 'lintang',
            'longitude' => 'bujur',
            'radius_m' => 'radius absen',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'required_if' => ':attribute wajib diisi untuk mode Atur Lokasi.',
            'max' => ':attribute maksimal :max karakter.',
            'enum' => ':attribute tidak valid.',
            'numeric' => ':attribute harus berupa angka.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'between' => ':attribute harus di antara :min dan :max.',
            'decimal' => ':attribute maksimal :decimal angka di belakang koma.',
        ];
    }
}
