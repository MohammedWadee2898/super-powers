<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application running on PHP 8.3. You are an expert with the Laravel ecosystem. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists (settled decisions, non-obvious traps, standing constraints). Framework and package guidelines that only apply to specific paths (testing, frontend, components) also live there, under `.ai/rules/boost` — this is not just recorded decisions, it is load-bearing guidance you have not seen inline. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.
- Record a rule with `record-rule` only when the user explicitly asks for one. Instructions for the work at hand are not rules, no matter how emphatic: "remove this typo", "use X here" are work to do, not rules to record. Never record a rule on your own initiative, as a byproduct of a change, or to summarize what you just did. When the user does ask, pass a `glob` (e.g. `app/Http/Controllers/**`), a short `title`, and a few-line `note`. Use `record-rule` rather than your native memory or notes tool, because native memory is personal and session-scoped, while only `.ai/rules` is shared with the team and persists in the repo.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>

# PowerCollect design system (MA) — agreed rules

These rules record the redesign the owner approved. Follow them on every page, window and component; do not deviate from them without the owner's approval.

## Identity
- The identity is **Super Powers**, fixed and the same for every company: its colours (navy `#14213D`, amber `#F5A524`; `resources/brand/platform.json`, `resources/css/theme.css`), fonts and this design. The brand tokens are navy with white ink in light and amber with navy ink in dark (`--brand-ink`). A company cannot change colours, fonts, the design or CSS.
- A company keeps only its name (and optional English name) and one small logo (PNG/JPG/WebP, at most 200 KB and 512×512 px), shown in the top bar, the sign-in page, receipts and printouts (`Brand`, `BrandLogo`). In dark mode the logo sits on a light chip (`--ma-logo-chip`).

## Source of truth
- The look follows the owner's MA prototype exactly: its colours, glass, tables, buttons, spacing and alignment. When in doubt, match the prototype rather than inventing.
- Build every control from **HeroUI** (`@heroui/react`) and its component kits: `Card`, `Chip`, `Button`, `Switch`, `Tabs`, `SearchField`, `Input`/`TextField`, `Select`, `Dropdown`, `Popover`, `Modal`, etc. Do not hand-roll a control HeroUI provides. Check sibling pages for the existing wrappers (`SearchableSelect`, `FilterField`, `DateInput`, `StatementViewTabs`, `RowMenu`) and reuse them.
- RTL Arabic throughout; numbers, account numbers and money in `<bdi dir="ltr">`.

## The component kit (`@/Components/UI`)
- Every page takes its parts from the kit, never a raw `<button>`, `<input>`, `<select>` or a hand-styled copy: `import { EditKey, DeleteKey, PrimaryKey, CheckBox, ChoiceSelect, Figure } from '@/Components/UI'`.
- Keys by purpose, one size and tone each: `ViewKey` (عرض), `EditKey` (تعديل), `DeleteKey` (حذف), `PrintKey`, `ExcelKey`, `MenuKey`, `RowActionKey` for table rows; `PrimaryKey`, `SecondaryKey`, `DangerKey`, `AddKey`, `PayKey`, `SaveKey` for pages and windows.
- Fields and choices: `TextInput`, `CheckBox`, `ChoiceSelect`, `SearchableSelect`, `SegmentedChoice`, `Switch`. Display: `Figure`, `StatusPill`. Windows: `ConfirmDialog`.
- A new shared part goes into the kit (built on HeroUI) and is exported from `resources/js/Components/UI/index.js`; change a part there and every page follows.

## Colour tokens (resources/css/app/ma-tokens.css, the final MA block)
- Use the `--ma-*` tokens only: `--ma-bg`, `--ma-solid`, `--ma-tile`, `--ma-line`, `--ma-ink`, `--ma-muted`, `--ma-faint`, `--ma-brand`, `--ma-act`, the tone pairs `--ma-pay/-s` (paid, green), `--ma-owe/-s` (owed, red), `--ma-disc/-s` (discount, violet), `--ma-clr/-s` (clearing, blue-teal), `--ma-split/-s`, `--ma-warn/-s`, and the effects `--ma-hl`, `--ma-depth`, `--ma-float`, `--ma-panel`, `--ma-blur`, `--ma-pop`, `--ma-ambient`. The pay button green is `--ma-pay-btn` (#2d855c).
- Every pair must pass contrast in light and dark; the tokens are already tuned for it, so never substitute raw colours.

## Surfaces
- Glass is the default (`<html data-surface="glass">`); solid is the user's choice from the account menu (the «شكل الأسطح» `SegmentedChoice` in `Components/Layout/TopBarMenus.jsx`, via `useSurface`). Every surface must work in both, and in light and dark.
- Cards and sections: `background: var(--ma-panel)`, `backdrop-filter: var(--ma-blur)`, `box-shadow: var(--ma-depth)`, no border, radius 18–22px. Windows: radius 28px, `--ma-float`.
- Soft controls (filters, segmented pills, secondary keys): `--ma-tile` with `--ma-hl`; the selected or raised key is `--ma-solid` with `--ma-depth`.
- Every floating surface (drop-downs, menus, lists, calendars, the side bar's flyout) uses `--ma-pop` (near-solid frosted). A blurred container must drop its own blur while a menu inside it is open (see `.data-table-toolbar:has(.gl-pop)`), so the menu never shows what is under it.

## Patterns
- Tables: the MA table (soft header on `--ma-tile`, `--ma-line` row lines). «عرض» is always visible as a white key with a blue eye; edit and delete keys use `.row-action-edit` and `.row-action-delete`; menu icons are coloured by tone (`row-menu-ico` with `data-menu-tone`).
- Primary actions above a table: the dark raised key; payment actions use the green pay key.
- Money windows (payment, charge, discount, clearing, split): the ledger-line layout with `data-ledger-tone`.
- Account statement: option «أ» on the page and in its window. Charcoal balance card plus four tone figures, one toolbar row, all 14 columns, month bands, and the floating glass dock of raised coloured keys.
- Subscriber profile window: its three tabs (البيانات، الحساب، الاستهلاك) use glass section cards, tone figures and the statement's kind chips.
- The working branch is chosen from the top-bar chip and persists across pages. Pages show no big branch bar.
- Spacing and alignment are part of the design: consistent padding, aligned columns, no wrapping toolbars on desktop, and no horizontal page scroll on phones.

## Checks before merging
- `npm run lint`, `npm test`, `npx vitest run`, the browser suites (`node tests/Browser/run.mjs` and the relevant `--flag`), `php artisan test --compact` when PHP changes, and `vendor/bin/pint --dirty --format agent` for PHP.
- Look at the change in light and dark, glass and solid, and at phone width before calling it done.
