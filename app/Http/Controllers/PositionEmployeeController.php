<?php

namespace App\Http\Controllers;

use App\Actions\Positions\AddPositionEmployees;
use App\Actions\Positions\RemovePositionEmployee;
use App\Enums\AccountStatus;
use App\Http\Requests\StorePositionEmployeesRequest;
use App\Http\Resources\EmployeeOptionResource;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class PositionEmployeeController extends Controller
{
    private const PER_PAGE = 10;
    private const CANDIDATE_LIMIT = 20;

    // Karyawan yang memegang jabatan ini (JSON, berhalaman, bisa dicari)
    public function index(Request $request, Position $position): AnonymousResourceCollection
    {
        Gate::authorize('view', $position);

        $members = Employee::listing() // tanpa kolom data wajah
            ->where('employees.position_id', $position->id)
            ->when($this->like($request->query('search')), fn ($query, $like) => $query
                ->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
            ->orderBy('full_name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return EmployeeOptionResource::collection($members);
    }

    // Calon: karyawan aktif yang belum punya jabatan (maksimal 20 hasil)
    public function candidates(Request $request, Position $position): JsonResponse
    {
        Gate::authorize('view', $position);

        $rows = Employee::listing()
            ->where('employees.status', AccountStatus::ACTIVE->value)
            ->whereNull('employees.position_id')
            ->when($this->like($request->query('q')), fn ($query, $like) => $query
                ->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
            ->orderBy('full_name')
            ->limit(self::CANDIDATE_LIMIT)
            ->get();

        return response()->json(['data' => EmployeeOptionResource::collection($rows)->resolve($request)]);
    }

    public function store(StorePositionEmployeesRequest $request, Position $position, AddPositionEmployees $action): RedirectResponse
    {
        $added = $action->execute($request->user(), $position, $request->validated('employee_ids'));

        return back()->with('success', $added === 0
            ? 'Karyawan terpilih sudah memegang jabatan ini.'
            : "{$added} karyawan ditempatkan pada jabatan {$position->name}.");
    }

    public function destroy(Request $request, Position $position, Employee $employee, RemovePositionEmployee $action): RedirectResponse
    {
        Gate::authorize('update', $position);

        $action->execute($request->user(), $position, $employee);

        return back()->with('success', "{$employee->full_name} dikeluarkan dari jabatan {$position->name}.");
    }

    private function like(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : '%'.addcslashes($text, '%_\\').'%';
    }
}
