// TypeScript types for the prop shared by Current\Inertia\CurrentProps.
// Hand-written to match current/current's JSON output; versioned with this package.

/** A breadcrumb, root first; the current page keeps its URL. */
export type Breadcrumb = {
    pageId: string;
    label: string;
    /** Null for route-less pages. */
    url: string | null;
    current: boolean;
    icon: string | null;
};

/** A subject such as a project or a task; kind and id identify it. */
export type Subject = {
    kind: string;
    /** The object's route key. */
    id: string;
    label: string;
    /** The subject's canonical page, or null for a kind without one. */
    url: string | null;
};

/** `page` links to a page; `group` is a presentation group with no page or URL. */
export type MenuItemKind = 'page' | 'group';

/** A resolved menu item. */
export type MenuItem = {
    /** Null for groups. */
    pageId: string | null;
    label: string;
    /** Null for groups and route-less pages. */
    url: string | null;
    /** The exact current page. */
    current: boolean;
    /** The current page, one of its ancestors, or a parent of an active entry. */
    active: boolean;
    children: MenuItem[];
    icon: string | null;
    kind: MenuItemKind;
};

type RequiredMenus<MenuName extends string> = {
    [Name in MenuName as {} extends Record<Name, never> ? never : Name]: MenuItem[];
};

type OptionalMenus<MenuName extends string> = {
    [Name in MenuName as {} extends Record<Name, never> ? Name : never]?: MenuItem[];
};

/**
 * The shared prop. Pass the names given to `menus()` to type the menus,
 * for example `Current<'primary' | 'footer'>`.
 */
type BaseCurrent<MenuName extends string = string> = {
    /** Null on unregistered routes. */
    pageId: string | null;
    /** The active page's subject, or the nearest ancestor's; null when none. */
    subject: Subject | null;
    /** Empty on unregistered routes. */
    breadcrumbs: Breadcrumb[];
    menus: string extends MenuName
        ? Partial<Record<string, MenuItem[]>>
        : RequiredMenus<MenuName> & OptionalMenus<MenuName>;
};

/** Independently selected CurrentProps builder options. */
export type CurrentFeature = 'pagePresentation' | 'subjectPresentation' | 'actions';

/** Selected page presentation; null on an unregistered route. */
export type PagePresentation = {
    title: string | null;
    description: string | null;
};

/** A present subject always has a title-or-label; its description may be null. */
export type SubjectPresentation = {
    title: string;
    description: string | null;
};

/** Describes an application's route; the application authorizes and executes it. */
export type Action = {
    id: string;
    name: string;
    label: string;
    url: string;
    method: 'GET' | 'HEAD' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    icon: string | null;
    destructive: boolean;
    enabled: boolean;
    reason: string | null;
    confirm: string | null;
    current: boolean;
};

/**
 * Match Features to the PHP opt-ins. The default retains the four-field shape.
 * Example: Current<'primary', 'pagePresentation' | 'actions'>.
 */
export type Current<
    MenuName extends string = string,
    Features extends CurrentFeature = never
> = BaseCurrent<MenuName>
    & ('pagePresentation' extends Features ? PagePresentation : unknown)
    & ('subjectPresentation' extends Features ? { subject: (Subject & SubjectPresentation) | null } : unknown)
    & ('actions' extends Features ? { actions: Action[] } : unknown);
