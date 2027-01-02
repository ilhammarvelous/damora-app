<?php

namespace App\Http\Controllers;

use App\Actions\LeaveTypes\CreateLeaveType;
use App\Actions\LeaveTypes\DeleteLeaveType;
use App\Actions\LeaveTypes\UpdateLeaveSettings;
use App\Actions\LeaveTypes\UpdateLeaveType;
use App\Http\Requests\LeaveTypeRequest;
use App\Http\Requests\UpdateLeaveSettingsRequest;
use App\Http\Resources\LeaveTypeResource;
use App\Models\LeaveType;
use App\Services\Leave\LeaveBalance;
use App\Support\TableSort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeaveTypeController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /** Query: search, sort (name|days), dir, per_page, page. */
    public function index(Request $request, LeaveBalance $balance): Response
    {
        Gate::authorize('viewAny', LeaveType::class);

        $companyId = (int) $request->user()->company_id;
        $search = trim((string) $request->query('search', ''));
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->query('per_page') : 10;

        $columns = ['name' => 'leave_types.name', 'days' => 'leave_types.days'];
        [$sort, $dir] = TableSort::resolve($request, $columns, 'name', 'asc');

        $types = TableSort::apply(
            LeaveType::query()->withCount('leaveRequests')
                ->when($search !== '', fn ($query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')),
            $columns, $sort, $dir, 'leave_types.id',
        )->paginate($perPage)->withQueryString();

        return Inertia::render('leave-types/index', [
            'types' => LeaveTypeResource::collection($types),
            'filters' => ['search' => $search, 'sort' => $sort, 'dir' => $dir, 'per_page' => $perPage],
            'settings' => ['annual_leave_days' => $balance->defaultEntitlement($companyId), 'monthly_izin_quota_days' => $balance->izinQuota($companyId)],
        ]);
    }

    public function store(LeaveTypeRequest $request, CreateLeaveType $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Jenis cuti berhasil ditambahkan.');
    }

    public function update(LeaveTypeRequest $request, LeaveType $leaveType, UpdateLeaveType $action): RedirectResponse
    {
        $action->execute($request->user(), $leaveType, $request->validated());

        return back()->with('success', 'Jenis cuti berhasil diperbarui.');
    }

    public function destroy(Request $request, LeaveType $leaveType, DeleteLeaveType $action): RedirectResponse
    {
        Gate::authorize('delete', $leaveType);

        $action->execute($request->user(), $leaveType);

        return back()->with('success', 'Jenis cuti berhasil dihapus.');
    }

    public function settings(UpdateLeaveSettingsRequest $request, UpdateLeaveSettings $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Pengaturan izin dan cuti berhasil disimpan.');
    }
}
