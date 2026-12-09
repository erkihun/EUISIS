<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\IdCards\Application\Services\CardQrSigner;
use Modules\IdCards\Application\Services\PublicIdCheckerService;
use Modules\IdCards\Contracts\CheckerPageGuidance;

/**
 * Public Global ID Checker — no authentication.
 *
 * The page a printed QR opens. It confirms only that a card exists and is
 * active; the holder's identity appears solely after that holder relays a
 * one-time code sent to their own email and phone.
 *
 * Every response here is deliberately uniform about failure. An unknown card,
 * a revoked card and a wrong code must be indistinguishable to a caller
 * probing the endpoint, or the QR becomes an employee-enumeration oracle.
 */
class PublicIdCheckerController extends Controller
{
    public function __construct(
        private readonly PublicIdCheckerService $checker,
        private readonly CheckerPageGuidance $content,
        private readonly CardQrSigner $signer,
    ) {}

    /** The public keys an offline checker verifies card QR signatures with. */
    public function keys(): JsonResponse
    {
        return response()->json(['keys' => $this->signer->publicJwks()])
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Administrator-written guidance for this page (Public Site Management →
     * Verify). Wording only: it is rendered around the flow and has no bearing
     * on card resolution, OTP issuance, limits or the fields revealed.
     */
    private function guidance(): array
    {
        return $this->content->sections();
    }

    /** Landing page: manual token entry or QR scan. */
    public function index(): Response
    {
        return Inertia::render('Public/IdChecker', [
            'cardUuid' => null,
            'card' => null,
            'sections' => $this->guidance(),
        ]);
    }

    /**
     * The offline checker (ADR 0067). It carries the public keys and verifies
     * a QR's signature in the browser; a service worker keeps the page on the
     * device, so it opens with no network. Nothing about any card is sent.
     */
    public function offline(): Response
    {
        return Inertia::render('Public/IdCheckerOffline', [
            'keys' => $this->signer->publicJwks(),
        ]);
    }

    /** The page a scanned QR opens. Shows card state only — never the holder. */
    public function show(Request $request, string $cardUuid, ?string $signature = null): Response
    {
        // A QR without a signature (cards printed before ADR 0067, or a
        // reference typed by hand) is looked up as always. One that carries a
        // signature must carry a genuine one.
        $resolved = $signature !== null && ! $this->signer->verify($cardUuid, $signature)
            ? $this->checker->rejectBadSignature($request)
            : $this->checker->resolveCard($cardUuid, $request);

        return Inertia::render('Public/IdChecker', [
            'cardUuid' => $cardUuid,
            /*
             * Set by the in-page scanner only. It lets the page request the
             * code without a second tap when someone is standing at the
             * terminal with the card in hand.
             *
             * This is a UI hint, never an authorisation: sending still goes
             * through the POST endpoint, its CSRF check and its 3-per-10-minute
             * limit. Forging `?scanned=1` therefore buys nothing that pressing
             * the button would not.
             */
            'autoSend' => $request->boolean('scanned') && $resolved['checkable'],
            // No employee fields: this is pre-consent.
            'card' => [
                'found' => $resolved['found'],
                'checkable' => $resolved['checkable'],
                'status_code' => $resolved['status_code'],
                'card_number_masked' => $resolved['card'] === null
                    ? null
                    : $this->checker->maskCardNumber($resolved['card']->card_number),
            ],
            'sections' => $this->guidance(),
        ]);
    }

    public function sendOtp(Request $request, string $cardUuid): JsonResponse
    {
        $result = $this->checker->sendOtp($cardUuid, $request);

        if (! $result['sent']) {
            return response()->json([
                'sent' => false,
                // One message for every failure mode, so the caller cannot
                // learn whether the card exists or who holds it.
                'message_key' => 'idChecker.cannotVerifyCard',
            ], 422);
        }

        return response()->json([
            'sent' => true,
            'message_key' => 'idChecker.otpSent',
        ]);
    }

    public function verifyOtp(Request $request, string $cardUuid): JsonResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $result = $this->checker->verifyOtp($cardUuid, $validated['otp'], $request);

        if (! $result['verified']) {
            return response()->json([
                'verified' => false,
                'message_key' => match ($result['reason']) {
                    'otp_expired' => 'idChecker.otpExpired',
                    'too_many_attempts' => 'idChecker.tooManyAttempts',
                    default => 'idChecker.verificationFailed',
                },
            ], 422);
        }

        return response()->json([
            'verified' => true,
            'message_key' => 'idChecker.verificationSuccessful',
            'employee' => $result['employee'],
        ]);
    }
}
