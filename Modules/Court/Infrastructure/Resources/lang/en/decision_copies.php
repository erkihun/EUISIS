<?php

return [
    'heading' => 'Copy of the decision',
    'help' => 'The copy of the decision must reach the appellant and the respondent institution\'s representative within :days working days of the decision. Working days follow the work week and public holidays set under Working Days.',
    'given_on' => 'Decision given on',
    'due_on' => 'Last day for the copy',
    'not_given' => 'The five working days start when the decision is published.',
    'needs_approval' => 'The decision is published but not yet approved: no copy can be handed out until it is approved, and the days are already counting.',

    'states' => [
        'not_given' => 'Not published yet',
        'pending' => 'Copy to be delivered',
        'overdue' => 'Copy overdue',
        'delivered' => 'Copy delivered',
        'delivered_late' => 'Copy delivered late',
    ],
    'overdue_by' => 'Late by :days working days',
    'late_by' => 'Reached :days working days late',
    'on_time' => 'Within the time',

    'parties' => [
        'applicant' => 'Appellant (applicant)',
        'respondent' => 'Respondent institution\'s representative',
    ],
    'methods' => [
        'in_person' => 'Handed over at the court',
        'letter' => 'Sent with a covering letter',
        'system' => 'Taken in the portal',
    ],

    'not_delivered' => 'Not delivered yet',
    'delivered_on' => 'Reached on',
    'received_by' => 'Received by',
    'recorded_by' => 'Recorded by',
    'appeal_until' => 'Last day to appeal a basic error of law to the Addis Ababa City Appellate Court (:days days from receiving the copy)',

    'record' => 'Record the delivery',
    'correct' => 'Correct the record',
    'fields' => [
        'delivered_on' => 'The day the copy reached them',
        'method' => 'How it was delivered',
        'recipient_name' => 'Name of the person who received it',
        'note' => 'Note',
    ],
    'save' => 'Save',
    'cancel' => 'Cancel',

    'register' => [
        'column' => 'Copy',
        'due' => 'Due',
        'overdue_notice' => ':count published decisions have a copy that is overdue.',
        'show_pending' => 'Show the decisions whose copy is still to be delivered',
        'show_all' => 'Show all decisions',
        'pending_filter' => 'Showing the decisions whose copy has not reached both sides, oldest first.',
    ],

    'errors' => [
        'not_published' => 'A copy can be recorded only after the decision is published.',
        'not_approved' => 'The decision is not approved yet: no copy can be handed out.',
        'before_decision' => 'The copy cannot have been delivered before the day of the decision.',
        'in_future' => 'The day of delivery cannot be in the future.',
    ],

    'flash' => [
        'recorded' => 'The delivery of the copy has been recorded.',
    ],
];
