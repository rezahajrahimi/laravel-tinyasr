<?php

declare(strict_types=1);

namespace TinyAsr\Console;

use Illuminate\Console\Command;
use TinyAsr\Exceptions\TinyAsrException;
use TinyAsr\TinyAsrClient;

class CheckHealthCommand extends Command
{
    protected $signature = 'tinyasr:health';

    protected $description = 'Check connectivity and status of the configured TinyASR server';

    public function handle(TinyAsrClient $client): int
    {
        try {
            $status = $client->health();
        } catch (TinyAsrException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info('TinyASR server is healthy.');
        $this->line(json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');

        return self::SUCCESS;
    }
}
