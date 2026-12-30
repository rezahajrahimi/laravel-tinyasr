<?php

declare(strict_types=1);

namespace TinyAsr\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use TinyAsr\Events\AudioTranscribed;
use TinyAsr\TinyAsrClient;

class TranscribeAudioJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param array<string, mixed> $meta Arbitrary metadata passed through to AudioTranscribed event.
     */
    public function __construct(
        public readonly string $filePath,
        public readonly ?string $language = null,
        public readonly ?int $beam = null,
        public readonly ?string $context = null,
        public readonly array $meta = [],
    ) {
        $this->onQueue((string) config('tinyasr.queue', 'default'));
    }

    public function handle(TinyAsrClient $client): void
    {
        $result = $client->transcribe(
            filePath: $this->filePath,
            language: $this->language,
            beam: $this->beam,
            context: $this->context,
        );

        AudioTranscribed::dispatch($this->filePath, $result, $this->meta);
    }
}
