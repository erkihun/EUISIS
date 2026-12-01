<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Support\Rbac\DefaultRoleMatrix;
use Illuminate\Support\Facades\Route;

/*
| ADR 0051: the Administrative Court is a module of the system and has no
| website of its own. Its announcements, landing-page manager, About pages and
| terms screens are gone, with the public pages they fed. The hearing board
| shown in the court building stays.
*/

test('the court has no website pages or screens to manage them', function (): void {
    foreach ([
        'court.announcements.index', 'court.announcements.create', 'court.admin.landing.index', 'court.admin.landing.slides.store',
        'court.about.index', 'court.terms.index',
        'court.landing.home', 'court.landing.user-manual', 'court.public.news', 'court.public.news.show', 'court.public.resources', 'court.public.terms',
    ] as $name) {
        expect(Route::has($name))->toBeFalse($name);
    }

    foreach (['/court/home', '/court/news', '/court/resources', '/court/terms', '/court/user-manual'] as $path) {
        $this->get($path)->assertNotFound();
    }
});

test('the hearing board of the court building is still served', function (): void {
    expect(Route::has('court.public.signage'))->toBeTrue();

    $this->get(route('court.public.signage'))->assertOk();
});

test('the two permissions that only opened the website pages are retired', function (): void {
    expect(Permission::query()->whereIn('name', ['court.about.manage', 'court.announcements.manage'])->count())->toBe(0)
        ->and(DefaultRoleMatrix::permissionsFor('Court Administrator'))->not->toContain('court.about.manage', 'court.announcements.manage')
        ->toContain('court.settings.manage', 'court.work-unit.manage');
});

test('the Tribunal Court menu no longer lists the website pages', function (): void {
    $sidebar = file_get_contents(resource_path('js/Components/AppSidebar.tsx'));

    expect($sidebar)->not->toContain("'court.announcements.index'", "'court.admin.landing.index'", "'court.about.index'", "'court.terms.index'", 'court.nav.clusterPublicSite')
        ->toContain("'court.work-unit.index'", "'court.teams.index'");
});
