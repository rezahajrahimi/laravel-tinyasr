<?php

declare(strict_types=1);

namespace TinyAsr\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use TinyAsr\Data\TranscriptionResult;

class AudioTranscribed
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public readonly string $filePath,
        public readonly TranscriptionResult $result,
        public readonly array $meta = [],
    ) {
    }
}
