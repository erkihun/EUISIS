<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Modules\Attendance\Application\Services\AttendanceDeviceService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a registered attendance device by its own bearer credential
 * (`Authorization: Bearer adev_…`). No shared key: each device is revoked on
 * its own, and its institution travels with the request.
 */
class AuthenticateAttendanceDevice
{
    public const ATTRIBUTE = 'attendance_device';

    public function __construct(private readonly AttendanceDeviceService $devices) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Features::enabled('attendance')) {
            return response()->json(['error_code' => 'module_disabled'], 404);
        }

        $token = $request->bearerToken();
        $device = $token === null ? null : $this->devices->resolve($token);
        if ($device === null) {
            return response()->json(['error_code' => 'device_unauthorized'], 401, ['WWW-Authenticate' => 'Bearer realm="attendance-device"']);
        }

        $request->attributes->set(self::ATTRIBUTE, $device);
        $this->devices->touch($device, $request->ip(), $request->header('X-Device-Software'));

        return $next($request);
    }
}
