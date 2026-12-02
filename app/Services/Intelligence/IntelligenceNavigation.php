<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\IntelligenceAlert;
use App\Models\IntelligenceIncident;
use App\Models\IntelligenceRecommendation;
use App\Models\User;
use App\Services\Intelligence\Alerts\AlertVisibility;

/**
 * What every Intelligence page draws around its content: the permitted areas
 * grouped by section, whether AI explanations are on, and the three work
 * queues a person may open (alerts, incidents, recommendations) with how many
 * records wait in each. A queue the person may not open is null, never zero.
 */
final class IntelligenceNavigation
{
    public function __construct(
        private readonly IntelligenceSettings $settings,
        private readonly AlertVisibility $alerts,
    ) {}

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $areas = IntelligenceArea::visibleFor($user);
        $sections = [];
        foreach (IntelligenceArea::sections() as $section) {
            $inSection = array_values(array_filter($areas, fn (IntelligenceArea $a): bool => $a->section() === $section));
            if ($inSection !== []) {
                $sections[] = ['key' => $section, 'areas' => array_map(fn (IntelligenceArea $a): array => $a->toArray(), $inSection)];
            }
        }

        return [
            'sections' => $sections,
            'ai' => ['enabled' => $this->settings->aiEnabled(), 'provider' => $this->settings->aiProvider()],
            'queues' => $this->queues($user),
        ];
    }

    /** @return array{alerts: int|null, incidents: int|null, recommendations: int|null} */
    private function queues(User $user): array
    {
        $domains = $this->alerts->domains($user);

        return [
            'alerts' => $domains === [] ? null
                : IntelligenceAlert::query()->whereIn('domain', $domains)->whereIn('status', IntelligenceAlert::ACTIVE_STATUSES)->count(),
            'incidents' => $user->can(IntelligencePermissions::INCIDENTS)
                ? IntelligenceIncident::query()->whereIn('status', IntelligenceIncident::ACTIVE_STATUSES)->count()
                : null,
            'recommendations' => $user->can(IntelligencePermissions::RECOMMENDATIONS)
                ? IntelligenceRecommendation::query()->where('review_status', 'pending')->count()
                : null,
        ];
    }
}
