# Face verification

One-to-one face verification of employees: "is the person at the camera the
employee whose number was given?". Never one-to-many search. Design and
decisions: `docs/architecture/adr/0063-face-verification-module.md`.

The face is read by the internal face engine (`services/face-engine`, Python,
OpenCV YuNet + SFace); this module keeps consent, the encrypted face
template, the liveness rules, the lockout, the check log and the settings.

## What is stored

| Table | What |
| --- | --- |
| `face_consents` | the employee's consent (given in My Portal, or recorded by HR from a signed paper with its reference), the notice version, withdrawal |
| `face_enrollments` | one per employee: the face template (128 numbers, AES-256-GCM under `FACE_TEMPLATE_KEY`), the feature model, who enrolled, picture quality |
| `face_verification_attempts` | every check: employee, purpose, result, reason, score, device, the person who did it |
| `face_verification_settings` | the one city-wide setting |

**No picture is stored, anywhere.** Pictures live in memory for the length of
one request. Withdrawing consent deletes the template at once. The daily
`face-verification:prune` (01:10 Addis Ababa time) deletes the templates of
retired, terminated and deceased employees and check-log rows older than the
retention days (default 90).

## How a check works

1. The browser asks for a challenge: `[look straight, turn left or right (random order), look straight]`,
   single use, valid for 90 seconds.
2. The camera takes one picture per step and sends them.
3. The engine reads them; the module checks: one face in each, quality, the
   front pictures facing the camera, the turns really turned the right way,
   all pictures distinct and of the same person.
4. The front pictures are compared with the template; every one must reach
   the threshold (default 0.40 cosine similarity).
5. Five counted failures in 15 minutes lock the employee's face checks for 15
   minutes. A failure because the engine is down does not count.

This stops photos held up to the camera and replayed pictures in ordinary
use; it is not a certified presentation-attack test (ISO 30107-3). A screen
playing a video of the person turning their head can still pass: HR should
keep the kiosk where staff can see it (ADR 0063 §5).

## Who does what

| Who | Where | What |
| --- | --- | --- |
| Employee | My Portal > My face verification | reads the notice, gives or withdraws consent, enrols their own face, tests it, sees their recent checks |
| HR officer (`face-verification.enroll`) | Attendance > Face enrolment > an employee | records consent from a signed paper, enrols the face at their camera, removes an enrolment with a reason. Never their own face. |
| Org admin / HR (`face-verification.view`, `face-verification.attempts.view`) | Face enrolment, Face check log | sees who has enrolled and every check, for the institutions in scope |
| City administrator (`face-verification.settings.manage`, unrestricted only) | Face verification settings | on/off, threshold (0.30 to 0.70), lockout, retention |
| Employee at the entrance | the face kiosk (`/attendance/face-kiosk`) | types their number and checks in by face |

## Attendance

An attendance device registered with the method `face_check` runs the face
kiosk on a tablet. Its key is used for `POST /api/v1/attendance/face/challenge`
and `POST /api/v1/attendance/face/check-ins`. The check-in time is the server's
time. `face_check` cannot be sent through the batch reader API
(`/api/v1/attendance/punches`): a stolen device key cannot record check-ins
without the person's face.

## Deployment checklist

1. Run the face engine (see `services/face-engine/README.md`) on the internal network.
2. In `.env`: `FACE_ENGINE_URL`, `FACE_ENGINE_KEY` (same as the engine's), `FACE_TEMPLATE_KEY` (`base64:` + 32 random bytes).
3. Back up `FACE_TEMPLATE_KEY` apart from the database backups. Without it the templates cannot be read and everyone must enrol again.
4. `php artisan migrate` (tables and permissions), then `php artisan config:cache`.
5. Make sure the scheduler runs (`face-verification:prune`).
6. Sign in as a city administrator, open Face verification settings: both keys show "set"; switch it on.
7. The site must be served over HTTPS: browsers give the camera only to secure pages.

When the engine is down, checks fail with "the face service is not available"
and attendance continues by the other methods; nothing is lost.
