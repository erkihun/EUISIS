# ADR 0063: Employee face verification (የሠራተኛ የፊት ማረጋገጫ)

- Status: accepted; built (Modules/FaceVerification/README.md, services/face-engine/README.md)
- Date: 2026-12-07
- Owner request (Amharic, 2026-12-07): can employee face verification be built
  in this system; should it be a module of its own? After my answer (yes, a
  module of its own plus a small internal face engine) the owner ordered the
  module built completely and production ready, with no further confirmation
  asked of them, and a report when it is ready.
- Pilot scope freeze (2026-11-04): this order lifts the freeze for this module,
  as ADR 0037, 0039, 0040, 0059 and 0062 did for theirs.
- Decisions below were mine (owner decisions delegated, see ADR 0062's note);
  each is marked **Decided** and can be changed by the owner.

## Context

Attendance (ADR 0062) accepts face readers that match the face on the device
and send only the employee number; no biometric reaches the server. The owner
now wants the platform itself to confirm that the person in front of a camera
is the employee: at a tablet kiosk at the entrance (no hardware face reader
needed) and, later, for other services.

A face is biometric data, which the Personal Data Protection Proclamation
(No. 1321/2024) treats as sensitive personal data: it needs the person's
consent, a stated purpose, minimum data, security and a retention limit.

## Decision

### 1. A module of its own, and an engine that knows no one

`Modules/FaceVerification` owns the consent records, the templates, the
attempts log and the settings. It publishes one contract,
`Modules\FaceVerification\Contracts\FaceVerifier`; Attendance (and any later
user) calls only that.

The face engine (`services/face-engine`, Python, internal network only) is
given images and returns, per image: how many faces, the head turn, image
quality and a 128-number face feature. It is stateless, stores nothing, logs
nothing about the images and never decides a match. The platform decides.

**Decided — models:** OpenCV model zoo YuNet (detection, 5 landmarks) and
SFace (features), both under permissive licences (MIT / Apache-2.0), CPU only,
40 MB. InsightFace's models were rejected: their weights are licensed for
non-commercial research only. The engine refuses to start if a model file's
SHA-256 differs from the published one.

### 2. One-to-one only

The employee says who they are (employee number at the kiosk, their own
account in My Portal); the face is compared with that one employee's template.
The system never searches all faces to find who someone is (one-to-many), with
one exception: at enrolment the new face is compared with every enrolled face
so one person cannot be enrolled as two employees (the "colleague clocks in
for me" fraud). A match there refuses the enrolment and is audited.

### 3. What is stored, and what is not

- **No photo is ever stored.** Frames are sent to the engine in memory and
  dropped. The browser sends them over HTTPS.
- **The template** is the mean of the two front-facing features of the
  enrolment capture, stored encrypted (AES-256-GCM) with its own key
  `FACE_TEMPLATE_KEY`, separate from `APP_KEY`, so a database copy or an
  application-key leak alone does not expose templates. Without the key the
  module refuses to enrol or verify (fails closed).
- **The template is tagged with the feature model** (`sface-2021dec`); a
  template from another model is never compared; changing the model means
  re-enrolment.
- **Attempts** keep the result, the reason, the score and where, never images
  or features; they are deleted after the retention period (default 90 days).

### 4. Consent

**Decided:** enrolment needs a consent record first. Either the employee gives
it in My Portal after reading the notice (purpose, what is kept, how long, how
to withdraw), or an HR officer records the employee's signed paper consent with
its reference number. The employee can withdraw at any time in My Portal; the
template is deleted at once. Other check-in methods (card, QR, fingerprint
devices) remain available to anyone who does not consent: face verification is
never the only way.

### 5. Proving a live person (liveness)

**Decided:** an active head-turn challenge. The server issues a single-use
challenge valid for 90 seconds: look straight, turn to one side, turn to the
other side, look straight; the order of the two turns is random. Four frames
are taken. The server checks that each frame holds exactly one usable face,
the front frames face the camera, each turn went the asked way and far enough,
all four frames are the same person, no two frames are the same picture, and
the front frames match the template.

A printed photo or a still on a phone cannot turn its head on request. A
prepared video of the right person turning in the right order could, rarely
(one in two orders). **This is not a certified presentation-attack detection
(ISO/IEC 30107-3).** Kiosks therefore go where a guard or supervisor can see
them, as ADR 0062 already says for QR kiosks; the kiosk device is a registered
attendance device with its own key; and the attempts log shows every failure.

### 6. Limits against guessing

**Decided:** after 5 failed checks for one employee within 15 minutes, face
checks for that employee are refused for 15 minutes (settings). An engine
outage is not counted as a failure. The device API's own rate limit applies.

### 7. Settings, city-wide only

**Decided:** one city-wide setting row: on/off, match threshold (default 0.40,
allowed 0.30–0.70; SFace's published cosine threshold is 0.363, so the default
is stricter), failures before lockout, lockout minutes, attempt retention days.
Only unrestricted administrators change it (`face-verification.settings.manage`
is admin-only). Unlike attendance, a per-institution threshold would let one
institution weaken a security control for the whole platform.

### 8. Attendance by face (the first user)

A new attendance method `face_check` ("face checked by the server"). A device
registered with it can only post a check-in through
`POST /api/v1/attendance/face/check-ins`, which carries the employee number,
the challenge and the four frames; the check-in is stored only after
`FaceVerifier` confirms. A `face_check` device can never post an unchecked
check-in through the batch endpoint, so a stolen kiosk key cannot record
arbitrary check-ins. Existing `face` hardware readers are unchanged. The kiosk
page is `/attendance/face-kiosk`. There is no offline queue for face
check-ins: the check needs the server.

### 9. Separation and retention

A daily command deletes the templates of employees who are no longer active
and the attempts older than the retention period. Deleting a template, a
withdrawal and every settings change is audited.

## Consequences

- One more process to run: the face engine (Docker service `face-engine`, or
  `python -m face_engine` behind the firewall). If it is down, face checks
  fail closed with "service unavailable" and other methods keep working.
- Two new secrets: `FACE_ENGINE_KEY` (shared with the engine) and
  `FACE_TEMPLATE_KEY`. Losing the template key means every employee must
  enrol again; it is backed up with the other secrets, never in the database.
- Re-enrolment is needed if the model changes.
