<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class TableSort
{
    /**
     * @param  array<string, string|Closure>  $columns  kunci => kolom SQL, atau closure(Builder $query, string $direction)
     * @return array{0: string, 1: string} [kunci, arah]; nilai asing kembali ke bawaan
     */
    public static function resolve(Request $request, array $columns, string $default, string $defaultDirection = 'asc'): array
    {
        $key = $request->query('sort');
        $key = is_string($key) && array_key_exists($key, $columns) ? $key : $default;

        $direction = match ($request->query('dir')) {
            'asc' => 'asc',
            'desc' => 'desc',
            default => $defaultDirection,
        };

        return [$key, $direction];
    }

    /** @param  array<string, string|Closure>  $columns */
    public static function apply(Builder $query, array $columns, string $key, string $direction, string $tieBreaker): Builder
    {
        $column = $columns[$key];

        $column instanceof Closure ? $column($query, $direction) : $query->orderBy($column, $direction);

        return $query->orderBy($tieBreaker, 'desc'); // urutan tetap stabil saat nilai sama
    }
}
