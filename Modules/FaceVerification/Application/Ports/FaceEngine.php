<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Ports;

use Modules\FaceVerification\Application\Data\FaceReading;
use Modules\FaceVerification\Application\Exceptions\FaceEngineUnavailable;

/**
 * The face engine (services/face-engine): reads faces in images. It knows no
 * one and decides nothing; the module compares and decides.
 */
interface FaceEngine
{
    /** The feature model the engine runs; a template from another model is never compared. */
    public function featureModel(): string;

    /**
     * @param  list<string>  $images  raw image bytes
     * @return list<FaceReading> one reading per image, in order
     *
     * @throws FaceEngineUnavailable when the engine cannot be reached or answers wrongly
     */
    public function analyze(array $images): array;
}
