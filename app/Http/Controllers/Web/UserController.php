<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Audit\WriteAuditLogAction;
use App\Actions\Users\AssignRolesAction;
use App\Actions\Users\CreateUserAction;
use App\Actions\Users\DeactivateUserAction;
use App\Actions\Users\RestoreUserAction;
use App\Actions\Users\UpdateUserAction;
use App\Actions\Users\UploadUserProfilePhotoAction;
use App\Enums\AuditEventType;
use App\Enums\OrganizationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignRolesRequest;
use App\Http\Requests\UserStoreRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Security\Passwords\PasswordLifecycle;
use App\Security\Passwords\PasswordPolicy;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\Users\AssignableUserRoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeService $organizationScopeService,
        private readonly AssignableUserRoleService $assignableUserRoleService,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = Auth::user();

        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();
        $role = $request->string('role')->toString();
        $organizationOptions = $this->institutionFilterOptions($actor);
        $organizationId = $request->string('organization_id')->toString();
        // Only an institution the actor may see can be filtered on.
        if (! $organizationOptions->contains('id', $organizationId)) {
            $organizationId = '';
        }

        $usersQuery = User::query()->with('roles');
        $this->organizationScopeService->applyUserScope($usersQuery, $actor);

        $usersQuery
            ->when($search !== '', function ($query) use ($search): void {
                /*
                 * Name and email only: phone_number is encrypted at rest with
                 * a non-deterministic cast, so a LIKE against that column can
                 * never match and would just be a search that silently fails.
                 */
                $query->where(function ($nested) use ($search): void {
                    $nested->where('name', ci_like_operator(), "%{$search}%")
                        ->orWhere('email', ci_like_operator(), "%{$search}%");
                });
            })
            ->when(in_array($status, ['active', 'inactive'], true), fn ($query) => $query->where('status', $status))
            ->when($role !== '', fn ($query) => $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', $role)))
            ->when($organizationId !== '', fn ($query) => $this->whereBelongsToInstitution($query, $organizationId));

        /*
         * Paginated rather than loaded whole. Each row costs four policy
         * evaluations, so an unbounded list grew in both query and CPU terms
         * with every account ever created.
         */
        $paginated = $usersQuery
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $institutionNames = $this->institutionNamesFor($paginated->getCollection());

        $users = $paginated->getCollection()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'status' => $u->status,
                'phone_number' => $u->phone_number,
                'gender' => $u->gender,
                'last_login_at' => $u->last_login_at?->toDateTimeString(),
                'created_at' => $u->created_at?->toDateString(),
                'roles' => $u->roles->pluck('name')->toArray(),
                'institutions' => $institutionNames[$u->id] ?? [],
                'profile_photo_url' => $u->profilePhotoUrl(),
                'can' => [
                    'update' => $actor->can('update', $u),
                    'archive' => $actor->can('archive', $u),
                    'restore' => $actor->can('restore', $u),
                    'assignRoles' => $actor->can('assignRoles', $u),
                ],
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'users_pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
            'filters' => [
                'search' => $search,
                'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
                'role' => $role,
                'organization_id' => $organizationId,
            ],
            'organizationOptions' => $organizationOptions->values()->all(),
            // Role names the actor may filter by, drawn from the roles actually
            // present on the users they can see.
            'roleOptions' => Role::query()->orderBy('name')->pluck('name')->all(),
            'scopedUserManagement' => $this->organizationScopeService->isScopedOrganizationalAdmin($actor),
            'can' => [
                'create' => $actor->can('create', User::class),
            ],
        ]);
    }

    /**
     * Institutions offered in the users-list filter: every active one for an
     * unrestricted actor, otherwise only those inside the actor's scope.
     *
     * @return Collection<int, array{id: string, name: string}>
     */
    private function institutionFilterOptions(User $actor): Collection
    {
        $amharic = app()->getLocale() === 'am';

        return Organization::query()
            ->where('status', 'active')
            ->when(
                ! $this->organizationScopeService->isUnrestricted($actor),
                fn ($query) => $query->whereIn('id', $this->organizationScopeService->allowedOrganizationIds($actor)),
            )
            ->get(['id', 'name_en', 'name_am'])
            ->map(fn (Organization $org): array => [
                'id' => (string) $org->id,
                'name' => (string) ($amharic ? ($org->name_am ?: $org->name_en) : ($org->name_en ?: $org->name_am)),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Same rule as the Institution column: the user's own institution or an
     * active scope; the linked employee's current assignment counts only for
     * a user who has neither.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<User>  $query
     */
    private function whereBelongsToInstitution($query, string $organizationId): void
    {
        $query->where(function ($belongs) use ($organizationId): void {
            $belongs->where('default_organization_id', $organizationId)
                ->orWhereHas(
                    'organizationScopes',
                    fn ($scope) => $scope->active()->where('organization_id', $organizationId),
                )
                ->orWhere(function ($viaEmployee) use ($organizationId): void {
                    $viaEmployee->whereNull('default_organization_id')
                        ->whereDoesntHave('organizationScopes', fn ($scope) => $scope->active())
                        ->whereIn('employee_id', EmployeeAssignment::query()
                            ->select('employee_id')
                            ->where('is_current', true)
                            ->where('organization_id', $organizationId));
                });
        });
    }

    /**
     * The institutions each listed user belongs to, in the page's language.
     *
     * The user's own institution comes first, then any further institution an
     * active scope gives them. A user with neither falls back to the
     * institution of the employee record the account is linked to.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, list<string>>
     */
    private function institutionNamesFor(Collection $users): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $userIds = $users->pluck('id')->all();

        $scopeOrgIds = UserOrganizationScope::query()
            ->active()
            ->whereIn('user_id', $userIds)
            ->get(['user_id', 'organization_id'])
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->pluck('organization_id')->all());

        // Employees carry no organization column: their institution is the
        // organization of their current assignment.
        $employeeOrgIds = EmployeeAssignment::query()
            ->whereIn('employee_id', $users->pluck('employee_id')->filter()->all())
            ->where('is_current', true)
            ->whereNotNull('organization_id')
            ->pluck('organization_id', 'employee_id');

        $orgIdsByUser = [];
        foreach ($users as $user) {
            $ids = array_values(array_unique(array_filter([
                $user->default_organization_id,
                ...($scopeOrgIds[$user->id] ?? []),
            ])));

            if ($ids === [] && $user->employee_id !== null && filled($employeeOrgIds[$user->employee_id] ?? null)) {
                $ids = [$employeeOrgIds[$user->employee_id]];
            }

            $orgIdsByUser[$user->id] = $ids;
        }

        $amharic = app()->getLocale() === 'am';
        $names = Organization::query()
            ->whereIn('id', collect($orgIdsByUser)->flatten()->unique()->values()->all())
            ->get(['id', 'name_en', 'name_am'])
            ->mapWithKeys(fn (Organization $org) => [
                $org->id => $amharic ? ($org->name_am ?: $org->name_en) : ($org->name_en ?: $org->name_am),
            ]);

        return collect($orgIdsByUser)
            ->map(fn (array $ids) => collect($ids)->map(fn ($id) => $names[$id] ?? null)->filter()->values()->all())
            ->all();
    }

    public function create(): Response
    {
        $this->authorize('create', User::class);

        /** @var User $actor */
        $actor = Auth::user();

        return Inertia::render('Users/Create', [
            'roles' => $this->assignableRoles($actor),
            'statusOptions' => ['active', 'inactive'],
            'requiresOrganizationScope' => $this->organizationScopeService->isScopedOrganizationalAdmin($actor),
            'organizations' => Organization::query()
                ->where('status', 'active')
                // A scoped actor may only place a new user inside their own orgs.
                ->when(
                    ! $this->organizationScopeService->isUnrestricted($actor),
                    fn ($query) => $query->whereIn('id', $this->organizationScopeService->allowedOrganizationIds($actor)),
                )
                ->orderBy('name_en')
                ->get(['id', 'code', 'name_en', 'name_am']),
        ]);
    }

    /**
     * Roles the actor may offer in the assignment UI. A scoped actor (e.g.
     * Organizational Admin) never sees the elevated citywide roles — the
     * AssignRolesAction guard blocks assigning them regardless, this simply
     * keeps the dropdown honest.
     *
     * @return Collection<int, array{id: mixed, name: string}>
     */
    private function assignableRoles(User $actor): Collection
    {
        return $this->assignableUserRoleService->rolesFor($actor)
            ->map(fn ($role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'scope' => $this->assignableUserRoleService->isOrganizationScoped($role) ? 'organization' : 'global',
            ]);
    }

    public function store(UserStoreRequest $request, CreateUserAction $action, UploadUserProfilePhotoAction $photoAction): RedirectResponse
    {
        $validated = $request->validated();
        unset($validated['profile_photo']);

        /** @var User $actor */
        $actor = $request->user();

        // No password typed: a unique random one-time password, never a
        // shared default and never derived from the account.
        $temporary = blank($validated['password'] ?? null) ? app(PasswordPolicy::class)->generateTemporaryPassword() : null;
        if ($temporary !== null) {
            $validated['password'] = $temporary;
        }

        $user = $action->execute($validated, $actor);

        if ($temporary !== null) {
            app(WriteAuditLogAction::class)->execute(AuditEventType::TemporaryPasswordAssigned, $actor, $user, reason: 'generated_for_new_account', request: $request);
        }

        if ($request->hasFile('profile_photo')) {
            $path = $photoAction->execute($user, $request->file('profile_photo'), $actor, $request);
            $user->update(['profile_photo_path' => $path]);
        }

        return $this->withTemporaryPassword(to_route('users.index'), $temporary, __('users.created'));
    }

    public function edit(User $user): Response
    {
        $this->authorize('update', $user);

        /** @var User $actor */
        $actor = Auth::user();
        $organizationScopeUnavailable = $this->organizationScopeService->hasUnrestrictedRole($user);

        $user->load([
            'organizationScopes' => function ($query) use ($actor): void {
                if (! $this->organizationScopeService->isUnrestricted($actor)) {
                    $query->whereIn('organization_id', $this->organizationScopeService->allowedOrganizationIds($actor));
                }
            },
            // An archived organization is soft-deleted; its scopes remain and
            // must still say which organization they were for.
            'organizationScopes.organization' => fn ($query) => $query->withTrashed(),
        ]);

        return Inertia::render('Users/Edit', [
            'user' => array_merge(
                $user->only(['id', 'name', 'email', 'status', 'national_id', 'phone_number', 'gender']),
                [
                    'profile_photo_url' => $user->profilePhotoUrl(),
                    'organization_scopes' => $user->organizationScopes->map(fn ($s) => [
                        'id' => $s->id,
                        'organization' => $s->organization ? [
                            'id' => $s->organization->id,
                            'name_en' => $s->organization->name_en,
                            'name_am' => $s->organization->name_am,
                            'status' => $s->organization->status instanceof \BackedEnum
                                ? $s->organization->status->value
                                : (string) $s->organization->status,
                        ] : null,
                        'scope_type' => $s->scope_type?->value ?? $s->scope_type,
                        'effective_from' => $s->effective_from?->toDateString(),
                        'effective_to' => $s->effective_to?->toDateString(),
                        'is_active' => $s->is_active,
                    ])->values()->toArray(),
                ],
            ),
            'roles' => $this->assignableRoles($actor),
            'userRoles' => $user->getRoleNames()->toArray(),
            'organizations' => $organizationScopeUnavailable ? null : $this->scopeAssignableOrganizations($user),
            'can' => [
                'assignOrganizationScopes' => ! $organizationScopeUnavailable
                    && $actor->can('assignOrganizationScope', $user),
            ],
            'organizationScopeUnavailable' => $organizationScopeUnavailable,
        ]);
    }

    /**
     * Organizations selectable in the Organization Scopes section: every ACTIVE
     * organization, plus any organization this user is already scoped to even if
     * it has since become inactive — otherwise an existing scope would render
     * with a blank organization. The UI marks the latter as inactive and blocks
     * assigning them to new scopes.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function scopeAssignableOrganizations(User $user): Collection
    {
        $alreadyScopedIds = $user->organizationScopes
            ->pluck('organization_id')
            ->filter()
            ->unique()
            ->all();

        /** @var User $actor */
        $actor = Auth::user();

        return Organization::query()
            // Archived organizations are soft-deleted; one this user is already
            // scoped to is still listed (see below), never offered as active.
            ->withTrashed()
            ->with('type:id,name_en,name_am')
            // A scoped actor (e.g. Organizational Admin) may only delegate
            // organizations inside their own accessible set. Already-assigned
            // organizations on the target still render so existing scopes stay
            // editable, but the actor cannot introduce a new out-of-scope one.
            ->when(
                ! $this->organizationScopeService->isUnrestricted($actor),
                fn ($query) => $query->whereIn('id', $this->organizationScopeService->allowedOrganizationIds($actor)),
            )
            ->where(function ($query) use ($alreadyScopedIds): void {
                $query->where(fn ($active) => $active
                    ->where('status', OrganizationStatus::Active->value)
                    ->whereNull('deleted_at'));

                if ($alreadyScopedIds !== []) {
                    $query->orWhereIn('id', $alreadyScopedIds);
                }
            })
            ->orderBy('code')
            ->get(['id', 'organization_type_id', 'code', 'name_en', 'name_am', 'status'])
            ->map(fn (Organization $organization): array => [
                'id' => $organization->id,
                'code' => $organization->code,
                'name_en' => $organization->name_en,
                'name_am' => $organization->name_am,
                'organization_type_id' => $organization->organization_type_id,
                'status' => $organization->status instanceof \BackedEnum
                    ? $organization->status->value
                    : (string) $organization->status,
                'type' => $organization->type ? [
                    'name_en' => $organization->type->name_en,
                    'name_am' => $organization->type->name_am,
                ] : null,
            ])
            ->values();
    }

    public function update(UserUpdateRequest $request, User $user, UpdateUserAction $action, UploadUserProfilePhotoAction $photoAction): RedirectResponse
    {
        $validated = $request->validated();
        unset($validated['profile_photo']);

        /** @var User $actor */
        $actor = $request->user();

        $action->execute($validated, $user, $actor);

        $temporary = $request->boolean('generate_temporary_password') && ! $actor->is($user)
            ? app(PasswordLifecycle::class)->assignTemporaryPassword($user, $actor, 'administrator_generated_temporary_password')
            : null;

        if ($request->hasFile('profile_photo')) {
            $path = $photoAction->execute($user, $request->file('profile_photo'), $actor, $request);
            $user->update(['profile_photo_path' => $path]);
        }

        return $this->withTemporaryPassword(to_route('users.index'), $temporary, __('users.updated'));
    }

    /**
     * A generated one-time password is flashed for exactly one response to
     * the administrator who asked for it (it is never stored in plaintext,
     * logged or shown again).
     */
    private function withTemporaryPassword(RedirectResponse $redirect, ?string $temporary, string $message): RedirectResponse
    {
        if ($temporary === null) {
            return $redirect->with('flash', ['message' => $message, 'type' => 'success']);
        }

        return $redirect->with('flash', [
            'message' => $message.' '.__('password-policy.temporary_password_created'),
            'type' => 'success',
            'temporary_password' => $temporary,
        ]);
    }

    public function deactivate(Request $request, User $user, DeactivateUserAction $action): RedirectResponse
    {
        $this->authorize('archive', $user);

        /** @var User $actor */
        $actor = $request->user();

        $action->execute($user, $actor);

        return to_route('users.index')
            ->with('flash', ['message' => __('users.deactivated'), 'type' => 'success']);
    }

    public function restore(Request $request, User $user, RestoreUserAction $action): RedirectResponse
    {
        $this->authorize('restore', $user);

        /** @var User $actor */
        $actor = $request->user();

        $action->execute($user, $actor);

        return to_route('users.index')
            ->with('flash', ['message' => __('users.restored'), 'type' => 'success']);
    }

    public function assignRoles(AssignRolesRequest $request, User $user, AssignRolesAction $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $action->execute($user, $request->validated('roles', []), $actor);

        return to_route('users.index')
            ->with('flash', ['message' => __('users.roles_updated'), 'type' => 'success']);
    }
}
