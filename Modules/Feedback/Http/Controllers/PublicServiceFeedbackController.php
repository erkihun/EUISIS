<?php

declare(strict_types=1);

namespace Modules\Feedback\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Phone\PublicContactPhone;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Feedback\Application\Services\EmployeeFeedbackTokenService;
use Modules\Feedback\Application\Services\OrganizationFeedbackQrService;
use Modules\Feedback\Application\Services\PublicEmployeeFeedbackIdentity;
use Modules\Feedback\Application\Services\PublicEvidencePolicy;
use Modules\Feedback\Application\Services\PublicFeedbackFormToken;
use Modules\Feedback\Application\Services\PublicFeedbackQuestionnaire;
use Modules\Feedback\Application\Services\PublicFeedbackSettings;
use Modules\Feedback\Application\Services\PublicFeedbackSubmissionService;
use Modules\Feedback\Application\Services\PublicFeedbackTargetResolver;
use Modules\Feedback\Application\Services\PublicOrganizationServiceContext;
use Modules\Feedback\Application\Services\PublicServiceFeedbackService;
use Modules\Feedback\Application\Services\PublicSubmissionPolicy;
use Modules\Feedback\Application\Services\TargetContext;
use Modules\Feedback\Contracts\Data\PublicFeedbackTargetType;
use Modules\Feedback\Contracts\Data\PublicTipType;
use Modules\Feedback\Contracts\Data\ServiceFeedbackType;
use Modules\Feedback\Domain\Models\EmployeeServiceFeedback;
use Modules\Feedback\Http\Requests\StorePublicServiceEntryRequest;
use Modules\Feedback\Http\Requests\StoreServiceFeedbackRequest;
use Throwable;

/**
 * Public Feedback, Tip-off (internal type `suggestion`) and Complaint — no
 * authentication.
 *
 * One experience for both QR kinds: the employee feedback QR
 * (/service-feedback/{token}) and the organization feedback QR
 * (/feedback/{token}). The token in the URL is the only credential; the
 * resolver turns it into the target server-side and nothing the browser
 * posts can replace it (brief §14, 17).
 *
 * Unknown, suspended, revoked and disabled tokens, inactive employees and
 * inactive organizations all produce the SAME "unavailable" page.
 * Distinguishing them would let anyone with a token list learn which targets
 * exist. Every submission resolves the token again, so a token revoked or an
 * employee leaving service while the form was open blocks the send. The
 * employee QR does not depend on the ID card's status.
 */
class PublicServiceFeedbackController extends Controller
{
    public function __construct(
        private readonly PublicServiceFeedbackService $feedback,
        private readonly EmployeeFeedbackTokenService $tokens,
        private readonly OrganizationFeedbackQrService $organizationCodes,
        private readonly PublicFeedbackTargetResolver $resolver,
        private readonly PublicFeedbackSubmissionService $submissions,
        private readonly PublicFeedbackFormToken $formTokens,
        private readonly PublicFeedbackSettings $settings,
        private readonly PublicSubmissionPolicy $policy,
        private readonly PublicFeedbackQuestionnaire $questionnaire,
        private readonly PublicOrganizationServiceContext $serviceContext,
    ) {}

    // ── Employee feedback QR ─────────────────────────────────────────────

    /** The page a scanned employee feedback QR opens. */
    public function show(Request $request, string $token): Response
    {
        return $this->render($request, PublicFeedbackTargetType::Employee, $token, null);
    }

    public function form(Request $request, string $token, string $type): Response
    {
        // Owner rule 2026-11-08: a Tip-off is given on the institution QR only, never on an employee's card.
        abort_if($type === ServiceFeedbackType::Suggestion->value, 404);

        return $this->render($request, PublicFeedbackTargetType::Employee, $token, $this->type($type));
    }

    public function store(StoreServiceFeedbackRequest $request, string $token): RedirectResponse
    {
        return $this->storeFor($request, PublicFeedbackTargetType::Employee, $token, ServiceFeedbackType::Feedback, legacyRedirect: $request->routeIs('service-feedback.store'));
    }

    public function storeTypedFeedback(StoreServiceFeedbackRequest $request, string $token): RedirectResponse
    {
        return $this->storeFor($request, PublicFeedbackTargetType::Employee, $token, ServiceFeedbackType::Feedback);
    }

    public function storeEntry(StorePublicServiceEntryRequest $request, string $token, string $type): RedirectResponse
    {
        // A Tip-off is given on the institution QR only.
        abort_if($type === ServiceFeedbackType::Suggestion->value, 404);

        return $this->storeFor($request, PublicFeedbackTargetType::Employee, $token, $this->entryType($type));
    }

    // ── Organization feedback QR ─────────────────────────────────────────

    public function showOrganization(Request $request, string $token): Response
    {
        return $this->render($request, PublicFeedbackTargetType::Organization, $token, null);
    }

    public function formOrganization(Request $request, string $token, string $type): Response
    {
        return $this->render($request, PublicFeedbackTargetType::Organization, $token, $this->type($type));
    }

    public function storeOrganizationFeedback(StoreServiceFeedbackRequest $request, string $token): RedirectResponse
    {
        return $this->storeFor($request, PublicFeedbackTargetType::Organization, $token, ServiceFeedbackType::Feedback);
    }

    public function storeOrganizationEntry(StorePublicServiceEntryRequest $request, string $token, string $type): RedirectResponse
    {
        return $this->storeFor($request, PublicFeedbackTargetType::Organization, $token, $this->entryType($type));
    }

    /**
     * Search the scanned institution's published services — used only when
     * its catalog is too large to send with the page. The token decides the
     * institution; an unknown, disabled or revoked token gets the same empty
     * answer as a search with no match, so the endpoint reveals nothing.
     */
    public function searchOrganizationServices(Request $request, string $token): JsonResponse
    {
        $context = $this->settings->enabled() ? $this->resolver->resolveOrganizationToken($token) : null;
        $term = is_string($request->query('q')) ? mb_substr($request->query('q'), 0, 100) : '';

        $items = $context?->organizationTargetId === null
            ? []
            : $this->serviceContext->searchServices($context->organizationTargetId, $term, app()->getLocale());

        return response()->json(['items' => $items])->header('Cache-Control', 'no-store');
    }

    /**
     * The staff of one work unit of the scanned institution (and the units
     * beneath it), for the Tip-off form's "person concerned" (owner request
     * 2026-11-08): name and post only, at most 20. The token decides the
     * institution; a unit outside it, or an unknown token, gets an empty list.
     */
    public function searchOrganizationStaff(Request $request, string $token): JsonResponse
    {
        $context = $this->settings->enabled() ? $this->resolver->resolveOrganizationToken($token) : null;
        $unitId = is_string($request->query('unit')) ? $request->query('unit') : '';
        $term = is_string($request->query('q')) ? mb_strtolower(trim(mb_substr($request->query('q'), 0, 60))) : '';

        $items = $context?->organizationTargetId === null || $unitId === '' || ! Str::isUuid($unitId)
            || $this->serviceContext->availableSuspectUnit($unitId, $context->organizationTargetId) === null
            ? []
            : $this->serviceContext->unitStaff($context->organizationTargetId, $unitId, $term, app()->getLocale());

        // The photo through a short-lived signed link (owner request 2026-11-08), never the storage path.
        $paths = $items === [] ? [] : $this->resolver->staffPhotoPaths($context->organizationTargetId, array_column($items, 'id'));
        $items = array_map(fn (array $item): array => $item + [
            'photo_url' => isset($paths[$item['id']]) ? URL::temporarySignedRoute(
                'public-feedback.organization.staff-photo',
                now()->addMinutes(30),
                ['token' => $token, 'employee' => $item['id'], 'v' => substr(hash('sha256', $paths[$item['id']]), 0, 16)],
                absolute: false,
            ) : null,
        ], $items);

        return response()->json(['items' => $items])->header('Cache-Control', 'no-store');
    }

    /**
     * The Tip-off's "person concerned", checked against the scanned institution:
     * a chosen unit must be one of its feedback units, a chosen employee must
     * serve in that unit now; the names stored are the institution's own.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>|string the cleaned input, or the field in error
     */
    private function checkTipSuspect(array $validated, string $organizationId): array|string
    {
        $tip = is_array($validated['tip_form'] ?? null) ? $validated['tip_form'] : null;
        if ($tip === null) {
            return $validated;
        }
        $unitId = (string) ($tip['suspect_unit_id'] ?? '');
        $employeeId = (string) ($tip['suspect_employee_id'] ?? '');
        if ($unitId !== '') {
            $unit = $this->serviceContext->availableSuspectUnit($unitId, $organizationId);
            if ($unit === null) {
                return 'tip_form.suspect_unit_id';
            }
            $tip['suspect_unit'] = app()->getLocale() === 'am' && filled($unit->name_am) ? $unit->name_am : $unit->name_en;
        }
        if ($employeeId !== '') {
            $match = $unitId === '' ? null : collect($this->serviceContext->unitStaff($organizationId, $unitId, '', app()->getLocale(), 2000, false))->firstWhere('id', $employeeId);
            if ($match === null) {
                return 'tip_form.suspect_employee_id';
            }
            $tip['suspect_name'] = $match['name'];
        }
        $validated['tip_form'] = $tip;

        return $validated;
    }

    // ── Shared ───────────────────────────────────────────────────────────

    private function render(Request $request, PublicFeedbackTargetType $kind, string $token, ?ServiceFeedbackType $type): Response
    {
        // Brief §93: a type the policy has switched off has no form.
        if ($type !== null && ! $this->settings->typeEnabled($type)) {
            abort(404);
        }

        $context = $this->settings->enabled() ? $this->resolve($kind, $token) : null;
        $links = $this->links($kind, $token);

        if ($context === null) {
            if ($this->settings->enabled()) {
                $this->feedback->auditBlockedScan($request);
            }

            return Inertia::render('Public/ServiceFeedback', [
                'available' => false,
                'token' => $token,
                'target' => null,
                'links' => $links,
                'serviceTypes' => [],
                'submitted' => false,
                'type' => null,
                'reference' => null,
                'receipt' => null,
                'formToken' => null,
                'enabledTypes' => $this->offeredTypes($kind),
                ...$this->formContract(),
                ...$this->organizationForm(null, null, 'en'),
                'call' => null,
            ]);
        }

        $this->recordScan($context);

        $locale = app()->getLocale();
        $receipt = $request->session()->get('feedback_receipt');
        $receiptContext = $request->session()->get('feedback_receipt_context');
        $receiptMatches = is_array($receipt)
            && is_string($receiptContext)
            && hash_equals($this->receiptContext($kind, $token), $receiptContext)
            && ($type === null || ($receipt['type'] ?? null) === $type->value);
        $receipt = $receiptMatches ? $receipt : null;

        return Inertia::render('Public/ServiceFeedback', [
            'available' => true,
            'token' => $token,
            // Employee: photo and full name only (PublicEmployeeFeedbackIdentity). Organization: unchanged.
            'target' => $context->targetType === PublicFeedbackTargetType::Employee
                ? PublicEmployeeFeedbackIdentity::fromContext($context, $token, $locale)->toArray()
                : $context->publicDisplay($locale),
            'links' => $links,
            'serviceTypes' => $context->targetType === PublicFeedbackTargetType::Employee
                ? $this->feedback->serviceOptions($context->contextPositionId, $locale)
                : [],
            'submitted' => $receiptMatches && (bool) $request->session()->get('feedback_submitted', false),
            'type' => $type?->value,
            'reference' => $receipt['reference'] ?? null,
            'receipt' => $receipt,
            'formToken' => $type === null ? null : $this->formTokens->issue(),
            'enabledTypes' => $this->offeredTypes($kind),
            ...$this->formContract(),
            ...$this->organizationForm($context, $type, $locale),
            /*
             * The Call action: the institution's validated public number as a
             * tel: link and a readable form — the scanned institution, or the
             * one the scanned employee serves now. Never the employee's own
             * number. Null (no Call button) when none is set or it is invalid.
             */
            'call' => PublicContactPhone::parse($context->extras['public_contact_phone'] ?? null)?->toPublicArray(),
        ]);
    }

    private function storeFor(Request $request, PublicFeedbackTargetType $kind, string $token, ServiceFeedbackType $type, bool $legacyRedirect = false): RedirectResponse
    {
        if (! $this->settings->typeEnabled($type)) {
            abort(404);
        }

        $links = $this->links($kind, $token);

        if (! $this->settings->enabled()) {
            return redirect()->to($links['landing']);
        }

        $context = $this->resolve($kind, $token);

        if ($context === null) {
            $this->feedback->auditBlockedScan($request);

            // Same generic outcome as a scan of an unknown token.
            return redirect()->to($links['landing']);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /*
         * Re-check a chosen service against the employee's own position. The
         * dropdown narrowed the options, but a submission is just a POST — a
         * caller can name any service id, including one belonging to a
         * different role, so the server decides what this officer is rated on.
         */
        // Whether Feedback must name a service at all (a post with none configured is still
        // ratable) is decided by StoreServiceFeedbackRequest::after(), with the other rules.
        if ($context->targetType === PublicFeedbackTargetType::Employee
            && ! empty($validated['position_service_id'])
            && ! $this->feedback->serviceIsAvailable((string) $validated['position_service_id'], $context->contextPositionId)) {
            return back()->withErrors(['position_service_id' => __('service-feedback.service_not_provided')]);
        }

        // Service information is checked against the institution the token resolved to, never one the browser names.
        if ($context->targetType === PublicFeedbackTargetType::Organization && $context->organizationTargetId !== null) {
            if (! empty($validated['service_id']) && $this->serviceContext->availableService((string) $validated['service_id'], $context->organizationTargetId) === null) {
                return back()->withErrors(['service_id' => __('service-feedback.service_not_provided')]);
            }

            if (! empty($validated['organization_unit_id']) && $this->serviceContext->availableFeedbackUnit((string) $validated['organization_unit_id'], $context->organizationTargetId) === null) {
                return back()->withErrors(['organization_unit_id' => __('service-feedback.validation.relevant_unit_invalid')]);
            }

            if ($type === ServiceFeedbackType::Suggestion) {
                $checked = $this->checkTipSuspect($validated, $context->organizationTargetId);
                if (is_string($checked)) {
                    return back()->withErrors([$checked => __('service-feedback.tip_suspect_invalid')]);
                }
                $validated = $checked;
            }

            // The current public form always sends an explicit answer. Treat
            // legacy posts that predate this field as GENERAL so they remain
            // readable and submit safely during a rolling deployment.
            if ($type !== ServiceFeedbackType::Feedback
                && $this->serviceContext->hasFeedbackUnits($context->organizationTargetId)
                && empty($validated['organization_unit_id'])
                && array_key_exists('unit_selection_mode', $validated)
                && ($validated['unit_selection_mode'] ?? null) !== 'GENERAL') {
                return back()->withErrors(['organization_unit_id' => __('service-feedback.validation.relevant_unit_required')]);
            }
        }

        $formToken = isset($validated['form_token']) ? (string) $validated['form_token'] : null;

        if ($formToken !== null && ! $this->formTokens->consume($formToken)) {
            return back()->withErrors(['form_token' => __('service-feedback.form_replayed')]);
        }

        try {
            $entry = $this->submissions->submit($context, $type, $validated, $request);
        } catch (ValidationException $exception) {
            $this->restoreFormToken($formToken);

            throw $exception;
        } catch (Throwable $exception) {
            $this->restoreFormToken($formToken);

            // Brief §76–78: storage or database trouble rolls the submission back (nothing is kept) and the
            // citizen is told to try again. A query exception embeds the bound values, so it is logged by class
            // and SQLSTATE only; the citizen's words never reach the log.
            if ($exception instanceof QueryException) {
                Log::error('Public feedback submission failed', ['exception' => $exception::class, 'sqlstate' => (string) $exception->getCode(), 'target' => $context->targetType->value]);
            } else {
                report($exception);
            }

            return back()->withErrors(['message' => __('service-feedback.submission_failed')])->withInput($request->except('attachments'));
        }

        return redirect()->to($legacyRedirect ? $links['landing'] : $links[$type->value])
            ->with('feedback_submitted', true)
            ->with('feedback_receipt', $this->receipt($entry, $context))
            ->with('feedback_receipt_context', $this->receiptContext($kind, $token));
    }

    /**
     * What each form asks, from the one policy matrix, and what evidence it
     * takes. The page renders from this; validation enforces the same object.
     *
     * @return array{requirements: array<string, array<string, bool|string>>, evidence: array<string, mixed>, tipTypes: list<string>}
     */
    private function formContract(): array
    {
        $requirements = [];
        foreach (ServiceFeedbackType::cases() as $type) {
            $requirements[$type->value] = $this->policy->for($type, $this->settings->allowAttachmentsFor($type))->toPublicArray();
        }

        return [
            'requirements' => $requirements,
            'evidence' => PublicEvidencePolicy::toPublicArray(),
            'tipTypes' => PublicTipType::values(),
        ];
    }

    /**
     * What the organization form adds to a typed form page: the questionnaire
     * of this type, the institution's services (or a search link, or nothing
     * for free text) and its offices. Empty on the landing, on the employee
     * QR and on an unavailable page.
     *
     * @return array{questionnaire: array<string, mixed>|null, serviceOptions: array<string, mixed>, offices: list<array{id: string, name: string}>}
     */
    private function organizationForm(?TargetContext $context, ?ServiceFeedbackType $type, string $locale): array
    {
        if ($context === null || $type === null || $context->targetType !== PublicFeedbackTargetType::Organization || $context->organizationTargetId === null) {
            return ['questionnaire' => null, 'serviceOptions' => ['mode' => 'none', 'items' => []], 'offices' => []];
        }

        return [
            'questionnaire' => $this->questionnaire->toPublicArray($type, $locale),
            'serviceOptions' => $this->serviceContext->serviceOptions($context->organizationTargetId, $locale),
            // Kept as `offices` for a non-breaking Inertia rollout. Values are
            // now the safe, explicit public work-unit list.
            'offices' => $this->serviceContext->feedbackUnitOptions($context->organizationTargetId, $locale),
            // The Tip-off's person concerned: every active unit of the institution.
            'suspectUnits' => $type === ServiceFeedbackType::Suggestion ? $this->serviceContext->suspectUnitOptions($context->organizationTargetId, $locale) : [],
        ];
    }

    private function receiptContext(PublicFeedbackTargetType $kind, string $token): string
    {
        return hash('sha256', $kind->value."\0".$token);
    }

    private function restoreFormToken(?string $token): void
    {
        if ($token === null) {
            return;
        }

        try {
            $this->formTokens->restore($token);
        } catch (Throwable $exception) {
            Log::warning('Public feedback form token could not be restored', ['exception' => $exception::class]);
        }
    }

    private function resolve(PublicFeedbackTargetType $kind, string $token): ?TargetContext
    {
        return $kind === PublicFeedbackTargetType::Employee
            ? $this->resolver->resolveEmployeeToken($token)
            : $this->resolver->resolveOrganizationToken($token);
    }

    /** The context was just resolved; count the scan on that record without resolving the token again. */
    private function recordScan(TargetContext $context): void
    {
        if ($context->sourceId === null) {
            return;
        }

        $context->targetType === PublicFeedbackTargetType::Employee
            ? $this->tokens->recordScanById($context->sourceId)
            : $this->organizationCodes->recordScanById($context->sourceId);
    }

    /**
     * Every URL the page needs, built here so the page never assembles one.
     *
     * @return array<string, string>
     */
    private function links(PublicFeedbackTargetType $kind, string $token): array
    {
        if ($kind === PublicFeedbackTargetType::Employee) {
            return [
                'landing' => route('service-feedback.show', $token),
                'feedback' => route('service-feedback.form', ['token' => $token, 'type' => 'feedback']),
                'suggestion' => route('service-feedback.form', ['token' => $token, 'type' => 'suggestion']),
                'complaint' => route('service-feedback.form', ['token' => $token, 'type' => 'complaint']),
                'submitFeedback' => route('service-feedback.feedback.store', $token),
                'submitSuggestion' => route('service-feedback.entry.store', ['token' => $token, 'type' => 'suggestion']),
                'submitComplaint' => route('service-feedback.entry.store', ['token' => $token, 'type' => 'complaint']),
            ];
        }

        return [
            'landing' => route('public-feedback.organization.show', $token),
            'feedback' => route('public-feedback.organization.form', ['token' => $token, 'type' => 'feedback']),
            'suggestion' => route('public-feedback.organization.form', ['token' => $token, 'type' => 'suggestion']),
            'complaint' => route('public-feedback.organization.form', ['token' => $token, 'type' => 'complaint']),
            'submitFeedback' => route('public-feedback.organization.feedback.store', $token),
            'submitSuggestion' => route('public-feedback.organization.entry.store', ['token' => $token, 'type' => 'suggestion']),
            'submitComplaint' => route('public-feedback.organization.entry.store', ['token' => $token, 'type' => 'complaint']),
            'serviceSearch' => route('public-feedback.organization.services', $token),
            'staffSearch' => route('public-feedback.organization.staff', $token),
        ];
    }

    /**
     * What the thank-you page may show (brief §42): the type, the target as
     * the visitor saw it, the reference, and when. Never an internal id.
     *
     * @return array<string, string|null>
     */
    private function receipt(EmployeeServiceFeedback $entry, TargetContext $context): array
    {
        return [
            'type' => $entry->type->value,
            'target_type' => $context->targetType->value,
            'target_name' => (string) $context->publicDisplay(app()->getLocale())['display_name'],
            'reference' => $entry->reference_number,
            'tip_type' => $entry->tip_type?->value,
            'submitted_at' => $entry->submitted_at?->toIso8601String(),
        ];
    }

    /**
     * The types a QR offers: the institution QR all enabled ones; an
     * employee's card never a Tip-off (owner rule 2026-11-08).
     *
     * @return list<string>
     */
    private function offeredTypes(PublicFeedbackTargetType $kind): array
    {
        $types = $this->settings->enabledTypes();

        return $kind === PublicFeedbackTargetType::Employee
            ? array_values(array_filter($types, fn (string $type): bool => $type !== ServiceFeedbackType::Suggestion->value))
            : $types;
    }

    private function type(string $type): ServiceFeedbackType
    {
        abort_unless(in_array($type, array_column(ServiceFeedbackType::cases(), 'value'), true), 404);

        return ServiceFeedbackType::from($type);
    }

    private function entryType(string $type): ServiceFeedbackType
    {
        abort_unless(in_array($type, ['suggestion', 'complaint'], true), 404);

        return ServiceFeedbackType::from($type);
    }
}
