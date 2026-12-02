<?php

namespace App\Support;

final class AssignmentConflicts
{
    /**
     * @param  list<array{employee_id: int, full_name: string, employee_code: string, title: string}>  $conflicts
     */
    public static function note(array $conflicts): string
    {
        if ($conflicts === []) {
            return '';
        }

        $byEmployee = collect($conflicts)->groupBy('employee_id');

        $parts = $byEmployee->take(3)->map(function ($rows) {
            $first = $rows->first();
            $titles = $rows->pluck('title')->unique()->take(2)->map(fn ($title) => "\"{$title}\"")->implode(', ');

            return "{$first['full_name']} ({$first['employee_code']}) juga bertugas pada {$titles}";
        })->implode('; ');

        $rest = $byEmployee->count() - 3;

        return ' Perhatian: '.$parts.($rest > 0 ? "; dan {$rest} sales lainnya" : '').' di waktu yang sama.';
    }
}
