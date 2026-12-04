<?php

declare(strict_types=1);

namespace Modules\Pay\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pay\Application\Services\PayPresenter;
use Modules\Pay\Application\Services\PaySettings;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\PayAllowanceType;

/**
 * The module's policy data (ADR 0054, decisions 5 and 6): the pension and
 * tax rates, and the allowance types with their switches. The salary scale
 * has its own page.
 */
class SettingsController extends Controller
{
    public function __construct(private readonly PayPresenter $presenter, private readonly WriteAuditLogAction $audit) {}

    public function index(Request $request, PaySettings $settings): Response
    {
        abort_unless($request->user()->can('pay.settings.manage'), 403);
        $used = EmployeeAllowance::query()->distinct()->pluck('allowance_type_id')->all();

        return Inertia::render('modules/pay/Settings', [
            'payTypes' => PayAllowanceType::query()->orderBy('sort_order')->get()->map(fn (PayAllowanceType $type): array => [
                ...$this->presenter->type($type),
                // How a type is calculated is fixed once an employee has it.
                'in_use' => in_array($type->id, $used, true),
            ])->all(),
            'payRates' => $settings->all(),
            'payRatesSet' => $settings->ratesSet(),
        ]);
    }

    public function updateRates(Request $request, PaySettings $settings): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage'), 403);
        $data = $request->validate([
            'pension_employee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pension_employer_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_brackets' => ['present', 'array', 'max:20'],
            'tax_brackets.*.from' => ['required', 'numeric', 'min:0'],
            'tax_brackets.*.to' => ['nullable', 'numeric', 'min:0'],
            'tax_brackets.*.rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_brackets.*.deduction' => ['nullable', 'numeric', 'min:0'],
        ], [], __('pay::messages.fields'));

        $change = $settings->update($data, (int) $user->getKey());
        $this->audit->execute(AuditEventType::PaySettingsChanged, $user, null, null, $change['before'], [...$change['after'], 'action' => 'rates']);

        return back()->with('success', __('pay::messages.flash.settings_saved'));
    }

    public function storeType(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage'), 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('pay_allowance_types', 'code')],
            ...$this->typeRules(),
            'calc_method' => ['required', Rule::in([PayAllowanceType::CALC_FIXED, PayAllowanceType::CALC_PERCENT])],
        ], [], __('pay::messages.fields'));

        $type = new PayAllowanceType;
        $type->fill($data)->forceFill(['is_system' => false])->save();
        $this->audit->execute(AuditEventType::PaySettingsChanged, $user, $type, null, null, [...$data, 'action' => 'type_created']);

        return back()->with('success', __('pay::messages.flash.type_saved'));
    }

    public function updateType(Request $request, PayAllowanceType $payAllowanceType): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('pay.settings.manage'), 403);
        $inUse = EmployeeAllowance::query()->where('allowance_type_id', $payAllowanceType->id)->exists();
        $data = $request->validate([
            ...$this->typeRules(),
            'calc_method' => ['required', Rule::in([PayAllowanceType::CALC_FIXED, PayAllowanceType::CALC_PERCENT])],
        ], [], __('pay::messages.fields'));
        if ($inUse) {
            $data['calc_method'] = $payAllowanceType->calc_method;
        }

        $before = $payAllowanceType->only(array_keys($data));
        $payAllowanceType->fill($data)->save();
        $this->audit->execute(AuditEventType::PaySettingsChanged, $user, $payAllowanceType, null, $before, [...$data, 'action' => 'type_updated']);

        return back()->with('success', __('pay::messages.flash.type_saved'));
    }

    /** @return array<string, array<int, mixed>> */
    private function typeRules(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:150'],
            'name_am' => ['required', 'string', 'max:150'],
            'default_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'default_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_taxable' => ['required', 'boolean'],
            'is_pensionable' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
