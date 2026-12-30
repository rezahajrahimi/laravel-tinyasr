<?php

declare(strict_types=1);

namespace TinyAsr\Data;

final readonly class Segment
{
    public function __construct(
        public string $text,
        public float $start,
        public float $end,
        public bool $join = false,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            text: (string) ($data['text'] ?? ''),
            start: (float) ($data['start'] ?? 0.0),
            end: (float) ($data['end'] ?? 0.0),
            join: (bool) ($data['join'] ?? false),
        );
    }

    /**
     * @return array{text: string, start: float, end: float, join: bool}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'start' => $this->start,
            'end' => $this->end,
            'join' => $this->join,
        ];
    }
}
