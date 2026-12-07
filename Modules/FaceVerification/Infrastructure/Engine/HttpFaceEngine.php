<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Infrastructure\Engine;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Modules\FaceVerification\Application\Data\FaceReading;
use Modules\FaceVerification\Application\Exceptions\FaceEngineUnavailable;
use Modules\FaceVerification\Application\Exceptions\FaceVerificationNotConfigured;
use Modules\FaceVerification\Application\Ports\FaceEngine;

/**
 * The face engine over HTTP on the internal network (services/face-engine).
 * The images go in the request body only; nothing about them is logged here.
 */
final class HttpFaceEngine implements FaceEngine
{
    public const FEATURE_MODEL = 'sface-2021dec';

    public function __construct(
        private readonly Http $http,
        private readonly string $url,
        private readonly ?string $key,
        private readonly int $timeout,
    ) {}

    public function featureModel(): string
    {
        return self::FEATURE_MODEL;
    }

    public function analyze(array $images): array
    {
        if ($this->key === null || strlen($this->key) < 32) {
            throw new FaceVerificationNotConfigured('FACE_ENGINE_KEY is not set');
        }

        try {
            $response = $this->http->baseUrl(rtrim($this->url, '/'))
                ->withHeaders(['X-Face-Engine-Key' => $this->key])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout($this->timeout)
                ->post('/v1/analyze', ['images' => array_map('base64_encode', $images)]);
        } catch (ConnectionException $exception) {
            throw new FaceEngineUnavailable('The face engine could not be reached.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new FaceEngineUnavailable('The face engine answered '.$response->status().'.');
        }
        $readings = $response->json('readings');
        if (! is_array($readings) || count($readings) !== count($images) || $response->json('feature_model') !== self::FEATURE_MODEL) {
            throw new FaceEngineUnavailable('The face engine answered with an unexpected body.');
        }

        return array_values(array_map(static fn (mixed $row): FaceReading => FaceReading::fromEngine(is_array($row) ? $row : ['error' => 'analysis_failed']), $readings));
    }
}
