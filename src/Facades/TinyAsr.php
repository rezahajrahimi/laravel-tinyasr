<?php

declare(strict_types=1);

namespace TinyAsr\Facades;

use Illuminate\Support\Facades\Facade;
use TinyAsr\Data\TranscriptionResult;
use TinyAsr\TinyAsrClient;

/**
 * @method static TranscriptionResult transcribe(string $filePath, ?string $language = null, ?int $beam = null, ?string $context = null)
 * @method static void transcribeAsync(string $filePath, ?string $language = null, ?int $beam = null, ?string $context = null, array $meta = [])
 * @method static array<string, mixed> health()
 *
 * @see TinyAsrClient
 */
class TinyAsr extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return TinyAsrClient::class;
    }
}
