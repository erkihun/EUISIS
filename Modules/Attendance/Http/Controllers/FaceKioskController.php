<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Attendance\Application\Services\AttendanceClock;

/**
 * The face kiosk (ADR 0063 §8): a tablet at the entrance registered as an
 * attendance device with the method face_check. Like the QR kiosk the page
 * holds no data and no session; it talks only to the device API with the
 * device's own key kept in the tablet's browser.
 */
class FaceKioskController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('modules/attendance/FaceKiosk', [
            'attendanceFaceKiosk' => [
                'device_url' => route('api.attendance.device'),
                'challenge_url' => route('api.attendance.face.challenge'),
                'check_in_url' => route('api.attendance.face.check-ins.store'),
                'timezone' => AttendanceClock::TIMEZONE,
            ],
        ]);
    }
}
