<?php

namespace App\Http\Controllers\Employee;

use App\Actions\Audit\WriteAuditLogAction;
use App\Contracts\Identity\NationalIdentityProvider;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\UpdateSelfServiceProfileRequest;
use App\Http\Resources\EmployeeSelfServiceResource;
use App\Models\EmployeeCorrectionRequest;
use App\Models\EmployeeDocument;
use App\Services\Employees\EmployeeContactVerificationService;
use App\Services\Employees\EmployeeProfileUpdateService;
use App\Services\Employees\EmployeeSelfServicePolicy;
use App\Services\Telegram\TelegramLinkService;
use App\Support\NotificationPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Grievance\Contracts\CommitteeSeats;
use Modules\IdCards\Contracts\DigitalCards;
use Modules\IdCards\Contracts\EmployeeCards;

class EmployeeSelfServiceController extends Controller
{
    public function page(Request $request, EmployeeProfileUpdateService $profiles, EmployeeCards $cards)
    {
        $section = $request->route()->defaults['section'] ?? 'profile';

        // Account security lives on My Profile, in its "Account & sign-in" block.
        if ($section === 'security') {
            return redirect()->to(route('employee.profile').'#account');
        }

        $employee = $profiles->employee($request->user());
        $employee->load('currentAssignment.organization', 'currentAssignment.organizationUnit', 'currentAssignment.position');
        $card = $cards->current((string) $employee->id);
        $user = $request->user();

        return Inertia::render('Employee/SelfService', [
            'section' => $section,
            'profile' => (new EmployeeSelfServiceResource($employee))->resolve($request),
            'field_policy' => app(EmployeeSelfServicePolicy::class)->fields($employee, $card?->printedFields ?? []),
            'card' => $card ? [
                'card_number' => $card->cardNumber, 'status' => $card->status,
                'issued_at' => $card->issuedAt, 'expires_at' => $card->expiresAt,
                'reprint_required' => $card->reprintRequired,
                'changed_fields' => array_map(fn ($field) => __('employee-portal.fields.'.$field), $card->reprintReasons),
                // Keys only, so the browser can name them in its own language.
                'changed_field_keys' => $card->reprintReasons,
                'snapshot_available' => $card->snapshotAvailable,
            ] : null,
            // The holder's own card for the screen. Only on its own page: it
            // carries the card's QR and two full pictures.
            'digital_card' => $section === 'id-card' ? $this->digitalCard((string) $employee->id) : null,
            'documents' => $section === 'documents' ? $employee->documents()->latest()->get()->map(fn ($doc) => ['id' => $doc->id, 'type' => $doc->document_type, 'created_at' => $doc->created_at?->toDateString()]) : [],
            'corrections' => $section === 'requests' ? EmployeeCorrectionRequest::query()->where('employee_id', $employee->id)->latest()->limit(100)->get()->map(fn ($correction) => ['id' => $correction->id, 'field' => __('employee-portal.fields.'.$correction->field), 'field_key' => $correction->field, 'status' => $correction->status, 'created_at' => $correction->created_at?->toDateString()]) : [],
            'notifications' => $section === 'notifications' ? $request->user()->notifications()->latest()->limit(100)->get()->map(fn ($notification) => NotificationPresenter::present($notification, NotificationPresenter::locale($request))) : [],
            // Telegram notices (ADR 0060): null while Telegram is off and nothing is linked.
            'telegram' => $section === 'notifications' ? app(TelegramLinkService::class)->state($user) : null,
            // Both languages: the portal language is switched in the browser
            // without a round trip, so the page picks the set it needs.
            'labels' => ['en' => trans('employee-portal', [], 'en'), 'am' => trans('employee-portal', [], 'am')],
            'correction_fields' => EmployeeSelfServicePolicy::CORRECTIONS,
            // The committees this person sits or sat on (ADR 0043).
            'committee_memberships' => $section === 'profile' ? app(CommitteeSeats::class)->membershipsOf((string) $employee->getKey()) : [],
            // Identity confirmed with Fayda (ADR 0058). The button shows only once the connection is on.
            'national_identity' => $section === 'profile' ? [
                'enabled' => app(NationalIdentityProvider::class)->isEnabled(),
                'verified_at' => $employee->national_id_verified_at?->toIso8601String(),
                'method' => $employee->national_id_verified_method,
            ] : null,
            // The sign-in account, shown on My Profile. No secrets: whether
            // two-factor is on, never its secret or recovery codes.
            'account' => $section === 'profile' ? [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames()->values()->all(),
                'status' => $user->status,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'mfa_enabled' => $user->hasMfaEnabled(),
                'mfa_required' => $user->requiresMfa(),
            ] : null,
        ]);
    }

    /** @return array<string, string>|null */
    private function digitalCard(string $employeeId): ?array
    {
        $card = app(DigitalCards::class)->forHolder($employeeId);

        return $card === null ? null : [
            'card_number' => $card->cardNumber,
            'orientation' => $card->orientation,
            'front_image' => $card->frontImage,
            'back_image' => $card->backImage,
            'qr_image' => $card->qrImage,
        ];
    }

    public function update(UpdateSelfServiceProfileRequest $request, EmployeeProfileUpdateService $profiles)
    {
        $profiles->update($request->user(), $request->safe()->except('photo'), $request->file('photo'));

        return back()->with('success', __('employee-portal.saved'));
    }

    public function requestContact(Request $request, EmployeeContactVerificationService $verification)
    {
        $data = $request->validate(['field' => ['required', 'in:phone,email'], 'value' => ['required', 'string', 'max:255']]);
        $verification->request($request->user(), $data['field'], $data['value']);

        return back()->with('success', __('employee-portal.code_sent'));
    }

    public function confirmContact(Request $request, EmployeeContactVerificationService $verification)
    {
        // Posted as `otp`, which error logging always redacts (SBH-005).
        $data = $request->validate(['field' => ['required', 'in:phone,email'], 'otp' => ['required', 'digits:6']]);
        $verification->confirm($request->user(), $data['field'], $data['otp']);

        return back()->with('success', __('employee-portal.saved'));
    }

    public function correction(Request $request, EmployeeProfileUpdateService $profiles)
    {
        $employee = $profiles->employee($request->user());
        $data = $request->validate(['field' => ['required', Rule::in(EmployeeSelfServicePolicy::CORRECTIONS)], 'requested_value' => ['required', 'string', 'max:500']]);
        $correction = EmployeeCorrectionRequest::create([...$data, 'employee_id' => $employee->id, 'requested_by' => $request->user()->id]);
        app(WriteAuditLogAction::class)->execute(AuditEventType::EmployeeCorrectionRequested, $request->user(), $correction, $employee->currentAssignment?->organization_id, newValues: ['field' => $data['field']]);

        return back()->with('success', __('employee-portal.request_sent'));
    }

    public function photo(Request $request, EmployeeProfileUpdateService $profiles)
    {
        $employee = $profiles->employee($request->user());
        $path = $employee->photo_path;
        abort_unless($path && ! str_contains($path, '..'), 404);
        $disk = Storage::disk(str_starts_with($path, 'employee-photos/') ? 'local' : 'public');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function document(Request $request, string $document, EmployeeProfileUpdateService $profiles)
    {
        $employee = $profiles->employee($request->user());
        $document = EmployeeDocument::query()->where('employee_id', $employee->id)->findOrFail($document);
        abort_unless(! str_contains($document->file_path, '..'), 404);
        $disk = Storage::disk($document->storage_disk ?: 'local');
        abort_unless($disk->exists($document->file_path), 404);

        return $disk->download($document->file_path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function readNotification(Request $request, string $notification)
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return back();
    }
}
