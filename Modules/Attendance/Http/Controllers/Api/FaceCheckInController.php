<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Attendance\Application\Services\PunchIntake;
use Modules\Attendance\Domain\Models\AttendanceDevice;
use Modules\Attendance\Http\Middleware\AuthenticateAttendanceDevice;
use Modules\FaceVerification\Contracts\FaceVerifier;

/**
 * Check-in by face at a kiosk (ADR 0063 §8). The device must be registered
 * with the method face_check. The kiosk asks for a challenge, takes one frame
 * per step and posts them with the employee number; the check-in is stored
 * only when the platform confirms the face. Nothing is queued offline.
 */
class FaceCheckInController extends Controller
{
    public function __construct(private readonly FaceVerifier $faces) {}

    public function challenge(Request $request): JsonResponse
    {
        $this->faceDevice($request);
        if (! $this->faces->available()) {
            return response()->json(['result' => 'rejected', 'reason' => 'face_unavailable'], 503);
        }

        return response()->json($this->faces->challenge()->toArray());
    }

    public function store(Request $request, PunchIntake $intake): JsonResponse
    {
        $device = $this->faceDevice($request);
        $data = $request->validate([
            'employee_number' => ['required', 'string', 'max:64'],
            'challenge' => ['required', 'string', 'max:128'],
            'frames' => ['required', 'array', 'min:2', 'max:6'],
            'frames.*' => ['required', 'string', 'max:2800000'],
            'direction' => ['nullable', 'string', 'in:in,out'],
        ]);
        if (! $this->faces->available()) {
            return response()->json(['result' => 'rejected', 'reason' => 'face_unavailable'], 503);
        }

        $employee = $intake->activeEmployeeByNumber((string) $data['employee_number']);
        if (is_string($employee)) {
            return response()->json(['result' => 'rejected', 'reason' => $employee], 422);
        }

        $frames = array_map(static function (string $frame): string {
            if (str_starts_with($frame, 'data:')) {
                $frame = substr($frame, (int) strpos($frame, ',') + 1);
            }

            return (string) base64_decode($frame, true);
        }, array_values($data['frames']));

        $result = $this->faces->verify($employee->id, (string) $data['challenge'], $frames, 'attendance', [
            'type' => 'attendance_device', 'id' => $device->id, 'ip' => $request->ip(),
        ]);
        if (! $result->verified) {
            return response()->json(['result' => 'rejected', 'reason' => 'face_'.$result->reason], $result->reason === 'engine_unavailable' ? 503 : 422);
        }

        $row = $intake->recordFaceCheck($device, (string) $employee->employee_number, 'face-'.$result->attemptId, $data['direction'] ?? null);

        return response()->json($row, $row['result'] === 'rejected' ? 422 : 200);
    }

    private function faceDevice(Request $request): AttendanceDevice
    {
        $device = $request->attributes->get(AuthenticateAttendanceDevice::ATTRIBUTE);
        abort_unless($device instanceof AttendanceDevice, 401);
        abort_unless($device->accepts(AttendanceDevice::FACE_CHECK), 403, 'This device is not registered for face check-in.');

        return $device;
    }
}
