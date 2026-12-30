<?php

declare(strict_types=1);

namespace TinyAsr;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use TinyAsr\Data\TranscriptionResult;
use TinyAsr\Exceptions\TinyAsrException;
use TinyAsr\Jobs\TranscribeAudioJob;

class TinyAsrClient
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
    ) {
    }

    /**
     * Transcribe an audio file synchronously via the tinyasr server.
     *
     * @throws TinyAsrException
     */
    public function transcribe(
        string $filePath,
        ?string $language = null,
        ?int $beam = null,
        ?string $context = null,
    ): TranscriptionResult {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new TinyAsrException("Audio file not found or unreadable: {$filePath}");
        }

        $stream = fopen($filePath, 'rb');
        if ($stream === false) {
            throw new TinyAsrException("Failed to open audio file: {$filePath}");
        }

        $payload = [
            'language' => $language ?? (string) ($this->config['language'] ?? 'fa'),
            'beam' => (string) ($beam ?? (int) ($this->config['beam'] ?? 4)),
        ];

        if ($context !== null && trim($context) !== '') {
            $payload['context'] = $context;
        }

        try {
            $response = $this->request()
                ->attach('file', $stream, basename($filePath))
                ->post('/transcribe', $payload);
        } catch (\Throwable $e) {
            if ($e instanceof TinyAsrException) {
                throw $e;
            }
            throw new TinyAsrException('TinyASR request failed: ' . $e->getMessage(), 0, $e);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return TranscriptionResult::fromArray($this->decodeJson($response));
    }

    /**
     * Dispatch transcription onto the Laravel queue.
     *
     * @param array<string, mixed> $meta
     */
    public function transcribeAsync(
        string $filePath,
        ?string $language = null,
        ?int $beam = null,
        ?string $context = null,
        array $meta = [],
    ): void {
        TranscribeAudioJob::dispatch($filePath, $language, $beam, $context, $meta);
    }

    /**
     * Check the tinyasr server health endpoint.
     *
     * @return array<string, mixed>
     * @throws TinyAsrException
     */
    public function health(): array
    {
        try {
            $response = $this->request()->get('/health');
        } catch (\Throwable $e) {
            throw new TinyAsrException('TinyASR health check failed: ' . $e->getMessage(), 0, $e);
        }

        return $this->decodeJson($response);
    }

    private function request(): PendingRequest
    {
        $baseUrl = rtrim((string) ($this->config['base_url'] ?? 'http://127.0.0.1:8090'), '/');
        $timeout = (int) ($this->config['timeout'] ?? 120);
        $connectTimeout = (int) ($this->config['connect_timeout'] ?? 5);
        $retryTimes = (int) ($this->config['retry_times'] ?? 2);
        $retrySleepMs = (int) ($this->config['retry_sleep_ms'] ?? 300);

        $req = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->connectTimeout($connectTimeout)
            ->timeout($timeout);

        if ($retryTimes > 0) {
            $req = $req->retry($retryTimes, $retrySleepMs, throw: false);
        }

        $apiKey = $this->config['api_key'] ?? null;
        if (is_string($apiKey) && $apiKey !== '') {
            $req = $req->withToken($apiKey);
        }

        return $req;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(Response $response): array
    {
        if (! $response->successful()) {
            $body = $response->body();
            throw new TinyAsrException(
                "TinyASR server returned HTTP {$response->status()}: {$body}",
                $response->status(),
            );
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new TinyAsrException('TinyASR server returned invalid JSON response.');
        }

        return $data;
    }
}
