<?php

declare(strict_types=1);

namespace TinyAsr\Data;

final readonly class TranscriptionResult
{
    /**
     * @param list<Segment> $segments
     */
    public function __construct(
        public string $text,
        public string $language,
        public float $durationSeconds,
        public float $processingMs,
        public array $segments = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawSegments = is_array($data['segments'] ?? null) ? $data['segments'] : [];
        $segments = array_values(array_map(
            static fn (array $item): Segment => Segment::fromArray($item),
            array_filter($rawSegments, 'is_array'),
        ));

        return new self(
            text: (string) ($data['text'] ?? ''),
            language: (string) ($data['language'] ?? ''),
            durationSeconds: (float) ($data['duration_s'] ?? 0.0),
            processingMs: (float) ($data['processing_ms'] ?? 0.0),
            segments: $segments,
        );
    }

    /**
     * Real-Time Factor (processing time / audio duration). Lower is faster.
     */
    public function rtf(): float
    {
        if ($this->durationSeconds <= 0.0) {
            return 0.0;
        }

        return ($this->processingMs / 1000.0) / $this->durationSeconds;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'language' => $this->language,
            'duration_s' => $this->durationSeconds,
            'processing_ms' => $this->processingMs,
            'rtf' => round($this->rtf(), 4),
            'segments' => array_map(static fn (Segment $s): array => $s->toArray(), $this->segments),
        ];
    }
}
