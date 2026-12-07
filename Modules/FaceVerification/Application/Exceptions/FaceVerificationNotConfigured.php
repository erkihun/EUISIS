<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Exceptions;

use RuntimeException;

/** FACE_TEMPLATE_KEY or FACE_ENGINE_KEY is missing or malformed. Nothing is enrolled or verified without them. */
final class FaceVerificationNotConfigured extends RuntimeException {}
