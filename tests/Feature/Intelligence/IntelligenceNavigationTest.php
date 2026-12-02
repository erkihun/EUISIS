<?php

declare(strict_types=1);

use App\Models\IntelligenceAlert;
use App\Models\User;
use App\Services\Intelligence\IntelligencePermissions;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * The frame every Intelligence page shares (IntelligenceNavigation): the
 * permitted areas grouped by section and the work queues a person may open.
 * A queue the person may not open is null, never a zero.
 */

function navigationUser(array $permissions): User
{
    $user = User::factory()->create();
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $role = Role::findOrCreate('nav-'.md5(implode(',', $permissions)), 'web');
    $role->syncPermissions($permissions);
    $user->assignRole($role);

    return $user;
}

test('every intelligence page carries the same frame with only the permitted sections', function (): void {
    $user = navigationUser([IntelligencePermissions::VIEW, IntelligencePermissions::INCIDENTS]);

    foreach ([route('intelligence.index'), route('intelligence.incidents.index'), route('intelligence.alerts.index')] as $url) {
        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('intelligenceNav.sections', function ($sections): bool {
                $keys = collect($sections)->pluck('key')->all();
                $areas = collect($sections)->flatMap(fn ($section) => collect($section['areas'])->pluck('key'))->all();

                return $keys === ['business', 'alerts', 'system']
                    && in_array('incidents', $areas, true)
                    && ! in_array('governance', $areas, true)
                    && ! in_array('recommendations', $areas, true);
            })
            ->has('intelligenceNav.ai.enabled')
            ->where('intelligenceNav.queues.incidents', 0)
            ->where('intelligenceNav.queues.recommendations', null));
    }
});

test('the alert queue counts only the active alerts of the domains the person may read', function (): void {
    $row = fn (string $domain, string $status): array => [
        'type' => 'incident', 'domain' => $domain, 'severity' => 'high', 'status' => $status, 'title' => 'intelligence.alerts.incident',
        'source_key' => $domain.'-'.$status.'-'.uniqid(), 'occurrences' => 1, 'first_detected_at' => now(), 'last_detected_at' => now(),
    ];
    IntelligenceAlert::query()->forceCreate($row('technical', 'open'));
    IntelligenceAlert::query()->forceCreate($row('technical', 'resolved'));
    IntelligenceAlert::query()->forceCreate($row('business', 'open'));

    $technical = navigationUser([IntelligencePermissions::VIEW, IntelligencePermissions::SYSTEM_HEALTH]);
    $this->actingAs($technical)->get(route('intelligence.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('intelligenceNav.queues.alerts', 1)->where('intelligenceNav.queues.incidents', null));

    $viewer = navigationUser([IntelligencePermissions::VIEW]);
    $this->actingAs($viewer)->get(route('intelligence.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('intelligenceNav.queues.alerts', null));
});
