<?php

declare(strict_types=1);

use Current\Actions\Action;
use Current\Actions\ActionRegistry;
use Current\Context;
use Current\Facades\Current;
use Current\Navigation\MenuEntry;
use Current\Navigation\MenuRegistry;
use Current\Pages\Page;
use Current\Pages\PageRegistry;
use Current\Subjects\Subject;
use Current\Subjects\SubjectRegistry;
use Current\Tests\Fixtures\Contracts\WireContract;
use Current\Tests\Fixtures\Project;
use Current\Tests\Fixtures\Task;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use Symfony\Component\Process\Process;

/** @return array<mixed> */
function artisanJson(string $command): array
{
    expect(Artisan::call($command))->toBe(0);

    return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
}

function registerInspectionFixture(): void
{
    Route::get('/projects', fn () => 'projects')->name('projects.index');
    Route::get('/projects/{project}', fn () => 'project')->name('projects.show');
    Route::get('/settings', fn () => 'settings')->name('settings');

    app(PageRegistry::class)->register(
        Page::make('projects')->route('projects.index')->label('Projects')->icon('folder')->children(
            Page::make('projects.show')->route('projects.show')
                ->label(fn (Context $context): string => throw new LogicException('Commands must not run callbacks.')),
        ),
        Page::make('settings')->route('settings')->label('Settings')->order(10)
            ->title('Your settings')
            ->description(fn (Context $context): ?string => throw new LogicException('Commands must not run callbacks.')),
        Page::make('help')->label('Help'),
    );
    app(MenuRegistry::class)->derive('primary', 'projects', 'settings')->except('projects.show');
    app(MenuRegistry::class)->define('account',
        MenuEntry::group('you')->label('You')->children(
            MenuEntry::page('settings')->visibleWhen(fn (Context $context): bool => $context->user !== null),
        ),
    );
}

test('current:pages prints the page tree without running callbacks', function () {
    registerInspectionFixture();

    $this->artisan('current:pages')
        ->expectsOutputToContain('Projects · title "Projects" · route projects.index · icon folder')
        ->expectsOutputToContain('(dynamic) · title (dynamic) · route projects.show')
        ->expectsOutputToContain('Help · title "Help" · no route')
        ->expectsOutputToContain('Settings · title "Your settings" · description (dynamic) · route settings')
        ->assertExitCode(0);
});

test('current:pages --json prints the page tree as data', function () {
    registerInspectionFixture();

    $pages = artisanJson('current:pages --json');

    expect(array_column($pages, 'id'))->toBe(['projects', 'help', 'settings'])
        ->and($pages[0])->toMatchArray([
            'label' => 'Projects',
            'dynamicLabel' => false,
            'route' => 'projects.index',
            'routeParameters' => false,
            'icon' => 'folder',
            'title' => 'Projects',
            'dynamicTitle' => false,
            'description' => null,
            'dynamicDescription' => false,
        ])
        ->and($pages[2])->toMatchArray([
            'id' => 'settings',
            'title' => 'Your settings',
            'dynamicTitle' => false,
            'description' => null,
            'dynamicDescription' => true,
        ])
        ->and($pages[0]['children'][0])->toMatchArray([
            'id' => 'projects.show',
            'label' => null,
            'dynamicLabel' => true,
            'title' => null,
            'dynamicTitle' => true,
            'children' => [],
        ]);
});

test('current:menus prints derived and defined menus', function () {
    registerInspectionFixture();

    $this->artisan('current:menus')
        ->expectsOutputToContain('primary (derived from projects, settings; except projects.show)')
        ->expectsOutputToContain('account (defined)')
        ->expectsOutputToContain('You · group')
        ->expectsOutputToContain('Settings · visible when')
        ->assertExitCode(0);
});

test('current:menus --json describes one menu', function () {
    registerInspectionFixture();

    $menus = artisanJson('current:menus primary --json');

    expect($menus)->toHaveCount(1)
        ->and($menus[0])->toMatchArray([
            'name' => 'primary',
            'kind' => 'derived',
            'roots' => ['projects', 'settings'],
            'except' => ['projects.show'],
        ])
        ->and(array_column($menus[0]['entries'], 'id'))->toBe(['projects', 'settings'])
        ->and($menus[0]['entries'][0]['children'])->toBe([]);

    $account = artisanJson('current:menus account --json')[0];
    expect($account['kind'])->toBe('defined')
        ->and($account['entries'][0])->toMatchArray(['kind' => 'group', 'id' => 'you', 'label' => 'You', 'visibility' => false])
        ->and($account['entries'][0]['children'][0])->toMatchArray(['kind' => 'page', 'id' => 'settings', 'label' => 'Settings', 'visibility' => true]);
});

test('listings indent children under their parents', function () {
    registerInspectionFixture();

    Artisan::call('current:menus', ['name' => 'account', '--no-ansi' => true]);
    expect(Artisan::output())->toContain("\n    you  You · group\n      settings  Settings · visible when\n");

    Artisan::call('current:pages', ['--no-ansi' => true]);
    expect(Artisan::output())->toContain("\n  projects  Projects · title \"Projects\" · route projects.index · icon folder\n    projects.show  (dynamic) · title (dynamic) · route projects.show\n");
});

test('current:menus rejects unknown menu names', function () {
    registerInspectionFixture();

    $this->artisan('current:menus missing')
        ->expectsOutputToContain("Unknown menu 'missing'.")
        ->assertExitCode(1);
});

test('current:check passes valid definitions', function () {
    registerInspectionFixture();

    $this->artisan('current:check')
        ->expectsOutputToContain('Current definitions are valid: 4 pages, 2 menus, 0 subjects, 0 actions.')
        ->assertExitCode(0);
});

test('current:check reports every unknown route and a menu problem', function () {
    app(PageRegistry::class)->register(
        Page::make('first')->route('missing.first'),
        Page::make('second')->route('missing.second'),
    );
    app(MenuRegistry::class)->derive('primary', 'nowhere');

    $this->artisan('current:check')
        ->expectsOutputToContain("Page 'first' references unknown route 'missing.first'.")
        ->expectsOutputToContain("Page 'second' references unknown route 'missing.second'.")
        ->expectsOutputToContain("Menu 'primary' references unknown page 'nowhere'.")
        ->assertExitCode(1);
});

test('listing commands fail with the same problems', function (string $command) {
    app(PageRegistry::class)->register(Page::make('orphan')->parent('missing'));

    $this->artisan($command)
        ->expectsOutputToContain("Page 'orphan' references unknown parent 'missing'.")
        ->assertExitCode(1);
})->with(['current:pages', 'current:menus', 'current:check']);

test('empty registries are reported plainly', function () {
    $this->artisan('current:pages')->expectsOutputToContain('No pages are registered.')->assertExitCode(0);
    $this->artisan('current:menus')->expectsOutputToContain('No menus are registered.')->assertExitCode(0);
});

test('numeric menu names and page IDs survive resolution and inspection', function () {
    $hidden = false;
    app(PageRegistry::class)->register(
        Page::make('0')->label('Zero'),
        Page::make('2')->label('Two'),
    );
    $menus = app(MenuRegistry::class);
    $menus->derive('0', '0', '2')->exceptWhen('2', function () use (&$hidden): bool {
        return $hidden;
    });
    $menus->define('2', MenuEntry::page('2'));
    $menus->derive('-1');
    $menus->define('02');

    expect(array_column(Current::menu('0'), 'pageId'))->toBe(['0', '2'])
        ->and(array_column(Current::menu('2'), 'pageId'))->toBe(['2'])
        ->and(Current::menu('-1'))->toBe([])
        ->and(Current::menu('02'))->toBe([]);
    $hidden = true;
    expect(array_column(Current::menu('0'), 'pageId'))->toBe(['0']);

    $inspected = artisanJson('current:menus --json');
    expect(array_column($inspected, 'name'))->toBe(['0', '2', '-1', '02'])
        ->and($inspected[0])->toBe([
            'name' => '0',
            'kind' => 'derived',
            'roots' => ['0', '2'],
            'except' => [],
            'exceptWhen' => ['2'],
            'entries' => [
                ['kind' => 'page', 'id' => '0', 'label' => 'Zero', 'dynamicLabel' => false, 'icon' => null, 'visibility' => false, 'children' => []],
                ['kind' => 'page', 'id' => '2', 'label' => 'Two', 'dynamicLabel' => false, 'icon' => null, 'visibility' => true, 'children' => []],
            ],
        ])
        ->and($inspected[1])->toBe([
            'name' => '2',
            'kind' => 'defined',
            'roots' => [],
            'except' => [],
            'exceptWhen' => [],
            'entries' => [
                ['kind' => 'page', 'id' => '2', 'label' => 'Two', 'dynamicLabel' => false, 'icon' => null, 'visibility' => false, 'children' => []],
            ],
        ])
        ->and($inspected[2]['entries'])->toBe([])
        ->and($inspected[3]['entries'])->toBe([]);

    expect(artisanJson('current:menus 0 --json'))->toBe([$inspected[0]])
        ->and(artisanJson('current:menus 2 --json'))->toBe([$inspected[1]]);

    Artisan::call('current:menus', ['--no-ansi' => true]);
    expect(Artisan::output())->toBe(
        "\n  0 (derived from 0, 2; except when: 2)\n    0  Zero\n    2  Two · hidden when\n".
        "\n  2 (defined)\n    2  Two\n\n  -1 (derived from )\n\n  02 (defined)\n\n",
    );
});

test('inspection commands separate process output and errors', function () {
    $base = sys_get_temp_dir().'/current-console-'.bin2hex(random_bytes(8));
    $files = new Filesystem;
    $files->makeDirectory($base.'/bootstrap/cache', 0755, true);

    try {
        $files->makeDirectory($base.'/storage/framework/views', 0755, true);
        $files->makeDirectory($base.'/storage/logs', 0755, true);
        $files->makeDirectory($base.'/app', 0755, true);
        $files->copy(__DIR__.'/../../Fixtures/CacheApp/app.php', $base.'/bootstrap/app.php');
        $files->put($base.'/bootstrap/providers.php', '<?php return [];');
        $files->put($base.'/composer.json', json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]], JSON_THROW_ON_ERROR));

        $run = function (string $fixture, string ...$arguments) use ($base): Process {
            $process = new Process([
                PHP_BINARY, '-d', 'display_errors=stderr',
                __DIR__.'/../../Fixtures/Console/run.php', $base, $fixture, ...$arguments, '--no-ansi',
            ]);
            $process->run();

            return $process;
        };

        foreach ([['valid', 'current:menus', 'missing'], ['valid', 'current:menus', 'missing', '--json']] as $arguments) {
            $process = $run(...$arguments);
            expect($process->getExitCode())->toBe(1)
                ->and($process->getOutput())->toBe('')
                ->and($process->getErrorOutput())->toContain("Unknown menu 'missing'.");
        }

        $failures = [['invalid', 'current:check']];
        foreach (['pages', 'menus', 'subjects', 'actions'] as $listing) {
            $failures[] = ['invalid', 'current:'.$listing];
            $failures[] = ['invalid', 'current:'.$listing, '--json'];
        }
        foreach ($failures as $arguments) {
            $process = $run(...$arguments);
            expect($process->getExitCode())->toBe(1)
                ->and($process->getOutput())->toBe('')
                ->and($process->getErrorOutput())->toContain("Page 'orphan' references unknown parent 'missing'.");
        }

        foreach (['pages', 'menus', 'subjects', 'actions'] as $listing) {
            $process = $run('valid', 'current:'.$listing, '--json');
            expect($process->getExitCode())->toBe(0)
                ->and($process->getErrorOutput())->toBe('')
                ->and(json_decode($process->getOutput(), flags: JSON_THROW_ON_ERROR))->toBeArray();
            if ($listing === 'menus') {
                expect(json_decode($process->getOutput(), flags: JSON_THROW_ON_ERROR))->toHaveCount(2);
            }
        }
        $process = $run('valid', 'current:check');
        expect($process->getExitCode())->toBe(0)->and($process->getErrorOutput())->toBe('');
    } finally {
        $files->deleteDirectory($base);
    }
});

test('inspection describes subject-inherited presentation without callbacks', function () {
    Route::get('/projects/{project}', fn () => 'project')->name('projects.show');
    app(SubjectRegistry::class)->register(
        Subject::make('project')->for(Project::class)
            ->label(fn (Project $project): string => $project->name)
            ->title(fn (Project $project): string => 'Project '.$project->name)
            ->description(fn (Project $project): string => 'Project description')
            ->icon('folder')
            ->page('projects.show'),
    );
    app(PageRegistry::class)->register(
        Page::make('projects.show')->route('projects.show')->presents('project'),
    );
    app(MenuRegistry::class)->derive('primary', 'projects.show');

    $pages = artisanJson('current:pages --json');
    $menus = artisanJson('current:menus primary --json');

    expect($pages[0]['label'])->toBeNull()
        ->and($pages[0]['dynamicLabel'])->toBeTrue()
        ->and($pages[0]['dynamicTitle'])->toBeTrue()
        ->and($pages[0]['dynamicDescription'])->toBeTrue()
        ->and($pages[0]['icon'])->toBe('folder')
        ->and($menus[0]['entries'][0]['label'])->toBeNull()
        ->and($menus[0]['entries'][0]['dynamicLabel'])->toBeTrue()
        ->and($menus[0]['entries'][0]['icon'])->toBe('folder');
});

test('inspection describes effective presentation and overrides without evaluating callbacks', function () {
    foreach (['subject', 'override'] as $name) {
        Route::get("/{$name}/{project}", fn () => 'project')->name($name);
    }
    Route::get('/task/{task}', fn () => 'task')->name('task');
    $callback = fn () => throw new LogicException('Inspection must not evaluate callbacks.');
    app(SubjectRegistry::class)->register(
        Subject::make('project')->for(Project::class)->label($callback)
            ->title($callback)->description($callback)->icon('subject-icon'),
        Subject::make('task')->for(Task::class)->label($callback),
    );
    app(PageRegistry::class)->register(
        Page::make('static')->label('Static'),
        Page::make('dynamic')->label($callback),
        Page::make('subject')->route('subject')->presents('project'),
        Page::make('override')->route('override')->presents('project')
            ->label('Page label')->title('Page title')->description('Page description')->icon('page-icon'),
        Page::make('task')->route('task')->presents('task')->label('Task label'),
    );
    app(MenuRegistry::class)->derive('derived', 'subject', 'override');
    app(MenuRegistry::class)->define('defined',
        MenuEntry::page('subject'),
        MenuEntry::page('override')->label('Menu label')->icon('menu-icon'),
        MenuEntry::page('task')->label($callback),
    );

    $pages = array_column(artisanJson('current:pages --json'), null, 'id');
    expect($pages['static'])->toMatchArray(['label' => 'Static', 'title' => 'Static', 'dynamicTitle' => false, 'description' => null, 'dynamicDescription' => false])
        ->and($pages['dynamic'])->toMatchArray(['label' => null, 'dynamicLabel' => true, 'title' => null, 'dynamicTitle' => true])
        ->and($pages['subject'])->toMatchArray(['label' => null, 'dynamicLabel' => true, 'title' => null, 'dynamicTitle' => true, 'description' => null, 'dynamicDescription' => true, 'icon' => 'subject-icon'])
        ->and($pages['override'])->toMatchArray(['label' => 'Page label', 'title' => 'Page title', 'dynamicTitle' => false, 'description' => 'Page description', 'dynamicDescription' => false, 'icon' => 'page-icon'])
        ->and($pages['task'])->toMatchArray(['label' => 'Task label', 'title' => null, 'dynamicTitle' => true, 'description' => null, 'dynamicDescription' => false]);

    $menus = array_column(artisanJson('current:menus --json'), null, 'name');
    expect($menus['derived']['entries'][0])->toMatchArray(['label' => null, 'dynamicLabel' => true, 'icon' => 'subject-icon'])
        ->and($menus['derived']['entries'][1])->toMatchArray(['label' => 'Page label', 'dynamicLabel' => false, 'icon' => 'page-icon'])
        ->and($menus['defined']['entries'][0])->toMatchArray(['label' => null, 'dynamicLabel' => true, 'icon' => 'subject-icon'])
        ->and($menus['defined']['entries'][1])->toMatchArray(['label' => 'Menu label', 'dynamicLabel' => false, 'icon' => 'menu-icon'])
        ->and($menus['defined']['entries'][2])->toMatchArray(['label' => null, 'dynamicLabel' => true]);

    $this->artisan('current:pages')
        ->expectsOutputToContain('Static · title "Static" · no route')
        ->expectsOutputToContain('(dynamic) · title (dynamic) · no route')
        ->expectsOutputToContain('(dynamic) · title (dynamic) · description (dynamic) · route subject · icon subject-icon')
        ->assertExitCode(0);
    $this->artisan('current:menus')
        ->expectsOutputToContain('subject  (dynamic) · icon subject-icon')
        ->expectsOutputToContain('override  Menu label · icon menu-icon')
        ->assertExitCode(0);
});

/** @param list<array<string, mixed>> $expected
 * @param  list<array<string, mixed>>  $actual
 */
function assertListingJson(array $expected, array $actual): void
{
    Assert::assertJsonStringEqualsJsonString(
        json_encode($expected, JSON_THROW_ON_ERROR),
        json_encode($actual, JSON_THROW_ON_ERROR),
    );
}

test('inspection schemas ordering and declaration flags preserve the approved baseline', function () {
    $never = static fn () => throw new LogicException('Inspection evaluated callback');
    Route::get('/projects/{project}', fn () => null)->name('project.show');
    Route::post('/projects/{project}', fn () => null)->name('project.archive');
    Route::get('/settings', fn () => null)->name('settings');
    app(PageRegistry::class)->register(
        Page::make('root')->label('Root')->order(2)->children(Page::make('2')->route('project.show')->presents('project')),
        Page::make('settings')->label('Settings')->route('settings')->order(-1),
    );
    app(SubjectRegistry::class)->register(
        Subject::make('project')->for(Project::class)->label($never)->title($never)->description($never)->icon('folder')->page('2', $never),
        Subject::make('task')->for(Task::class)->label($never),
    );
    app(MenuRegistry::class)->derive('0', 'root')->exceptWhen('2', $never);
    app(MenuRegistry::class)->define('footer', MenuEntry::group('tools')->label('Tools')->children(MenuEntry::page('2')->visibleWhen($never)));
    app(ActionRegistry::class)->register(
        Action::make('archive')->for('project')->label($never)->route('project.archive', 'POST', $never)->confirm($never)->order(7)->visibleWhen($never)->enabledWhen($never),
        Action::make('open')->on('settings')->label('Open')->route('settings')->order(-2),
    );
    $read = static function (string $name): array {
        Assert::assertSame(0, Artisan::call('current:'.$name, ['--json' => true]));
        $types = ['pages' => 'PageNode[]', 'menus' => 'MenuDescription[]', 'subjects' => 'SubjectDescription[]', 'actions' => 'ActionDescription[]'];
        $output = Artisan::output();
        (new WireContract)->assertMatches($types[$name], json_decode($output, flags: JSON_THROW_ON_ERROR));

        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    };
    $child = ['id' => '2', 'label' => null, 'dynamicLabel' => true, 'title' => null, 'dynamicTitle' => true, 'description' => null, 'dynamicDescription' => true, 'route' => 'project.show', 'routeParameters' => false, 'icon' => 'folder', 'presents' => 'project', 'children' => []];
    $staticPage = static fn (string $id, string $label, ?string $route, array $children): array => ['id' => $id, 'label' => $label, 'dynamicLabel' => false, 'title' => $label, 'dynamicTitle' => false, 'description' => null, 'dynamicDescription' => false, 'route' => $route, 'routeParameters' => false, 'icon' => null, 'presents' => null, 'children' => $children];
    assertListingJson([$staticPage('settings', 'Settings', 'settings', []), $staticPage('root', 'Root', null, [$child])], $read('pages'));
    $entry = ['kind' => 'page', 'id' => '2', 'label' => null, 'dynamicLabel' => true, 'icon' => 'folder', 'visibility' => true, 'children' => []];
    assertListingJson([
        ['name' => '0', 'kind' => 'derived', 'roots' => ['root'], 'except' => [], 'exceptWhen' => ['2'], 'entries' => [['kind' => 'page', 'id' => 'root', 'label' => 'Root', 'dynamicLabel' => false, 'icon' => null, 'visibility' => false, 'children' => [$entry]]]],
        ['name' => 'footer', 'kind' => 'defined', 'roots' => [], 'except' => [], 'exceptWhen' => [], 'entries' => [['kind' => 'group', 'id' => 'tools', 'label' => 'Tools', 'dynamicLabel' => false, 'icon' => null, 'visibility' => false, 'children' => [$entry]]]],
    ], $read('menus'));
    assertListingJson([
        ['name' => 'project', 'class' => Project::class, 'page' => '2', 'routeParameters' => true, 'title' => true, 'description' => true, 'icon' => 'folder', 'presentedBy' => ['2']],
        ['name' => 'task', 'class' => Task::class, 'page' => null, 'routeParameters' => false, 'title' => false, 'description' => false, 'icon' => null, 'presentedBy' => []],
    ], $read('subjects'));
    assertListingJson([
        ['id' => 'project.archive', 'name' => 'archive', 'subject' => 'project', 'page' => null, 'label' => null, 'dynamicLabel' => true, 'route' => 'project.archive', 'method' => 'POST', 'routeParameters' => true, 'icon' => null, 'destructive' => false, 'confirm' => true, 'order' => 7, 'visibility' => true, 'enabled' => true, 'ability' => null],
        ['id' => 'settings.open', 'name' => 'open', 'subject' => null, 'page' => 'settings', 'label' => 'Open', 'dynamicLabel' => false, 'route' => 'settings', 'method' => 'GET', 'routeParameters' => false, 'icon' => null, 'destructive' => false, 'confirm' => false, 'order' => -2, 'visibility' => false, 'enabled' => false, 'ability' => null],
    ], $read('actions'));
    Assert::assertSame(0, Artisan::call('current:check'));

});

test('all empty listing JSON values remain arrays', function () {
    foreach (['pages', 'menus', 'subjects', 'actions'] as $listing) {
        expect(Artisan::call('current:'.$listing, ['--json' => true]))->toBe(0)
            ->and(json_decode(Artisan::output(), flags: JSON_THROW_ON_ERROR))->toBe([]);
    }
});

test('exact listing comparisons preserve numeric strings and list order without requiring object field order', function () {
    $expected = [['id' => '02', 'label' => 'Numeric'], ['id' => '2', 'label' => 'Other']];
    assertListingJson($expected, [['label' => 'Numeric', 'id' => '02'], ['label' => 'Other', 'id' => '2']]);
    expect(fn () => assertListingJson($expected, [['id' => '2', 'label' => 'Numeric'], ['id' => '2', 'label' => 'Other']]))
        ->toThrow(AssertionFailedError::class);
    expect(fn () => assertListingJson($expected, array_reverse($expected)))
        ->toThrow(AssertionFailedError::class);
});
