<?php

declare(strict_types=1);

namespace Current\Tests\Fixtures\CacheApp;

use Current\Facades\Current;
use Current\Tests\Fixtures\Project;
use Illuminate\Contracts\Queue\ShouldQueue;

final class QueueProbeJob implements ShouldQueue
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $output,
    ) {}

    public function handle(): void
    {
        $reader = Current::forPage('projects.show', [
            'project' => new Project(['id' => $this->id, 'name' => $this->name]),
        ]);

        file_put_contents($this->output, json_encode([
            'pid' => getmypid(),
            'page' => $reader->pageId(),
            'title' => $reader->title(),
            'user' => $reader->user()?->getAuthIdentifier(),
            'ambientPage' => Current::pageId(),
        ], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
