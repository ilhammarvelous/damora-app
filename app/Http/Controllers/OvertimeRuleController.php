<?php

namespace App\Http\Controllers;

use App\Actions\OvertimeRules\CreateOvertimeRule;
use App\Actions\OvertimeRules\DeleteOvertimeRule;
use App\Enums\OvertimeRoundingMode;
use App\Http\Requests\StoreOvertimeRuleRequest;
use App\Http\Resources\OvertimeRuleResource;
use App\Models\OvertimeRule;
use App\Services\Payroll\PayrollLock;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OvertimeRuleController extends Controller
{
    public function index(Request $request, PayrollLock $lock): Response
    {
        Gate::authorize('viewAny', OvertimeRule::class);

        $company = $request->user()->company;
        $today = CompanyTime::today($company->timezone);

        $rules = OvertimeRule::query()->orderByDesc('effective_from')->get();
        $currentId = $rules->first(fn (OvertimeRule $rule) => $rule->effective_from->toDateString() <= $today)?->id;

        $rules->each(function (OvertimeRule $rule) use ($today, $currentId) {
            $phase = $rule->effective_from->toDateString() > $today ? 'akan_datang' : ($rule->id === $currentId ? 'berlaku' : 'lama');

            $rule->setAttribute('phase', $phase);
            // Hanya versi yang belum berlaku, dan hanya bila masih ada versi yang berlaku
            $rule->setAttribute('can_delete', $phase === 'akan_datang' && $currentId !== null);
        });

        return Inertia::render('overtime-rules/index', [
            'rules' => OvertimeRuleResource::collection($rules)->resolve(),
            'modes' => collect(OvertimeRoundingMode::cases())
                ->map(fn (OvertimeRoundingMode $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
            'defaults' => [
                'today' => $today,
                'last_final_end' => $lock->lastFinalEnd((int) $company->id),
                'max_interval_minutes' => StoreOvertimeRuleRequest::MAX_INTERVAL_MINUTES,
                'max_minimum_minutes' => StoreOvertimeRuleRequest::MAX_MINIMUM_MINUTES,
            ],
        ]);
    }

    public function store(StoreOvertimeRuleRequest $request, CreateOvertimeRule $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Aturan lembur baru disimpan.');
    }

    public function destroy(Request $request, OvertimeRule $overtimeRule, DeleteOvertimeRule $action): RedirectResponse
    {
        Gate::authorize('delete', $overtimeRule);

        $action->execute($request->user(), $overtimeRule);

        return back()->with('success', 'Versi aturan lembur dihapus.');
    }
}
