<?php

declare(strict_types=1);

return [
    /*
     * Whether the person approving a cafeteria service policy must be someone
     * other than the one who drafted or submitted it. Off by default (owner
     * decision, 2026-12-02): the person who prepared a policy may also approve
     * it, provided they hold cafeteria_policies.approve. Set
     * CAFETERIA_POLICY_DISTINCT_APPROVER=true to require a second person.
     */
    'policy_requires_distinct_approver' => (bool) env('CAFETERIA_POLICY_DISTINCT_APPROVER', false),

    // Days ahead the dashboard warns about binding policies that end.
    'policy_expiry_warning_days' => (int) env('CAFETERIA_POLICY_EXPIRY_WARNING_DAYS', 30),
];
