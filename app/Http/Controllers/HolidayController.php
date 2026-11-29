<?php

namespace App\Http\Controllers;

use App\Actions\Holidays\CreateHoliday;
use App\Actions\Holidays\DeleteHoliday;
use App\Actions\Holidays\UpdateHoliday;
use App\Http\Requests\StoreHolidayRequest;
use App\Http\Requests\UpdateHolidayRequest;
use App\Http\Resources\HolidayResource;
use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Holiday::class);

        $currentYear = now($request->user()->company->timezone)->year;
        $year = (int) $request->query('year', $currentYear);
        if ($year < 2000 || $year > 2099) {
            $year = $currentYear;
        }

        $search = trim((string) $request->query('search', ''));

        $holidays = Holiday::query()
            ->whereBetween('holiday_date', ["{$year}-01-01", "{$year}-12-31"])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where('name', 'ilike', $like);
            })
            ->orderBy('holiday_date')
            ->get();

        // Tahun yang punya data, ditambah tahun ini dan tahun depan
        $years = Holiday::query()->toBase()
            ->selectRaw('DISTINCT EXTRACT(YEAR FROM holiday_date)::int AS year')
            ->pluck('year')
            ->push($currentYear, $currentYear + 1)
            ->map(fn ($value) => (int) $value)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return Inertia::render('holidays/index', [
            // Daftar per tahun tanpa paginasi (paling banyak 366 baris)
            'holidays' => HolidayResource::collection($holidays)->resolve(),
            'filters' => ['year' => $year, 'search' => $search],
            'years' => $years,
        ]);
    }

    public function store(StoreHolidayRequest $request, CreateHoliday $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Hari libur berhasil ditambahkan.');
    }

    public function update(UpdateHolidayRequest $request, Holiday $holiday, UpdateHoliday $action): RedirectResponse
    {
        $action->execute($request->user(), $holiday, $request->validated());

        return back()->with('success', 'Hari libur berhasil diperbarui.');
    }

    public function destroy(Request $request, Holiday $holiday, DeleteHoliday $action): RedirectResponse
    {
        Gate::authorize('delete', $holiday);

        $action->execute($request->user(), $holiday);

        return back()->with('success', 'Hari libur berhasil dihapus.');
    }
}
