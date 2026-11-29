<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\HierarchyVersionStatus;
use App\Models\HierarchyVersion;
use Illuminate\Foundation\Http\FormRequest;

/** Only a Super Admin may send the published structure version back to draft (ADR 0041). */
class ReturnHierarchyVersionToDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $hierarchyVersion = $this->route('hierarchyVersion');

        return $hierarchyVersion instanceof HierarchyVersion
            && ($this->user()?->isSuperAdmin() ?? false)
            && $hierarchyVersion->status === HierarchyVersionStatus::Published;
    }

    public function rules(): array
    {
        return [];
    }
}
