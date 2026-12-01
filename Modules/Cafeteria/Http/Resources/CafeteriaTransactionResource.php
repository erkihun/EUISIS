<?php

declare(strict_types=1);

namespace Modules\Cafeteria\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Cafeteria\Application\Services\CafeteriaProviderAccessService;

class CafeteriaTransactionResource extends JsonResource
{
    private const REVERSE_CONTEXT = 'cafeteria.transaction_reverse_context';

    public function toArray(Request $request): array
    {
        $employee = $this->relationLoaded('employee') ? $this->employee : null;
        $assignment = $employee?->currentAssignment;

        return [
            'id' => $this->id,
            'transaction_number' => $this->transaction_number,
            'employee_id' => $this->employee_id,
            'id_card_id' => $this->id_card_id,
            'cafeteria_provider_id' => $this->cafeteria_provider_id,
            'transaction_date' => $this->transaction_date?->toDateString(),
            'transaction_time' => $this->transaction_time,
            'scanned_at' => $this->scanned_at?->toISOString(),
            'meal_amount' => (float) $this->meal_amount,
            'subsidy_amount_applied' => (float) $this->subsidy_amount_applied,
            'employee_payable_amount' => (float) $this->employee_payable_amount,
            'deduction_amount' => (float) $this->deduction_amount,
            'transaction_type' => $this->transaction_type,
            'status' => $this->status?->value,
            'status_color' => $this->status?->color(),
            'scan_sequence_for_day' => $this->scan_sequence_for_day,
            'is_extra_scan' => $this->is_extra_scan,
            'is_holiday' => $this->is_holiday,
            'is_working_day' => $this->is_working_day,
            'notes' => $this->notes,
            'usage_mode' => $this->usage_mode?->value,
            'consumed_days_count' => (int) $this->consumed_days_count,
            'consumed_dates' => $this->whenLoaded(
                'consumedDays',
                fn () => $this->consumedDays
                    ->whereNull('reversed_at')
                    ->pluck('consumed_date')
                    ->map(fn ($date) => $date?->toDateString())
                    ->values()
                    ->all(),
                [],
            ),
            'employee' => $employee ? [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name_en' => $employee->full_name,
                'name_am' => $employee->full_name,
                'display_name' => $employee->full_name,
                'photo_url' => $employee->photo_url,
                'organization_name' => localized_name($assignment?->organization),
                'organization_unit_name' => $assignment?->organizationUnit?->name_en,
                'position_title' => localized_name($assignment?->position, 'title'),
            ] : null,
            'provider' => $this->whenLoaded('provider', fn () => [
                'id' => $this->provider?->id,
                'name_en' => $this->provider?->name_en,
                'name_am' => $this->provider?->name_am,
                'code' => $this->provider?->code,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'can' => [
                'reverse' => $this->mayReverse($request),
            ],
        ];
    }

    /**
     * CafeteriaTransactionPolicy::reverse, answered once per request instead
     * of once per row: the permission and the user's cafeterias are the same
     * for every row of a list, and each gate check cost a few milliseconds
     * (plus a query for an assigned operator) on lists the scanner reloads
     * after every scan. The reversal itself is still authorized by the policy.
     */
    private function mayReverse(Request $request): bool
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return false; // provider portal operators never reverse
        }

        $context = $request->attributes->get(self::REVERSE_CONTEXT);
        if (! is_array($context) || ($context['user_id'] ?? null) !== $user->getKey()) {
            $access = app(CafeteriaProviderAccessService::class);
            $permitted = $user->can('cafeteria_transactions.reverse');
            $all = $permitted && $access->canAccessAllProviders($user);
            $context = [
                'user_id' => $user->getKey(),
                'permitted' => $permitted,
                'all' => $all,
                'cafeterias' => $permitted && ! $all ? array_flip($access->accessibleProviderIds($user)) : [],
            ];
            $request->attributes->set(self::REVERSE_CONTEXT, $context);
        }

        return $context['permitted'] && ($context['all'] || isset($context['cafeterias'][$this->cafeteria_provider_id]));
    }
}
