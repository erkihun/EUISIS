<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Attendance\Application\Services\AttendanceClock;

/**
 * The QR kiosk (ADR 0062): a tablet at the entrance reads the QR code on the
 * employee's ID card with its camera. The page holds no data and no session:
 * the tablet is a registered attendance device, and the page talks only to
 * the device API with that device's own key, kept in the tablet's browser.
 * Without a key it shows nothing but the field to enter one.
 */
class KioskController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('modules/attendance/Kiosk', [
            'attendanceKiosk' => [
                'device_url' => route('api.attendance.device'),
                'punches_url' => route('api.attendance.punches.store'),
                'timezone' => AttendanceClock::TIMEZONE,
            ],
        ]);
    }
}
