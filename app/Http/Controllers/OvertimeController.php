<?php

namespace App\Http\Controllers;

use App\Actions\Overtime\CreateOvertimeRecord;
use App\Actions\Overtime\DecideOvertimeRecord;
use App\Actions\Overtime\DeleteOvertimeRecord;
use App\Http\Requests\DecideOvertimeRecordRequest;
use App\Http\Requests\StoreOvertimeRecordRequest;
use App\Http\Resources\OvertimeRecordResource;
use App\Models\Division;
use App\Models\Employee;
use App\Models\Location;
use App\Models\OvertimeRecord;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OvertimeController extends Controller
{
    private const TABS = ['menunggu', 'disetujui', 'ditolak', 'semua'];
    private const MAX_PERIOD_DAYS = 366;
    private const EMPLOYEE_OPTION_LIMIT = 500;

    /**
     * Query: tab (menunggu|disetujui|ditolak|semua), from dan to (Y-m-d, bawaan bulan berjalan),
     * division_id, location_id, search, page. Rentang tanggal dihitung menurut hari lokal perusahaan.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', OvertimeRecord::class);

        $company = $request->user()->company;
        $timezone = $company->timezone;
        $today = CarbonImmutable::parse(CompanyTime::today($timezone));
        [$from, $to] = $this->period($request, $today);

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'menunggu';
        $search = trim((string) $request->query('search', ''));
        $divisionId = $this->idOf($request->query('division_id'));
        $locationId = $this->idOf($request->query('location_id'));

        $lower = CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone)->utc();
        $upper = CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone)->addDay()->utc();

        $filtered = fn () => OvertimeRecord::query()
            ->where('starts_at', '>=', $lower)
            ->where('starts_at', '<', $upper)
            ->when($divisionId, fn ($query) => $query->whereIn('employee_id', DB::table('employees')->where('division_id', $divisionId)->select('id')))
            ->when($locationId, fn ($query) => $query->whereIn('employee_id', DB::table('location_employees')->where('location_id', $locationId)->select('employee_id')))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($q) => $q
                    ->where('reason', 'ilike', $like)
                    ->orWhereIn('employee_id', DB::table('employees')
                        ->where(fn ($e) => $e->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like))
                        ->select('id')));
            });

        // Jumlah per tab mengikuti filter lain, bukan hanya tab yang terbuka
        $stats = $filtered()->toBase()
            ->selectRaw('status, count(*) as total, coalesce(sum(duration_minutes), 0) as minutes')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
        $count = fn (string $status) => (int) ($stats->get($status)?->total ?? 0);

        $records = $filtered()
            ->with(['employee:id,full_name,employee_code,photo_file_id', 'attachment:id,mime_type', 'requester:id,email', 'decider:id,email'])
            ->when($tab !== 'semua', fn ($query) => $query->where('status', $tab))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('overtime/index', [
            'records' => OvertimeRecordResource::collection($records),
            'filters' => [
                'tab' => $tab,
                'from' => $from,
                'to' => $to,
                'division_id' => $divisionId === null ? '' : (string) $divisionId,
                'location_id' => $locationId === null ? '' : (string) $locationId,
                'search' => $search,
            ],
            'counts' => [
                'menunggu' => $count('menunggu'),
                'disetujui' => $count('disetujui'),
                'ditolak' => $count('ditolak'),
                'semua' => $count('menunggu') + $count('disetujui') + $count('ditolak'),
            ],
            'approvedMinutes' => (int) ($stats->get('disetujui')?->minutes ?? 0),
            'options' => [
                'divisions' => Division::query()->orderBy('name')->get(['id', 'name']),
                'locations' => Location::query()->orderBy('name')->get(['id', 'name']),
                'employees' => Employee::listing()->active()->orderBy('full_name')->limit(self::EMPLOYEE_OPTION_LIMIT)->get()
                    ->map(fn (Employee $e) => ['id' => $e->id, 'full_name' => $e->full_name, 'employee_code' => $e->employee_code])->values(),
            ],
            'defaults' => [
                'today' => $today->toDateString(),
                'max_minutes' => OvertimeRecord::MAX_MINUTES,
                'attachment_max_kb' => StoreOvertimeRecordRequest::MAX_ATTACHMENT_KB,
            ],
        ]);
    }

    public function store(StoreOvertimeRecordRequest $request, CreateOvertimeRecord $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated(), $request->file('attachment'));

        return back()->with('success', 'Pengajuan lembur berhasil ditambahkan dan menunggu persetujuan.');
    }

    public function approve(DecideOvertimeRecordRequest $request, OvertimeRecord $overtimeRecord, DecideOvertimeRecord $action): RedirectResponse
    {
        $action->approve($request->user(), $overtimeRecord, $request->validated('decision_note'));

        return back()->with('success', 'Pengajuan lembur disetujui.');
    }

    public function reject(DecideOvertimeRecordRequest $request, OvertimeRecord $overtimeRecord, DecideOvertimeRecord $action): RedirectResponse
    {
        $action->reject($request->user(), $overtimeRecord, (string) $request->validated('decision_note'));

        return back()->with('success', 'Pengajuan lembur ditolak.');
    }

    public function destroy(Request $request, OvertimeRecord $overtimeRecord, DeleteOvertimeRecord $action): RedirectResponse
    {
        Gate::authorize('delete', $overtimeRecord);

        $action->execute($request->user(), $overtimeRecord);

        return back()->with('success', 'Pengajuan lembur dihapus.');
    }

    /** @return array{0: string, 1: string} rentang Y-m-d; tidak valid atau terlalu panjang kembali ke bulan berjalan */
    private function period(Request $request, CarbonImmutable $today): array
    {
        $valid = function (mixed $value): ?CarbonImmutable {
            if (! is_string($value)) {
                return null;
            }

            try {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
            } catch (Throwable) {
                return null;
            }

            return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value && $date->year >= 2000 && $date->year <= 2099 ? $date : null;
        };

        $from = $valid($request->query('from'));
        $to = $valid($request->query('to'));

        if ($from === null || $to === null || $to < $from || $from->diffInDays($to) > self::MAX_PERIOD_DAYS) {
            return [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()];
        }

        return [$from->toDateString(), $to->toDateString()];
    }

    private function idOf(mixed $value): ?int
    {
        return is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0 ? (int) $value : null;
    }
}
