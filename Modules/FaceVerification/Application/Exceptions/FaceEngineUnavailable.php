<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Exceptions;

use RuntimeException;

/** The face engine did not answer, or answered in a way that cannot be trusted. Fails closed. */
final class FaceEngineUnavailable extends RuntimeException {}
