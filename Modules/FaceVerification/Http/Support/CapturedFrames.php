<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Http\Support;

use Illuminate\Http\Request;

/**
 * Reads an answered challenge from a request: `challenge` and `frames` (each a
 * base64 image, a data: URL prefix allowed). The images are only decoded here;
 * they are never written anywhere.
 */
final class CapturedFrames
{
    public const MAX_FRAMES = 6;

    /** About 2 MB of image as base64. */
    public const MAX_FRAME_CHARS = 2_800_000;

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'challenge' => ['required', 'string', 'max:128'],
            'frames' => ['required', 'array', 'min:2', 'max:'.self::MAX_FRAMES],
            'frames.*' => ['required', 'string', 'max:'.self::MAX_FRAME_CHARS],
        ];
    }

    /** @return array{challenge: string, frames: list<string>} */
    public static function from(Request $request): array
    {
        $data = $request->validate(self::rules());
        $frames = [];
        foreach ($data['frames'] as $frame) {
            $frame = (string) $frame;
            if (str_starts_with($frame, 'data:')) {
                $frame = substr($frame, (int) strpos($frame, ',') + 1);
            }
            $bytes = base64_decode($frame, true);
            $frames[] = $bytes === false ? '' : $bytes;
        }

        return ['challenge' => (string) $data['challenge'], 'frames' => $frames];
    }
}
