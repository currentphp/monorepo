<?php

declare(strict_types=1);

use Current\Pages\Page;
use Current\Pages\PageRegistry;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;

require dirname(__DIR__, 5).'/vendor/autoload.php';

$app = require $argv[1].'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($argv[2] === 'invalid') {
    $app->make(PageRegistry::class)->register(Page::make('orphan')->parent('missing'));
}

$input = new ArgvInput(['artisan', ...array_slice($argv, 3)]);
exit($kernel->handle($input, new ConsoleOutput));
