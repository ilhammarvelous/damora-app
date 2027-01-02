<?php

namespace App\Http\Controllers;

use App\Actions\LeaveRequests\CancelLeaveRequest;
use App\Actions\LeaveRequests\CreateLeaveRequest;
use App\Actions\LeaveRequests\DecideLeaveRequest;
use App\Actions\LeaveRequests\DeleteLeaveRequest;
use App\Actions\LeaveRequests\UpdateLeaveRequest;
use App\Enums\LeaveKind;
use App\Http\Requests\DecideLeaveRequestRequest;
use App\Http\Requests\LeaveRequestInput;
use App\Http\Requests\StoreLeaveRequestRequest;
use App\Http\Requests\UpdateLeaveRequestRequest;
use App\Http\Resources\LeaveRequestResource;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Leave\LeaveBalance;
use App\Support\CompanyTime;
use App\Support\TableSort;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeaveRequestController extends Controller
{
    // Tab Ditolak juga memuat pengajuan yang dibatalkan
    private const TABS = ['menunggu' => ['menunggu'], 'disetujui' => ['disetujui'], 'ditolak' => ['ditolak', 'dibatalkan']];
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];
    private const EMPLOYEE_OPTION_LIMIT = 500;

    /**
     * Query: tab (menunggu|disetujui|ditolak), search, sort, dir, per_page, page.
     * sort: created_at, employee, kind, label, start_date (bawaan), end_date, status.
     */
    public function index(Request $request, LeaveBalance $balance): Response
    {
        Gate::authorize('viewAny', LeaveRequest::class);

        $company = $request->user()->company;
        $tab = is_string($request->query('tab')) && array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'menunggu';
        $search = trim((string) $request->query('search', ''));
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->query('per_page') : 10;

        $columns = [
            'created_at' => 'leave_requests.created_at',
            'employee' => fn ($query, string $dir) => $query->orderBy(DB::table('employees')->select('full_name')->whereColumn('employees.id', 'leave_requests.employee_id'), $dir),
            'kind' => 'leave_requests.kind',
            'label' => 'leave_requests.absence_label',
            'start_date' => 'leave_requests.start_date',
            'end_date' => 'leave_requests.end_date',
            'status' => 'leave_requests.status',
        ];
        [$sort, $dir] = TableSort::resolve($request, $columns, 'start_date', 'desc');

        $base = fn () => LeaveRequest::query()->when($search !== '', function ($query) use ($search) {
            $like = '%'.addcslashes($search, '%_\\').'%';

            $query->where(fn ($q) => $q
                ->where('absence_label', 'ilike', $like)
                ->orWhereIn('employee_id', DB::table('employees')->where(fn ($e) => $e->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like))->select('id')));
        });

        $stats = $base()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (string ...$statuses) => (int) collect($statuses)->sum(fn (string $status) => (int) ($stats[$status] ?? 0));

        $records = TableSort::apply(
            $base()
                ->with(['employee:id,full_name,employee_code,photo_file_id', 'leaveType:id,name,days', 'attachment:id,mime_type', 'requester:id,email', 'decider:id,email'])
                ->whereIn('status', self::TABS[$tab]),
            $columns, $sort, $dir, 'leave_requests.id',
        )->paginate($perPage)->withQueryString();

        return Inertia::render('leave-requests/index', [
            'records' => LeaveRequestResource::collection($records),
            'filters' => ['tab' => $tab, 'search' => $search, 'sort' => $sort, 'dir' => $dir, 'per_page' => $perPage],
            'counts' => ['menunggu' => $count('menunggu'), 'disetujui' => $count('disetujui'), 'ditolak' => $count('ditolak', 'dibatalkan')],
            'options' => [
                'employees' => Employee::listing()->active()->orderBy('full_name')->limit(self::EMPLOYEE_OPTION_LIMIT)->get()
                    ->map(fn (Employee $e) => ['id' => $e->id, 'full_name' => $e->full_name, 'employee_code' => $e->employee_code])->values(),
                'leave_types' => LeaveType::query()->orderBy('name')->get(['id', 'name', 'days']),
            ],
            'defaults' => [
                'today' => CompanyTime::today($company->timezone),
                'annual_leave_days' => $balance->defaultEntitlement((int) $company->id),
                'attachment_max_kb' => LeaveRequestInput::MAX_ATTACHMENT_KB,
            ],
        ]);
    }

    // Detail beserta Riwayat Persetujuan
    public function show(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        Gate::authorize('view', $leaveRequest);

        $timezone = $request->user()->company->timezone;
        $leaveRequest->load(['employee:id,full_name,employee_code,photo_file_id', 'leaveType:id,name,days', 'attachment:id,mime_type', 'requester:id,email', 'decider:id,email']);

        $events = DB::table('leave_request_events as e')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('employees as emp', 'emp.user_id', '=', 'u.id')
            ->where('e.leave_request_id', $leaveRequest->id)
            ->orderBy('e.created_at')->orderBy('e.id')
            ->get(['e.action', 'e.note', 'e.created_at', 'u.email', 'emp.full_name'])
            ->map(function ($row) use ($timezone) {
                $action = \App\Enums\LeaveEventAction::from($row->action);

                return [
                    'at' => CarbonImmutable::parse($row->created_at)->setTimezone($timezone)->format('Y-m-d H:i:s'),
                    'by' => $row->full_name ?? $row->email,
                    'action' => $action->value,
                    'action_label' => $action->label(),
                    'note' => $row->note,
                ];
            })->values();

        return response()->json([
            'leave' => (new LeaveRequestResource($leaveRequest))->resolve($request),
            'events' => $events,
        ]);
    }

    public function store(StoreLeaveRequestRequest $request, CreateLeaveRequest $action): RedirectResponse
    {
        $kind = LeaveKind::from((string) $request->validated('kind'));
        $result = $action->execute($request->user(), $kind, $request->validated(), $request->file('attachment'));

        return back()->with('success', $this->message('Pengajuan '.strtolower($kind->label()).' berhasil dibuat dan menunggu persetujuan.', $result['warning']));
    }

    public function update(UpdateLeaveRequestRequest $request, LeaveRequest $leaveRequest, UpdateLeaveRequest $action): RedirectResponse
    {
        $result = $action->execute($request->user(), $leaveRequest, $request->validated(), $request->file('attachment'), $request->boolean('remove_attachment'));

        return back()->with('success', $this->message('Pengajuan berhasil diperbarui.', $result['warning']));
    }

    public function approve(DecideLeaveRequestRequest $request, LeaveRequest $leaveRequest, DecideLeaveRequest $action): RedirectResponse
    {
        $warning = $action->approve($request->user(), $leaveRequest, $request->validated('decision_note'));

        return back()->with('success', $this->message('Pengajuan disetujui dan hari izin tercatat di kehadiran.', $warning));
    }

    public function reject(DecideLeaveRequestRequest $request, LeaveRequest $leaveRequest, DecideLeaveRequest $action): RedirectResponse
    {
        $action->reject($request->user(), $leaveRequest, (string) $request->validated('decision_note'));

        return back()->with('success', 'Pengajuan ditolak.');
    }

    public function cancel(DecideLeaveRequestRequest $request, LeaveRequest $leaveRequest, CancelLeaveRequest $action): RedirectResponse
    {
        $action->execute($request->user(), $leaveRequest, (string) $request->validated('decision_note'));

        return back()->with('success', 'Pengajuan dibatalkan dan hari izin dihapus dari kehadiran.');
    }

    public function destroy(Request $request, LeaveRequest $leaveRequest, DeleteLeaveRequest $action): RedirectResponse
    {
        Gate::authorize('delete', $leaveRequest);

        $action->execute($request->user(), $leaveRequest);

        return back()->with('success', 'Pengajuan dihapus.');
    }

    private function message(string $text, string $warning): string
    {
        return $warning === '' ? $text : $text.' Perhatian: '.$warning;
    }
}
