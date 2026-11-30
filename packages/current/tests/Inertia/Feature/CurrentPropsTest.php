<?php

declare(strict_types=1);

use Current\Context;
use Current\Exceptions\InvalidDefinition;
use Current\Exceptions\ResolutionFailed;
use Current\Inertia\CurrentProps;
use Current\Navigation\MenuEntry;
use Current\Navigation\MenuRegistry;
use Current\Pages\Page;
use Current\Pages\PageRegistry;
use Current\Tests\Inertia\Fixtures\Project;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

const INERTIA = ['X-Inertia' => 'true'];

beforeEach(function () {
    $this->labels = 0;
    Route::bind('project', fn (string $id): Project => new Project($id, $id === '42' ? 'Apollo' : 'Artemis'));
    Route::get('/projects', fn () => Inertia::render('Projects'))->name('projects.index');
    Route::get('/projects/{project}', fn () => Inertia::render('Project', ['other' => 'value']))
        ->middleware(SubstituteBindings::class)->name('projects.show');
    Route::get('/unregistered', fn () => Inertia::render('Unregistered'))->name('unregistered');

    app(PageRegistry::class)->register(
        Page::make('projects')->route('projects.index')->label('Projects')->children(
            Page::make('projects.show')->route('projects.show')->label(function (Context $context): string {
                $this->labels++;
                $project = $context->parameter('project');

                return $project instanceof Project ? $project->name : 'Unknown';
            }),
        ),
    );
    // Global menus leave out resource pages, which need the resource's route parameter.
    app(MenuRegistry::class)->derive('primary', 'projects')->except('projects.show');
    app(MenuRegistry::class)->define('footer', MenuEntry::page('projects')->label('All projects'));
});

test('it shares the page ID, breadcrumbs, and selected menus after route-model binding', function () {
    Inertia::share('current', CurrentProps::make()->menus('footer', 'primary'));

    $response = $this->getJson('/projects/42', INERTIA)->assertOk()
        ->assertJsonPath('props.current.pageId', 'projects.show')
        ->assertJsonPath('props.current.breadcrumbs.0.label', 'Projects')
        ->assertJsonPath('props.current.breadcrumbs.1', [
            'pageId' => 'projects.show',
            'label' => 'Apollo',
            'url' => 'http://localhost/projects/42',
            'current' => true,
            'icon' => null,
        ])
        ->assertJsonPath('props.current.menus.primary.0.active', true)
        ->assertJsonPath('props.current.menus.primary.0.current', false)
        ->assertJsonPath('props.current.menus.footer.0.label', 'All projects');

    expect(array_keys($response->json('props.current.menus')))->toBe(['footer', 'primary']);
});

test('the application chooses the prop key', function () {
    Inertia::share('experience', CurrentProps::make());

    $this->getJson('/projects', INERTIA)->assertOk()
        ->assertJsonPath('props.experience.pageId', 'projects')
        ->assertJsonMissingPath('props.current');
});

test('no menus serializes as an empty object', function () {
    Inertia::share('current', CurrentProps::make());

    $content = $this->getJson('/projects', INERTIA)->assertOk()->getContent();

    expect($content)->toContain('"menus":{}');
});

test('menu names retain insertion order in the JSON text', function () {
    app(MenuRegistry::class)->define('10');
    app(MenuRegistry::class)->define('2');
    Inertia::share('current', CurrentProps::make()->menus('10', 'footer', '2'));

    $content = $this->getJson('/projects', INERTIA)->assertOk()->getContent();

    expect($content)->toContain('"menus":{"10":[],"footer":')
        ->and(strpos($content, '"footer":'))->toBeLessThan(strpos($content, '"2":[]'));
});

test('unregistered routes share no page and inactive menus', function () {
    Inertia::share('current', CurrentProps::make()->menus('primary'));

    $this->getJson('/unregistered', INERTIA)->assertOk()
        ->assertJsonPath('props.current.pageId', null)
        ->assertJsonPath('props.current.breadcrumbs', [])
        ->assertJsonPath('props.current.menus.primary.0.active', false);
});

test('a partial reload that excludes the prop does not resolve it', function () {
    Inertia::share('current', CurrentProps::make()->menus('primary'));

    $this->getJson('/projects/42', [
        ...INERTIA,
        'X-Inertia-Partial-Component' => 'Project',
        'X-Inertia-Partial-Data' => 'other',
    ])->assertOk()
        ->assertJsonPath('props.other', 'value')
        ->assertJsonMissingPath('props.current');

    expect($this->labels)->toBe(0);
});

test('it can be wrapped in Inertia prop types such as deferred props', function () {
    Inertia::share('current', Inertia::defer(fn () => CurrentProps::make()->menus('primary')));

    $this->getJson('/projects/42', INERTIA)->assertOk()
        ->assertJsonMissingPath('props.current')
        ->assertJsonPath('deferredProps.default', ['current']);
    expect($this->labels)->toBe(0);

    $this->getJson('/projects/42', [
        ...INERTIA,
        'X-Inertia-Partial-Component' => 'Project',
        'X-Inertia-Partial-Data' => 'current',
    ])->assertOk()
        ->assertJsonPath('props.current.breadcrumbs.1.label', 'Apollo')
        ->assertJsonPath('props.current.menus.primary.0.pageId', 'projects');
});

test('menu names are checked when declared and when resolved', function () {
    expect(fn () => CurrentProps::make()->menus('primary', 'primary'))
        ->toThrow(InvalidDefinition::class, "Menu 'primary' must have a non-empty name and be shared once.")
        ->and(fn () => CurrentProps::make()->menus(' '))
        ->toThrow(InvalidDefinition::class);

    Inertia::share('current', CurrentProps::make()->menus('missing'));
    $this->withoutExceptionHandling();

    expect(fn () => $this->getJson('/projects', INERTIA))
        ->toThrow(ResolutionFailed::class, "Unknown menu 'missing'.");
});

test('menu batches are atomic on invalid names', function () {
    $prop = CurrentProps::make()->menus('primary');

    expect(fn () => $prop->menus('footer', ' '))
        ->toThrow(InvalidDefinition::class);
    expect(fn () => $prop->menus('primary', 'footer'))
        ->toThrow(InvalidDefinition::class);

    expect($prop->menus('footer'))->toBe($prop);
});

test('a failed menu batch leaves previously shared menus unchanged', function (array $invalidBatch) {
    $prop = CurrentProps::make()->menus('primary');

    expect(fn () => $prop->menus(...$invalidBatch))->toThrow(InvalidDefinition::class);

    Inertia::share('current', $prop);
    $response = $this->getJson('/projects', INERTIA)->assertOk();
    expect(array_keys($response->json('props.current.menus')))->toBe(['primary']);

    $prop->menus('footer');
    $response = $this->getJson('/projects', INERTIA)->assertOk();
    expect(array_keys($response->json('props.current.menus')))->toBe(['primary', 'footer']);
})->with([
    'blank after a valid name' => [['footer', ' ']],
    'duplicate within the batch' => [['footer', 'footer']],
    'duplicate from an earlier batch' => [['footer', 'primary']],
]);
