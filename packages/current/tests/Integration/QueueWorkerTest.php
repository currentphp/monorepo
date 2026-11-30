<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

test('successive jobs in one queue worker do not share an explicit Current context', function () {
    $base = sys_get_temp_dir().'/current-queue-'.bin2hex(random_bytes(8));
    $files = new Filesystem;
    $files->makeDirectory($base.'/bootstrap/cache', 0755, true);
    $files->makeDirectory($base.'/storage/framework/views', 0755, true);
    $files->makeDirectory($base.'/storage/logs', 0755, true);
    $files->makeDirectory($base.'/app', 0755, true);
    $files->copy(__DIR__.'/../Fixtures/CacheApp/app.php', $base.'/bootstrap/app.php');
    $files->put($base.'/bootstrap/providers.php', '<?php return [];');
    $files->put($base.'/composer.json', json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]], JSON_THROW_ON_ERROR));

    try {
        $process = new Process([PHP_BINARY, __DIR__.'/../Fixtures/CacheApp/queue.php', $base]);
        $process->setTimeout(30);
        $process->mustRun();
        $lines = file($base.'/results.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        expect($lines)->toHaveCount(2);
        $first = json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR);
        $second = json_decode($lines[1], true, flags: JSON_THROW_ON_ERROR);

        expect($first)->toMatchArray(['page' => 'projects.show', 'title' => 'Apollo', 'user' => null, 'ambientPage' => null])
            ->and($second)->toMatchArray(['page' => 'projects.show', 'title' => 'Artemis', 'user' => null, 'ambientPage' => null])
            ->and($first['pid'])->toBe($second['pid']);
    } finally {
        $files->deleteDirectory($base);
    }
});
