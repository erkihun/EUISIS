<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Attendance\Application\Services\AttendanceClock;
use Modules\Attendance\Application\Services\PunchIntake;
use Modules\Attendance\Domain\Models\AttendanceDevice;
use Modules\Attendance\Http\Middleware\AuthenticateAttendanceDevice;

/**
 * The device API (ADR 0062). A device reads who it is and the server time,
 * and posts check-ins in batches. Each check-in comes back accepted,
 * duplicate (already stored) or rejected with a reason; a batch may be sent
 * again safely.
 */
class DevicePunchController extends Controller
{
    public function show(Request $request, AttendanceClock $clock): JsonResponse
    {
        $device = $this->device($request);

        return response()->json([
            'device_code' => $device->device_code,
            'name' => $device->name,
            'location' => $device->location,
            'organization' => ['name_am' => $device->organization?->name_am, 'name_en' => $device->organization?->name_en],
            'methods' => $device->methods,
            'server_time' => $clock->now()->toIso8601String(),
            'timezone' => AttendanceClock::TIMEZONE,
            'max_batch' => PunchIntake::MAX_BATCH,
        ]);
    }

    public function store(Request $request, PunchIntake $intake): JsonResponse
    {
        $data = $request->validate([
            'punches' => ['required', 'array', 'min:1', 'max:'.PunchIntake::MAX_BATCH],
            'punches.*.event_id' => ['required', 'string', 'max:100', 'distinct'],
            'punches.*.method' => ['required', 'string', 'in:'.implode(',', AttendanceDevice::BATCH_METHODS)],
            'punches.*.punched_at' => ['required', 'string', 'max:40', 'date'],
            'punches.*.employee_number' => ['nullable', 'string', 'max:64', 'required_unless:punches.*.method,card,qr'],
            'punches.*.card' => ['nullable', 'string', 'max:80', 'required_if:punches.*.method,card'],
            // The value the scanner read from the ID card's QR code, as it is.
            'punches.*.qr' => ['nullable', 'string', 'max:500', 'required_if:punches.*.method,qr'],
            'punches.*.direction' => ['nullable', 'string', 'in:in,out'],
        ]);

        $results = $intake->ingest($this->device($request), array_values($data['punches']));

        return response()->json([
            'accepted' => count(array_filter($results, fn (array $row): bool => $row['result'] === 'accepted')),
            'duplicates' => count(array_filter($results, fn (array $row): bool => $row['result'] === 'duplicate')),
            'rejected' => count(array_filter($results, fn (array $row): bool => $row['result'] === 'rejected')),
            'results' => $results,
        ]);
    }

    private function device(Request $request): AttendanceDevice
    {
        $device = $request->attributes->get(AuthenticateAttendanceDevice::ATTRIBUTE);
        abort_unless($device instanceof AttendanceDevice, 401);

        return $device;
    }
}
