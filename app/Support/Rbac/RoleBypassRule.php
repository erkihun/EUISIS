<?php

declare(strict_types=1);

namespace App\Support\Rbac;

use App\Models\User;

/**
 * A record with rules that hold even for a role that bypasses permission
 * checks (Super Admin): segregation of duties, or a workflow state that no
 * longer allows a step. The record's owner states the rule; the Gate asks.
 */
interface RoleBypassRule
{
    /**
     * true: the bypass applies as usual. null: no bypass, the policy decides.
     * false: refused outright.
     */
    public function roleBypassVerdict(User $user, string $ability): ?bool;
}
