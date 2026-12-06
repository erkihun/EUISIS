<?php

declare(strict_types=1);

namespace App\Contracts\Identity;

use RuntimeException;

/** The national identity provider could not be reached, or its answer could not be trusted. */
final class NationalIdentityException extends RuntimeException {}
