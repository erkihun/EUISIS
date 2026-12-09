<?php

declare(strict_types=1);

namespace Modules\Performance\Http\Controllers;

use App\Enums\AuditEventType;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Application\Services\EpmsAccess;
use Modules\Performance\Application\Services\EpmsAudit;
use Modules\Performance\Domain\Models\AnnualPlanSource;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\StrategicPlan;
use Modules\Performance\Http\Controllers\Concerns\ResolvesInstitutionContext;

/**
 * Long-term and medium-term development plans, and which medium-term plan a
 * year's plan comes from (Directive 177/2017, Articles 8(8) and 11).
 */
class StrategicPlanController extends PerformanceController
{
    use ResolvesInstitutionContext;

    public function __construct(
        private readonly EpmsAccess $access,
        private readonly EpmsAudit $audit,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        // Without an institution in context the page is an empty shell; it still belongs to these roles only.
        abort_unless($user->can('strategic_goals.view'), 403);
        $context = $this->institutionContext($request, $user);
        $organizationId = $context['organization_id'];
        $plans = collect();
        $source = null;
        if ($organizationId !== '') {
            abort_unless($this->access->inScope($user, 'strategic_goals.view', $organizationId), 403);
            $plans = StrategicPlan::query()->where('organization_id', $organizationId)->with('parent:id,title')->withCount(['children', 'annualSources'])
                ->orderBy('plan_type')->orderBy('start_date')->get();
            if ($context['cycle'] !== null) {
                $source = AnnualPlanSource::query()->where('cycle_id', $context['cycle_id'])->where('organization_id', $organizationId)->value('strategic_plan_id');
            }
        }

        return Inertia::render('Performance/StrategicPlans/Index', [
            ...$this->contextProps($context),
            'plans' => $plans->map(fn (StrategicPlan $plan): array => [
                ...$this->row($plan),
                'parent_title' => $plan->parent?->title,
                'in_use' => $plan->children_count > 0 || $plan->annual_sources_count > 0,
            ])->values()->all(),
            'source_plan_id' => $source,
            'can' => [
                'create' => $organizationId !== '' && $this->access->inScope($user, 'strategic_goals.create', $organizationId),
                'update' => $organizationId !== '' && $this->access->inScope($user, 'strategic_goals.update', $organizationId),
                'delete' => $organizationId !== '' && $this->access->inScope($user, 'strategic_goals.delete_draft', $organizationId),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->ensureEnabled();
        $organizationId = $request->string('organization_id')->toString();
        abort_unless($this->access->inScope($request->user(), 'strategic_goals.create', $organizationId), 403);
        $type = $request->string('type')->toString() === StrategicPlan::MEDIUM_TERM ? StrategicPlan::MEDIUM_TERM : StrategicPlan::LONG_TERM;

        return $this->form(null, $organizationId, $type);
    }

    public function edit(Request $request, StrategicPlan $strategicPlan): Response
    {
        $this->ensureEnabled();
        abort_unless($this->access->inScope($request->user(), 'strategic_goals.update', $strategicPlan->organization_id), 403);

        return $this->form($strategicPlan, $strategicPlan->organization_id, $strategicPlan->plan_type);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $this->validated($request, null);
        abort_unless($this->access->inScope($request->user(), 'strategic_goals.create', $data['organization_id']), 403);
        $plan = StrategicPlan::query()->create([...$data, 'created_by' => $request->user()->getKey()]);
        $this->audit->record(AuditEventType::PerformanceStrategicPlanChanged, $request->user(), $plan, $plan->only(['plan_type', 'title', 'start_date', 'end_date']));

        return $this->toList($plan->organization_id);
    }

    public function update(Request $request, StrategicPlan $strategicPlan): RedirectResponse
    {
        $this->ensureEnabled();
        abort_unless($this->access->inScope($request->user(), 'strategic_goals.update', $strategicPlan->organization_id), 403);
        $data = $this->validated($request, $strategicPlan);
        $old = $strategicPlan->only(['title', 'start_date', 'end_date', 'parent_plan_id']);
        $strategicPlan->update(collect($data)->except(['organization_id', 'plan_type'])->all());
        $this->audit->record(AuditEventType::PerformanceStrategicPlanChanged, $request->user(), $strategicPlan, $strategicPlan->only(['title', 'start_date', 'end_date', 'parent_plan_id']), $old);

        return $this->toList($strategicPlan->organization_id);
    }

    public function destroy(Request $request, StrategicPlan $strategicPlan): RedirectResponse
    {
        $this->ensureEnabled();
        abort_unless($this->access->inScope($request->user(), 'strategic_goals.delete_draft', $strategicPlan->organization_id), 403);
        if ($strategicPlan->children()->exists() || $strategicPlan->annualSources()->exists()) {
            throw ValidationException::withMessages(['plan' => __('performance.directive.plan_in_use')]);
        }
        $old = $strategicPlan->only(['plan_type', 'title', 'start_date', 'end_date']);
        $strategicPlan->delete();
        $this->audit->record(AuditEventType::PerformanceStrategicPlanChanged, $request->user(), $strategicPlan, ['deleted' => true], $old);

        return $this->saved();
    }

    /** Records the medium-term plan this cycle's plan of the institution comes from; an empty choice clears it. */
    public function link(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'cycle_id' => ['required', 'uuid'],
            'organization_id' => ['required', 'uuid'],
            'strategic_plan_id' => ['nullable', 'uuid'],
        ]);
        abort_unless($this->access->inScope($request->user(), 'strategic_goals.update', $data['organization_id']), 403);
        $cycle = PerformanceCycle::query()->findOrFail($data['cycle_id']);
        $key = ['cycle_id' => $cycle->getKey(), 'organization_id' => $data['organization_id']];

        if (($data['strategic_plan_id'] ?? null) === null) {
            AnnualPlanSource::query()->where($key)->delete();

            return $this->saved();
        }
        $plan = StrategicPlan::query()->where('organization_id', $data['organization_id'])->where('plan_type', StrategicPlan::MEDIUM_TERM)->findOrFail($data['strategic_plan_id']);
        if (Carbon::parse($cycle->start_date)->lt($plan->start_date) || Carbon::parse($cycle->end_date)->gt($plan->end_date)) {
            throw ValidationException::withMessages(['strategic_plan_id' => __('performance.directive.plan_outside_period')]);
        }
        $source = AnnualPlanSource::query()->updateOrCreate($key, ['strategic_plan_id' => $plan->getKey()]);
        $this->audit->record(AuditEventType::PerformanceStrategicPlanChanged, $request->user(), $source, ['cycle_id' => $cycle->getKey(), 'strategic_plan_id' => $plan->getKey()]);

        return $this->saved();
    }

    private function form(?StrategicPlan $plan, string $organizationId, string $type): Response
    {
        return Inertia::render('Performance/StrategicPlans/Form', [
            'plan' => $plan === null ? null : [...$this->row($plan), 'description' => $plan->description],
            'plan_type' => $type,
            'organization' => Organization::query()->findOrFail($organizationId, ['id', 'name_en', 'name_am'])->toArray(),
            'parents' => $type === StrategicPlan::MEDIUM_TERM
                ? StrategicPlan::query()->where('organization_id', $organizationId)->where('plan_type', StrategicPlan::LONG_TERM)->orderBy('start_date')
                    ->get()->map(fn (StrategicPlan $parent): array => $this->row($parent))->all()
                : [],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StrategicPlan $plan): array
    {
        $data = $request->validate([
            'organization_id' => [$plan === null ? 'required' : 'nullable', 'uuid'],
            'plan_type' => [$plan === null ? 'required' : 'nullable', Rule::in([StrategicPlan::LONG_TERM, StrategicPlan::MEDIUM_TERM])],
            'parent_plan_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:10000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'approved_on' => ['nullable', 'date'],
            'approval_reference' => ['nullable', 'string', 'max:255'],
        ]);
        $data['organization_id'] = $plan?->organization_id ?? $data['organization_id'];
        $data['plan_type'] = $plan?->plan_type ?? $data['plan_type'];

        if ($data['plan_type'] === StrategicPlan::LONG_TERM) {
            $data['parent_plan_id'] = null;
        } elseif (($data['parent_plan_id'] ?? null) !== null) {
            // Article 11: a medium-term plan lies inside the long-term plan it comes from.
            $parent = StrategicPlan::query()->where('organization_id', $data['organization_id'])->where('plan_type', StrategicPlan::LONG_TERM)->find($data['parent_plan_id']);
            if ($parent === null || Carbon::parse($data['start_date'])->lt($parent->start_date) || Carbon::parse($data['end_date'])->gt($parent->end_date)) {
                throw ValidationException::withMessages(['parent_plan_id' => __('performance.directive.plan_outside_parent')]);
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function row(StrategicPlan $plan): array
    {
        return [
            ...$plan->only(['id', 'organization_id', 'plan_type', 'parent_plan_id', 'title', 'approval_reference']),
            'start_date' => $plan->start_date?->toDateString(),
            'end_date' => $plan->end_date?->toDateString(),
            'approved_on' => $plan->approved_on?->toDateString(),
        ];
    }

    private function toList(string $organizationId): RedirectResponse
    {
        return to_route('performance.strategic-plans.index', ['organization_id' => $organizationId])->with('flash', ['message' => __('performance.saved'), 'type' => 'success']);
    }
}
