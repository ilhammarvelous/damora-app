<?php

namespace App\Http\Controllers;

use App\Actions\DeductionRules\CreateDeductionRule;
use App\Actions\DeductionRules\DeleteDeductionRule;
use App\Enums\DeductionAmountType;
use App\Enums\DeductionRuleType;
use App\Http\Requests\StoreDeductionRuleRequest;
use App\Http\Resources\DeductionRuleResource;
use App\Models\DeductionRule;
use App\Services\Payroll\PayrollLock;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DeductionRuleController extends Controller
{
    public function index(Request $request, PayrollLock $lock): Response
    {
        Gate::authorize('viewAny', DeductionRule::class);

        $company = $request->user()->company;
        $today = CompanyTime::today($company->timezone);

        $rules = DeductionRule::query()->orderBy('rule_type')->orderByDesc('effective_from')->get();

        // Versi yang berlaku ditentukan per jenis aturan
        $rules->groupBy(fn (DeductionRule $rule) => $rule->rule_type->value)->each(function ($group) use ($today) {
            $currentId = $group->first(fn (DeductionRule $rule) => $rule->effective_from->toDateString() <= $today)?->id;

            $group->each(function (DeductionRule $rule) use ($today, $currentId) {
                $phase = $rule->effective_from->toDateString() > $today ? 'akan_datang' : ($rule->id === $currentId ? 'berlaku' : 'lama');

                $rule->setAttribute('phase', $phase);
                $rule->setAttribute('can_delete', $phase === 'akan_datang');
            });
        });

        return Inertia::render('deduction-rules/index', [
            'rules' => DeductionRuleResource::collection($rules)->resolve(),
            'types' => collect(DeductionRuleType::cases())
                ->map(fn (DeductionRuleType $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
            'amountTypes' => collect(DeductionAmountType::cases())
                ->map(fn (DeductionAmountType $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
            'defaults' => [
                'today' => $today,
                'last_final_end' => $lock->lastFinalEnd((int) $company->id),
                'max_fixed_amount' => StoreDeductionRuleRequest::MAX_FIXED_AMOUNT,
                'max_interval_minutes' => StoreDeductionRuleRequest::MAX_INTERVAL_MINUTES,
                'max_tolerance_minutes' => StoreDeductionRuleRequest::MAX_TOLERANCE_MINUTES,
            ],
        ]);
    }

    public function store(StoreDeductionRuleRequest $request, CreateDeductionRule $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Aturan potongan baru disimpan.');
    }

    public function destroy(Request $request, DeductionRule $deductionRule, DeleteDeductionRule $action): RedirectResponse
    {
        Gate::authorize('delete', $deductionRule);

        $action->execute($request->user(), $deductionRule);

        return back()->with('success', 'Versi aturan potongan dihapus.');
    }
}
