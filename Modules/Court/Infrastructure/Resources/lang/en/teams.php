<?php

return [
    'title' => 'Teams',

    'page_header' => [
        'index' => 'Team Management',
        'create' => 'Create team',
        'edit' => 'Edit team',
        'show' => 'Team detail',
    ],

    'headings' => [
        'current' => 'Current teams',
        'details' => 'Team details',
        'members' => 'Members',
        'overview' => 'Team overview',
    ],

    'descriptions' => [
        'current' => 'A team is formed from the staff of the court\'s work unit and from nobody else. Each person belongs to one team.',
        'staff_source' => 'Only employees assigned a position in the court\'s work unit can lead or join a team.',
        'no_staff' => 'No employee is assigned in the court\'s work unit yet. Assign the court\'s staff on the Court Work Unit page first; teams are formed from them.',
        'open_work_unit' => 'Open the Court Work Unit page',
        'no_longer_staff' => 'No longer court staff',
        'details' => 'Give the team a name and choose its leader from the staff of the court\'s work unit. A team is a group of that staff, not a work unit of its own.',
        'edit_notice' => 'Changes here are reflected in case assignment dropdowns and reports.',
        'members_edit_notice' => 'Choose the team\'s members from the staff of the court\'s work unit (each person may belong to only one team).',
        'members_leader_notice' => 'Team leader must always remain a member; unchecking them here will have no effect.',
        'leader_optional' => 'Optional. Choose a primary contact for this team.',
        'description_optional' => 'No description supplied.',
        'description_missing' => 'No description provided for this team.',
        'members_empty' => 'No members assigned yet.',
    ],

    'labels' => [
        'team' => 'Team',
        'members' => 'Members',
        'leader' => 'Leader',
        'description' => 'Description',
        'actions' => 'Actions',
        'name' => 'Name',
        'team_leader' => 'Team leader',
        'none' => 'None',
        'member_count' => 'members',
        'assigned' => 'assigned',
        'leader_prefix' => 'Leader:',
    ],

    'buttons' => [
        'add_new' => 'Add new team',
        'view' => 'View',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'manage_members' => 'Manage members',
        'create' => 'Create team',
        'save_changes' => 'Save changes',
        'save_members' => 'Save members',
        'back_to_list' => 'Back to list',
    ],

    'confirmations' => [
        'delete' => 'Delete this team?',
    ],

    'empty' => 'No teams defined yet.',

    'meta' => [
        'unassigned' => 'Unassigned',
        'unknown_email' => 'Unknown email',
    ],

    'errors' => [
        'not_work_unit_staff' => 'A team is formed from the staff of the court\'s work unit: choose only employees assigned a position there.',
        'fix' => 'Please fix the following:',
    ],
];
