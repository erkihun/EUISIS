<?php

declare(strict_types=1);

/*
 * Public Client Service Feedback — messages the anonymous visitor reads.
 * Mirrored in lang/am/service-feedback.php.
 */
return [
    'service_not_provided' => 'This service is not provided by this officer.',
    'form_replayed' => 'This form was already submitted. Open the page again to send another response.',
    'submission_failed' => 'Your submission could not be saved and nothing was stored. Please try again in a moment.',
    'too_many_submissions' => 'Too many messages were sent from this device. Please wait a few minutes and try again; what you typed is still on the page.',

    // Category management

    // Organization feedback QR management
    'qrGenerated' => 'The organization feedback QR is enabled.',
    'qrDisabled' => 'The organization feedback QR is disabled; scans show the unavailable page.',
    'qrEnabled' => 'The organization feedback QR is enabled again.',
    'qrRotated' => 'A new organization feedback QR was issued; the previous code is revoked.',
    'qrRevoked' => 'The organization feedback QR is revoked.',

    // Workflow, assignment and routing
    'status_changed' => 'The status was updated.',
    'transition_not_allowed' => 'This status cannot follow the current one for this submission type.',
    'assigned' => 'The submission was handed to the handler.',
    'handler_invalid' => 'Choose an existing handler.',
    'handler_out_of_scope' => 'The handler must belong to the submission\'s institution.',
    'handler_is_target' => 'The employee a submission is about cannot handle it.',
    'not_assignable' => 'A submission with a recorded outcome can no longer be assigned.',
    'not_escalatable' => 'Only a case that is with a handler and has no recorded outcome can be escalated.',
    'no_next_level' => 'No routing rule for the next level matches this case.',
    'escalated' => 'The case was moved to the next level.',
    'handler_not_designated' => 'This institution has designated handling units; choose one of them.',
    'handling_unit_inactive' => 'The work unit is not active.',
    'handling_unit_exists' => 'This work unit is already a handling unit.',
    'handling_unit_saved' => 'The handling unit was saved.',
    // ADR 0042: complaint committees, teams and the directorate.
    'complaint_kinds' => [
        'unit_attribute' => 'work unit',
        'directorate_taken' => 'This institution already has an active complaint directorate. An institution has one complaint directorate.',
    ],
    'handling_member_not_active' => 'Only an active employee can be a member.',
    'handling_member_outside_unit' => 'The employee must be placed in this work unit or a unit beneath it.',
    'handling_member_exists' => 'The employee already serves in this unit.',
    'handling_member_ended' => 'This member\'s term has ended.',
    'handling_one_head' => 'The unit already has a head.',
    'handling_member_saved' => 'The member was saved.',
    'handling_member_ended_saved' => 'The member\'s term was ended.',
    'handling_signature_required' => 'Attach the member\'s signature.',
    'handling_problem_inactive' => 'The unit is inactive.',
    'handling_problem_no_members' => 'No members serve in the unit.',
    'handling_problem_one_head' => 'The unit needs exactly one head.',
    'handling_problem_member_moved' => 'A member is no longer placed in the unit; end their term.',
    'handling_problem_no_account' => 'A member has no active user account and cannot receive cases.',
    'rule_saved' => 'The routing rule was saved.',
    'rule_retired' => 'Submissions were routed by this rule, so it was retired instead of deleted.',
    'rule_deleted' => 'The routing rule was deleted.',
    'unit_out_of_scope' => 'The work unit must belong to the rule\'s institution.',
    'settings_saved' => 'The public feedback policy was saved.',
    'questionnaire_draft_created' => 'A new draft of the questionnaire was created.',
    'questionnaire_saved' => 'The questionnaire draft was saved.',
    'questionnaire_published' => 'The questionnaire was published. New submissions answer this version.',
    'questionnaire_retired' => 'The questionnaire was withdrawn. The form now shows no questionnaire.',
    'questionnaire_deleted' => 'The questionnaire draft was deleted.',
    'questionnaire_not_draft' => 'Only a draft can be changed. Create a new draft to revise a published questionnaire.',
    'questionnaire_not_published' => 'Only the published version can be withdrawn.',
    'questionnaire_empty' => 'Add at least one question before publishing.',
    'questionnaire_missing_amharic' => 'Every question and option needs its Amharic wording before publishing: :code',
    'questionnaire_missing_options' => 'A choice question needs at least two options: :code',
    'questionnaire_duplicate_code' => 'Each question code must be unique: :code',
    'export_queued' => 'Export queued. It appears in the list below once the file is ready.',
    'subject_added' => 'The employee was named as an investigation subject.',
    'subject_removed' => 'The investigation subject was removed.',
    'subject_not_in_organization' => 'Choose an active employee of this submission\'s institution.',
    'subject_is_target' => 'The employee the complaint is about is its target, not a subject.',
    'subject_duplicate' => 'This employee is already named.',
    'referral_requested' => 'The discipline referral was requested.',
    'referral_decided' => 'The referral decision was recorded.',
    'referral_not_reviewed' => 'A referral can be requested once the complaint has been reviewed.',
    'referral_open_exists' => 'A referral request is already waiting for a decision.',
    'referral_already_decided' => 'This referral request was already decided.',
    'referral_already_accepted' => 'An accepted referral already stands for this complaint.',

    'export_columns' => [
        'submitted_at' => 'Submitted At',
        'reference' => 'Reference',
        'type' => 'Type',
        'target_type' => 'Target Type',
        'target_name' => 'Target',
        'organization' => 'Organization',
        'organization_unit' => 'Relevant work unit',
        'status' => 'Status',
        'handler' => 'Handler',
        'client_name' => 'Submitter Name',
        'client_contact' => 'Submitter Phone / Contact',
        'client_email' => 'Submitter E-mail',
        'submitter_organization' => 'Submitter Organization',
        'submitter_address' => 'Submitter Address',
        'tip_type' => 'Tip-off Type',
        'involved_parties' => 'Other Persons or Offices Involved',
        'intake_channel' => 'Channel',
        'subject' => 'Subject',
        'message' => 'Message',
    ],

    // Header of the Feedback CSV (ServiceFeedbackController::export), in the requester's language.
    'feedback_export_columns' => [
        'submitted_at' => 'Submitted At', 'target_type' => 'Target Type', 'target' => 'Target',
        'employee' => 'Employee', 'employee_number' => 'Employee No.', 'organization' => 'Organization',
        'unit' => 'Unit', 'service' => 'Service', 'rating' => 'Rating',
        'status' => 'Status', 'comment' => 'Comment', 'client_name' => 'Client Name', 'client_contact' => 'Client Contact',
    ],

    // Values written into exports, in the requester's language (ExportPublicFeedbackReport).
    'export_values' => [
        'types' => ['feedback' => 'Feedback', 'suggestion' => 'Tip-off', 'complaint' => 'Complaint'],
        'target_types' => ['employee' => 'Employee', 'organization' => 'Institution'],
        'unit_selection' => ['GENERAL' => 'General / Not sure'],
        'statuses' => [
            'pending' => 'Pending', 'unrouted' => 'Unrouted', 'assigned' => 'Assigned', 'reviewed' => 'Reviewed',
            'under_review' => 'Under review', 'accepted' => 'Accepted', 'not_adopted' => 'Not adopted',
            'resolved' => 'Resolved', 'closed' => 'Closed', 'hidden' => 'Hidden',
        ],
        'intake_channels' => ['WEB_QR' => 'Public QR web form', 'PHONE' => 'Phone', 'ORAL' => 'In person (oral)', 'WRITTEN' => 'Written'],
    ],

    'types' => [
        'feedback' => 'feedback',
        'suggestion' => 'tip-off',
        'complaint' => 'complaint',
    ],

    'tip_types' => [
        'CORRUPTION' => 'Corruption Tip-off',
        'IMPROPER_PRACTICE' => 'Improper Practice Tip-off',
        'UNCLASSIFIED_LEGACY' => 'Unclassified (before Tip-off types)',
    ],

    'evidence_kind' => [
        'photo' => 'Photo',
        'video' => 'Video',
        'audio' => 'Audio',
        'document' => 'Document',
    ],

    'notifications' => [
        'open' => 'Open submission',
        'unrouted_title' => 'Public submission needs a handler',
        'unrouted' => 'Public :type :reference matched no routing rule and is waiting for a handler.',
        'assigned_title' => 'Public submission assigned to you',
        'assigned' => 'Public :type :reference was handed to you or your team.',
        'resolved_title' => 'Public submission outcome recorded',
        'resolved' => 'An outcome was recorded for public :type :reference.',
        'referred_title' => 'Discipline referral requested',
        'referred' => 'A discipline referral was requested for public :type :reference and waits for a decision.',
    ],

    'acknowledgement' => [
        'subject' => 'Your :type was received',
        'greeting' => 'Thank you.',
        'received' => 'Your :type was received on :time.',
        'reference' => 'Reference number: :reference. Please keep it for any follow-up.',
        'no_tracking' => 'This message confirms receipt only; the institution will act on it internally.',
    ],

    'complaint_form' => [
        'gender' => 'sex',
        'id_type' => 'identity document type',
        'id_number' => 'identity document number',
        'alt_phone' => 'other phone number',
        'principal_name' => 'full name of the person you represent',
        'poa_reference' => 'power of attorney number',
        'poa_date' => 'power of attorney date',
        'remedy_sought' => 'decision or remedy you ask for',
        'declaration' => 'declaration',
        'prior_woreda_date' => 'date heard at woreda level',
        'prior_sub_city_date' => 'date heard at sub-city level',
        'other_pages' => 'number of pages of other documents',
        'sub_city' => 'sub-city',
        'woreda' => 'woreda',
    ],

    'tip_form' => [
        'suspect_name' => 'name of the person suspected',
        'suspect_unit' => 'work unit or level of responsibility',
        'suspect_location' => 'sub-city / woreda',
        'violation_other' => 'other violation',
        'evidence_description' => 'supporting evidence',
    ],

    'tip_suspect_invalid' => 'The chosen work unit or employee is not in this institution. Please choose again from the list.',

    'tracking' => [
        'not_found' => 'No Tip-off or complaint matches this reference and phone number. Check them and try again.',
    ],

    // ADR 0035: the hearing stages of a public complaint.
    'stages' => [
        'response_required' => 'Write the response the complainant will read.',
        'decision_required' => 'Choose whether you uphold or overturn the earlier decision.',
        'conflict' => 'Someone who decided an earlier stage cannot decide this appeal.',
        'not_open' => 'This decision cannot be answered now.',
        'appeal_period_running' => 'The complainant’s appeal period has not passed; the complaint cannot be closed yet.',
        'committee_name_required' => 'Enter the committee name.',
        'unit_stage_taken' => 'This institution already has an active unit for this stage.',
        'appeal_reason_required' => 'Say why you do not accept the decision, in at least 10 characters.',
        'verify_again' => 'For your security, look up your complaint again with its reference and phone number, then answer.',
        'accepted_done' => 'You accepted the decision; your complaint is closed.',
        'appealed_done' => 'Your appeal is recorded and sent to the next stage.',
        'history' => [
            'accepted' => 'The complainant accepted the decision.',
            'appealed_2' => 'The complainant appealed; sent to the appeal committee.',
            'appealed_3' => 'The complainant appealed; sent to the head of the institution.',
            'lapsed' => 'The appeal period passed with no answer; the complaint closed.',
        ],
    ],

    'validation' => [
        'service_required' => 'Please choose the service you received.',
        'rating_required' => 'Please choose a satisfaction rating.',
        'rating_range' => 'Please choose a rating between 1 and 5 stars.',
        'message_required' => 'Please describe what happened.',
        'comment_required' => 'Please tell us about the service you received.',
        'tip_type_required' => 'Please choose the type of Tip-off.',
        'tip_type_invalid' => 'Please choose one of the two Tip-off types.',
        'attachments_max' => 'You can attach up to :max files.',
        'attachment_type' => 'Only photos, videos, audio recordings and PDF files are accepted.',
        'attachment_size' => 'This file is too large.',
        'attachment_size_kind' => ':kind files must be :max MB or smaller.',
        'attachments_total' => 'All files together must be :max MB or smaller.',
        'incident_date_future' => 'The incident date cannot be in the future.',
        'name_required' => 'Please enter your name.',
        'contact_required' => 'Please enter your phone number.',
        'contact_invalid' => 'Please enter a valid phone number or e-mail address.',
        'phone_invalid' => 'Please enter a valid phone number.',
        'email_invalid' => 'Please enter a valid e-mail address.',
        'attachments_disabled' => 'Files cannot be attached at the moment.',
        'questionnaire_updated' => 'This form was updated while you were filling it in. Please review the questions and send again.',
        'office_invalid' => 'Please choose one of the offices listed.',
        'relevant_unit_invalid' => 'Please choose a valid work unit from this organization.',
        'relevant_unit_required' => 'Choose a relevant work unit or General / Not sure.',
        'service_date_future' => 'The service date cannot be in the future.',
        'service_date_too_old' => 'The service date must be within the last year.',
        'service_date_invalid' => 'Please enter a valid date.',
        'answer_required' => 'Please answer: :attribute',
        'answer_invalid' => 'Please choose one of the answers offered for: :attribute',
        'answer_too_long' => 'This answer is too long.',
    ],
];
