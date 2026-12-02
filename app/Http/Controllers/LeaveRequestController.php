<?php

namespace App\Http\Controllers;

use App\Actions\LeaveRequests\CancelLeaveRequest;
use App\Actions\LeaveRequests\CreateLeaveRequest;
use App\Actions\LeaveRequests\DecideLeaveRequest;
use App\Enums\AccountStatus;
use App\Enums\LeaveRequestStatus;
use App\Http\Requests\CancelLeaveRequestRequest;
use App\Http\Requests\DecideLeaveRequestRequest;
use App\Http\Requests\StoreLeaveRequestRequest;
use App\Http\Resources\EmployeeOptionResource;
use App\Http\Resources\LeaveRequestResource;
use App\Http\Resources\LeaveTypeResource;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaveRequestController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', LeaveRequest::class);

        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $type = $request->query('type');

        $requests = LeaveRequest::query()
            ->with([
                'employee' => fn ($query) => $query->listing(), // tanpa kolom data wajah
                'leaveType:id,name,category,is_paid,counts_toward_quota',
                'attachment:id,mime_type',
                'requester:id,email',
                'decider:id,email',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($q) => $q
                    ->whereHas('employee', fn ($e) => $e->where(fn ($w) => $w->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
                    ->orWhereHas('leaveType', fn ($t) => $t->where('name', 'ilike', $like)));
            })
            ->when(in_array($status, array_column(LeaveRequestStatus::cases(), 'value'), true), fn ($query) => $query->where('status', $status))
            ->when(ctype_digit((string) $type), fn ($query) => $query->where('leave_type_id', (int) $type))
            ->orderByRaw("CASE WHEN status = 'menunggu' THEN 0 ELSE 1 END")
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $employees = Employee::listing()->where('status', AccountStatus::ACTIVE->value)->orderBy('full_name')->get();
        $types = LeaveType::query()->active()->orderBy('name')->get();

        return Inertia::render('leave-requests/index', [
            'leaveRequests' => LeaveRequestResource::collection($requests),
            'filters' => $request->only(['search', 'status', 'type']),
            'employeeOptions' => EmployeeOptionResource::collection($employees)->resolve(),
            'typeOptions' => LeaveTypeResource::collection($types)->resolve(),
            'pendingCount' => LeaveRequest::query()->where('status', LeaveRequestStatus::PENDING->value)->count(),
            'defaults' => [
                'today' => CompanyTime::today($request->user()->company->timezone),
                'max_span_days' => StoreLeaveRequestRequest::MAX_SPAN_DAYS,
                'max_attachment_mb' => StoreLeaveRequestRequest::MAX_ATTACHMENT_KB / 1024,
            ],
        ]);
    }

    public function store(StoreLeaveRequestRequest $request, CreateLeaveRequest $action): RedirectResponse
    {
        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employee = Employee::listing()->find((int) $request->validated('employee_id'));

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan tidak ditemukan.']);
        }

        $result = $action->execute(
            $request->user(),
            $employee,
            Arr::only($request->validated(), ['leave_type_id', 'start_date', 'end_date', 'reason']),
            $request->file('attachment'),
            $request->boolean('approve_now'),
        );

        $message = $result['approved']
            ? 'Izin berhasil dicatat dan disetujui.'
            : 'Pengajuan izin berhasil dicatat dan menunggu keputusan.';

        return back()->with('success', $message.$result['warning']);
    }

    public function decide(DecideLeaveRequestRequest $request, LeaveRequest $leaveRequest, DecideLeaveRequest $action): RedirectResponse
    {
        $decision = $request->validated('decision');
        $result = $action->execute($request->user(), $leaveRequest, $decision, $request->validated('note'));

        $message = $decision === DecideLeaveRequest::APPROVE ? 'Pengajuan izin disetujui.' : 'Pengajuan izin ditolak.';

        return back()->with('success', $message.$result['warning']);
    }

    public function cancel(CancelLeaveRequestRequest $request, LeaveRequest $leaveRequest, CancelLeaveRequest $action): RedirectResponse
    {
        $action->execute($request->user(), $leaveRequest, $request->validated('reason'));

        return back()->with('success', 'Pengajuan izin dibatalkan.');
    }
}
