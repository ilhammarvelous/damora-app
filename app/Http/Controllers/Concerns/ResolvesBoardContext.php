<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Location;
use App\Support\WeekRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

trait ResolvesBoardContext
{
    // Kantor dari ?location_id, bila tidak valid: kantor aktif pertama menurut nama
    protected function pickLocation(Request $request, Collection $locations): ?Location
    {
        return $locations->firstWhere('id', (int) $request->query('location_id'))
            ?? $locations->firstWhere('is_active', true)
            ?? $locations->first();
    }

    /** @return list<array{id: int, name: string, gps_mode: string, is_active: bool}> */
    protected function locationOptions(Collection $locations): array
    {
        return $locations->map(fn (Location $l) => [
            'id' => $l->id,
            'name' => $l->name,
            'gps_mode' => $l->gps_mode->value,
            'is_active' => $l->is_active,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    protected function weekProps(CarbonImmutable $monday, string $today): array
    {
        $current = WeekRange::monday($today, $today)->toDateString();

        return [
            'start' => $monday->toDateString(),
            'end' => $monday->addDays(6)->toDateString(),
            'previous' => $monday->subWeek()->toDateString(),
            'next' => $monday->addWeek()->toDateString(),
            'current' => $current,
            'is_current' => $monday->toDateString() === $current,
            'days' => WeekRange::days($monday),
        ];
    }
}
