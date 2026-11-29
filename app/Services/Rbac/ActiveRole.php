<?php

declare(strict_types=1);

namespace App\Services\Rbac;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;

/**
 * A person who holds more than one role works in one of them at a time.
 *
 * The chosen role is kept in the session. While it is set, the signed-in
 * user's loaded `roles` relation holds only that role, so every check that
 * reads roles (hasRole, can(), getAllPermissions, organization scope, the
 * sidebar) sees one role's work and never the sum of all of them. The roles
 * stored on the account do not change; the top-bar switcher moves between them.
 */
final class ActiveRole
{
    public const SESSION_KEY = 'auth.active_role_id';

    /** Restricts the loaded roles of this user to the session's active role. */
    public function apply(User $user, Session $session): void
    {
        $roles = $this->assigned($user);
        if ($roles->count() < 2) {
            return;
        }

        $active = $this->resolve($roles, $session->get(self::SESSION_KEY));
        $session->put(self::SESSION_KEY, $active->getKey());
        $user->setRelation('roles', $roles->filter(fn (Role $role): bool => $role->is($active))->values());
    }

    /** @var array<string, Collection<int, Role>> Read once per request (the service is scoped). */
    private array $assigned = [];

    /** Every role stored on the account, whatever role is active now. */
    public function assigned(User $user): Collection
    {
        return $this->assigned[(string) $user->getKey()] ??= $user->roles()->with('permissions')->get()->sortBy('id')->values();
    }

    /**
     * What the top-bar switcher shows: the account's roles and the active one,
     * or null when there is nothing to switch between.
     *
     * @return array{active: int|string, roles: list<array{id: int|string, name: string, name_am: ?string}>}|null
     */
    public function switcher(User $user, Session $session): ?array
    {
        $active = $this->current($user, $session);
        if ($active === null) {
            return null;
        }

        return [
            'active' => $active->getKey(),
            'roles' => $this->assigned($user)->map(fn (Role $role): array => [
                'id' => $role->getKey(),
                'name' => $role->name,
                'name_am' => $role->name_am,
            ])->all(),
        ];
    }

    /** The role this user works in now, or null when they hold one role or none. */
    public function current(User $user, Session $session): ?Role
    {
        $roles = $this->assigned($user);

        return $roles->count() < 2 ? null : $this->resolve($roles, $session->get(self::SESSION_KEY));
    }

    public function switchTo(User $user, Role $role, Session $session): void
    {
        $session->put(self::SESSION_KEY, $role->getKey());
        $user->unsetRelation('roles');
        $this->apply($user, $session);
    }

    public function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    /**
     * The chosen role when it is still on the account; otherwise the default:
     * Super Admin when held, else the role with the most permissions.
     */
    private function resolve(Collection $roles, mixed $chosenId): Role
    {
        $chosen = $chosenId === null ? null : $roles->first(fn (Role $role): bool => (string) $role->getKey() === (string) $chosenId);

        return $chosen
            ?? $roles->firstWhere('name', 'Super Admin')
            ?? $roles->sortByDesc(fn (Role $role): int => $role->permissions->count())->first();
    }
}
