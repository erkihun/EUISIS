<?php

declare(strict_types=1);

namespace Modules\Pay\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pay\Application\Services\PayPresenter;
use Modules\Pay\Application\Services\ScaleGenerator;
use Modules\Pay\Application\Services\ScaleTableParser;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Domain\Models\PayScale;
use Modules\Pay\Domain\Models\PayScaleStep;

/**
 * The salary scale and its versions (ADR 0054, decision 3). A scale is
 * prepared as a draft with its steps, then put in force from a date; the one
 * before it retires the day before. Figures a pay line used are never edited.
 */
class ScaleController extends Controller
{
    public function __construct(private readonly PayPresenter $presenter, private readonly ScaleGenerator $generator, private readonly ScaleTableParser $parser, private readonly WriteAuditLogAction $audit) {}

    /** The versions of the scale, one per row. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage') || $user->can('pay.view_org'), 403);

        $scales = PayScale::query()->withCount('steps')->orderByDesc('effective_from')->orderByDesc('created_at')->get();
        $used = $this->usedScaleIds();

        return Inertia::render('modules/pay/Scales', [
            'payScales' => $scales->map(fn (PayScale $scale) => $this->presenter->scale($scale, figuresLocked: in_array($scale->id, $used, true)))->values()->all(),
            'can' => ['manage' => $user->can('pay.settings.manage')],
        ]);
    }

    /** The page of a new scale: its details only; the steps follow on the scale's own page. */
    public function create(Request $request): Response
    {
        abort_unless($request->user()->can('pay.settings.manage'), 403);

        return Inertia::render('modules/pay/ScaleCreate');
    }

    /** One scale's own page: its details and its steps as the published table. */
    public function show(Request $request, PayScale $payScale): Response
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage') || $user->can('pay.view_org'), 403);
        $payScale->load('steps')->loadCount('steps');

        return Inertia::render('modules/pay/ScaleShow', [
            'payScale' => $this->presenter->scale($payScale, withSteps: true, figuresLocked: in_array($payScale->id, $this->usedScaleIds(), true)),
            'can' => ['manage' => $user->can('pay.settings.manage')],
            // The grade labels of the registry, lowest first: the generator names the grades from them.
            'payGradeLabels' => ScaleGenerator::gradeLabels(),
        ]);
    }

    /** The scales some pay line has used: their figures are fixed. */
    private function usedScaleIds(): array
    {
        return EmployeePayRecord::query()->whereNotNull('pay_scale_id')->distinct()->pluck('pay_scale_id')->all();
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'legal_reference' => ['nullable', 'string', 'max:500'],
            'effective_from' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], __('pay::messages.fields'));

        $scale = PayScale::query()->create([...$data, 'status' => PayScale::STATUS_DRAFT, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
        $this->audit->execute(AuditEventType::PayScaleChanged, $user, $scale, null, null, [...$data, 'action' => 'created']);

        return redirect()->route('pay.scales.show', $scale)->with('success', __('pay::messages.flash.scale_saved'));
    }

    public function update(Request $request, PayScale $payScale): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage'), 403);
        if ($payScale->status === PayScale::STATUS_RETIRED) {
            throw ValidationException::withMessages(['name' => __('pay::messages.errors.scale_retired')]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'legal_reference' => ['nullable', 'string', 'max:500'],
            'effective_from' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_confirmed' => ['required', 'boolean'],
        ], [], __('pay::messages.fields'));
        // The date a scale in force started is history; only a draft moves.
        if ($payScale->status !== PayScale::STATUS_DRAFT) {
            unset($data['effective_from']);
        }

        $before = $payScale->only(['name', 'legal_reference', 'effective_from', 'notes', 'is_confirmed']);
        $payScale->fill([...$data, 'updated_by' => $user->getKey()])->save();
        $this->audit->execute(AuditEventType::PayScaleChanged, $user, $payScale, null, $before, [...$data, 'action' => 'updated']);

        return redirect()->route('pay.scales.show', $payScale)->with('success', __('pay::messages.flash.scale_saved'));
    }

    /** Replaces every step of a scale whose figures no pay line has used yet. */
    /**
     * The steps a formula gives, as rows for the editor; nothing is stored.
     * The grades are named from the registry, lowest first.
     */
    public function generate(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('pay.settings.manage'), 403);
        $formula = $request->validate(ScaleGenerator::rules(), [], __('pay::messages.fields'));
        $steps = $this->generator->generate($formula, ScaleGenerator::gradeLabels());

        return response()->json(['steps' => $steps, 'formula' => ScaleGenerator::normalize($formula)]);
    }

    /** A pasted scale table as rows for the editor; nothing is stored. */
    public function parseTable(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('pay.settings.manage'), 403);
        $data = $request->validate([
            'table' => ['required', 'string', 'max:200000'],
            'first_step_no' => ['required', 'integer', 'in:0,1'],
        ], [], __('pay::messages.fields'));

        return response()->json($this->parser->parse($data['table'], (int) $data['first_step_no'], ScaleGenerator::gradeLabels()));
    }

    public function saveSteps(Request $request, PayScale $payScale): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage'), 403);
        if ($payScale->status === PayScale::STATUS_RETIRED) {
            throw ValidationException::withMessages(['steps' => __('pay::messages.errors.scale_retired')]);
        }
        if (EmployeePayRecord::query()->where('pay_scale_id', $payScale->id)->exists()) {
            throw ValidationException::withMessages(['steps' => __('pay::messages.errors.scale_locked')]);
        }
        $data = $request->validate([
            'steps' => ['present', 'array', 'max:2000'],
            'steps.*.grade' => ['required', 'string', 'max:60'],
            'steps.*.step_no' => ['required', 'integer', 'min:0', 'max:99'],
            'steps.*.basic_salary' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'formula' => ['nullable', 'array'],
            ...collect(ScaleGenerator::rules())->mapWithKeys(fn (array $rules, string $key) => ['formula.'.$key => array_map(fn (string $r) => $r === 'required' ? 'required_with:formula' : $r, $rules)])->all(),
        ], [], __('pay::messages.fields'));
        $formula = isset($data['formula']) && $data['formula'] !== [] ? ScaleGenerator::normalize($data['formula']) : null;

        $seen = [];
        foreach ($data['steps'] as $step) {
            $key = trim((string) $step['grade']).'|'.(int) $step['step_no'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['steps' => __('pay::messages.errors.duplicate_step', ['grade' => $step['grade'], 'step' => $step['step_no']])]);
            }
            $seen[$key] = true;
        }

        DB::transaction(function () use ($payScale, $data, $formula, $user): void {
            PayScaleStep::query()->where('pay_scale_id', $payScale->id)->delete();
            foreach ($data['steps'] as $step) {
                PayScaleStep::query()->create([
                    'pay_scale_id' => $payScale->id, 'grade' => trim((string) $step['grade']), 'step_no' => (int) $step['step_no'],
                    'basic_salary' => round((float) $step['basic_salary'], 2),
                ]);
            }
            $payScale->forceFill(['formula' => $formula, 'updated_by' => $user->getKey()])->save();
        });
        $this->audit->execute(AuditEventType::PayScaleChanged, $user, $payScale, null, null, ['action' => 'steps_saved', 'steps' => count($data['steps']), 'formula' => $formula]);

        return redirect()->route('pay.scales.show', $payScale)->with('success', __('pay::messages.flash.steps_saved'));
    }

    /** A draft with steps goes in force; the scale in force before it retires the day before. */
    public function activate(Request $request, PayScale $payScale): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage'), 403);
        if ($payScale->status === PayScale::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['status' => __('pay::messages.errors.scale_already_active')]);
        }
        if ($payScale->status === PayScale::STATUS_RETIRED) {
            throw ValidationException::withMessages(['status' => __('pay::messages.errors.scale_retired')]);
        }
        if (! $payScale->steps()->exists()) {
            throw ValidationException::withMessages(['status' => __('pay::messages.errors.scale_no_steps')]);
        }

        DB::transaction(function () use ($payScale, $user): void {
            $from = $payScale->effective_from->toDateString();
            PayScale::query()->active()->whereKeyNot($payScale->id)->get()->each(function (PayScale $other) use ($from): void {
                $end = Carbon::parse($from)->subDay()->toDateString();
                // A scale that started on or after the new one has no day left: it ends the day before its own start.
                $other->forceFill(['status' => PayScale::STATUS_RETIRED, 'effective_to' => min($end, $other->effective_to?->toDateString() ?? $end)])->save();
            });
            $payScale->forceFill(['status' => PayScale::STATUS_ACTIVE, 'effective_to' => null, 'updated_by' => $user->getKey()])->save();
        });
        $this->audit->execute(AuditEventType::PayScaleChanged, $user, $payScale, null, ['status' => PayScale::STATUS_DRAFT], ['status' => PayScale::STATUS_ACTIVE, 'action' => 'activated']);

        return redirect()->route('pay.scales.show', $payScale)->with('success', __('pay::messages.flash.scale_activated'));
    }
}
