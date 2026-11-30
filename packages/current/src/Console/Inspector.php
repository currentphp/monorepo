<?php

declare(strict_types=1);

namespace Current\Console;

use Closure;
use Current\Actions\ActionDefinition;
use Current\Actions\ActionRegistry;
use Current\Actions\Actions;
use Current\Exceptions\InvalidDefinition;
use Current\Navigation\MenuEntryDefinition;
use Current\Navigation\MenuRegistry;
use Current\Pages\PageDefinition;
use Current\Pages\PageRegistry;
use Current\Pages\Pages;
use Current\Subjects\SubjectDefinition;
use Current\Subjects\SubjectRegistry;
use Current\Subjects\Subjects;

/**
 * Describes registered pages and menus as plain data, without a request.
 *
 * Callback labels are reported as dynamic and never run.
 *
 * @internal Shared by the current:pages, current:menus, and current:check commands.
 *
 * @phpstan-type PageNode array{id: string, label: ?string, dynamicLabel: bool, title: ?string, dynamicTitle: bool, description: ?string, dynamicDescription: bool, route: ?string, routeParameters: bool, icon: ?string, presents: ?string, children: list<mixed>}
 * @phpstan-type ActionDescription array{id: string, name: string, subject: ?string, page: ?string, label: ?string, dynamicLabel: bool, route: string, method: string, routeParameters: bool, icon: ?string, destructive: bool, confirm: bool, order: int, visibility: bool, enabled: bool, ability: ?string}
 * @phpstan-type SubjectDescription array{name: string, class: ?string, page: ?string, routeParameters: bool, title: bool, description: bool, icon: ?string, presentedBy: list<string>}
 * @phpstan-type MenuNode array{kind: 'page'|'group', id: string, label: ?string, dynamicLabel: bool, icon: ?string, visibility: bool, children: list<mixed>}
 * @phpstan-type MenuDescription array{name: string, kind: 'derived'|'defined', roots: list<string>, except: list<string>, exceptWhen: list<string>, entries: list<MenuNode>}
 */
final readonly class Inspector
{
    public function __construct(
        private PageRegistry $registry,
        private MenuRegistry $menus,
        private Pages $pages,
        private SubjectRegistry $subjectRegistry,
        private Subjects $subjects,
        private ActionRegistry $actionRegistry,
        private Actions $actions,
    ) {}

    /**
     * Every definition problem: the first registry error, or every unknown route.
     *
     * Registries stop at their first invalid definition, so fix and rerun to
     * see the next one. Menus are checked only when pages are valid.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        try {
            $this->registry->finalize();
        } catch (InvalidDefinition $exception) {
            return [$exception->getMessage()];
        }

        $problems = $this->pages->unknownRoutes();
        try {
            $this->menus->finalize();
        } catch (InvalidDefinition $exception) {
            $problems[] = $exception->getMessage();
        }
        try {
            $this->subjectRegistry->finalize();
        } catch (InvalidDefinition $exception) {
            $problems[] = $exception->getMessage();

            return $problems;
        }

        $problems = [...$problems, ...$this->subjects->problems()];
        try {
            $this->actionRegistry->finalize();
        } catch (InvalidDefinition $exception) {
            $problems[] = $exception->getMessage();

            return $problems;
        }

        return [...$problems, ...$this->actions->problems()];
    }

    public function pageCount(): int
    {
        return count($this->registry->all());
    }

    /** @return list<PageNode> */
    public function pages(): array
    {
        return array_map($this->page(...), $this->registry->children(null));
    }

    /** @return list<ActionDescription> */
    public function actions(): array
    {
        return array_map(fn (ActionDefinition $action): array => [
            'id' => $action->id(),
            'name' => $action->name,
            'subject' => $action->kind,
            'page' => $action->pageId,
            'label' => is_string($action->label) ? $action->label : null,
            'dynamicLabel' => ! is_string($action->label),
            'route' => $action->routeName,
            'method' => $action->method,
            'routeParameters' => $action->routeParameters !== null,
            'icon' => $action->icon,
            'destructive' => $action->destructive,
            'confirm' => $action->confirm !== null,
            'order' => $action->order,
            'visibility' => $action->visibleWhen !== null,
            'enabled' => $action->enabledWhen !== null,
            'ability' => $action->ability,
        ], $this->actionRegistry->all());
    }

    /** @return list<SubjectDescription> */
    public function subjects(): array
    {
        return array_map(fn (SubjectDefinition $kind): array => [
            'name' => $kind->name,
            'class' => $kind->class,
            'page' => $kind->pageId,
            'routeParameters' => $kind->routeParameters !== null,
            'title' => $kind->title !== null,
            'description' => $kind->description !== null,
            'icon' => $kind->icon,
            'presentedBy' => array_map(fn (PageDefinition $page): string => $page->id, $this->subjectRegistry->presentingPages($kind->name)),
        ], $this->subjectRegistry->all());
    }

    /** @return list<string> */
    public function menuNames(): array
    {
        return $this->menus->names();
    }

    /** @return MenuDescription */
    public function menu(string $name): array
    {
        $entries = $this->menus->entries($name);
        if ($entries !== null) {
            return [
                'name' => $name,
                'kind' => 'defined',
                'roots' => [],
                'except' => [],
                'exceptWhen' => [],
                'entries' => array_map($this->entry(...), $entries),
            ];
        }

        $except = $this->menus->exclusions($name);
        $exceptWhen = $this->menus->conditionalExclusionIds($name);
        $roots = array_values(array_filter(
            $this->menus->roots($name),
            fn (PageDefinition $page): bool => ! in_array($page->id, $except, true),
        ));

        return [
            'name' => $name,
            'kind' => 'derived',
            'roots' => array_map(fn (PageDefinition $page): string => $page->id, $this->menus->roots($name)),
            'except' => $except,
            'exceptWhen' => $exceptWhen,
            'entries' => array_map(fn (PageDefinition $page): array => $this->derivedEntry($page, $except, $exceptWhen), $roots),
        ];
    }

    /** @return PageNode */
    private function page(PageDefinition $page): array
    {
        $presents = $page->presents === null
            ? null
            : $this->subjectRegistry->kind($page->presents);

        return [
            'id' => $page->id,
            // A page that presents a subject without its own label takes the subject's, per request.
            'label' => is_string($page->label) && ($page->presents === null || $page->labelled) ? $page->label : null,
            'dynamicLabel' => ! is_string($page->label) || ($page->presents !== null && ! $page->labelled),
            // Null with dynamicTitle false means the title is the label.
            'title' => is_string($page->title) ? $page->title : null,
            'dynamicTitle' => $page->title instanceof Closure || ($page->title === null && $presents !== null),
            'description' => is_string($page->description) ? $page->description : null,
            'dynamicDescription' => $page->description instanceof Closure
                || ($page->description === null && $presents !== null && $presents->description instanceof Closure),
            'route' => $page->routeName,
            'routeParameters' => $page->routeParameters !== null,
            'icon' => $page->icon ?? $presents?->icon,
            'presents' => $page->presents,
            'children' => array_map($this->page(...), $this->registry->children($page->id)),
        ];
    }

    /**
     * @param  list<string>  $except
     * @param  list<string>  $exceptWhen  Pages hidden by a request-time exclusion, listed with visibility true.
     * @return MenuNode
     */
    private function derivedEntry(PageDefinition $page, array $except, array $exceptWhen): array
    {
        $children = array_values(array_filter(
            $this->registry->children($page->id),
            fn (PageDefinition $child): bool => ! in_array($child->id, $except, true),
        ));
        $kind = $page->presents === null ? null : $this->subjectRegistry->kind($page->presents);

        return [
            'kind' => 'page',
            'id' => $page->id,
            'label' => is_string($page->label) && ($page->presents === null || $page->labelled) ? $page->label : null,
            'dynamicLabel' => ! is_string($page->label) || ($page->presents !== null && ! $page->labelled),
            'icon' => $page->icon ?? $kind?->icon,
            'visibility' => in_array($page->id, $exceptWhen, true),
            'children' => array_map(fn (PageDefinition $child): array => $this->derivedEntry($child, $except, $exceptWhen), $children),
        ];
    }

    /** @return MenuNode */
    private function entry(MenuEntryDefinition $entry): array
    {
        $page = $entry->isGroup ? null : $this->registry->page($entry->id);
        $label = $entry->label ?? $page->label ?? $entry->id;
        $kind = $page?->presents === null ? null : $this->subjectRegistry->kind($page->presents);
        $dynamicLabel = $entry->label !== null
            ? ! is_string($entry->label)
            : ($page !== null && ($page->presents !== null && ! $page->labelled || ! is_string($page->label)));
        $icon = $entry->icon;
        if ($icon === null) {
            $icon = $page?->icon;
        }
        if ($icon === null) {
            $icon = $kind?->icon;
        }

        return [
            'kind' => $entry->isGroup ? 'group' : 'page',
            'id' => $entry->id,
            'label' => $dynamicLabel ? null : (is_string($label) ? $label : null),
            'dynamicLabel' => $dynamicLabel,
            'icon' => $icon,
            'visibility' => $entry->visibility !== null,
            'children' => array_map($this->entry(...), $entry->children),
        ];
    }
}
