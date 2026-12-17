<?php

namespace App\Http\Controllers;

use App\Actions\Locations\AddLocationEmployees;
use App\Actions\Locations\RemoveLocationEmployee;
use App\Enums\AccountStatus;
use App\Http\Requests\StoreLocationEmployeesRequest;
use App\Http\Resources\EmployeeOptionResource;
use App\Models\Employee;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LocationEmployeeController extends Controller
{
    private const PER_PAGE = 10;
    private const CANDIDATE_LIMIT = 20;

    // Karyawan yang sudah ditempatkan di kantor ini (JSON, berhalaman, bisa dicari)
    public function index(Request $request, Location $location): AnonymousResourceCollection
    {
        Gate::authorize('view', $location);

        $members = Employee::listing() // tanpa kolom data wajah
            ->whereIn('employees.id', $this->memberIds($location))
            ->when($this->like($request->query('search')), fn ($query, $like) => $query
                ->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
            ->orderBy('full_name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return EmployeeOptionResource::collection($members);
    }

    // Calon penempatan: karyawan aktif yang belum ada di kantor ini (maksimal 20 hasil)
    public function candidates(Request $request, Location $location): JsonResponse
    {
        Gate::authorize('view', $location);

        $rows = Employee::listing()
            ->where('status', AccountStatus::ACTIVE->value)
            ->whereNotIn('employees.id', $this->memberIds($location))
            ->when($this->like($request->query('q')), fn ($query, $like) => $query
                ->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
            ->orderBy('full_name')
            ->limit(self::CANDIDATE_LIMIT)
            ->get();

        return response()->json(['data' => EmployeeOptionResource::collection($rows)->resolve($request)]);
    }

    public function store(StoreLocationEmployeesRequest $request, Location $location, AddLocationEmployees $action): RedirectResponse
    {
        $added = $action->execute($request->user(), $location, $request->validated('employee_ids'));

        return back()->with('success', $added === 0
            ? 'Karyawan terpilih sudah ditempatkan di kantor ini.'
            : "{$added} karyawan ditempatkan di {$location->name}.");
    }

    public function destroy(Request $request, Location $location, Employee $employee, RemoveLocationEmployee $action): RedirectResponse
    {
        Gate::authorize('update', $location);

        $action->execute($request->user(), $location, $employee);

        return back()->with('success', "{$employee->full_name} dikeluarkan dari {$location->name}.");
    }

    private function memberIds(Location $location)
    {
        return DB::table('location_employees')->where('location_id', $location->id)->select('employee_id');
    }

    private function like(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : '%'.addcslashes($text, '%_\\').'%';
    }
}
