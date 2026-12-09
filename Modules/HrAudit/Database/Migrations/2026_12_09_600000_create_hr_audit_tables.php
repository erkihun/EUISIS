<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Human resource audit (ADR 0070, Modules/HrAudit/README.md).
 *
 *   hr_audit_settings            one row: which work unit is the audit unit, the time limits, the automatic checks
 *   hr_audit_checklist_items     the standing checklist, by area of human resource work
 *   hr_audit_plans               the yearly audit plan, one per fiscal year
 *   hr_audit_engagements         one audit of one institution: planned, fieldwork, reported, closed
 *   hr_audit_engagement_members  the audit team
 *   hr_audit_engagement_checks   the checklist as copied into one audit, with what was found
 *   hr_audit_samples             the employees drawn for review in one audit
 *   hr_audit_findings            what the audit found, the institution's answer and the correction
 *   hr_audit_finding_events      every step of a finding, in order
 *   hr_audit_attachments         evidence attached to a finding by either side
 *   hr_audit_observations        what the automatic checks noticed, until an auditor decides
 *
 * Nothing here is deleted with an employee: a sample and a finding keep the
 * employee's number and name as written at the time, and only the link is
 * cleared. Observations are derived from the records, so they go with them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_audit_settings', function (Blueprint $table): void {
            $table->id();
            // The institution that holds the audit work unit, and the unit itself (one unit of the structure).
            $table->foreignUuid('audit_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignUuid('audit_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->unsignedSmallInteger('response_days')->default(15);
            $table->unsignedSmallInteger('reminder_days')->default(7);
            $table->unsignedSmallInteger('escalation_days')->default(30);
            $table->unsignedTinyInteger('retirement_age')->default(60);
            $table->unsignedTinyInteger('minimum_age')->default(18);
            $table->unsignedSmallInteger('max_upload_mb')->default(10);
            // Codes of the automatic checks switched off; null or empty means all run.
            $table->json('disabled_rules')->nullable();
            // When the automatic checks last ran, and what each one counted.
            $table->timestamp('checks_run_at')->nullable();
            $table->json('checks_summary')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_audit_checklist_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('area', 24);
            $table->string('code', 48)->unique();
            $table->string('text_en', 500);
            $table->string('text_am', 500);
            $table->string('legal_reference', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['area', 'is_active'], 'hr_audit_checklist_area_idx');
        });

        Schema::create('hr_audit_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The Ethiopian fiscal year the plan is for, as the bureau writes it (for example 2018).
            $table->unsignedSmallInteger('fiscal_year')->unique();
            $table->string('title', 200);
            $table->string('note', 2000)->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_audit_engagements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 16)->unique();
            $table->foreignUuid('plan_id')->nullable()->constrained('hr_audit_plans')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('type', 16)->default('regular');
            $table->string('title', 200);
            $table->json('areas');
            // The period of human resource work the audit looks at.
            $table->date('period_from');
            $table->date('period_to');
            $table->date('planned_start');
            $table->date('planned_end');
            $table->string('status', 16)->default('planned');
            // Why an audit outside the yearly plan was opened.
            $table->string('special_reason', 1000)->nullable();
            // The letter that told the institution the audit was coming.
            $table->string('notice_reference', 100)->nullable();
            $table->date('notified_on')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('response_due_on')->nullable();
            $table->text('summary')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closure_note', 2000)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'hr_audit_engagements_org_status_idx');
            $table->index(['status', 'planned_start'], 'hr_audit_engagements_status_start_idx');
        });

        Schema::create('hr_audit_engagement_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('engagement_id')->constrained('hr_audit_engagements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_lead')->default(false);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['engagement_id', 'user_id'], 'hr_audit_members_unique');
        });

        Schema::create('hr_audit_engagement_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('engagement_id')->constrained('hr_audit_engagements')->cascadeOnDelete();
            $table->foreignUuid('checklist_item_id')->nullable()->constrained('hr_audit_checklist_items')->nullOnDelete();
            // The item as it read when the audit started: later edits of the checklist do not rewrite an audit.
            $table->string('area', 24);
            $table->string('code', 48);
            $table->string('text_en', 500);
            $table->string('text_am', 500);
            $table->string('legal_reference', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->string('result', 20)->default('pending');
            $table->unsignedInteger('sample_size')->nullable();
            $table->unsignedInteger('exceptions_count')->nullable();
            $table->string('note', 2000)->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['engagement_id', 'code'], 'hr_audit_checks_unique');
        });

        Schema::create('hr_audit_samples', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('engagement_id')->constrained('hr_audit_engagements')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employee_number', 64)->nullable();
            $table->string('employee_name', 255);
            $table->string('outcome', 16)->default('pending');
            $table->string('note', 2000)->nullable();
            $table->foreignId('drawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['engagement_id', 'employee_id'], 'hr_audit_samples_unique');
        });

        Schema::create('hr_audit_findings', function (Blueprint $table): void {
            $table->uuid('id');
            // Declared before this table's own foreign keys: PostgreSQL adds a
            // fluent ->primary() after them, and a self-reference then has no key.
            $table->primary('id');
            $table->string('number', 16)->unique();
            $table->foreignUuid('engagement_id')->constrained('hr_audit_engagements')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('area', 24);
            $table->string('severity', 16);
            $table->string('title', 255);
            // What was found, the rule it breaks, why it happened, what it costs, what to do.
            $table->text('condition');
            $table->string('criteria', 1000)->nullable();
            $table->text('cause')->nullable();
            $table->text('effect')->nullable();
            $table->text('recommendation');
            // The employee the finding is about, when it is about one person.
            $table->foreignUuid('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employee_number', 64)->nullable();
            $table->string('employee_name', 255)->nullable();
            $table->foreignUuid('check_id')->nullable()->constrained('hr_audit_engagement_checks')->nullOnDelete();
            // The checklist code or automatic check the finding came from; repeats are matched on it.
            $table->string('source_code', 64)->nullable();
            $table->foreignUuid('repeat_of_id')->nullable()->constrained('hr_audit_findings')->nullOnDelete();
            $table->string('status', 16)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->date('response_due_on')->nullable();
            $table->string('response_decision', 16)->nullable();
            $table->text('response_text')->nullable();
            $table->text('action_plan')->nullable();
            $table->string('action_owner', 255)->nullable();
            $table->date('action_due_on')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            // The auditor's last word to the institution (why an answer or a correction was sent back).
            $table->text('review_note')->nullable();
            $table->text('implementation_note')->nullable();
            $table->foreignId('implemented_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('implemented_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('closure_note')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'hr_audit_findings_org_status_idx');
            $table->index(['engagement_id', 'status'], 'hr_audit_findings_engagement_idx');
            $table->index(['status', 'response_due_on'], 'hr_audit_findings_response_due_idx');
            $table->index(['status', 'action_due_on'], 'hr_audit_findings_action_due_idx');
            $table->index(['organization_id', 'source_code'], 'hr_audit_findings_source_idx');
        });

        Schema::create('hr_audit_finding_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('finding_id')->constrained('hr_audit_findings')->cascadeOnDelete();
            $table->string('event', 32);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->text('note')->nullable();
            // Which side acted, so the institution's page never has to guess from a user's roles.
            $table->string('side', 16);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['finding_id', 'id'], 'hr_audit_finding_events_idx');
        });

        Schema::create('hr_audit_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('finding_id')->constrained('hr_audit_findings')->cascadeOnDelete();
            $table->string('side', 16);
            $table->string('disk', 32);
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['finding_id', 'side'], 'hr_audit_attachments_finding_idx');
        });

        Schema::create('hr_audit_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('rule_code', 64);
            $table->string('area', 24);
            $table->string('severity', 16);
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->nullable()->constrained('employees')->cascadeOnDelete();
            // What the check is about: "employee:<id>", "position:<id>" ... One row per rule and subject.
            $table->string('subject_key', 100);
            $table->json('detail')->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            // The run of the checks that last saw it; a row the latest run did not see is resolved.
            $table->string('seen_run', 26)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('dismiss_reason', 1000)->nullable();
            $table->foreignUuid('finding_id')->nullable()->constrained('hr_audit_findings')->nullOnDelete();
            $table->timestamps();

            $table->unique(['rule_code', 'subject_key'], 'hr_audit_observations_unique');
            $table->index(['organization_id', 'status'], 'hr_audit_observations_org_status_idx');
            $table->index(['status', 'rule_code'], 'hr_audit_observations_status_rule_idx');
        });

        $now = now();
        $order = 0;
        DB::table('hr_audit_checklist_items')->insert(array_map(static function (array $item) use ($now, &$order): array {
            [$area, $code, $en, $am] = $item;

            return [
                'id' => (string) Str::uuid(), 'area' => $area, 'code' => $code, 'text_en' => $en, 'text_am' => $am,
                'legal_reference' => null, 'sort_order' => ($order += 10), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
        }, self::CHECKLIST));
    }

    public function down(): void
    {
        foreach ([
            'hr_audit_observations', 'hr_audit_attachments', 'hr_audit_finding_events', 'hr_audit_findings', 'hr_audit_samples',
            'hr_audit_engagement_checks', 'hr_audit_engagement_members', 'hr_audit_engagements', 'hr_audit_plans',
            'hr_audit_checklist_items', 'hr_audit_settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * The starting checklist: what an audit asks in each area. The legal
     * reference of each item is left empty for the audit unit to fill in from
     * the proclamation, regulation or directive it applies.
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string}>
     */
    private const CHECKLIST = [
        ['recruitment', 'REC-01', 'Each vacancy that was filled had been approved in the structure and announced before it was filled.', 'የተሞላ እያንዳንዱ ክፍት የሥራ መደብ በመዋቅሩ የጸደቀ እና ከመሞላቱ በፊት ማስታወቂያ የወጣበት ነው።'],
        ['recruitment', 'REC-02', 'The person hired meets the education and experience the position requires, and the proof is on file.', 'የተቀጠረው ሰው የሥራ መደቡ የሚጠይቀውን የትምህርት ደረጃና የሥራ ልምድ ያሟላል፤ ማስረጃውም በማህደሩ ይገኛል።'],
        ['recruitment', 'REC-03', 'The selection was made by the committee the rules name, and its minutes are signed and kept.', 'ምርጫው የተካሄደው ደንቡ በሚጠቅሰው ኮሚቴ ነው፤ ቃለ ጉባኤውም ተፈርሞ ተቀምጧል።'],
        ['recruitment', 'REC-04', 'The probation period was followed up and the confirmation or termination was decided on time.', 'የሙከራ ጊዜው ክትትል ተደርጎበታል፤ የቋሚነት ወይም የስንብት ውሳኔውም በወቅቱ ተሰጥቷል።'],
        ['placement', 'PLA-01', 'Every employee serves on an approved position of the structure, and one position holds one employee.', 'እያንዳንዱ ሠራተኛ በመዋቅሩ በጸደቀ የሥራ መደብ ላይ ተመድቧል፤ አንድ የሥራ መደብ የያዘውም አንድ ሠራተኛ ብቻ ነው።'],
        ['placement', 'PLA-02', 'Acting assignments were given in writing, to a qualified employee, and did not last longer than the rules allow.', 'የተጠባባቂነት ምደባዎች በጽሑፍ፣ ብቃት ላለው ሠራተኛ የተሰጡ ናቸው፤ ደንቡ ከሚፈቅደው ጊዜም አላለፉም።'],
        ['promotion', 'PRO-01', 'Each promotion was competed for among the employees who qualified, and the result is recorded.', 'እያንዳንዱ የደረጃ ዕድገት መስፈርቱን በሚያሟሉ ሠራተኞች መካከል በውድድር የተሰጠ ነው፤ ውጤቱም ተመዝግቧል።'],
        ['promotion', 'PRO-02', 'The promoted employee met the required service, performance result and discipline record on the date of promotion.', 'ዕድገት ያገኘው ሠራተኛ በዕድገቱ ቀን የሚጠየቀውን የአገልግሎት ዘመን፣ የሥራ አፈጻጸም ውጤት እና የዲሲፕሊን ሁኔታ አሟልቷል።'],
        ['transfer', 'TRA-01', 'Each transfer has a written request or decision, the consent the rules require and a release from the sending institution.', 'እያንዳንዱ ዝውውር የጽሑፍ ጥያቄ ወይም ውሳኔ፣ ደንቡ የሚጠይቀው ስምምነት እና ከላኪው ተቋም የመልቀቂያ ደብዳቤ አለው።'],
        ['transfer', 'TRA-02', 'The personnel file of each transferred employee was sent to, and received by, the institution the employee now serves.', 'የእያንዳንዱ የተዛወረ ሠራተኛ ማህደር ሠራተኛው አሁን ወደሚያገለግልበት ተቋም ተልኳል፤ ተቋሙም ተረክቦታል።'],
        ['records', 'RCD-01', 'Every employee has a personnel file, and the file holds the documents the rules require.', 'እያንዳንዱ ሠራተኛ ማህደር አለው፤ ማህደሩም ደንቡ የሚጠይቃቸውን ሰነዶች ይዟል።'],
        ['records', 'RCD-02', 'The employee record in the system agrees with the documents in the file: name, date of birth, education, date of employment.', 'በሥርዓቱ ያለው የሠራተኛ መረጃ በማህደሩ ካሉ ሰነዶች ጋር ይስማማል፤ ስም፣ የትውልድ ቀን፣ የትምህርት ደረጃ እና የቅጥር ቀን።'],
        ['records', 'RCD-03', 'Education certificates were checked for authenticity where the rules require it.', 'ደንቡ በሚጠይቅበት ሁኔታ የትምህርት ማስረጃዎች ትክክለኛነት ተጣርቷል።'],
        ['pay', 'PAY-01', 'The salary of each employee is the one the scale gives for the grade and step of the position held.', 'የእያንዳንዱ ሠራተኛ ደመወዝ ለያዘው የሥራ መደብ ደረጃና እርከን የደመወዝ ስኬሉ የሚሰጠው ነው።'],
        ['pay', 'PAY-02', 'Each allowance is paid on a written decision, to an employee entitled to it, for the period it covers.', 'እያንዳንዱ አበል በጽሑፍ ውሳኔ፣ መብት ላለው ሠራተኛ እና ለሚሸፍነው ጊዜ ብቻ ተከፍሏል።'],
        ['pay', 'PAY-03', 'Step increases were given on the date they fell due and only to employees whose performance allowed it.', 'የእርከን ጭማሪዎች በሚገባቸው ቀን እና የሥራ አፈጻጸማቸው ለሚፈቅድላቸው ሠራተኞች ብቻ ተሰጥተዋል።'],
        ['leave', 'LEA-01', 'Leave was requested and approved before it was taken, and no employee took more than the balance allowed.', 'ፈቃድ ከመወሰዱ በፊት ተጠይቆ ጸድቋል፤ ማንም ሠራተኛ ከቀሪ ሂሳቡ በላይ አልወሰደም።'],
        ['leave', 'LEA-02', 'Sick, maternity and other special leave is supported by the certificate or document the rules require.', 'የሕመም፣ የወሊድ እና ሌሎች ልዩ ፈቃዶች ደንቡ በሚጠይቀው የምስክር ወረቀት ወይም ሰነድ የተደገፉ ናቸው።'],
        ['discipline', 'DIS-01', 'Each disciplinary case was opened, investigated and decided within the time the rules set, by the body the rules name.', 'እያንዳንዱ የዲሲፕሊን ጉዳይ ደንቡ በወሰነው ጊዜ ውስጥ እና ደንቡ በሚጠቅሰው አካል ተከፍቶ፣ ተጣርቶ ተወስኗል።'],
        ['discipline', 'DIS-02', 'The employee was told the charge in writing and was heard before the decision.', 'ሠራተኛው ክሱ በጽሑፍ ተገልጾለታል፤ ከውሳኔው በፊትም ሐሳቡን እንዲያቀርብ ዕድል አግኝቷል።'],
        ['discipline', 'DIS-03', 'Grievances were answered within the time the rules set, and the answer is on record.', 'ቅሬታዎች ደንቡ በወሰነው ጊዜ ውስጥ ምላሽ አግኝተዋል፤ ምላሹም ተመዝግቧል።'],
        ['performance', 'PER-01', 'Every employee had a performance plan for the period and was evaluated on it at the times the rules set.', 'እያንዳንዱ ሠራተኛ ለወቅቱ የሥራ አፈጻጸም ዕቅድ ነበረው፤ ደንቡ በወሰናቸው ጊዜያትም በዕቅዱ መሠረት ተመዝኗል።'],
        ['performance', 'PER-02', 'The employee saw the evaluation result and signed it, or the refusal to sign is recorded.', 'ሠራተኛው የምዘና ውጤቱን አይቶ ፈርሟል፤ ወይም ለመፈረም ፈቃደኛ አለመሆኑ ተመዝግቧል።'],
        ['separation', 'SEP-01', 'Employees who reached retirement age were retired on time, or the extension of service was decided by the body the rules name.', 'የጡረታ ዕድሜ የደረሱ ሠራተኞች በወቅቱ በጡረታ ተሰናብተዋል፤ ወይም የአገልግሎት ማራዘሚያው ደንቡ በሚጠቅሰው አካል ተወስኗል።'],
        ['separation', 'SEP-02', 'Each resignation, termination or death in service has the decision and the clearance on file, and pay stopped on the right date.', 'እያንዳንዱ የሥራ መልቀቅ፣ ስንብት ወይም በሥራ ላይ እያለ መሞት ውሳኔው እና የንብረት ርክክብ ማረጋገጫው በማህደር አለው፤ ደመወዙም በትክክለኛው ቀን ቆሟል።'],
    ];
};
