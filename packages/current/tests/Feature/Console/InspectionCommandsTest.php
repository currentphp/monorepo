<?php

declare(strict_types=1);

use Current\Context;
use Current\Navigation\MenuEntry;
use Current\Navigation\MenuRegistry;
use Current\Pages\Page;
use Current\Pages\PageRegistry;
use Current\Subjects\Subject;
use Current\Subjects\SubjectRegistry;
use Current\Tests\Fixtures\Project;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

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
        ->expectsOutputToContain('Projects · route projects.index · icon folder')
        ->expectsOutputToContain('(dynamic) · route projects.show')
        ->expectsOutputToContain('Help · no route')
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
            'title' => null,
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
    expect(Artisan::output())->toContain("\n  projects  Projects · route projects.index · icon folder\n    projects.show  (dynamic) · route projects.show\n");
});

test('current:menus rejects unknown menu names', function () {
    registerInspectionFixture();

    $this->artisan('current:menus missing')->assertExitCode(1);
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

    $this->artisan('current:check')->assertExitCode(1);
});

test('listing commands fail with the same problems', function (string $command) {
    app(PageRegistry::class)->register(Page::make('orphan')->parent('missing'));

    $this->artisan($command)->assertExitCode(1);
})->with(['current:pages', 'current:menus', 'current:check']);

test('empty registries are reported plainly', function () {
    $this->artisan('current:pages')->expectsOutputToContain('No pages are registered.')->assertExitCode(0);
    $this->artisan('current:menus')->expectsOutputToContain('No menus are registered.')->assertExitCode(0);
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
