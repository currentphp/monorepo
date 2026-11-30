<?php

declare(strict_types=1);

use Current\Exceptions\InvalidDefinition;
use Current\Exceptions\ResolutionFailed;
use Current\Pages\Page;
use Current\Pages\PageRegistry;
use Current\Subjects\Subject;
use Current\Subjects\SubjectRegistry;
use Current\Tests\Fixtures\Project;
use Current\Tests\Fixtures\Task;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;

interface AmbiguousFirstSubject extends UrlRoutable {}

interface AmbiguousSecondSubject extends UrlRoutable {}

final class AmbiguousSubject implements AmbiguousFirstSubject, AmbiguousSecondSubject
{
    public function getRouteKey(): string
    {
        return '42';
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        return null;
    }

    public function resolveChildRouteBinding($childType, $value, $field): ?self
    {
        return null;
    }
}

function subjectsWith(Page ...$pages): SubjectRegistry
{
    $registry = new PageRegistry;
    $registry->register(...$pages);

    return new SubjectRegistry($registry);
}

function projectKind(): Subject
{
    return Subject::make('project')->for(Project::class)->label(fn (Project $project): string => 'P');
}

test('kinds register in order and are found by name', function () {
    $subjects = subjectsWith(Page::make('projects.show')->route('projects.show')->presents('project'));
    $subjects->register(projectKind()->page('projects.show'), Subject::make('task')->for(Task::class)->label(fn (): string => 'T'));

    expect(array_map(fn ($kind) => $kind->name, $subjects->all()))->toBe(['project', 'task'])
        ->and($subjects->kind('project')->pageId)->toBe('projects.show')
        ->and(fn () => $subjects->kind('missing'))->toThrow(ResolutionFailed::class, "Unknown subject 'missing'.");
});

test('registration rejects invalid kinds', function (Closure $register, string $message) {
    $subjects = subjectsWith(
        Page::make('projects.show')->route('projects.show')->presents('project'),
        Page::make('plain')->route('plain'),
    );

    expect(function () use ($subjects, $register) {
        $register($subjects);
        $subjects->finalize();
    })->toThrow(InvalidDefinition::class, $message);
})->with([
    'empty name' => [fn (SubjectRegistry $s) => $s->register(Subject::make(' ')), "Subject ' ' must have a unique, non-empty name."],
    'duplicate name' => [fn (SubjectRegistry $s) => $s->register(projectKind(), projectKind()), "Subject 'project' must have a unique, non-empty name."],
    'no class' => [fn (SubjectRegistry $s) => $s->register(Subject::make('project')->label(fn (): string => 'P')), "Subject 'project' must name an existing class with for()."],
    'no label' => [fn (SubjectRegistry $s) => $s->register(Subject::make('project')->for(Project::class)), "Subject 'project' must have a label()."],
    'overlapping classes' => [fn (SubjectRegistry $s) => $s->register(projectKind(), Subject::make('model')->for(Model::class)->label(fn (): string => 'M')), "Subjects 'project' and 'model' have overlapping classes."],
    'unknown canonical page' => [fn (SubjectRegistry $s) => $s->register(projectKind()->page('missing')), "Subject 'project' references unknown page 'missing'."],
    'canonical page does not present it' => [fn (SubjectRegistry $s) => $s->register(projectKind()->page('plain')), "Subject 'project' names page 'plain', which must present it."],
    'page presents an unknown kind' => [fn (SubjectRegistry $s) => null, "Page 'projects.show' presents unknown subject 'project'."],
]);

test('kinds cannot be registered after the registry is read', function () {
    $subjects = subjectsWith();
    $subjects->all();

    expect(fn () => $subjects->register(projectKind()))
        ->toThrow(InvalidDefinition::class, 'Subjects must be registered before the subject registry is resolved.');
});

test('a kind without a class or label is rejected when registered, not later', function (Subject $subject, string $message) {
    expect(fn () => subjectsWith()->register($subject))->toThrow(InvalidDefinition::class, $message);
})->with([
    'no class' => [Subject::make('project')->label(fn (): string => 'P'), "Subject 'project' must name an existing class with for()."],
    'no label' => [Subject::make('project')->for(Project::class), "Subject 'project' must have a label()."],
]);

test('object resolution rejects unrelated interface matches before callbacks', function () {
    $subjects = subjectsWith();
    $subjects->register(
        Subject::make('first')->for(AmbiguousFirstSubject::class)->label(fn (): string => throw new LogicException('First callback ran.')),
        Subject::make('second')->for(AmbiguousSecondSubject::class)->label(fn (): string => throw new LogicException('Second callback ran.')),
    );

    expect(fn () => $subjects->forObject(new AmbiguousSubject))
        ->toThrow(ResolutionFailed::class, 'Object '.AmbiguousSubject::class." matches multiple subject kinds: 'first', 'second'.");
});
