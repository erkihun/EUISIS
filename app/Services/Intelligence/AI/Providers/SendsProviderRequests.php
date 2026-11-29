<?php

declare(strict_types=1);

namespace App\Services\Intelligence\AI\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * What every driver shares: TLS always verified, bounded timeouts, a retry
 * only for transport errors, 429 and 5xx (never for a refused key), and
 * provider errors turned into a short message that never repeats the key.
 */
trait SendsProviderRequests
{
    use VerifiesTls;

    /** @param  array<string, string>  $headers */
    protected function client(array $headers, int $timeoutSeconds): PendingRequest
    {
        return Http::withHeaders($headers)
            ->withOptions(['verify' => self::verify()])
            ->acceptJson()
            ->timeout($timeoutSeconds)
            ->connectTimeout(min(10, $timeoutSeconds))
            ->retry(2, 500, fn (\Throwable $e): bool => ($e instanceof ConnectionException && ! self::timedOut($e))
                || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)), throw: false);
    }

    /**
     * A call that ran out of time is not retried: a second wait of the same
     * length would push the page past PHP's own time limit (a model that is
     * still loading is the usual cause; raise the AI timeout instead).
     */
    private static function timedOut(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'curl error 28') || str_contains($message, 'timed out') || str_contains($message, 'timeout');
    }

    /** The provider's own error text, if it sent one (OpenAI, Anthropic, Gemini and most others use error.message). */
    protected static function errorText(Response $response): string
    {
        $json = $response->json();
        $message = data_get($json, 'error.message') ?? data_get($json, 'message') ?? data_get($json, 'error') ?? data_get($json, 'detail');
        if (is_array($message)) {
            $message = data_get($message, '0.message') ?? json_encode($message);
        }

        return trim((string) ($message ?? ''));
    }

    protected function fail(Response $response, ?string $apiKey): RuntimeException
    {
        $text = self::errorText($response);
        if ($apiKey !== null && $apiKey !== '') {
            $text = str_replace($apiKey, '[key]', $text);
        }
        $text = mb_substr(preg_replace('/\s+/', ' ', $text) ?? '', 0, 300);

        return new RuntimeException('provider_http_'.$response->status().($text !== '' ? ': '.$text : ''));
    }
}
