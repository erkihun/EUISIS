<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\PublicHolidays\ArchivePublicHolidayAction;
use App\Actions\PublicHolidays\CreatePublicHolidayAction;
use App\Actions\PublicHolidays\UpdatePublicHolidayAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePublicHolidayRequest;
use App\Http\Requests\UpdatePublicHolidayRequest;
use App\Http\Resources\PublicHolidayResource;
use App\Models\PublicHoliday;
use App\Services\Calendar\PublicHolidayCalendar;
use App\Services\SystemSettings\SystemSettingsPageNav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class PublicHolidayController extends Controller
{
    public function __construct()
    {
        // Drawn inside the System Settings frame (ADR 0048): the frame's list of tabs, resolved when the page is sent.
        Inertia::share('settingsShell', fn (): array => app(SystemSettingsPageNav::class)->shellProps(request()->user()));
    }

    public function index(Request $request, PublicHolidayCalendar $calendar): Response
    {
        $this->authorize('viewAny', PublicHoliday::class);

        $yearFilter = min(2200, max(1900, $request->integer('year') ?: now()->year));
        $search = mb_strtolower(trim($request->string('search')->toString()));

        // Every holiday that falls in the year: one-off entries, recurring
        // ones on their date this year, and computed ones (Fasika, Eid, …)
        // worked out for this year. Inactive entries stay listed so they can
        // be switched back on.
        $entries = collect($calendar->entriesBetween(
            Carbon::create($yearFilter, 1, 1),
            Carbon::create($yearFilter, 12, 31),
            includeInactive: true,
        ))->filter(fn (array $entry): bool => $search === ''
            || str_contains(mb_strtolower((string) $entry['holiday']->name_en), $search)
            || str_contains(mb_strtolower((string) $entry['holiday']->name_am), $search));

        $holidays = $entries->map(fn (array $entry): array => [
            ...(new PublicHolidayResource($entry['holiday']))->resolve($request),
            'id' => $entry['holiday']->id,
            'occurrence_key' => $entry['holiday']->id.'|'.$entry['date'],
            'holiday_date' => $entry['date'],
            'is_estimated' => $entry['estimated'],
        ])->values()->all();

        return Inertia::render('Cafeteria/Holidays/Index', [
            'holidays' => $holidays,
            'meta' => [
                'current_page' => 1,
                'last_page' => 1,
                'total' => count($holidays),
                'per_page' => max(1, count($holidays)),
            ],
            'filters' => $request->only(['search', 'year', 'include_inactive']),
            'year' => $yearFilter,
            'can' => [
                'create' => $request->user()?->can('create', PublicHoliday::class) ?? false,
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', PublicHoliday::class);

        return Inertia::render('Cafeteria/Holidays/Create');
    }

    public function store(StorePublicHolidayRequest $request, CreatePublicHolidayAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user(), $request);

        return to_route('cafeteria.holidays.index')
            ->with('flash', ['message' => __('cafeteria.holidayCreated'), 'type' => 'success']);
    }

    public function edit(PublicHoliday $publicHoliday): Response
    {
        $this->authorize('update', $publicHoliday);

        return Inertia::render('Cafeteria/Holidays/Edit', [
            'holiday' => (new PublicHolidayResource($publicHoliday))->resolve(),
        ]);
    }

    public function update(UpdatePublicHolidayRequest $request, PublicHoliday $publicHoliday, UpdatePublicHolidayAction $action): RedirectResponse
    {
        $action->execute($publicHoliday, $request->validated(), $request->user(), $request);

        return to_route('cafeteria.holidays.index')
            ->with('flash', ['message' => __('cafeteria.holidayUpdated'), 'type' => 'success']);
    }

    public function archive(Request $request, PublicHoliday $publicHoliday, ArchivePublicHolidayAction $action): RedirectResponse
    {
        $this->authorize('archive', $publicHoliday);

        $action->execute($publicHoliday, $request->user(), $request->string('reason')->toString() ?: null, $request);

        return to_route('cafeteria.holidays.index')
            ->with('flash', ['message' => __('cafeteria.holidayArchived'), 'type' => 'success']);
    }
}
