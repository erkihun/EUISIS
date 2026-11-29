<?php

// Committee seats of an employee (ADR 0043): notices and role names.
return [
    'roles' => [
        'chairperson' => 'Chairperson',
        'writer' => 'Secretary',
        'member' => 'Member',
    ],
    'notifications' => [
        'title' => 'Committee membership',
        'named_pending' => 'You have been named :role of :committee. You will be told again when the committee is approved.',
        'appointed' => 'You are now :role of :committee. Your committee work is on the My Committees page.',
        'committee_approved' => ':committee has been approved. You serve on it as :role; your committee work is on the My Committees page.',
        'term_ended' => 'Your term as :role of :committee has ended.',
        'open' => 'Open My Committees',
    ],
];
