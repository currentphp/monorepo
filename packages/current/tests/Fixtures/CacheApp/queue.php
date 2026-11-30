<?php

declare(strict_types=1);

use Current\Tests\Fixtures\CacheApp\QueueProbeJob;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

require dirname(__DIR__, 5).'/vendor/autoload.php';

$base = $argv[1];
$app = require $base.'/bootstrap/app.php';
$app->singleton(ExceptionHandler::class, Handler::class);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$app['config']->set('database.default', 'sqlite');
$app['config']->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => $base.'/queue.sqlite', 'prefix' => '']);
$app['config']->set('queue.default', 'database');
$app['config']->set('queue.connections.database', ['driver' => 'database', 'connection' => 'sqlite', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 60]);
$app['config']->set('queue.failed.driver', 'null');
$app['config']->set('cache.default', 'array');
$app['config']->set('cache.stores.array', ['driver' => 'array']);

touch($base.'/queue.sqlite');
Schema::create('jobs', function (Blueprint $table): void {
    $table->bigIncrements('id');
    $table->string('queue')->index();
    $table->longText('payload');
    $table->unsignedTinyInteger('attempts');
    $table->unsignedInteger('reserved_at')->nullable();
    $table->unsignedInteger('available_at');
    $table->unsignedInteger('created_at');
});

Queue::push(new QueueProbeJob('42', 'Apollo', $base.'/results.jsonl'));
Queue::push(new QueueProbeJob('77', 'Artemis', $base.'/results.jsonl'));

$exit = $kernel->call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0, '--tries' => 1]);
if ($exit !== 0 || DB::table('jobs')->count() !== 0 || ! is_file($base.'/results.jsonl')) {
    fwrite(STDERR, $kernel->output());
    exit(1);
}
