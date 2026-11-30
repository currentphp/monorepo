import type { Current, MenuItem } from '../../src/index';

declare const broad: Current;
declare const patterned: Current<`tenant:${string}`>;
declare const mixed: Current<'primary' | 'footer' | `tenant:${string}`>;
declare const finite: Current<'primary' | 'footer'>;

const primary: MenuItem[] = mixed.menus.primary;
const footer: MenuItem[] = finite.menus.footer;
const maybeBroad: MenuItem[] | undefined = broad.menus.anything;
const maybePattern: MenuItem[] | undefined = patterned.menus['tenant:one'];
const maybeMixed: MenuItem[] | undefined = mixed.menus['tenant:one'];
const noPatternMenus: Current<`tenant:${string}`>['menus'] = {};
const onlyRequiredMenus: Current<'primary' | 'footer' | `tenant:${string}`>['menus'] = {
    primary: [],
    footer: [],
};

// @ts-expect-error Finite menu names must be supplied.
const missingRequiredMenu: Current<'primary' | 'footer' | `tenant:${string}`>['menus'] = { footer: [] };
// @ts-expect-error Dynamic menu names may not be present.
const requiredBroad: MenuItem[] = broad.menus.anything;
// @ts-expect-error Patterned menu names may not be present.
const requiredPattern: MenuItem[] = patterned.menus['tenant:one'];
// @ts-expect-error Patterned names remain optional alongside required literals.
const requiredMixed: MenuItem[] = mixed.menus['tenant:one'];
// @ts-expect-error Finite menu names exclude other properties.
finite.menus.missing;
