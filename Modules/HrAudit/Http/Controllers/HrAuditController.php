<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\HrAuditPresenter;

/**
 * What every page of the human resource audit shares (ADR 0070): who the
 * reader is to the audit, and the names of the fields in validation messages.
 */
abstract class HrAuditController extends Controller
{
    public function __construct(
        protected readonly HrAuditAccess $access,
        protected readonly HrAuditPresenter $presenter,
    ) {}

    /** The audit side only: staff of the audit unit holding an audit permission. */
    protected function auditSide(Request $request): User
    {
        $user = $request->user();
        if (! $this->access->seesAuditWork($user) && $request->isMethod('GET') && $this->access->auditRoleIdle($user)) {
            // Holds the audit role but the unit is not chosen yet, or the reader is not placed
            // in it: the overview explains why, instead of a bare refusal.
            throw new HttpResponseException(redirect()->route('hr-audit.index'));
        }
        abort_unless($this->access->seesAuditWork($user), 403);

        return $user;
    }

    protected function manager(Request $request): User
    {
        $user = $request->user();
        abort_unless($this->access->canManage($user), 403);

        return $user;
    }

    /** @return array<string, string> */
    protected function attributes(): array
    {
        return (array) __('hr_audit::messages.fields');
    }

    protected function today(): string
    {
        return now('Africa/Addis_Ababa')->toDateString();
    }

    /**
     * What the reader may open, for the pages' links and buttons.
     *
     * @return array<string, bool>
     */
    protected function powers(User $user): array
    {
        return [
            'audit_side' => $this->access->seesAuditWork($user),
            'conduct' => $this->access->canConduct($user),
            'manage' => $this->access->canManage($user),
            'settings' => $user->can('hr_audit.settings.manage'),
            'findings' => $this->access->canListFindings($user),
        ];
    }
}
