<?php

declare(strict_types=1);

namespace App\Http\Controllers\Identity;

use App\Contracts\Identity\NationalIdentityException;
use App\Contracts\Identity\NationalIdentityProvider;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\Identity\NationalIdVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * An employee confirms their own identity with Fayda from My Profile
 * (ADR 0058). Both routes answer 404 while the connection is switched off.
 */
final class FaydaVerificationController extends Controller
{
    private const SESSION_KEY = 'fayda.pending';

    public function start(Request $request, NationalIdentityProvider $provider): Response
    {
        abort_unless($provider->isEnabled(), 404);
        $employee = $this->employee($request);

        $pending = [
            'state' => Str::random(40),
            'nonce' => Str::random(40),
            'verifier' => Str::random(64),
            'employee_id' => (string) $employee->getKey(),
            'expires' => now()->addMinutes(10)->getTimestamp(),
        ];
        $request->session()->put(self::SESSION_KEY, $pending);

        $url = $provider->authorizationUrl($pending['state'], $pending['nonce'], $pending['verifier']);

        // Inertia visits leave through a full page load.
        return $request->header('X-Inertia')
            ? response('', 409, ['X-Inertia-Location' => $url])
            : redirect()->away($url);
    }

    public function callback(Request $request, NationalIdentityProvider $provider, NationalIdVerificationService $verification): RedirectResponse
    {
        abort_unless($provider->isEnabled(), 404);

        $pending = $request->session()->pull(self::SESSION_KEY);
        $back = redirect()->to(route('employee.profile').'#national-identity');

        if (! is_array($pending)
            || ($pending['expires'] ?? 0) < now()->getTimestamp()
            || ! hash_equals((string) ($pending['state'] ?? ''), (string) $request->query('state'))) {
            return $back->with('error', __('employee-portal.fayda.expired'));
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return $back->with('error', __('employee-portal.fayda.cancelled'));
        }

        $employee = $this->employee($request);
        if ((string) $employee->getKey() !== $pending['employee_id']) {
            return $back->with('error', __('employee-portal.fayda.expired'));
        }

        try {
            $identity = $provider->complete((string) $request->query('code'), $pending['nonce'], $pending['verifier']);
            $differences = $verification->verify($employee, $identity, $request->user(), $request);
        } catch (NationalIdentityException $e) {
            Log::warning('Fayda verification failed.', ['employee_id' => $employee->getKey(), 'reason' => $e->getMessage()]);
            $key = 'employee-portal.fayda.failed_'.$e->getMessage();

            return $back->with('error', __(trans()->has($key) ? $key : 'employee-portal.fayda.failed'));
        }

        return $differences === []
            ? $back->with('success', __('employee-portal.fayda.verified'))
            : $back->with('warning', __('employee-portal.fayda.verified_with_differences', [
                'fields' => collect(array_keys($differences))->map(fn (string $field) => __('employee-portal.fields.'.$field))->implode(app()->getLocale() === 'am' ? '፣ ' : ', '),
            ]));
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if($employee === null, 403);

        return $employee;
    }
}
