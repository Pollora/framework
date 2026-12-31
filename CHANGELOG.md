# Changelog

All notable changes to the Pollora framework will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased](https://github.com/Pollora/framework/compare/v13.50.1...develop)

### Security

- **Error views of a module no longer receive the exception itself outside debug mode.** `$exception` keeps the status, the headers and a message written with `abort()`; the message of a converted exception (a missing model, a refused policy) is replaced by the neutral one, and there is no file, line, trace or previous exception. With `app.debug` on, nothing changes (#683).

### Fixed

- **A newer `pollora/abilities` bundled by a plugin is used again.** The framework built the abilities services while Laravel booted, before the plugins loaded, so the project's copy always served. It now builds them from `plugins_loaded` on. A project that declares abilities of its own (`#[Ability]` classes, or `Ability::` calls in a provider) still loads its copy first: keep it up to date (#876).

## [v13.50.1](https://github.com/Pollora/framework/compare/v13.50.0...v13.50.1) - 2026-12-31

### Changed

- **`DiscoveryCacheManagerInterface` is bound when `pollora/discovery` 0.4 is installed.** `pollora/discovery` 0.4 makes its cache manager `final` behind that interface. The provider aliases the interface to the one cache manager it builds, so a project, a package or a test depends on the contract; with `pollora/discovery` 0.3 the alias is inert and nothing changes. The doctor's discovery check keeps the implementation as its constructor type (changing it would break the published signature in a minor version; 14.0).

### Fixed

- **A warning or a notice from WordPress or a plugin no longer answers 500.** Laravel turned it into an exception, so a missing array key in a plugin, or an update check that could not reach WordPress.org, ended the request, in production too, where a WordPress site carries on. Warnings and notices raised from files under WordPress core, the plugins and the must-use plugins are now logged to the `wordpress` channel (`storage/logs/wordpress.log` by default), each distinct message once per place and request, and nothing is printed. Errors from the application, the themes and `vendor/` still throw, and so do exceptions and fatal errors. A plugin of your own under the plugins directory follows the plugin rule.

## [v13.50.0](https://github.com/Pollora/framework/compare/v13.49.0...v13.50.0) - 2026-12-30

### Changed

- **Requires Laravel 13.50**: the `illuminate/*` packages are required at `^13.50` (they were `^13.49`), like every minor before it. A project on an older Laravel 13 updates Laravel with the framework. The diff of Laravel v13.49.0 to v13.50.0 was read for what the framework extends or overrides (`Vite`, the exception `Handler`, the application and the kernels): nothing it relies on changed.
- **`pollora:doctor` says what is known about Laravel sessions on a network.** Tests now send requests with the Host headers of a main host, a subdomain and a mapped domain through the real session, cookie and CSRF middleware: the session cookie is host-only by default and each host keeps its own session. The `MultisiteCheck` no longer lists sessions as unverified, and warns when `SESSION_DOMAIN` is set: a site mapped to another domain cannot keep a Laravel session then (the browser rejects the cookie and forms answer 419).

### Fixed

- **Static analysis no longer depends on the container's `modules` binding being resolved.** Eight places that call `make('modules')` now declare the Nwidart `RepositoryInterface` they get back, as the module discovery already did. Without it PHPStan saw `mixed` whenever Larastan could not boot the application, and the `Code Quality` job failed at random on unrelated changes. No runtime behaviour changes.

## [v13.49.0](https://github.com/Pollora/framework/compare/v13.46.1...v13.49.0) - 2026-12-28

### Added

- **`pollora:make:ability` creates an ability class and its Pest test.** The class goes to `app/Cms/Abilities`, or to a theme, plugin, module or path with `--theme`, `--plugin`, `--module` and `--path`, as with the other generators; it carries `#[Ability]` and implements `AbilityHandler`, and lets only administrators (`manage_options`) run it. `--ability`, `--label`, `--description`, `--category` and `--behaviour` fill the attribute. The test is written under the project's `tests/Feature`, where `php artisan test` finds it.
- **`pollora:abilities:list` lists the abilities the project publishes**, declared by `#[Ability]` or the `Ability` facade: name, label, category, source class and behaviour, `--json` for scripts. The abilities of WordPress and of other plugins are left out. It needs WordPress 6.9 or later.

### Changed

- **Requires Laravel 13.49**: the `illuminate/*` packages are required at `^13.49` (they were `^13.46`), like every minor before it. A project on an older Laravel 13 updates Laravel with the framework. The release number follows Laravel's minor version.
- **Dependencies raised to the releases the project is tested with**: `pollora/abilities` ^1.2, `nwidart/laravel-modules` ^13.7, `spatie/php-structure-discoverer` ^2.5; development tools `orchestra/testbench` ^11.5.1, `laravel/pint` ^1.33, Prettier 3.10.3, Playwright 1.66.1 and `@wordpress/e2e-test-utils-playwright` 3.5.1.

## [v13.46.1](https://github.com/Pollora/framework/compare/v13.46.0...v13.46.1) - 2026-12-15

### Deprecated

- **`ModuleCollection` and `PluginCollection` are deprecated, and removed in 14.0.** Both live in the domain and extend `Illuminate\Support\Collection`. Use `ModuleList` and `PluginList`, immutable lists with the same domain methods and no Laravel dependency (`collect($list->all())` gives a Laravel collection back). `PluginManager::collect()` and `PluginRepository::collect()` are deprecated for `pluginList()`; they return the same objects as before in 13.x.
- **Two infrastructure types in the signatures of `ThemeRegistrar` change in 14.0** (#799): the `WordPressThemeParser` of the `$themeParser` constructor parameter and protected property becomes a `Pollora\Theme\Domain\Contracts\ThemeParserInterface`, a port added by 14.0, and the `LaravelThemeModule` return type of `createThemeModule()` becomes `ThemeModuleInterface`. The class, its constructor, the property and the method stay; the notice is in the PHPDoc only, with no runtime warning.

### Fixed

- **`Theme::hasTheme()` and the other repository reads follow theme registration.** The theme registrar reset the repository cache through `ModuleRepositoryInterface`, which no service provider binds, so nothing was reset: a theme registry read before the theme registered stayed empty for the rest of the request, and kept the theme after `resetActiveTheme()`. It now resets the `theme.repository` binding the theme manager reads.
- **`wp_mail()` with its attachments as a text sends the mail again.** WordPress accepts one path, or several on separate lines, and hands `pre_wp_mail` the value as given; the mail handler passed it to `Mailer::send()`, which takes an array, and the call stopped on a `TypeError`. The text is now split into its paths.
- **`UserDeleted` is dispatched for a user who had a role that no longer exists.** The listener read the name of each role of the deleted user from `wp_roles()`, which has no entry for a role a plugin removed since, so the deletion stopped on a `TypeError`. Such a role is now reported by its slug.
- **`RecursiveMenuIterator` treats a menu item without children as a leaf.** It read `$item->children`, a property only `buildMenuTree()` sets, so an iterator built from a collection of menu items it had not gone through stopped with an error on `null->isEmpty()`. Such an item is now a leaf.
- **`PluginUpdated` and `ThemeUpdated` are dispatched for an automatic background update of a single plugin or theme.** The installer listener read the updated slug from the upgrader skin (`$upgrader->skin->plugin`, `->theme`), which only the skin of the update screen has: the skin of an automatic update has neither, so the listener read an undefined property and looked up a plugin with no slug. It now reads the slug from the `hook_extra` WordPress passes to `upgrader_process_complete` (`plugin`, `theme`), which every single update carries, and dispatches nothing when it is absent.
- **A post type or taxonomy whose `configuring()` method sets some labels keeps the other labels its attributes give.** The discovery merged the two sets of labels, then replaced the result with the labels of `configuring()` alone when it merged the other arguments: the labels Pollora generates from the singular and plural names, and those of `#[Labels]`, were dropped, and WordPress fell back to its own ("Posts", "Tags"). The labels set in `configuring()` still win over the attributes'.
- **`LaravelPluginModule` and `LaravelThemeModule` say that the Laravel application is needed for their cached services path.** Built with a bare container, `getCachedServicesPath()` stopped on "Call to undefined method getCachedServicesPath()"; it now throws a `LogicException` that names the plugin or theme and the container given. Nothing changes with the application, which is what the framework passes.
- **`Auth::once()` with the `wp` guard returns `false` instead of throwing a `TypeError` when WordPress accepts the credentials of a user the `User` model cannot find** (the model reading another connection or table prefix than WordPress). `attempt()` already returned `false` in that case.
- **The page template list no longer walks a theme's `node_modules`, nor lists a template twice.** To add the Blade templates that declare `{{-- Template Name: ... --}}`, the filter on `theme_templates` walked every view path, the theme root included: Pollora registers it for the PHP stubs WordPress needs, so the walk read the whole theme, `node_modules` included (171,000 files and about 3 seconds on every admin screen that lists page templates, measured on a project without a persistent object cache), and a template of the theme's `resources/views` was listed twice, once under its own path and once as `resources/views/...`. A theme root (a view path holding a `style.css`) is now read as WordPress reads it for page templates, its files and one level of subdirectories; no `node_modules` directory is entered; a directory that is a view path of its own is read once, under its own path; and when two view paths hold the same template, its name comes from the one the view finder reads first, the one that renders it (the active theme over its parent). A Blade template nested two levels or more under a theme root, outside its views, is no longer listed. Reported with a first fix by @Loubal70 (#826).

### Changed

- **`PluginRegistrar` reaches the plugin and module services through domain ports** (the three module ports, and the new `PluginRepositoryInterface`, implemented by `PluginRepository`). Its `WordPressPluginParser` constructor parameter and property and the `LaravelPluginModule` return type of `createPluginModule()` are unchanged in 13.x and deprecated: 14.0 declares `PluginParserInterface` and `PluginModuleInterface`.
- **The module services have domain ports.** `ModuleAssetManagerInterface`, `ModuleConfigurationLoaderInterface`, `ModuleRouteLoaderInterface` and `ModuleActivationInterface` (in `Pollora\Modules\Domain\Contracts`) are bound by the module service provider; the first three resolve to the concrete class of the same name, so a project that rebinds it keeps its override. `DiscoverModulesUseCase` and `ApplyModulesUseCase` now take any `ModuleDiscoveryOrchestratorInterface`, and the application layer of the Modules module no longer names an infrastructure class.
- **The theme registrar and manager reach the module services through ports.** `ThemeRegistrar` and `ThemeManager` now ask the container for `ThemeAssetSetupInterface`, `ThemeConfigurationLoaderInterface`, `ThemeComponentSetupInterface` and `ThemeRouteLoaderInterface` (`Pollora\Theme\Domain\Contracts`), which `ThemeServiceProvider` binds to adapters over the module services it used directly before; `ThemeRepository` implements `ResettableThemeCacheInterface`. No public signature changes, and the module services can still be replaced in the container. A project that builds these two classes itself, without the provider, binds the ports; a port left unbound is reported as an error that names it and what was left out.
- **`Route::wp()` says when the routes do not come from the Pollora router.** It now throws a `LogicException` naming `ExtendedRouter` instead of a bare call to an undefined method. Development only: Gravity Forms forms and entries are loaded behind a `class_exists('GFAPI')` check, `WPINC` is defined for static analysis, `$wpdb->dbh` is described as `mysqli|PDO|false|null` in a PHPStan stub, and the last single PHPStan baseline entries are fixed in code, which empties the baseline.
- **`Vite::getAssetUrls()` reads the manifest through an internal helper.** The macro now delegates to `ViteManifestReader`, which extends Laravel's `Vite` to reach its protected manifest methods with their real types, instead of a closure bound to the Vite instance. Same URLs, same exceptions; the asset manager calls the helper directly.
- Development only: the 404 fallback of `FrontendController` renders `errors.404`, then `errors::404`, through one private helper, so PHPStan no longer needs the ignored `view-string` rule for it (`phpstan-ignore-rules.neon` is now empty). A test pins that cascade. The static type coverage floor of the Harness ratchet is raised to 98.2 %.
- Development only: PHPStan runs at level max, with no baseline entries. Container closures are typed and the remaining values of unknown type are checked or described where they are used. The few behaviours that follow, on data of the wrong type: an entry point the Vite manifest describes without a file is left out of `getAssetUrls()`; a `wp_template_enhancement_output_buffer` callback returning something else than a text leaves the page as rendered instead of emptying it; a post type or taxonomy whose slug is not a scalar is not registered; non-string entries are ignored in the block bindings' supported attributes and in pattern headers, and a widget lookup without a widget factory finds nothing. The Harness ratchet records level max.
- Development only: PHPStan runs at level 9, with no baseline entries. Values that come from the configuration, from WordPress options and globals, from decoded JSON and from the container are checked or narrowed where they were used as if their type were known (`Pollora\Support\Domain\Value` is the internal helper for it), and a PSR-11 stub types `ContainerInterface::get(Foo::class)` as `Foo`. Four calls carry an inline ignore with its reason. The few behaviours that follow: a discovered item that does not describe a class or method is skipped, a GitHub tag without a name is left out of `ModuleDownloader::getAvailableVersions()`, `pollora:media:migrate --replace-urls` stops with an error when WordPress's database object is not available, a `wp_mail` filter answering a field with the wrong type keeps the original value, and a login design token that is neither a text nor a list of texts is dropped. The Harness ratchet records level 9.
- Development only: PHPStan runs at level 8, with no baseline entries. Nullable values are narrowed or checked where they were used as if they could not be null. The Harness ratchet records level 8.
- Development only: PHPStan runs at level 7, with no baseline entries. Two lines carry an inline ignore with its reason: the dynamic `children` property of menu items, and the cron arguments passed to `do_action_ref_array()` unchanged. The Harness ratchet records level 7.
- Development only: the module check (`ModuleActivationCheck`) reads the module names in a plain loop instead of a closure, after PHPStan reported `object::getName()` there twice on runs that had not touched the file. The Harness mutation cache of `develop` is switched on (`mutation.baseline`), and the reasons of the two architecture exemptions (ARCH-01, ARCH-03) now say what is left for 14.0.
- Development only: PHPStan runs at level 6, with no baseline entries. The PHPDoc of the source now gives the key and value types of every array and the type arguments of every generic class. No native signature changes. The Harness ratchet records level 6.
- Development only: PHPStan reads the configuration files of the modules (`src/<Module>/config`) as configuration, where `env()` is correct since they are merged with `mergeConfigFrom()` and cached by `config:cache`. The baseline drops from 52 to 27 entries.

## [v13.46.0](https://github.com/Pollora/framework/compare/v13.45.5...v13.46.0) - 2026-12-09

### Changed

- **Requires Laravel 13.46.** The `illuminate/*` packages are required at `^13.46` (they were `^13.45`), and the framework follows Laravel's line. The test suite and static analysis pass against Laravel 13.46.0, and the suite passes with the packages held at their lowest allowed versions. A project that keeps `laravel/framework` below 13.46 must update it. Nothing the framework overrides changed behaviour in 13.46: Laravel 13.46 reverts its 13.45 handling of `withoutMiddleware()` for middleware given with parameters, which the session middleware the framework removes from some routes (plain class names) never relied on.
- Development only: the Block Bindings browser test finds the open menus by visibility, since the editor shipped with WordPress 7.2 no longer marks an open menu `data-open="true"`. With it, the whole browser suite (Chromium, Firefox and WebKit) passes on a site running WordPress 7.2.0.

## [v13.45.5](https://github.com/Pollora/framework/compare/v13.45.4...v13.45.5) - 2026-12-09

### Fixed

- **The patch that renames `__()` in WordPress core applies to WordPress 7.2.0 as well as to 7.1.x.** WordPress 7.2 added two `@phpstan-param` lines above `__()` in `wp-includes/l10n.php`, so the patch, with three lines of context before the change, no longer applied and `composer install` stopped with "No available patcher was able to apply patch" for `johnpbloch/wordpress-core` 7.2.0: a new project, or an update of WordPress to 7.2, on a Pollora that carries the old patch. The new patch keeps one line of context on each side and was checked on WordPress 7.1.0, 7.1.5 and 7.2.0. `composer.json` and `patches.lock.json` point at it. A project that updates WordPress to 7.2 must also update `pollora/framework` to the release that carries this change; the earlier releases keep the old patch.
- **`pollora:install` no longer stops with `Class "WP_HTML_Tag_Processor" not found` on WordPress 7.2.** `wp_kses()` parses with the HTML API since 7.2, and `wp_install()` reaches it through `sanitize_option()` while it fills the options table; the minimal WordPress that the install command loads by hand did not include the HTML API. It now loads the same files, in the same order, as `wp-settings.php`.
- **The patch that renames `__()` in `php-stubs/wordpress-stubs` applies to the stubs 7.2.0 as well as to 7.1.x.** 7.2.0, released on 2026-12-08, added two `@phpstan-param` lines above `__()`, so the patch (three lines of context before the change) no longer applied and `composer install` stopped with "No available patcher was able to apply patch" wherever the newest stubs were resolved, a project that requires the stubs next to Pollora included. The new patch keeps one line of context on each side. `composer.json` and `patches.lock.json` point at it. While `pollora/colt` 11.1.0 still declares the old patch, the framework ignores the patches of that dependency (`extra.composer-patches.ignore-dependency-patches`), which is the same patch it applies itself; colt 11.1.1 carries the new one.
- **`pollora:install` no longer fails with "Site title is required" when there is no terminal.** Composer runs its scripts without one, so `composer create-project` and `ddev composer create-project` stopped there when the database was already reachable, as did a CI job or a piped run without `--no-interaction`. Without a terminal the command now installs as with `--no-interaction`: options given are kept, the others take their defaults, the `default` theme is generated, and a generated admin password is printed once, in that output.

## [v13.45.4](https://github.com/Pollora/framework/compare/v13.45.3...v13.45.4) - 2026-12-08

### Changed

- **`IsolatesWordPressHooks`: a handler given to `Schedule::call()` as a string or `[class, method]` is no longer kept for the next test.** It now goes with the application that declared it, as a closure handler already did, and the next declaration of its event attaches it again. A handler declared by code that runs once per process outside the WordPress load, such as a file first included during a test, is not declared again: move the declaration to a service provider. Handlers hooked while WordPress loaded are kept as before.
- **The trait restores what `pollora/roles` and `pollora/schedule` hook once per process through the packages' own `Role::restoreHooks()` and `Schedule::restoreHooks()`**, instead of recognising their internal classes. This also brings back, after a test, the Action Scheduler watchers of the scheduler and a role refresh still waiting for its hook, which were removed with the test. Requires `pollora/roles` ^0.2.4 and `pollora/schedule` ^1.1: a project that held one of them at an older version must update it.
- Development only: the nightly performance gate (PERF-07) no longer compares one night with another, which failed whenever GitHub handed out a slower runner. It measures the framework and the previous release turn by turn on the same runner and keeps the same 10 % limit on the median change.

## [v13.45.3](https://github.com/Pollora/framework/compare/v13.45.2...v13.45.3) - 2026-12-06

### Changed

- **`coduo/php-humanizer` is no longer a dependency.** `humanize_class_name()` was the only user of it and now does the same work itself: same signature, same result for every class name (checked against the library over 20,000 random names). The library, in every 5.x release, declares `"psr-4": {"": "src/"}` in its `composer.json`, an empty namespace prefix `roave/backward-compatibility-check` refuses ("An invalid empty string provided as a PSR mapping prefix"), so the QA-05 job could compare nothing for the framework nor for the packages that require it. An application that called `Coduo\PHPHumanizer\` directly through the framework must now require `coduo/php-humanizer` itself.
- Requires the patch releases of three packages the framework already used: `pollora/object-cache` ^0.3.3 (a crash in `wp_cache_delete_multiple` and a raw Redis connect warning), `pollora/hook` ^2.0.3 (parameter counting for invokable objects and `Class::method` strings; an async handler that is not public is refused early) and `pollora/wp-rest` ^2.0.4 (a discovery reflection cache fix). A project that held back one of them at an older patch version must update it.
- Development only: `wp-cli/wp-cli` ^3.0 and `@playwright/test` 1.65.2 for the browser tests.
- Development only: PHPStan ^2.4 (the cap below 2.3.6 is lifted), `pestphp/pest-plugin-type-coverage` ^3.6.1 carried with a patch of its own (`patches.json`, kept out of what a project installs; upstream pestphp/pest-plugin-type-coverage#84), and the Rector configuration skips `InlineIfToExplicitIfRector` (it rewrites `defined('X') || define(...)`) and no longer passes the deprecated `earlyReturn`.

## [v13.45.2](https://github.com/Pollora/framework/compare/v13.45.1...v13.45.2) - 2026-12-04

### Added

- **`Pollora\Testing\IsolatesWordPressHooks`: the hooks of one test no longer reach the next one** ([#741](https://github.com/Pollora/framework/issues/741)). A test process loads WordPress once and creates one application per test, so the callbacks of a flushed application stayed in `$wp_filter` and failed, or ran twice, when a later test fired them. Add the trait to the base test case of the project (`use IsolatesWordPressHooks;`); nothing changes without it. After each test, `$wp_filter`, `$wp_actions` and `$wp_filters` go back to what loading WordPress left: what the application or the test hooked is removed, what the core, plugins, must-use plugins and `functions.php` hooked is kept, as are the static methods hooked while the application booted and what `pollora/roles` and `pollora/schedule` hook once per process. It restores hooks only: other statics and WordPress globals still outlive a test. A callback hooked by a file first included during a test is removed with the rest and does not come back. Requires `APP_ENV=testing` for the load to be recorded; without it, each test only gets back the hooks it started with.

### Changed

- **The module template bundled with the framework is level with `pollora/module-default` v1.0.0**: its `package.json` asks for the current `@wordpress/*` packages (`block-editor` ^20, `blocks` ^17.1, `components` ^44, `element` ^10.1, `i18n` ^7.1), so that `npm install` in a module written from this copy, when the download fails, prints no peer or deprecation warning. Existing modules are not changed.
- **`pollora:make:block` adds the same `@wordpress/*` versions** to a theme, plugin or module that does not declare these packages. Versions already declared are left as they are.

### Fixed

- **In a test process, every application has the theme and plugins that register with Pollora, not only the first** ([#749](https://github.com/Pollora/framework/issues/749)). WordPress includes `functions.php` and plugin files once per process, so from the second test on `pollora_register()` was never called again: no theme views, configuration or providers, and no plugin ones. The calls made while WordPress loads are now remembered and repeated for each later application, and what they hook into `plugins_loaded`, `setup_theme`, `after_setup_theme`, `widgets_init`, `init` and `wp_loaded` runs again, without counting those actions twice; the callbacks of the earlier application they replace are unhooked, with or without `IsolatesWordPressHooks`. Only under unit tests (`APP_ENV=testing`): nothing is repeated elsewhere. Only `pollora_register()` is repeated: other code of `functions.php`, of a plugin file or of `app/inc` still runs once per process, as does a direct call to a registrar.
- **The files of a module's `app/inc` are included once per process.** A module registered a second time, as when a child theme and its parent both call `pollora_register(ModuleType::Theme)`, included them again, which is fatal when one declares a function.
- **`pollora:make:theme`, `pollora:make:plugin` and `pollora:make:module` can authenticate their requests to the GitHub API** ([#747](https://github.com/Pollora/framework/issues/747)). Since 13.45.1 nothing is downloaded when the list of tags cannot be read, and the anonymous limit of 60 requests an hour for each IP address is easily reached from a shared address such as a CI runner. Set `MODULES_GITHUB_TOKEN` (`modules.versions.github_token`, so far only used by the update checks of private modules) and those requests are authenticated. The token goes to `https://api.github.com` only: not to the archive or checksum downloads of github.com, and not along a redirect that leaves the API. It therefore does not make the archive of a private repository downloadable. `GITHUB_TOKEN` is not read: map it to `MODULES_GITHUB_TOKEN` where that is wanted. A refusal for a `403` or `429` now says how to configure the token. **If you already set `MODULES_GITHUB_TOKEN`**, these commands now send it too: a token that is expired or revoked makes them fail with a `401` where the anonymous request would have worked. Without a token nothing changes.

### Security

- **WordPress pages bound to one visitor are no longer sent as publicly cacheable. This changes what a shared cache may store.** The framework answered `Cache-Control: public` to every visitor not logged in to WordPress, so a shared cache could store such a page and serve it, its cookies or session included, to someone else. Where it would have answered `public`, it now answers `private, no-cache, must-revalidate` (`no-store` is kept) when `wordpress.sessions` is enabled and the page is served by a `Route::wp()` route that has the session of the `web` group, as one declared in `routes/web.php` does (**enabled is the framework default when the project's `config/wordpress.php` lacks the key**); when a cookie is set or queued, `setcookie()` and `session_start()` included; when the request otherwise has a Laravel session; or when a `Cache-Control` already sent forbids shared storage. **If your front end needs no session, set `'sessions' => false` in `config/wordpress.php`**: the session no longer keeps those pages out of shared caches (`csrf_token()`, `old()` and flash data then have nothing to read from). A plugin that sets a cookie for every visitor now keeps the pages it does so on out of shared caches. Cache directives your application sets on its response are left as they are. If a shared cache stands in front of the site, purge it after upgrading.
- **Redirects of the module update check are handled by the framework when the request carries a token.** They are followed only within the same scheme, host and port, up to five, which covers a renamed repository; any other redirect counts as no answer. Requests without credentials are unchanged.

## [v13.45.1](https://github.com/Pollora/framework/compare/v13.45.0...v13.45.1) - 2026-12-03

### Added

- **A downloaded theme, plugin or module is checked against the SHA-256 its author publishes with the release** ([#707](https://github.com/Pollora/framework/issues/707)). Attach an asset named `module.sha256` to the GitHub release of a tag, holding the digest of `archive/refs/tags/<tag>.zip` as one line of `sha256sum` output (or the digest alone). When it does not match, nothing is extracted, the temporary file is deleted and a `ModuleException` is thrown; the same applies when it cannot be read (network error, any answer other than a 404 from github.com, content that is not one digest). **A release without that asset, and a branch download, are installed as before, with a warning** printed by `pollora:make:theme`, `pollora:make:plugin` and `pollora:make:module` and written to the log; none of the default templates publishes one yet. As after any failed download, a refused archive leaves the plugin and module commands writing their bundled template, and `pollora:make:theme` failing. This detects an archive that differs from what the author hashed. It is no signature: whoever controls the repository can publish a matching checksum, or remove it. GitHub does not guarantee that the bytes of its tag archives never change; if they do, the install is refused until the author publishes the new digest.

### Changed

- **When no version is asked for and the list of tags cannot be read, nothing is downloaded any more** ([#707](https://github.com/Pollora/framework/issues/707)). A refusal or failure of GitHub (`403` and `429` of the rate limit, `5xx`, any other status than `200` and `404`) or an answer that is not a list of tags used to install the default branch, which no checksum covers. It, and a network error, now throw a `ModuleException` that says to retry later or to pass `--repo-version`. **This can change what you see under the unauthenticated rate limit of the GitHub API**: `pollora:make:plugin` and `pollora:make:module` then write their bundled template, and `pollora:make:theme` fails. A repository GitHub says has no usable tag (none listed, no name usable as a tag, or a `404`) is still installed from its default branch, with a warning.

### Fixed

- **`pollora:install` says when no theme was generated.** It ignored a failing `pollora:make:theme` and ended on its success message, leaving a site whose front end cannot render. It now ends with a warning and the command to run, also with `--install`. The exit code stays `0`: WordPress is installed.
- **What the `#[Ability]`, `#[PostType]`, `#[Taxonomy]`, `#[WpCli]` and `#[Schedule]` discoveries cannot register is now written to the application log.** Their service providers built them without a logger, so the errors they catch were dropped without a trace, as were the WP-CLI commands `WP_CLI::add_command()` refuses. What gets registered does not change: a project may simply start seeing errors that were already happening.

## [v13.45.0](https://github.com/Pollora/framework/compare/v13.44.2...v13.45.0) - 2026-12-02

### Added

- **A response can be kept out of shared caches: the `pollora/route/private_response` filter.** On WordPress routes the framework sends `Cache-Control: public` to every visitor who is not logged in, and so did it to a guest carrying a cart or any other content of their own, which a CDN could then serve to someone else. A callback now returns `true` to mark a response: it is sent `private, no-cache, must-revalidate` (`no-store` is kept), even when the application had set public directives, and `Expires`, `CDN-Cache-Control` and `Surrogate-Control` are removed. The filter receives the current value, the request and the response; it defaults to `false`, so nothing changes for a project that adds no callback. A `no-store` already sent with `header()`, as WordPress and WooCommerce do on pages they forbid to store, is kept too.
- **`pollora.ajax.nonce_by_default` turns the nonce check on for the actions that did not choose.** Off unless set. In `config/pollora/ajax.php`, `return ['nonce_by_default' => true];` refuses a request without a valid nonce for the action name (403, `pollora_ajax_invalid_nonce`), guests included: send the nonce (`wp_create_nonce('action_name')` in `_ajax_nonce`), or declare `nonce: false` where none makes sense. New projects created from the skeleton turn it on. A `pollora/ajax/nonce_by_default` filter added by the project at a priority above 1 keeps the last word.

### Changed

- **Built on Laravel 13.45.** The `illuminate/*` packages are required at `^13.45` (they were `^13.44`), and the framework follows Laravel's line. The test suite and static analysis pass against Laravel 13.45.0.
- **`pollora/ajax` 2.0 is accepted (`^1.3.1 || ^2.0.1`), and your AJAX actions keep running as before.** On its own, 2.0 verifies a nonce for an action that says neither `nonce:` / `->requireNonce()` nor `nonce: false` / `->withoutNonce()`; the framework turns that default off, so a `composer update` that installs it refuses no request. With `WP_DEBUG` on, each such action is reported (`_doing_it_wrong()`, outside AJAX requests): it is open to cross-site request forgery, as it was in 1.x. `pollora/attributes` 0.1.5 or later is now required.
- Accepts `pollora/wp-cli` 0.2. **Check your project if it extends or mocks `Pollora\WpCli\Application\Services\WpCliService`**: the class is `final` from 0.2.0, so a class that extends it no longer loads and Mockery cannot mock it. Use `Pollora\WpCli\Domain\Contracts\WpCliServiceInterface` instead.
- Internal quality only, nothing to do on a project: the mutation canary of the harness no longer refuses `src/Proxy/WordPressDatabase.php`, nor the event classes of `src/Events/WordPress`. The `wpdb` stub of the tests is declared by the test bootstrap, so a mutant of the class can be loaded before the test files are, and the test that lists the event classes skips the hidden copy the bootstrap writes next to a mutated source.

### Fixed

- **An `#[Ajax]` action that fails to register no longer affects the others.** Its error surfaced while the next action was being set up, which could then be hooked without its declared access, nonce or capability, and the last action's error stopped discovery; each action is now registered inside its own error boundary, and failures are written to the application log. `pollora/ajax` 1.3.1 or 2.0.1 is now required: earlier versions fail to register some of these actions on `admin-ajax.php`.

## [v13.44.2](https://github.com/Pollora/framework/compare/v13.44.1...v13.44.2) - 2026-11-26

### Added

- **`pollora:salts:generate` writes the eight WordPress keys and salts to `.env`, and `pollora:install` runs it for a new site.** Only the missing ones (neither in the environment of the process nor in `.env`, the sample value counting as missing) are written, 64 random characters each, never printed; `--force` replaces them all, which signs everyone out. Without a `.env` file (a platform that gives variables to the process) nothing is created. Until now nothing generated them: a new project let WordPress make its own and keep them in the database, next to the sessions they sign. An installed site is not touched; run the command once to give it its own (everyone has to log in again).

### Fixed

- **`DB_CONNECTION=mariadb` was treated as no database.** Laravel has a `mariadb` driver of its own, but only `mysql` and `sqlite` counted: the site answered *not set up yet*, and `pollora:install` failed with `Undefined constant … WPINC`. `mariadb` is now accepted like `mysql`, and `pollora:env:setup` keeps it when the project chose it.
- **`.env` was looked for in the working directory** by the environment file writer: run from elsewhere, it read `.env.example` and could overwrite the real file with it. It now reads the project's.

## [v13.44.1](https://github.com/Pollora/framework/compare/v13.44.0...v13.44.1) - 2026-11-26

### Fixed

- **REST requests get the hooks the application's providers add in `boot()`.** WordPress answers a REST request (`/wp-json/…`, `/?rest_route=…`) while it parses the request, inside `wp()`, and exits. `wp()` ran from `WordPressServiceProvider::boot()`, before the application's and the theme's providers had booted, so `app()->isBooted()` was `false` there and every filter, action, binding or REST route those providers add in `boot()` was missing: block editor saves did not fire a `save_post` hooked there, and a route registered there answered `rest_no_route`. `wp()` now runs in `App::booted()`, just before `template_redirect` (#419), still before routing. A project that hooked in `register()` to work around this can move its hooks back to `boot()`; one that hooked in both gets them twice.
- **Behaviour change, front-end pages included: check it before updating.** The main query is now built after the application's and the theme's providers have booted.
  - Hooks on the main query (`pre_get_posts`, `parse_query`, `request`) added in a provider's `boot()` were not applied until now. They are applied now, so an existing site can show different content.
  - A provider that reads the main query (`is_*()`, `get_queried_object()`, query vars) in its `boot()` now runs before it is parsed. So does a route file that reads it while it is loaded. Read it from a hook such as `wp`, or inside the route.
  - A `booted()` callback is not enough: one registered in `register()`, or by a provider that boots before WordPress's, still runs before the query is parsed.
  - On a REST request WordPress answers and exits, so a `booted()` callback registered from an application provider's `boot()` never runs (it did not before either).

### Changed

- Internal quality only, nothing to do on a project: the type coverage gaps are closed (a stray mutation-testing file removed from the repository, contract-bound parameters typed `mixed`), and the type coverage and PHPStan baseline floors are recorded.

## [v13.44.0](https://github.com/Pollora/framework/compare/v13.43.4...v13.44.0) - 2026-11-24

### Changed

- **Built on Laravel 13.44.** The `illuminate/*` packages are required at `^13.44` (they were `^13.43`), and the framework follows Laravel's line again. The test suite and static analysis pass against Laravel 13.44.0.
- **`pollora/object-cache` is required at `^0.3.1`.** 0.3.1 fixes the drop-in when the Composer autoloader it names cannot be read by the web server: it used to stop the whole site with a fatal error when the file existed but could not be opened, and stayed off without a word otherwise. It now stays inert and writes the path to the PHP error log, and `pollora:object-cache:status` has an `Autoloader` line (the path, whether this user can read it, and a flag for a path in the home directory). Run `pollora:object-cache:enable` again to update the drop-in file.

## [v13.43.4](https://github.com/Pollora/framework/compare/v13.43.3...v13.43.4) - 2026-11-24

### Fixed

- **The `OBJECT_CACHE_*` environment variables work again.** v13.43.3 dropped them when the Laravel side of `pollora/object-cache` moved here: `OBJECT_CACHE_PREFETCH`, `OBJECT_CACHE_REDIS_DATABASE`, `OBJECT_CACHE_REDIS_CONNECTION`, `OBJECT_CACHE_CONNECT_TIMEOUT`, `OBJECT_CACHE_READ_TIMEOUT`, `OBJECT_CACHE_PERSISTENT`, `OBJECT_CACHE_PREFIX`, `OBJECT_CACHE_SERIALIZER`, `OBJECT_CACHE_MAX_TTL`, `OBJECT_CACHE_PREFETCH_MAX_KEYS`, `OBJECT_CACHE_PREFETCH_TTL`, `OBJECT_CACHE_LARAVEL_GROUP` and `OBJECT_CACHE_FLUSH_WITH_CACHE_CLEAR` were read by the earlier releases of the package and were silently ignored, so a project that turned the prefetch on or gave the cache a database of its own through `.env` got neither. The settings of `pollora.object-cache` are now merged key by key over the package defaults (a list a project sets replaces the default list instead of mixing with it).

## [v13.43.3](https://github.com/Pollora/framework/compare/v13.43.2...v13.43.3) - 2026-11-24

### Added

- **A persistent Redis object cache, shipped with the framework.** `pollora/object-cache` ^0.3 is now required: it is independent of Laravel (it also runs on a classic WordPress or Bedrock), and the framework brings the Laravel side. `RedisObjectCache` builds the package's settings from the Redis connection of `config/database.php` (the one `pollora.object-cache.connection` names, `default` unless changed; its `options` are ignored) and from `pollora.object-cache` (the package defaults, merged), registers them for the `object-cache.php` drop-in, and adds the `pollora:object-cache:enable|disable|status|flush` commands, the `Cache::store('wordpress')` driver, a flush of the site's keys with `cache:clear` (`pollora.object-cache.laravel.flush_with_cache_clear`) and an empty request cache before each queued job. The command names and the `pollora.object-cache.*` keys (including `prefetch.exclude_groups`, which `pollora/woocommerce` fills) are the ones of the earlier releases of the package; the drop-in stays off until `pollora:object-cache:enable` installs it, and phpredis (`ext-redis`) is still needed. Re-run `pollora:object-cache:enable` after the update: the drop-in is now version 2.

### Changed

- **`pollora/media` is accepted up to `^0.10`** (`^0.8 || ^0.9 || ^0.10`). `media` 0.10.0 refuses an empty signing key for the size signatures (a size URL could be signed by anyone with an empty `app.key`) and aligns the thumbnail drivers on the port; the framework never builds the two drivers whose constructor changed.

## [v13.43.2](https://github.com/Pollora/framework/compare/v13.43.1...v13.43.2) - 2026-11-23

### Added

- **SQLite, opt-in, for development, CI and demos (#527).** `pollora:install --db=sqlite` (and `pollora:env:setup --db=sqlite`) points the project at a SQLite file (`database/database.sqlite` unless the `sqlite` connection names another `.sqlite`, `.sqlite3` or `.db` file), writes `DB_CONNECTION` and `DB_DATABASE` to `.env`, then installs in a second process so that Laravel and WordPress read the new connection. WordPress still speaks MySQL: on SQLite the SQLite Database Integration plugin (`composer require wp-plugin/sqlite-database-integration`) translates its queries, through a `db.php` drop-in that the project provides (the skeleton's does it when `DB_CONNECTION=sqlite`). The command stops with that command line when the plugin is missing. **Not for production**: MySQL or MariaDB stays the supported database there, SQL written by hand for MySQL in a plugin may not run, WooCommerce is not guaranteed, only one process writes at a time, and the database file is the site to back up. A project that does not pass `--db` and does not set `DB_CONNECTION=sqlite` behaves exactly as before. `pollora:doctor` has a check, **SQLite Database Integration plugin**, skipped on MySQL, that fails when the default connection is SQLite and the plugin or the drop-in is missing, or when the database file sits under `public/`. The setup page and `pollora:install` say which command to run. Until now a `sqlite` connection answered 503 *Pollora is not set up yet*: `Bootstrap`, `WordPressDatabase::hasValidConfiguration()` and the setup page now accept it, through the new `DatabaseSettings`. A SQLite connection whose file or plugin is missing still counts as not configured, so nothing loads WordPress against it. `EnvironmentFileCheck` no longer reports the MySQL `DB_HOST` left in `.env` as an error when `DB_CONNECTION=sqlite` is written there.
- **`pollora:doctor` suggests a persistent object cache**: an "object-cache-package" check (console only) warns when phpredis is loaded and no `object-cache.php` drop-in persists the cache, and points to `pollora/object-cache`; when the package is installed it warns if its drop-in is missing or belongs to another object cache, and is skipped when another object cache is in place or phpredis is absent. `pollora/object-cache` is listed in `suggest`.
- **`pollora:doctor` and Site Health report a WordPress network**: a "Multisite" check warns that Pollora supports a network in a limited way and lists the limits that were measured (the administration of a sub-site in a sub-directory network, Laravel queries that always read the main site's tables, the discovery cache keyed by path) and what was not verified. It is skipped on a single site. Documented in "Multisite: what works, what does not".

### Changed

- **`pollora/assets` is required at `^0.2`, and `pollora/discovery` accepts `^0.3`.** `assets` 0.2.0 makes `AssetManager`, `AssetRetrievalService`, `AssetContainer` and other classes `final` and moves `AssetContainer` to `Domain\Models` and `AssetFile` to `Application\Services`; the framework now imports them from there (the old addresses still load through class aliases, but static analysis does not follow them, so `^0.1` is no longer accepted). A project that extends one of those classes must compose it instead. `discovery` 0.3.0 makes `DiscoveryManager` `final`; it is accepted here, but Composer keeps `discovery` 0.2.x while `block-bindings`, `meta`, `roles`, `schedule`, `wp-cli`, `wp-rest` and `nectar` do not accept 0.3 themselves.

- **The `Option`, `PostType`, `Taxonomy` and `WordPressError` facades resolve a contract (CONV-09).** `Option` fronts the new `OptionManagerInterface` (bound to `OptionManager`, which wraps the `pollora/option` service and carries the `forget()` alias that used to live in the facade), `PostType` and `Taxonomy` front the existing `PostTypeFactoryInterface` and `TaxonomyFactoryInterface`, and `WordPressError` fronts the new `WordPressErrorReporterInterface` (implemented by `WordPressErrorLoggingService`). The facades' calls, `Option::forget()` included, behave as before. The concrete classes stay bound; only code that rebinds a facade's former concrete accessor (`PostTypeFactory`, `TaxonomyFactory`, `WordPressErrorLoggingService`, `OptionService`) to swap what the facade calls must now rebind the contract.

### Fixed

- **`WordPressGuard` fails closed on missing credentials and `viaRemember()` tells the truth (#680).** `validate()` (so `attempt()` and `once()`) returns `false` when the `username` or the `password` is missing, instead of raising an undefined-key error. `viaRemember()` answered `true` whenever an authentication cookie existed, "remember me" or not. WordPress keeps no such flag: it reads the lifetime of the session token carried by the logged-in cookie and answers `true` only when it exceeds the lifetime of a session without "remember me" (two days, through the `auth_cookie_expiration` filter); it answers `false` when that cannot be read. The method keeps its signature; a business check that relied on the old answer now gets the right one.
- **`pollora:doctor` warns when a security plugin does not protect `/api/` (#678).** Requests to `/api/...` load no plugin except those listed in `wordpress.api_plugins` (empty by default), so an active firewall, rate limiter or JWT authentication plugin does not run there. The new **Security plugins on /api/ routes** check (warning only, never a failure; skipped when the lightweight mode is off) names the well-known ones (Wordfence, Solid Security, All In One WP Security, NinjaFirewall, Shield, Cerber, Sucuri, Limit Login Attempts Reloaded, two JWT plugins, miniOrange REST authentication) that are active and not matched by `api_plugins`, by the same matching as the bootstrap. The behaviour is now documented at the top of `config/wordpress.php`. Nothing changes at runtime.
- **The SQLite file created by the installer is no longer world-readable (#679).** `DatabaseService::configureSqlite()` creates it with mode 0640 whatever the umask (not 0600: PHP-FPM and the command line can be two users of one group); an existing file keeps its mode. The **SQLite Database Integration plugin** check of `pollora:doctor` warns, with the `chmod` to run, when the file can be read by every account (existing installations created in 0644 are told).
- **`ModuleDownloader` bounds and streams what it downloads (#682).** The archive is written to a file (`sink`) instead of being held in memory, refused beyond 100 MiB (announced size, bytes received and size on disk; the partial file is deleted, `ModuleException::archiveTooLarge()`), and the tag or default branch GitHub returns is validated with the same rule as `setVersion()` (an unacceptable tag is ignored, an unacceptable branch becomes `main`). Checksum or signature verification is not part of this change.
- **The `@method` annotations of the facades describe what the facade really exposes (#672).** `WordPressError` annotated `doingItWrong()`, `deprecatedFunction()` and `deprecatedArgument()`, which the service does not have: they are `handleDoingItWrong()`, `handleDeprecatedFunction()`, `handleDeprecatedArgument()` and `disableTriggerError()`. `PostType` and `Taxonomy` annotated 37 and 20 fluent methods that belong to the object `make()` returns, not to the facade; they now annotate `make()` only (with its `$priority` parameter) and return the entity type, so completion follows the chain `PostType::make('book')->setHierarchical(true)`. `Theme` annotated `addSupport()`, `removeSupport()`, `supports()` and `loadTextDomain()`, which `ThemeService` does not have (and `active()` as `string|bool`), and `Action` lacked `async()`. Only documentation comments change: a call that worked still works, and none of the removed annotations could run. A test now compares the `@method` tags of every facade to the public methods of the contract it resolves.
- **`PostTypeFactoryInterface::make()` and `TaxonomyFactoryInterface::make()` declare the default priority their implementations apply, 5 (#671).** The contracts said 10, the factories and the documentation say 5. The implementations are unchanged, so no post type or taxonomy changes its registration order; only code typed against the contract, or a project that binds its own factory and leaves `$priority` out, now reads 5. A test compares the default of each contract to its implementation.
- **In a network, the main site no longer answers with the `/cms` home URL.** WordPress removes the filters that make `WP_HOME` and `WP_SITEURL` win over the database in a network, so `home_url()` and the canonical redirect sent visitors to `/cms/...` (the installer stores that value). Bootstrap no longer defines the two constants when `MULTISITE` is declared, and rewrites the `home` option of the main site only when it is exactly the application URL followed by `/cms`. A single site is unchanged.
- **In a network, a console command reaches the site and says why when it cannot.** The console now presents `HTTP_HOST` with the port of `APP_URL` (WordPress matches the network on the domain as stored, port included) and a default `REQUEST_URI`. When WordPress still redirects the command (host unknown to the network), the command ends with exit code 1 and a message naming the host and `DOMAIN_CURRENT_SITE`, where it used to exit with code 0 and no output. A single site is unchanged.

### Changed

- **The quality workflow runs the harness at v0.1.33, which makes six rules blocking**: SEC-02, SEC-06 and SEC-07 (Semgrep patterns), CONV-04 and CONV-06 (the names of hooks and commands) and QA-03. They were measured clean on this repository before the move.
- **`pollora/theme_templates` is no longer part of the recorded public surface** (`api-surface.json`). It is the key under which the template hierarchy caches the theme's templates (`wp_cache_get()`), not a hook: the harness read it as one. Nothing changes for a project.
- **The dismissal of the update notice is declared through `Ajax::listen()`.** `pollora_dismiss_update_notice` was hooked by hand on `wp_ajax_*` and checked its nonce and capability itself; it now requires them with `->requireNonce()` and `->requireCapability('manage_options')`, which `pollora/ajax` 1.3 checks before the handler runs (nonce first, then capability). The Semgrep suppression that this hand-written hook needed is gone. What a client can observe: a request refused for a missing nonce or a missing capability now gets a JSON error with a 403 (`pollora_ajax_invalid_nonce`, `pollora_ajax_forbidden`) instead of the plain `-1` or empty 403 of `check_ajax_referer()` and `wp_die()`; the notice's script ignores the answer. `AdminNotice::NONCE_ACTION` and `AdminNotice::CAPABILITY` are public, and `AdminNotice::dismiss()` no longer checks anything itself, so it must not be hooked by hand.

### Fixed

- **Two requests switching two modules at once no longer lose a switch (JSON connector).** `JsonStateConnector` wrote the whole `modules_statuses.json` from the states it had read earlier, so the later write erased the earlier one, and a reader could see the file half written (which reads as no state at all). It now takes an exclusive lock, reads the file again under it and replaces the file by a rename, keeping its mode.
- **A Blade view loader left empty by an interrupted write no longer blanks its view for ever.** `View::makeLoader()` wrote the loader in place, only when it did not exist: an empty file left by a crash was kept, and a concurrent request could include a half-written one. The loader is written to a temporary file then renamed, and an empty one is replaced.

- **The `@method` annotations of the facades describe what the facade really exposes (#672).** `WordPressError` annotated `doingItWrong()`, `deprecatedFunction()` and `deprecatedArgument()`, which the service does not have: they are `handleDoingItWrong()`, `handleDeprecatedFunction()`, `handleDeprecatedArgument()` and `disableTriggerError()`. `PostType` and `Taxonomy` annotated 37 and 20 fluent methods that belong to the object `make()` returns, not to the facade; they now annotate `make()` only (with its `$priority` parameter) and return the entity type, so completion follows the chain `PostType::make('book')->setHierarchical(true)`. `Theme` annotated `addSupport()`, `removeSupport()`, `supports()` and `loadTextDomain()`, which `ThemeService` does not have (and `active()` as `string|bool`), and `Action` lacked `async()`. Only documentation comments change: a call that worked still works, and none of the removed annotations could run. A test now compares the `@method` tags of every facade to the public methods of the contract it resolves.
- **`PostTypeFactoryInterface::make()` and `TaxonomyFactoryInterface::make()` declare the default priority their implementations apply, 5 (#671).** The contracts said 10, the factories and the documentation say 5. The implementations are unchanged, so no post type or taxonomy changes its registration order; only code typed against the contract, or a project that binds its own factory and leaves `$priority` out, now reads 5. A test compares the default of each contract to its implementation.
- **In a network, the main site no longer answers with the `/cms` home URL.** WordPress removes the filters that make `WP_HOME` and `WP_SITEURL` win over the database in a network, so `home_url()` and the canonical redirect sent visitors to `/cms/...` (the installer stores that value). Bootstrap no longer defines the two constants when `MULTISITE` is declared, and rewrites the `home` option of the main site only when it is exactly the application URL followed by `/cms`. A single site is unchanged.
- **In a network, a console command reaches the site and says why when it cannot.** The console now presents `HTTP_HOST` with the port of `APP_URL` (WordPress matches the network on the domain as stored, port included) and a default `REQUEST_URI`. When WordPress still redirects the command (host unknown to the network), the command ends with exit code 1 and a message naming the host and `DOMAIN_CURRENT_SITE`, where it used to exit with code 0 and no output. A single site is unchanged.
- **`pollora:make:wp-cli --command` and `--subcommands` now do what the help text says** (#591). `--command=sync-stock` writes `#[WpCli('sync-stock')]` (without the option the attribute stays bare and the name still comes from the class name). `--subcommands` generates a class with no `__invoke` and two `#[Command]` methods (`run`, `status`), which `pollora/wp-cli` registers as subcommands. Both options were declared and ignored.
- **Discovery scans `src/` for a module that has no `app/` directory** (#591). The generators and the autoloader already used `src/` as a fallback, but `LaravelModuleDiscovery` looked at `app/` only, so a command, hook or route generated with `--module` into such a module was never registered. It now picks `app/`, else `src/`, like `ModuleAutoloader`.

## [v13.43.1](https://github.com/Pollora/framework/compare/v13.43.0...v13.43.1) - 2026-11-19

### Changed

- **A new project installs `pollora/media` 0.9 and `pollora/discovery` 0.2**: the constraints are `^0.8 || ^0.9` and `^0.1 || ^0.2 || ^1.0`. `pollora/media` 0.9 brings its security fixes (declared and signed sizes only, name patterns anchored with `D`, constant-time signature comparison). `pollora/discovery` 0.2 brings a warm cache that reads no file: about 0.24 ms against about 7.9 ms cold, on 200 classes. The packages that required `pollora/discovery` `^0.1 || ^1.0` accept 0.2 in `pollora/schedule` 1.0.1, `pollora/meta` 0.1.1, `pollora/block-bindings` 0.2.1, `pollora/roles` 0.2.1, `pollora/wp-cli` 0.1.2 and `pollora/wp-rest` 2.0.1. A project that pins one of them below these versions keeps `pollora/discovery` 0.1.
- **The architecture rules no longer fail on a layer an installed package also maps** (harness 0.1.32): `pollora/media` 0.9 adds classes to `Pollora\Media\Domain\Exceptions`, a namespace of the framework's own `src/Media`. Such a layer is reported as not evaluated instead of failing.

## [v13.43.0](https://github.com/Pollora/framework/compare/v13.42.0...v13.43.0) - 2026-11-19

### Added
- **The capability of an AJAX action.** `#[Ajax]` takes a `capability` parameter and `AjaxDiscovery` passes it on to the action: `#[Ajax('save_note', nonce: true, capability: 'edit_posts')]` checks `current_user_can('edit_posts')` after the nonce and before the method runs, because a nonce proves where a request comes from, not that the user may do what it asks. A logged-in user without the capability gets a 403 (`pollora_ajax_forbidden`) and the method does not run. A capability on an action open to guests is contradictory: guests get a 401 (`pollora_ajax_unauthenticated`) and the developer is told through `_doing_it_wrong()`. A blank capability is an error: the action is logged and not registered, never registered open to everyone. An action without `capability` behaves as before. The fluent API says the same: `Ajax::listen(…)->requireCapability('edit_posts')`. Requires `pollora/ajax` 1.3 and `pollora/attributes` 0.1.4. Rule SEC-07 of the harness. Documented in the AJAX page.
- **Performance gates in the browser tests (rules PERF-01 and PERF-07 of the harness).** A request that sends `X-Pollora-Diagnostics: 1` while `WP_DEBUG` is on gets a report of its cost: WordPress and Laravel query counts and boot time, in a response header on REST and in a trailing HTML comment on a page (`RequestDiagnostics`, `DiagnosticsServiceProvider`). Without both conditions nothing is reported: a request without the header registers no hook, and the hooks are registered while the providers register, because a REST request is answered inside `wp()`, before any provider has booted. On top of it, the E2E suite checks a query budget per type of page against `tests/e2e/budgets.json` with no margin, and the nightly run measures boot, cold discovery and one thumbnail, compares them with the last good night and fails past 10 %. See `tests/e2e/README.md` **The query budgets are strict**: measured on the CI site (the same counts with both autoloaders and over three runs), a page may not run more WordPress queries than 24 (front page), 20 (post), 19 (page), 19 (REST), 22 (search), 26 (archive) or 15 (404), nor any Laravel query: raising a budget is a deliberate edit of `tests/e2e/budgets.json`.
- **The nonce of an AJAX action.** `#[Ajax]` takes a `nonce` parameter and `AjaxDiscovery` passes it on to the action: `#[Ajax('save_note', nonce: true)]` verifies a nonce named after the action before the method runs, `nonce: 'notes_form'` verifies the nonce of that name, `nonce: false` turns it off on purpose (an empty string means the action name). A request without a valid nonce gets a 403 and the method does not run. An action that does not say stays unchecked in this major version of `pollora/ajax` and is reported through `_doing_it_wrong()` (visible with `WP_DEBUG`); the next major version verifies a nonce by default, and the `pollora/ajax/nonce_by_default` filter adopts that now. The fluent API says the same: `Ajax::listen(…)->requireNonce()` and `->withoutNonce()`. Requires `pollora/ajax` 1.2 and `pollora/attributes` 0.1.3. Rule SEC-02 of the harness. Documented in the AJAX page.
- **Gravity Forms events.** `GravityFormsEventDispatcher` is now registered, on sites where Gravity Forms is loaded only (nothing is hooked without it), and every hook it declares has a handler, checked against Gravity Forms 2.9.31. Nine events are new: `FormActivated`, `FormDeactivated`, `FormDuplicated`, `FormViewsDeleted`, `FormsImported`, `EntriesExported`, `EntryNoteDeleted`, `EntryReadUpdated` and `EntryStarredUpdated`. Until now the dispatcher was never registered, so no Gravity Forms event was ever dispatched (#624)
- `pollora:make:model --force` overwrites an existing model, like the other generators (#621)
- `pollora:make:theme --force` and `pollora:make:plugin --force` delete an existing theme or plugin and generate it again. They ask to type its name to confirm, never delete in non-interactive mode, never follow a symbolic link, and refuse the active theme or plugin when WordPress can tell. Without `--force` the folder is still refused, with the same message (#626)

### Changed
- **Requires Laravel 13.43**: `illuminate/auth`, `support`, `database`, `routing`, `console` and `config` are `^13.43` (the framework version follows Laravel's: v13.43.0).
- **The `pollora:make:*` generators exit with code 1, not 0, when they refuse to write** (name reserved by PHP, file already there without `--force`). Scripts that read that 0 must be adapted. The signature of `AbstractGeneratorCommand::handle()` is unchanged (#625)
- Gravity Forms dispatcher: `gform_pre_confirmation_save` and `gform_pre_notification_save` are filters and are no longer hooked as actions, so `ConfirmationCreated`, `ConfirmationUpdated`, `NotificationCreated` and `NotificationUpdated` are not dispatched; `gform_confirmation_status` and `gform_notification_status` do not exist in Gravity Forms and are removed; `gform_delete_entry` replaces the deprecated `gform_delete_lead` (#624)
- `PluginInstalled` is dispatched only when WordPress can name the plugin's main file, and reads its name and version there. It used to be dispatched with an empty name and version, because the plugin folder was read as a file (#622)
- `PluginAutoloader::getPluginNamespace()` returns the StudlyCase namespace `registerModule()` registers (`Plugin\Acme\` for `acme`, not `Plugin\acme\`), so `isPluginRegistered('acme')` is true for a registered plugin (#623)
- The framework no longer publishes `public/wp-config.php` (the source file was never shipped: `vendor:publish --tag=public` printed an error and exited 0), so the `public` tag publishes nothing. The project skeleton provides that file (#629)

### Fixed
- **Security: a trailing newline slipped through three patterns ending with `$`.** In PHP `$` also matches before a final `\n`; the patterns now end with the `D` modifier (rule SEC-06 of the harness). `ModuleDownloader` accepted `owner/repo\n` as a repository name, which would have put a newline in the extraction folder, the temporary file name and the GitHub URLs, and took `v2.0.0\n` for a version tag; `VersionSources` read a GitHub repository out of a `vcs` URL ending with a newline. Valid values behave as before.
- **Security: more patterns ended with `$`, and `ModuleDownloader::setVersion()` validated nothing** (rule SEC-06 of the harness). The module name of `pollora:make:module`, the block name of `pollora:make:block` and the `--command` name of `pollora:make:wp-cli` accepted a trailing line break (`Crm\n`); they now end with the `D` modifier. `Mailer` left a line break at the end of an address (`user@example.com\n`) and passed it on to the mail headers: addresses are now trimmed of every kind of whitespace, and both address patterns end with `D`. The toggle pattern of the modules admin page ends with `D` too (defence in depth: its capture never held the line break). `ModuleDownloader::setVersion()` throws `InvalidArgumentException` unless the tag is a plain tag name (it starts with a letter or a digit and holds only letters, digits, `.`, `_`, `-` and `+`, with no `..`: `v1.2.0`, `1.2.0-beta.1` and `release-2024` stay valid; a slash, a space, `?`, a line break or a leading hyphen are refused), because the tag went into the archive URL (`archive/refs/tags/<tag>.zip`) and the name of the temporary file.
- **The admin notices and the update dismissal checked no capability.** The Pollora update notice (framework version, changelog link) and the "no theme installed" notice (the project's shell commands) were printed on every wp-admin screen to any logged-in user, a subscriber included; `wp_ajax_pollora_dismiss_update_notice` only verified a nonce. They now require `manage_options`, like the Pollora dashboard and the Schedule migration notice; the dismissal answers 403 without it. Rule SEC-07 of the harness
- **Sub-menu items came out in reverse order.** `RecursiveMenuIterator` built the tree on a reversed collection: for `A > (B, C)` it returned `A > (C, B)`. The top level was already right and is unchanged (#618, #612)
- **JSON requests got the HTML error views of the modules.** `ModuleAwareExceptionHandler::shouldRenderHtmlResponse()` was always true; it now follows Laravel (`! $request->expectsJson()`) (#619, #613)
- **The theme console commands ignored a custom `theme.path`.** `BaseThemeCommand` read a `theme.directory` key the configuration does not define, so `make:theme`, `theme:delete` and the commands built on it kept using `base_path('themes')` (#620, #614)
- `WidgetReordered` is dispatched when a sidebar's widgets are reordered, and no longer when one is replaced by another (the condition was inverted); a replacement dispatches `WidgetAdded` and `WidgetRemoved` (#622)
- `WordPressUpdated` is dispatched on a core update: `_core_updated_successfully` was missing from the hooks of `InstallerEventDispatcher` (#622)
- Gravity Forms: the handler of `gform_post_note_added` required more arguments than the hook passes (an `ArgumentCountError` inside the site when a note was added), and a `WP_Error` returned by `GFAPI::get_entry()` was treated as an entry (#624)
- `ThemeManager::resetCache()` and `PluginManager::resetCache()` no longer throw a `TypeError` when there is no discovery service; a plugin added with `PluginRepository::add()` before the first scan is no longer lost; the cookie path of the install loader is no longer `//` for an `APP_URL` ending with a slash; `ThemeMetadata::getThemeAppDir()` joins with one separator; `Menus::applyRule()` no longer gives `" foo"` for an empty `class`; `DatabaseService` writes its progress to the screen (it was missing the `info()` import) (#623)
- `pollora:doctor` no longer reports a hidden file of the uploads (`.htaccess`, anything under a dot-folder) as left behind on the media disk (#628)
- `LaravelDiscoveryCache::flush()` forgets only the keys the adapter wrote, instead of emptying the whole application cache (#629)
- **`pollora:make:theme`, `pollora:make:plugin` and `pollora:make:module` no longer delete what they have just generated when it is named like the template repository.** The cleanup removed the extraction folder, which is that folder, and the command still reported success. The archive is now unpacked in a unique scratch directory (in the system temporary directory) that is the only thing removed afterwards, even when the download or the copy fails; the downloaded zip is no longer left in `storage/app/tmp` when the archive is unreadable (#630, #627)

## [v13.42.0](https://github.com/Pollora/framework/compare/v13.40.3...v13.42.0) - 2026-11-12

### Changed
- The framework requires Laravel 13.42 (`illuminate/*` `^13.42`)
- The archive view that `pollora:make:post-type --archive-view` generates takes its text from translations WordPress and the post type already carry, instead of fixed English: `__('Newer posts')` and `__('Older posts')` for the pagination links (core's `default` domain) and the post type's own `not_found` label for the empty state (it said `Newer`, `Older` and `Nothing published yet.`). Only views generated from now on change: the command never overwrites an existing view (#597)

## [v13.40.3](https://github.com/Pollora/framework/compare/v13.40.2...v13.40.3) - 2026-11-10

### Added
- `pollora:make:post-type` (and its `pollora:make-posttype` alias) can create the theme views of the new post type: `--single-view` writes `single-{slug}.blade.php`, `--archive-view` writes `archive-{slug}.blade.php`, `--with-views` writes both. They go to `resources/views` of the theme given with `--theme`, or of the active theme, and are named after the slug discovery registers the post type under (cut to 20 characters), so the template hierarchy renders them with no route. An existing view is left as it is, with a warning

### Changed
- The architecture rules of the Pollora harness (`tests/Arch.php`) now run in CI: `pollora/harness` is required at `^0.1.23` and the workflow calls it at `v0.1.23`. Two rules stay exempted in `.harness.json` with a reason (ARCH-01 and ARCH-03, the dependencies the Modules, Plugin and Theme application layers still have on infrastructure); the number of exempted rules is capped by the ratchet
- `PluginManager` and `ThemeManager` read the console detection service from the container they receive instead of the `resolve()` helper, and the plugin and theme modules read `VAPOR_MAINTENANCE_MODE` from the environment variables instead of `env()` outside a configuration file. Nothing changes for a site
- `WordPressTypeResolverInterface` moved to `Pollora\Route\Domain\Contracts`; the former name, `Pollora\Route\Infrastructure\Services\Contracts\WordPressTypeResolverInterface`, is an alias and keeps working
- `PackageVersionChecker` depends on the new `Pollora\VersionCheck\Domain\Contracts\VersionSourceResolver`, which `VersionSources` implements and the container binds to it
- `nwidart/laravel-modules` is required at `^13.3` (it was `^13.2`)

## [v13.40.2](https://github.com/Pollora/framework/compare/v13.40.1...v13.40.2) - 2026-11-06

### Added
- **`pollora:theme:activate`**: makes a theme the active WordPress theme, given by its directory name, and refuses to run when WordPress is not fully loaded

### Fixed
- **`pollora new` no longer ends in an error after the theme is built.** On a first install `pollora:make:theme` runs in the process that has just installed WordPress, which is only partly loaded (`SHORTINIT`): `switch_theme()` failed there with `Call to undefined function wp_set_template_globals()`. The theme was left active, but the install exited with code 1 and never showed its success message. The theme is now activated by a fresh `pollora:theme:activate` process; if that fails, the install carries on and prints the `wp theme activate <name>` to run afterwards. v13.40.1 fixed the same cause for the plugins the theme requires (Pollora/pollora#274)

## [v13.40.1](https://github.com/Pollora/framework/compare/v13.40.0...v13.40.1) - 2026-11-05

### Added
- **`pollora:plugin:activate`**: activates WordPress plugins, given as paths relative to the plugins directory (`woocommerce/woocommerce.php`), and refuses to run when WordPress is not fully loaded

### Fixed
- **`pollora new` no longer crashes when a theme template requires a WordPress plugin and you activate it** (`arsort(): Argument #1 ($array) must be of type array, null given`). The E-commerce template (`pollora/theme-apiary`) always hit it: it requires WooCommerce. On a first install `pollora:make:theme` runs in the process that has just installed WordPress, which is only partly loaded (`SHORTINIT`), and `activate_plugin()` failed there before the theme build and the theme activation. The plugins are now activated by a fresh `pollora:plugin:activate` process, where WordPress loads completely and the activation hooks run. If that process fails, the install carries on and prints the `wp plugin activate <slug>` to run afterwards (Pollora/pollora#274)

## [v13.40.0](https://github.com/Pollora/framework/compare/v13.39.3...v13.40.0) - 2026-11-04

### Changed
- The framework requires Laravel 13.40 (`illuminate/*` `^13.40`)

## [v13.39.3](https://github.com/Pollora/framework/compare/v13.39.2...v13.39.3) - 2026-11-02

### Changed
- **`pollora/wp-rest` 2.0 is accepted, and `composer update` installs it: a REST route that declares no permission is refused** (`rest_forbidden`, 401 for a visitor, 403 for a logged-in user), where it used to stay public. Before updating, declare `permissionCallback: Everyone::class` on the routes that are public on purpose, or a permission such as `IsLoggedIn`. To keep the old behaviour for a while, return `false` from the `pollora/wp-rest/private_by_default` filter: WordPress then tells, with `WP_DEBUG`, which route to fix. To stay on the previous version, require `"pollora/wp-rest": "^0.2"` (there is no 1.x). The framework accepts `^0.1 || ^0.2 || ^1.0 || ^2.0`
- The development files (`.harness.json`, `AGENTS.md`, `api-surface.json`, `composer-dependency-analyser.php`, `.gitignore`) are kept out of the distribution archive, and `pollora/harness` is required at `^0.1.15`

## [v13.39.2](https://github.com/Pollora/framework/compare/v13.39.1...v13.39.2) - 2026-10-30

### Added
- **`wordpress.sessions`**: `Route::wp()` routes no longer have to start a Laravel session. Routes declared in `routes/web.php` inherit the `web` group, so every anonymous request to a `Route::wp()` route started a session (a row in `sessions`, the `<app>_session` and `XSRF-TOKEN` cookies). With `'sessions' => false` in `config/wordpress.php`, those routes drop `StartSession`, `ShareErrorsFromSession` and the CSRF middleware (`PreventRequestForgery`, which `ValidateCsrfToken` extends), and `csrf_token()`, `old()` and flash data have nothing to read from there. The default is `true`: nothing changes for an existing site. Laravel-native routes keep the full `web` group, and the template hierarchy fallback is not affected

### Changed
- `pollora/entity` is required at `^2.0` (it was `^1.2`): entity 2.0 only raises its PHP requirement to 8.3, which the framework already requires
- `nwidart/laravel-modules` is required at `^13.2` (it was `^13.0`). Its 13.2.0 release changes how a custom `stubs.path` is enabled and how a custom `paths.generator.*` entry without a `namespace` gets its namespace; a project on the default configuration needs no change
- The development tooling moves up: `@commitlint/cli` and `@commitlint/config-conventional` 21 (they need Node 22.12 or later; the repository's rules still apply), `prettier` 3.9.10, and, for the end-to-end suite, `@playwright/test` 1.64.1 and `@wordpress/e2e-test-utils-playwright` 3.1.0, both pinned as before. `lint-staged` is removed, with its configuration: it was configured but no git hook ever ran it (the only hook is `commit-msg`)
- Dependabot ignores the major versions of `@types/node` in `tests/e2e`: the suite runs on Node 22
- The development dependency `pollora/harness` is required at `^0.1.13`

## [v13.39.1](https://github.com/Pollora/framework/compare/v13.39.0...v13.39.1) - 2026-10-28

### Changed
- **WP Rocket moved to its own package, `pollora/wp-rocket`. Install it if the project runs WP Rocket: `composer require pollora/wp-rocket`.** The framework no longer registers `WpRocketServiceProvider`, which kept WP Rocket from writing its rules into `.htaccess` and from setting `WP_CACHE` (both off unless `wordpress.wprocket.generate_htaccess` / `set_cache_constant` say otherwise). Without the package, an active WP Rocket does both on its own. The old class name `Pollora\ThirdParty\WpRocket\WpRocketServiceProvider` still resolves once the package is installed, and `wordpress.wprocket` is unchanged
- `pollora:doctor` and Site Health check that WP Rocket, when active, has its Pollora integration installed; `pollora/wp-rocket` is suggested in `composer.json`
- **`pollora/colt` `^11.0`** (it was `^10.0.1`): Colt 11 requires PHP 8.3, declares strict types and adds return types to its public methods, so a model that extends one of Colt's and overrides a method must be compatible. `pollora/block-bindings` is required as `^0.2` (it needs Colt 11) and `pollora/query` as `^2.0 || ^3.0` (3.0 only raises its PHP requirement to 8.3)
- `laravel/prompts` is updated to `^0.3.26`
- Dependabot watches the npm lock files (`/` and `tests/e2e`) and opens its pull requests, security updates included, against `develop`: a security update used to target `main`, which broke the Gitflow

### Fixed
- The end-to-end test of the module list no longer fails when WordPress shows its own warning notice, as it does while a core update is available
- `tests/e2e/package-lock.json` is refreshed with `npm audit fix` (`zod` 4.6.7, `puppeteer-core` 25.16.0 and their dependencies) to fix known vulnerabilities in these development dependencies
- `fast-uri` is updated to 3.1.9 in `package-lock.json` and `tests/e2e/package-lock.json` to fix known vulnerabilities in these development dependencies

## [v13.39.0](https://github.com/Pollora/framework/compare/v13.38.1...v13.39.0) - 2026-10-27

### Added
- `pollora:doctor` and Site Health check that WooCommerce, when active, has its Pollora integration installed: it warns, and gives `composer require pollora/woocommerce`, when it does not
- `pollora/woocommerce` is suggested in `composer.json`

### Changed
- The framework requires Laravel 13.39 (`illuminate/*` `^13.39`)
- **WooCommerce moved to its own package, `pollora/woocommerce`. Install it if the project runs WooCommerce: `composer require pollora/woocommerce`.** The framework no longer ships the integration (`Pollora\ThirdParty\WooCommerce`, the WooCommerce events in `Pollora\Events\WordPress\Plugins\WooCommerce`, the `shop`/`product`/`cart`… `Route::wp()` conditions in `wordpress.plugin_conditions`): without the package a WooCommerce shop loses its Blade templates, those conditions, the Coming Soon page and the events, with no error. The package keeps the old class names working, aliased to `Pollora\WooCommerce\…`, until the next major release; a project's own `wordpress.plugin_conditions` still win, and the `wordpress.plugin_conditions.woocommerce` defaults stay in `config/wordpress.php` until the next major release. The core now names no third-party plugin (ARCH-05), so that rule no longer needs its seven `nosemgrep` notes
- The Pollora harness (`pollora/harness`) checks the repository, and a failing gate blocks a merge: `composer qa` runs the style, static analysis, Rector, tests and architecture rules, dependency policy and analysis, security patterns (bare exceptions, `unserialize()` calls, third-party plugin references in the core), audit, public surface and ratchet gates, and `api-surface.json` records the public surface (attributes, hooks, configuration keys, commands). Nothing changes at run time
- The harness's dependency analysis (ARCH-07) blocks: `composer-dependency-analyser.php` scans `src/` and `tests/` and lists, with its reason, each package the code names without requiring it (Laravel's components, Symfony and PSR libraries, PHP extensions) and each requirement it does not name (patches, the helper loader, the Bedrock autoloader)
- Theme setup errors, the languages API, a WordPress query run before WordPress is loaded and the legacy `mysql_connect()` call throw named exceptions (`ThemeSetupException`, `LanguageApiException`, `WordPressNotLoadedException`, `UnsupportedDatabaseCallException`, all `RuntimeException`s) instead of a bare `RuntimeException`; an unknown plugin throws `PluginException::notFound()` (an `Exception`, as before). The messages keep their beginning and say what to check
- A media disk that is missing, has no Flysystem driver, or has no URL throws the named `MediaDiskException` (a `RuntimeException`, so a `catch (RuntimeException)` keeps working; the messages keep their beginning and now say how to fix it) instead of a bare `RuntimeException`
- Module errors throw named exceptions instead of a bare `RuntimeException` or `Exception`: `ModuleStateException` (a module cannot be switched or its state written) and `ModuleComponentException` (a component fails to initialise in debug mode) extend `RuntimeException`, and the downloader's failures are now `ModuleException` (an `Exception`, as before). The messages keep their beginning, and now say what to check
- The domain layer no longer calls WordPress or imports the Infrastructure layer (harness rules ARCH-01 and ARCH-02). Theme menus, sidebars and image sizes are registered through `ThemeFeatureRegistrarInterface`, the theme URI filters resolve through `ContentUrlResolverInterface` and `ThemeAssetUrlResolverInterface`, the dashboard reads WordPress through `WordPressEnvironmentInterface`, `AbstractTaxonomy` translates its default labels through `LabelTranslatorInterface`, and `WooCommerceService` asks `WooCommerceEnvironmentInterface` about the child theme. Each port is bound to a WordPress adapter by its module's service provider; behaviour and public signatures are unchanged
- `pollora/wp-rest` ^0.2 is accepted: a REST route without a permission stays public and now calls `_doing_it_wrong()`, outside REST responses. Declare `permissionCallback: Everyone::class` for a route that is public on purpose, or return `true` from the `pollora/wp_rest/private_by_default` filter to refuse such routes today

### Fixed
- The tests run with the lowest dependencies on PHP 8.3 and later: `antecedent/patchwork` 2.2 is required in development, as older versions break PHPUnit's code
- `filter_input()` reads the plugins to delete with `FILTER_UNSAFE_RAW`, the same filter as `FILTER_DEFAULT`, which PHP 8.5 deprecates

## [v13.38.1](https://github.com/Pollora/framework/compare/v13.38.0...v13.38.1) - 2026-10-21

### Fixed
- An `APP_URL` without a scheme (`APP_URL=pollora.test`, written by hand in `.env`) no longer breaks the site: every Artisan command failed with `Undefined array key "host"`, and `/wp-admin/` answered a 404 because WordPress built its URLs relative to the current path. The value is read as `http://pollora.test` for `WP_HOME`, `WP_SITEURL`, the cookie path and the console host (#518)

- The home page of a site served by Valet or Herd no longer redirects to itself. Both run the site through their own `server.php`, which includes `public/index.php`, so `SCRIPT_FILENAME` is not the front controller. Pollora took the request for a WordPress entry point and sent it to the home URL, in an endless loop. A front controller PHP has included now counts as Laravel serving the request
- `/cms/wp-admin/`, the address `pollora:install` prints for the admin, answered a 404 under Valet and Herd, which hand every URL that is not a file to the front controller. A request for a `public/` directory that holds an `index.php` is now sent to that file

### Added
- Site Health reports an error when the web server serves `.env`: MAMP, Apache or nginx pointed at the project folder instead of `public/` expose the application key and the database password, and answer the site with a 404. The check requests `/.env` and says to point the document root to `public/`
- `pollora:doctor` warns when `APP_URL` has no scheme, and gives the value to write

## [v13.38.0](https://github.com/Pollora/framework/compare/v13.37.1...v13.38.0) - 2026-10-21

### Fixed
- The setup (`pollora:env:setup`, `pollora:install`) accepts an empty database password. A local MySQL with `root` and no password, the default with Homebrew, MAMP and many Docker images, was refused with "Database password is required" and had to be written into `.env` by hand. The connection test that follows still decides whether the empty password works, and `DB_PASSWORD=` is written as an empty value (#515)

### Changed
- The framework requires Laravel 13.38 (`illuminate/*` `^13.38`)

## [v13.37.1](https://github.com/Pollora/framework/compare/v13.37.0...v13.37.1) - 2026-10-20

### Changed
- The framework requires Laravel 13.37 (`illuminate/*` `^13.37`), the release its version number follows. v13.37.0 still accepted 13.36

## [v13.37.0](https://github.com/Pollora/framework/compare/v13.36.1...v13.37.0) - 2026-10-20

### Added
- Media, anchor of a cover: `ImageSize::add('portrait')->cover(400, 500, Anchor::Top)` keeps the top of the image instead of its centre (`Pollora\Media\Domain\Enums\Anchor`, the nine positions of `add_image_size()`). It never changes the dimensions of the size, changes the name of the files and the version of a service URL, becomes a `gravity` in the imgproxy preset, and is refused by Bunny, which `pollora:media:thumbs:export` and `pollora:doctor` report. It comes with `pollora/media` 0.8
- Media, sizes made by a service: `media.thumbnails.driver` (`MEDIA_THUMBNAILS_DRIVER`) takes `bunny` (`photo.jpg?class=card`, an image class of Bunny Optimizer) or `imgproxy` (a URL signed with HMAC-SHA256 that names a preset, imgproxy 4.0.x in presets-only mode) besides `pollora`. No file is made and no fallback route is registered; a private media never goes to the service. `php artisan pollora:media:thumbs:export --driver=bunny|imgproxy` declares one class or preset per size and per extra width (Bunny: merged by name, a dry run unless `--execute`; imgproxy: the configuration to give it, without the key or the salt), and `pollora:doctor` reports a driver that cannot be used. See `media.thumbnails.bunny` and `media.thumbnails.imgproxy` in `config/media.php`
- Media, sizes made on demand: a declared size that is not `eager()` is made the first time its URL is asked for, at the exact path of the URL, and served as a file afterwards (`Cache-Control: public, max-age=31536000, immutable`, never a redirect); the name, the signature and the extension are checked before anything is made, and `media.thumbnails` limits the cost per server (sizes at the same time, biggest original, wait before a size that exists is served instead). `pollora:doctor` reports a `.htaccess` in the uploads folder that stops the fallback
- Media, image sizes: an `ImageSize` facade declares the sizes your design uses, `ImageSize::add('card')->cover(600, 400)->webp(75)`, with `cover()`, `scale()`, `contain()`, `webp()`, `avif()`, `original()`, `widths()`, `eager()` and `upscale()`. The file of a size is named `photo-card-600x400-{signature}.webp` (an HMAC of the original and of the size, made with the application key), so changing a size changes its name, and the URL, width, height and `srcset` of a size are worked out from the metadata of the original, never from the disk. The sizes WordPress registers itself, including a theme's `config/images.php`, are left as they are. `pollora:media:thumbs:warm` makes the missing files for the images already uploaded, `pollora:media:thumbs:prune` deletes the files of a size that was changed or removed, and `pollora:doctor` reports a declaration that cannot make a size or a format the server cannot write
- Media, private files: a media flagged private (the `_pollora_media_private` meta, or the `pollora/media/is_private` filter) is served through a signed URL that expires (`media.private.expiry`) on its URL, its sizes and its `srcset`; a public media keeps its plain URL and the disk is never asked to tell them apart. `pollora:media:visibility {id} --private|--public` changes every file of a media on the disk, `pollora:media:files {id}` lists them, and the module's actions reach Laravel as `MediaStored`, `MediaDeleted` and `MediaVisibilityChanged` events. The URL is signed by the Laravel disk (`temporaryUrl()`), and `pollora:doctor` warns of private media on a disk that cannot sign
- Media, images: the sizes a media does not need at once can be generated after the upload (`media.async_thumbnails`): `thumbnail` and `medium` come with the upload, the rest in an asynchronous action that runs on the queue, Action Scheduler or WP-Cron, and WordPress serves the nearest size meanwhile. An upload of an image with nine sizes no longer reads the original back, nor asks the disk for the size of each file, and the personal data export works on any disk (its archive is built locally, copied to the disk and deleted from it when it expires). Both WordPress image editors, GD and Imagick, work as they are
- The media library can live on any Laravel disk (local, S3, R2, Scaleway…) behind two settings, `media.disk` and `media.url` (`config/media.php`, `MEDIA_DISK`, `MEDIA_URL`). The storage is [`pollora/media`](https://github.com/Pollora/media); the framework keeps the connector: `MediaServiceProvider` (the Flysystem driver of the disk, the URL of the disk when `media.url` is empty), `pollora:media:status`, `pollora:media:migrate` (copy between disks, `--replace-urls` for the database, dry run unless `--execute`) and a check of `pollora:doctor` (the disk takes a file; no media left in the local uploads folder). WordPress's own file functions follow through a `pollora://` stream wrapper and the `upload_dir` filter, so Gutenberg, ACF, Meta Box, WooCommerce and imports need no adaptation; a media URL is `media.url` and a relative path, never asked to the disk. With no `media.disk`, nothing changes: WordPress keeps `public/content/uploads`
- A `Role` facade declares roles and capabilities the fluent way, besides `#[Role]` and `#[ModifyRole]`: `Role::make('event_manager', 'Event manager')->inherits('author')->grantsPostType(Event::class, Access::Editor)->grants('export_attendees')->without('publish_posts')`, `Role::modify('editor')` and `Role::capabilitySet(EventCap::class)`. The names are those of the attributes and of their arguments, and the same code checks both, so a mistake is refused with the same reason, naming the call (`Role::make('x') at file:line`). There is nothing to register: the declarations are checked when WordPress builds its roles. It comes with `pollora/roles` 0.2

### Fixed
- Media, edited images: the `eager()` sizes of an image cropped, rotated, flipped or restored in the media library are made, as at upload. WordPress saves the metadata of an edited image without `wp_generate_attachment_metadata`, so on a disk served without fallback every size of an edited image was a broken image until `thumbs warm`. It comes with `pollora/media` 0.7.1

### Changed
- `RoleServiceProvider` binds `RoleRegistry` with its `RoleDefinitionBuilder` and adds `RoleDeclarer`, the service the facade forwards to

## [v13.36.1](https://github.com/Pollora/framework/compare/v13.36.0...v13.36.1) - 2026-10-16

### Added
- Block Bindings live in their own package, [`pollora/block-bindings`](https://github.com/Pollora/block-bindings), which the framework requires: the resolver, the source builder and registry, `BindingContext`, the four sources Pollora ships (`pollora/post-meta`, `pollora/term-meta`, `pollora/author-meta`, `pollora/option`), `BlockBindingDiscovery`, the WordPress adapters, the editor data and script (`block-bindings.js` ships with the package) and the preview route, with their tests. Class names do not change. The framework keeps what needs Laravel: `BlockBindingServiceProvider`, `config/block-bindings.php`, the Laravel implementations of the package's contracts (`LaravelMethodInvoker`, `LaravelBindingEvents`, `LaravelPostFinder`), `pollora:binding:list`, `pollora:make:binding` and the `pollora:doctor` check
- Roles and capabilities live in their own package, [`pollora/roles`](https://github.com/Pollora/roles), which the framework requires: `RoleDefinitionBuilder`, `RoleRegistry`, `RoleCompiler`, `PostTypeCapabilityMap`, the capability readers, the WordPress adapters (stored roles, `WP_Roles` injection, label translation, role usage) and `RoleDiscovery`, with their tests. Class names do not change. The framework keeps the Laravel side: `RoleServiceProvider`, the `role` middleware, the `@role` directive, the `HasRoles` bridge (`$user->can()`, `@can`), the `pollora:roles:*` commands and the `pollora:doctor` check
- Typed meta lives in its own package, [`pollora/meta`](https://github.com/Pollora/meta), which the framework requires: `MetaAccessor` (`of()`, `schemas()`, `schemaFor()`, `extend()`), the fluent `MetaRecord`, the schema builder and repository, `MetaAuditor`, `MetaUiDrivers`, the value caster, the WordPress adapters, `MetaDiscovery` and `MetaUiDriverConformance`, with their tests. Class names do not change. The framework keeps what needs Laravel: `MetaServiceProvider`, the `Meta` facade and `HasTypedMeta`, the Laravel validator (`LaravelMetaValidator`), the `pollora:meta:*` commands and the `pollora:doctor` check
- The asset classes live in their own package, [`pollora/assets`](https://github.com/Pollora/assets), which the framework requires: `AssetManager`, `AssetContainer`, `AssetEnqueuer` (`Asset::add()->container()->useVite()`), `AssetFile`, the record and the wp-admin notice of a missing build. Class names do not change. The package also resolves Vite builds without Laravel, for a classic theme, a plugin or a Bedrock site. The framework keeps what needs Laravel: the service provider, the `Asset` facade, `ViteManager` (Laravel's Vite, where `ASSET_URL`, a CDN and the application URL keep applying), `RootAssetManager` and the Laravel implementations of the package's three contracts (`ViteManagerFactory`, `RuntimeContext`, `PublicPath`)

### Changed
- Accepts `pollora/query` 2.0 alongside 1.x (`^1.0 || ^2.0`, up from `^1.0`): the package now covers every WordPress query class, with terminal methods (`first()`, `ids()`, `count()`, `exists()`) and the documentation of each builder. Class names and the three existing facades do not change. `composer update` takes 2.0, and a project that needs 1.x requires `pollora/query` `^1.0` itself. A few fixes in 2.0 change the result of a query that used to run: `where()` followed by `orWhere()` groups the earlier clauses (`(a AND b) OR c`), `DateQuery::inclusive()` now takes effect, dates use a 24-hour clock, and an invalid `fields()`, `userPermission()` or `orderBy()` direction throws a `QueryException` instead of being ignored. The package's [upgrading guide](https://github.com/Pollora/Query/blob/2.0.0/docs/upgrading.md) lists them
- The asset classes that left for the package no longer reach for Laravel: `AssetEnqueuer` receives the hook services, the Vite factory, the runtime and a PSR-3 logger instead of resolving them from the container, `AssetFile` is resolved through a resolver the provider sets (`AssetFile::resolveUsing()`), and `AssetManager`, `MissingBuilds` and `MissingBuildNotice` take their public directory, logger and project root as arguments. The rendered HTML of a Pollora site is unchanged, in build and while Vite runs hot
- An `AssetEnqueuer` destroyed after its application, as in a test, no longer throws while it reports a failure of its deferred enqueue
- The typed meta classes that will leave for `pollora/meta` no longer reach for Laravel: `MetaUiDrivers` and `MetaAccessor::extend()` take a PSR-11 `ContainerInterface` (the Laravel container is one, a driver closure receives the same object), and the key of a data object's property is derived by `Pollora\Attributes\Support\Naming` instead of `Str::snake()`. What needs Laravel moved to `Pollora\Meta\Infrastructure\Laravel`: `MetaServiceProvider`, `LaravelMetaValidator`, `TypedMetaCheck`, `MetaListCommand` and `MetaAuditCommand`. The rendered pages, the REST responses and the output of the `pollora:meta:*`, `pollora:binding:list`, `pollora:roles:*` and `pollora:doctor` commands of a Pollora site are unchanged
- The roles classes that will leave for `pollora/roles` no longer reach for Laravel: the label of a `#[Role]` without one comes from `Naming::headline()` (the same words as `Str::headline()`) and `Naming::classBasename()`. What needs Laravel moved to `Pollora\Role\Infrastructure\Laravel`: `RoleServiceProvider`, the `role` middleware `EnsureUserHasRole`, the `@role` directive `RoleDirective`, the `RolesCheck` of `pollora:doctor` and the `pollora:roles:*` and `pollora:make:role` commands with their stubs. Roles, capabilities and command outputs of a Pollora site are unchanged
- The Block Bindings classes that will leave for `pollora/block-bindings` no longer reach for Laravel: the resolver takes a PSR-11 container, and three contracts carry what Laravel did for it, `MethodInvokerInterface` (the method of a `#[BlockBinding]` source gets the services its typed parameters name; `LaravelMethodInvoker` calls through Laravel's container, `ReflectionMethodInvoker` by reflection) `BindingEventsInterface` (`BindingResolved` reaches Laravel's dispatcher through `LaravelBindingEvents`) and `PostFinderInterface` (`BindingContext::post()` loads the framework's `Pollora\Models\Post` through `LaravelPostFinder`, Colt's `Post` without it, and is typed as Colt's `Post`, which the framework's extends). The options a project lists in `block-bindings.options` reach `OptionSource` and the editor data as an array, read from the config by the provider. Labels and names come from `Naming`, as `Str` writes them. What needs Laravel moved to `Pollora\BlockBinding\Infrastructure\Laravel`: the provider, the doctor check, `pollora:binding:list` and `pollora:make:binding` with their stub. Pages, REST responses and command outputs of a Pollora site are unchanged

## [v13.36.0](https://github.com/Pollora/framework/compare/v13.35.6...v13.36.0) - 2026-10-14

### Added
- Discovery lives in its own package, [`pollora/discovery`](https://github.com/Pollora/discovery), which the framework requires: the engine, its contracts, `DiscoveryManager`, the cache and the `#[SkipDiscovery]` attribute, with their tests and benchmarks. Class names do not change. The framework keeps what needs Laravel: the service provider, `discovery:run` / `discovery:clear`, `DiscoveryRegistrar`, `ServiceProviderDiscovery`, the Laravel adapters, and `HasConfiguringSupport`, which builds post types and taxonomies
- Discovery can run without Laravel's application, the first step towards `pollora/discovery`: `new DiscoveryEngine()` works with no argument. Two contracts let an environment plug in — `InstanceResolverInterface` builds the classes discovery needs (Laravel's container in a Pollora application, `ReflectionInstanceResolver` otherwise) and `DiscoveryRegistrarInterface` adds the environment's discoveries before each run (`DiscoveryRegistrar` keeps scanning the container's `*Discovery` bindings). `Psr16DiscoverCacheDriver` caches scans in any PSR-16 cache
- Post type and taxonomy attributes say what they register: each implements `ConfiguresArguments`, a pure function that returns the registration arguments with its own contribution (`#[HasArchive('library')]` sets `has_archive`, `#[Labels]` merges into the generated labels), and the method attributes (`#[AdminCol]`, `#[RegisterMetaBoxCb]`, `#[MetaBoxCb]`, `#[MetaBoxSanitizeCb]`, `#[UpdateCountCallback]`) implement `ConfiguresArgumentsWithMethod`, the discovery handing them the method as a callback. The `Pollora\Attributes` namespace no longer reaches Laravel or a framework service, which an architecture test keeps: the first step towards `pollora/attributes`, a package to declare attributes without the framework
- The attributes live in their own package, [`pollora/attributes`](https://github.com/Pollora/attributes), which the framework requires: every attribute and its contracts, with the value types they take (`Every`, `Interval`, `Access`, `Control`, `BindingFieldType`). Class names do not change. The framework keeps the two deprecated bases, `PostTypeAttribute` and `TaxonomyAttribute`, and the code that reads the attributes
- REST routes live in their own package, [`pollora/wp-rest`](https://github.com/Pollora/wp-rest), which the framework requires: `WpRestDiscovery`, the route registrar, the permissions (`IsLoggedIn`, `IsAdmin`, `Can`) and `Pollora\Support\WpGlobals`. Class names do not change. The framework keeps `WpRestAttributeServiceProvider`
- WP-CLI commands live in their own package, [`pollora/wp-cli`](https://github.com/Pollora/wp-cli), which the framework requires: `WpCliDiscovery`, `WpCliService`, the WP-CLI adapters and `WordpressCommand`. Class names do not change. The framework keeps `WpCliServiceProvider` and `pollora:make:wp-cli`
- Scheduling lives in its own package, [`pollora/schedule`](https://github.com/Pollora/schedule), which the framework requires: one engine behind `#[Schedule]` and a fluent API (`Schedule::event()`, `Schedule::once()`, `cancel()`, `next()`, `events()`), WP-Cron as the default driver, and `Schedule::fake()` for tests. `ScheduleDiscovery` keeps its class name and moves there, with the same hook names and schedule keys. The framework gives the engine its container, so the classes passed to `call()` get their dependencies, and keeps the bridge to Laravel's scheduler (`use_laravel_scheduler`)
- `config/schedule.php` (publishable with the `pollora-schedule` tag) chooses the scheduling driver, `wp-cron` (the default) or `action-scheduler`, by `POLLORA_SCHEDULE_DRIVER`, and lists the hooks that stay on WP-Cron whatever the driver. The `cron` option now indexes every driver's events, so `wp_next_scheduled()`, Site Health and WP Crontrol see the ones Action Scheduler keeps, and WP-Cron never runs them. Changing the driver moves nothing by itself
- `pollora:schedule:list` shows the scheduled events with their type, frequency and driver (`--type`, `--driver`, `--site`, `--network`, `--json`), read from the `cron` option with no query to a driver; an event on WP-Cron on purpose reads `(protected)` or `(fallback)`, one a former driver keeps reads `(to migrate)`. `pollora:schedule:migrate` moves the pending events from one driver to another (`--from`, `--to`, `--dry-run`), in both directions and safe to run again
- `pollora:doctor`, Site Health and an administration notice report a driver that does not exist or is not available (events stay on WP-Cron), and the events a former driver still keeps, with the command that moves them
- The `laravel` scheduling driver (`POLLORA_SCHEDULE_DRIVER=laravel`): every event is a job delayed until it is due, in the application's queue (`database`, Redis or Horizon, SQS), and a worker runs it. There is no table of Pollora's own and no `schedule:run`: the `cron` option is the record of what is scheduled, and cancelling an event takes its entry out of it. A job runs only if the entry still exists with its identifier and time, so a cancelled, moved or duplicated job stops; a recurring event queues its next occurrence once it ran or failed for good, never in the past. `config/schedule.php` gains `laravel.connection`, `queue`, `max_delay` (a job due later than the connection allows, 900 seconds on SQS, wakes and waits again) and `late_after`. On a multisite network the queue is shared, with one worker, and each job runs in the site that scheduled it
- Lost jobs (a flushed Redis, a purged queue) are found again: at most every five minutes, as a request ends and under a lock, and with `php artisan pollora:schedule:recover` (`--network`, `--dry-run`), an event more than `late_after` seconds (600) past its time is queued again with the same identifier, so it never runs twice. `pollora:doctor` and Site Health report late events (no worker), a queue connection that is `sync` or `null`, and a scheduled event that failed for good in the last week

### Changed
- Requires Laravel 13.36: `illuminate/*` `^13.35` → `^13.36`. The framework version tracks Laravel's, so this release is v13.36.0
- `DiscoveryEngine`, `DiscoveryCacheManager`, `InstancePool` and `ReflectionCache` take their dependencies instead of reaching for `app()` and `config()`; reading `structure-discoverer.cache` moved to `LaravelDiscoveryCacheManagerFactory`. `DiscoveryRegistrar::registerFromContainer()` is now `registerInto()`. These are infrastructure classes, outside the public contracts (`Pollora\Discovery\Domain\*`), which do not change
- One `DiscoveryCacheManager` is shared by the engine and the `pollora:doctor` discovery cache check, which built its own
- The discovery benchmarks measure memory as PHP allocates it, from a reset peak: they read 2 MB whatever the load
- `#[WpRestRoute\Method]` no longer registers its route: `WpRestRouteRegistrar`, in the WpRest module, does, with the same arguments, permissions and request injection. Default slugs, meta keys and command names come from `Pollora\Attributes\Support\Naming`, which gives the same results as `Str::kebab()` and `Str::snake()`; `Pollora\Support\Slug` uses it
- The WpRest module no longer reaches for Laravel's application, the first step towards `pollora/wp-rest`: custom `HandlesAttributes` attributes receive the PSR-11 container given to `WpRestDiscovery`, and `WpRestAttributableWrapper` takes the controller instance instead of building it. An architecture test keeps the module to the attributes, discovery, PSR contracts and WordPress
- The WpCli module no longer reaches for Laravel's application, the first step towards `pollora/wp-cli`: `WpCliDiscovery` builds commands through the discovery's instance pool instead of `resolve()`. Its service provider and `pollora:make:wp-cli` stay in the framework; an architecture test keeps the rest to the attributes, discovery, PSR logging and WP-CLI
- `#[Schedule]`, which runs on WP-Cron alone, no longer reaches for Laravel, the first step towards `pollora/schedule`: `ScheduleDiscovery` derives default hook names itself, with the same results as `Str::snake()` (a parity test keeps them), so hooks already scheduled keep their name. The bridge to Laravel's scheduler (`use_laravel_scheduler`) stays in the framework

- Asynchronous actions queue through the WP-Cron and Action Scheduler drivers of `pollora/schedule`, with `pollora/hook` 2.0: `->async()`, `#[Async]`, `Async::fake()`, `via()` and their options do not change, and work already queued runs once the upgrade is in. `Async\Drivers\WpCronDriver` and `ActionSchedulerDriver` are gone with no alias; the framework never used them, and the `queue` driver is unchanged

### Deprecated
- `DiscoveryCacheInterface` and `LaravelDiscoveryCache`, removed in 15.0: nothing reads this cache, scans are cached by the Spatie driver given to `DiscoveryCacheManager`
- `Pollora\Attributes\PostType\PostTypeAttribute` and `Pollora\Attributes\Taxonomy\TaxonomyAttribute`, removed in 15.0: no built-in attribute extends them any more; implement `ConfiguresArguments`

### Removed
- **The Laravel scheduling bridge, with no replacement under the same name**: `wordpress.use_laravel_scheduler`, `Pollora\Schedule\Scheduler`, `SchedulerInterface`, `Events\*` (`AbstractEvent`, `SingleEvent`, `RecurringEvent`), `Jobs\JobDispatcher`, `RegisterSchedulerFiltersUseCase`, the `pre_schedule_event`, `pre_option_cron` and related filters it installed, and the `wp_events` table. Setting the option no longer does anything. To keep WP-Cron events on Laravel's queue, set `POLLORA_SCHEDULE_DRIVER=laravel` and run a worker (`php artisan queue:work`) in place of `schedule:run`; events that sat in `wp_events` are not moved (let `#[Schedule]` and your own code schedule them again, then drop the table: `DROP TABLE <prefix>wp_events`, with the prefix of your database connection). `pollora:doctor` no longer reads the option
- `handle()` on `#[Action]`, `#[Filter]`, `#[WpRestRoute]` and `#[WpRestRoute\Method]`, and `Hook` no longer implements `HandlesAttributes`: `HookDiscovery` and `WpRestDiscovery` register hooks and routes themselves. Only the bug below reached `Action::handle()`, and `WpRestRoute::handle()` wrote to a read-only wrapper

### Fixed
- A queued asynchronous action runs even when the request that runs it registers no hook: the framework listens to `pollora/async/run` at boot instead of waiting for an `Action` to be built. Before, a handler registered only in the request that queued it was never run, and Action Scheduler marked it failed ("no callbacks are registered")
- `wp_get_environment_type()` follows `APP_ENV` instead of reading `production` on every site (#443): `local` gives `local`, `dev`, `development` and `testing` give `development`, `staging` gives `staging`, anything else `production`. A `WP_ENVIRONMENT_TYPE` environment variable, a `wordpress.constants.WP_ENVIRONMENT_TYPE` value or a constant defined earlier still wins. WordPress 7.1 turns pings (incoming and outgoing pingbacks and trackbacks) off outside `production`, so they are off on a site with `APP_ENV=local` or `staging`: `add_filter('wp_should_disable_pings_for_environment', '__return_false')` brings them back
- `pollora:doctor` no longer counts as overdue WP-Cron events the ones Action Scheduler keeps: the `cron` option indexes them too, with a `driver` key
- A public `#[Action]` or `#[Filter]` method in a `#[PostType]` or `#[Taxonomy]` class is registered once: the post type and taxonomy discoveries also handed it to `Action::handle()`, which registered it a second time on the discovery's configuration object, so the page firing that hook failed with `call_user_func(): Argument #1 ($callback) must be a valid callback, class Pollora\PostType\Infrastructure\Services\PostTypeConfiguration does not have a method …`
- A REST controller declared with `#[WpRestRoute]` gets its constructor dependencies: it is resolved through the discovery's instance pool (Laravel's container in a Pollora application) instead of `new` with no argument, so a controller with a required dependency answered every request with `Trying to invoke non static method … without an object`

## [v13.35.6](https://github.com/Pollora/framework/compare/v13.35.5...v13.35.6) - 2026-10-12

### Fixed
- `composer create-project pollora/pollora` without a database finishes: `pollora:install`, run by the skeleton's `post-create-project-cmd`, stopped with "Application environment is not configured. Aborting." and exit code 1. Run by a Composer script, it now says which settings to fill and what to run, and exits 0; run by hand or in a deployment, it still fails, with the same hints (pollora#78)

## [v13.35.5](https://github.com/Pollora/framework/compare/v13.35.4...v13.35.5) - 2026-10-09

### Fixed
- A page template declared in the theme's `config/templates.php` is rendered by its Blade view: WordPress puts the template slug first in the page hierarchy without extension (`landing`), which Pollora looked up as a file named `landing` instead of `landing.blade.php`, so `page.blade.php` answered (pollora#159)
- Before the database is configured, the WordPress fallback route answers 503 instead of 500 (`Call to undefined function wp_using_themes()`): with `APP_DEBUG`, a "Pollora is not set up yet" page names the missing settings (`DB_CONNECTION=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) and the commands to run (`pollora:env:setup`, `pollora:install`, `pollora:doctor`); without it, the application's or Laravel's 503 page. Laravel routes keep working (pollora#78)
- `composer create-project pollora/pollora` without a database no longer ends with a failing script ("Database name is required"): Composer runs `pollora:env:setup` without a terminal, which the command now treats as non-interactive, printing the settings to fill and the commands to run (pollora#78)
- A theme, plugin or module whose Vite build is missing (npm absent, a failed build, `public/build` deleted) no longer takes the whole site down: every request, `wp-login.php` and wp-admin included, answered 500 `Vite manifest not found` because blocks resolve their scripts while WordPress boots. A container with neither a hot file nor a manifest now gives no asset URLs (blocks register without scripts, `Asset::url()` gives an empty string), the missing build is logged once per request and an admin notice names the manifest and the commands to run (`npm run build`, `pollora:doctor`) (pollora#79)

## [v13.35.4](https://github.com/Pollora/framework/compare/v13.35.3...v13.35.4) - 2026-10-09

### Fixed
- Update checks for modules installed by Composer ask the project's repositories in Composer's order and move on when one does not serve the package (401, 403, 404), Packagist last: a private `composer` repository listed first (SatisPress, paid plugins) answered for every package and a module from Packagist read "source did not answer" (#448). A repository's `exclude` is honoured next to `only`, `"packagist.org": false` keeps Packagist out, and `wpackagist.org` is no longer taken for Packagist

## [v13.35.3](https://github.com/Pollora/framework/compare/v13.35.2...v13.35.3) - 2026-10-09

### Added
- `pollora:make:module Crm` creates a lean module from the new [Pollora/module-default](https://github.com/Pollora/module-default) template: classes discovered in `app/` (an example hooks class, no service provider), `resources/views/blocks`, and a Vite build through [`@pollora/vite-config`](https://github.com/Pollora/vite-config) into `public/build/module/<kebab>`. Each Laravel layer is one flag away: `--provider`, `--routes` (implies `--provider`), `--api` (implies `--routes`), `--config`, `--database`, `--tests`, or `--full`; `--no-assets` for a PHP-only module. The module is enabled, `composer dump-autoload` merges its `composer.json`, and npm builds it (`--no-enable`, `--no-npm`). `--repository` and `--repo-version` pick another template; `--offline`, or a failed download, uses the copy bundled with the framework
- `module:make` writes the same lean module, offline, unless the project's `config/modules.php` sets `paths` or `stubs` (nwidart/laravel-modules' own published file; Pollora's, from `--tag=pollora-modules`, does not): the framework turns off nwidart/laravel-modules' stock folders, files and classes and writes its bundled template once the module is created
- Every enabled module with a `vite.config.*` gets its `module.<kebab>` asset container, so `Asset::add(...)->container('module.crm')` works without a provider of its own; it was set up only for modules with blocks
- `pollora:make:block` recognises a `vite.config.js` built on `@pollora/vite-config`, which builds blocks already, instead of warning that it does not match the Pollora pattern
- Module activation connectors: whether a Laravel module is enabled comes from a connector, through nwidart/laravel-modules' activator (`'activator' => 'pollora'`), so `module:enable`, `module:disable` and everything reading `app('modules')` keep working. `json` (default) reads and writes `modules_statuses.json` as nwidart does; `database` keeps a JSON map in the non-autoloaded `pollora_modules` WordPress option, read with Laravel's connection before WordPress loads (never unserialized) and written with `update_option()` once it has, falling back on `json` while the options table does not exist; `config` reads `connectors.config.states` or `MODULES_ENABLED` / `MODULES_DISABLED`, read-only. A project connector implements `ModuleStateConnector` and is declared in `connectors.<name>.class`, or given to `ModuleConnectors::extend()` in `bootstrap/app.php`
- `modules.locked.enabled` / `modules.locked.disabled` (`MODULES_LOCKED_ENABLED` / `MODULES_LOCKED_DISABLED`) force a module's state over any connector; switching a locked module throws `ModuleLockedException`
- A switch clears nwidart's provider manifest and the discovery cache, and fires `ModuleEnabled` / `ModuleDisabled` (module, source `admin` or `console`, WordPress user)
- `config/modules.php`, published with `php artisan vendor:publish --tag=pollora-modules`: nwidart reads its activator while it registers, before any provider of the application, so the connector is chosen in this file, not from a provider
- `pollora:module:connector [connector] [--import]` shows where module states live and copies them into another connector before the configuration points to it
- `pollora:doctor` and Site Health check module activation (`module-activation`): the database connector reading its fallback, a module the states list but the disk no longer has, a state file that cannot be written while Plugins › Modules is the way to switch, a configuration or route cache written before the last switch, and `MODULES_*` settings ignored because `config/modules.php` is not published
- `pollora:module:frontend Crm` gives an existing module the template's frontend build (`package.json` and `vite.config.js` on `@pollora/vite-config`, `resources/assets/app.{js,css}`), keeping a `.bak` of each file it replaces; the builds check recognises the Vite config of nwidart's stock `module:make` (`public/build-<lower>`, where Pollora never looks) and points to it
- Plugins › Modules (`plugins.php?page=pollora-modules`, linked as "Modules (n)" among the plugin views): every module with its description, path, state (enabled, disabled, locked) and where the state lives, with Enable / Disable per row and as bulk actions. Switches need `activate_plugins` (`modules.admin.capability`), are nonce-protected, go through nwidart's `Module::enable()` / `disable()` and say the change applies from the next request. A locked module has no switch; `MODULES_ADMIN_TOGGLE=false` turns every switch off. With the JSON file, the view warns that the next deployment resets it and each switch asks for confirmation; when the file cannot be written, switches are off and the view explains how to change states
- Tools › Pollora's Modules card and `pollora:status` say where module states are stored, and the card links to the Modules view
- Update checks for modules installed by Composer: a module whose path is a Composer package's install path (placed in `Modules/` by the skeleton's `installer-paths` rule, or scanned in `vendor/`) carries that package's version, whatever its type; a local module has none and is never checked. The latest release comes from the repository the project's `composer.json` declares for it — a `composer` repository (Private Packagist, Satis: `{url}/p2/{package}.json`), a GitHub `vcs` repository (latest release, else highest tag; `MODULES_GITHUB_TOKEN` for a private one), or Packagist — is cached per package for 12 hours (1 hour when the source does not answer), and is fetched by a daily WP-Cron task or `pollora:module:outdated`, never during a front-end request. Plugins › Modules shows "1.3.0 · 1.4.0 available" with the `composer update` command, Site Health tests "Pollora modules are up to date", and `pollora:status` (`--json` too) gives each module's version and latest; a `dev-*` build is never reported outdated
- `pollora:make:block --module=<name>` creates a block in a module's `resources/views/blocks`, named after the module in kebab case (`blocks-demo/hero`), like the seven generators that already took `--module`
- `AnsweringTemplate` says which template the hierarchy answered a request with: template file, conditional tag, Blade view, whether it fell back to `index`. It stays empty when `Route::wp()` or a Laravel route answered, and works without `WP_DEBUG`, unlike the template marker
- `Pollora\WordPress\Events\WordPressBooting` is dispatched right before `wp-settings.php` loads: the last moment to set something up before WordPress builds its globals. Listen to it from a provider's `register()`
- `DiscoveryCacheManager::scans()` says, for each location, whether its structures came from this process, the persistent cache or a scan, with time and count. A cold and a warm persistent cache used to both count as a miss
- `Pollora\BlockBinding\Domain\Events\BindingResolved` is dispatched for each block binding resolved, with its source, field, post, time and whether the cache answered; only when something listens
- `AssetManager::containers()` lists every asset container by name: the theme's, plugins', modules'

### Changed
- Requires `pollora/hook` `^1.5`, for `AbstractHook::all()` (every registration made through `Action` and `Filter`) and the `pollora/async/dispatched` action, which debugging tools read

### Fixed
- Tools › Pollora and `pollora:status` reported 0 modules when one `module.json` had no `priority`: nwidart's `getPriority()` is typed `string` and threw
- Tools › Pollora and `pollora:status` showed every module as disabled: nwidart keys `allEnabled()` by lower-case name, which the module's own name never matched
- Generators with `--module` wrote into `Modules/<Studly>` under the `Modules\<Studly>` namespace whatever the module declared: they now take the path where nwidart/laravel-modules found the module and the namespace its `composer.json` maps onto `app/` (or `src/`), so a module under `Module\BlocksDemo\` gets classes it can autoload

### Removed
- The framework's `Modules/config/modules.php`, merged into `modules` after nwidart/laravel-modules' own config and so never applied (its module path pointed at the themes directory)

## [v13.35.2](https://github.com/Pollora/framework/compare/v13.35.1...v13.35.2) - 2026-10-07

### Added
- Asynchronous actions in the framework (pollora/hook 1.4): `Action::add(...)->async()` can queue handlers as Laravel jobs. The `queue` driver dispatches a `RunAsyncAction` job on `hooks.async.queue.connection` (the default connection when null) and on the action's `onQueue()` or `hooks.async.queue.queue`. `auto`, the default, tries the Laravel queue first once `HOOKS_ASYNC_CONNECTION` names the connection a worker runs (without a worker, jobs would never run, so the queue is opt-in), then Action Scheduler, then WP-Cron; a `sync` or `null` connection is always skipped. `via('queue')` and `HOOKS_ASYNC_DRIVER=queue` use the default connection. The job is tried once: retries are new jobs queued after the backoff, and the last failure lands in the failed jobs table. It also clears WordPress's in-memory cache before each handler, since a worker lives across jobs
- `config/hooks.php`, published with `php artisan vendor:publish --tag=pollora-hooks`: default driver (`HOOKS_ASYNC_DRIVER`, `sync` in a developer's `.env` runs every handler at once), attempts, backoff, `as_user`, queue connection and name
- `#[Async]`, next to `#[Action]`, makes a method asynchronous with the options of `->async()` as named parameters: `delay`, `via`, `onQueue`, `unique` (`true` or the lock duration), `tries`, `backoff`, `asUser`, `capture` and `when` (public methods of the class), `keepMissing`, `except`. On a class it applies to every `#[Action]` method, and a method's own `#[Async]` replaces it. A declaration that cannot be honoured (a hook in `except` the method does not declare, a missing or non-public `capture`/`when` method, invalid attempts, backoff or lock) is logged and the action runs synchronously; `#[Async]` on a `#[Filter]` or without `#[Action]` is logged
- `pollora:doctor` and Site Health check asynchronous actions (`async-actions`): an ignored `#[Async]` (now kept, not only logged), an unavailable default driver (every handler then runs in the request) or `via()` driver, a `HOOKS_ASYNC_CONNECTION` that is undefined or `sync`/`null`, WP-Cron events overdue for an hour while WP-Cron or Action Scheduler is in use (Pollora sets `DISABLE_WP_CRON`: a system cron must request `wp-cron.php`), jobs of a database queue waiting 15 minutes for a worker, and payloads or unique locks the daily recovery task left behind
- `pollora:make:action --async` generates the method with `#[Async]` and its import, in a new class or added to an existing one
- `pollora:async:list` lists the asynchronous actions (hook, priority, handler, driver, delay, attempts and backoff, unique lock, queue, as user), which drivers are available in this request, and the default driver with where it comes from (`HOOKS_ASYNC_DRIVER`, the `POLLORA_ASYNC_DRIVER` constant, the `pollora/hook/async_driver` filter, or `auto` and the drivers it tries); `--json` for scripts
- Async handlers in the framework: debug mode follows `app.debug`, incidents go to the Laravel log, closures are signed with the application key, Eloquent models travel by class and key and are reloaded at execution, and parameters typed with a service are resolved from the container

### Fixed
- `pollora:make:action` and `pollora:make:filter` were registered as `pollora:make:action {name}` and `pollora:make:filter {name}`: the console reached them by prefix, but `Artisan::call('pollora:make:action')` did not find them
- The method generated for a hook with separators read `handleSavepost` for `save_post`: it is now `handleSavePost`
- Errors met while registering hooks discovered by attribute went to no logger: `HookDiscovery` now receives the application's logger
- Login screen: the language switcher's label ("Language" and its icon, shown when a second language is installed) sat at the left edge of the window, far from its dropdown. The card style given to the login form also reached the switcher's form and made it a full-width block; it is an inline block again, as in WordPress's own sheet
- Login screen: the rules for the buttons were written `.pollora-login .wp-core-ui …`, but both classes are on `<body>`, so they never matched. The language switcher's button kept wp-admin's blue instead of the theme's primary colour, and the submit button kept WordPress's `button-large` padding

## [v13.35.1](https://github.com/Pollora/framework/compare/v13.35.0...v13.35.1) - 2026-10-07

### Security
- WordPress 7.1.3 is a security release (seven fixes, among them a stored XSS on the Comments screen and a second-order SQL injection in the WXR export). The skeleton installs it from v13.35.1; an existing project runs `composer update johnpbloch/wordpress johnpbloch/wordpress-core`. Pollora's core patch still applies

### Removed
- Editor and tool files no longer tracked: `.cursor/` and `.windsurf/` rules from 2025 (superseded by `CLAUDE.md` and Nectar), a `.claude/` plan, a 2023 `.php-cs-fixer.cache`, and the unused StyleCI and Code Climate configurations (style is checked by Pint in CI, coverage by Codecov)

### Fixed
- `pollora:make:plugin` no longer copies the template's `bin/` (its packaging script and tests) into the new plugin, as `pollora:make:theme` already did
- A plugin that answers from `template_redirect` and includes the theme's query template itself (`include get_query_template('404')`, WooCommerce's Review Order page) printed the Blade source of the view: the `{type}_template` filters now hand back a loader that renders it while `template_redirect` runs (#419)
- `template_redirect` ran before the application's providers had booted — WordPress is loaded from a provider's boot, the theme's providers boot after it — so a view rendered from it lacked the theme's view composers and shared data. It now runs once every provider has booted, still before routing, and `pollora_loaded` after it (#419)
- Trackbacks answered 500: `wp-trackback.php` was required from a method, where it found no `$wp` and loaded WordPress a second time (#419)

### Changed
- README: the organization's banner and badges (CI instead of Codecov), installation first, the newer features listed (typed meta, roles, blocks and Block Bindings, `pollora:doctor`), and the type coverage check under Testing

## [v13.35.0](https://github.com/Pollora/framework/compare/v13.34.6...v13.35.0) - 2026-10-06

### Added
- `pollora:doctor` and Site Health check every Block Binding written in the templates, template parts and patterns of the theme, the Pollora plugins and the modules: a source that is not registered, a field the source does not have, a meta no `#[Meta]` declares, a meta or an option the source may not show (not in REST, protected, not `public`, not listed in `block-bindings.options`), an attribute WordPress does not bind for that block, and a `block.json` whose `pollora.bindings` lacks `render` or lists an undeclared attribute. Each of these left the block with its saved content, silently. Content stored in the database is not read
- `pollora:doctor` and Site Health check typed meta: a `#[Meta]` declaration discovery refused (until now only logged, its meta never registered), a post type or taxonomy named by `#[PostMeta]`/`#[TermMeta]` that does not exist, meta marked `showInRest` on a post type or taxonomy that is not in REST, and stored values that cannot be read as their type (sampled: they read as the default)
- `pollora:doctor` and Site Health check roles: users still carrying a role removed from the code (named, with the users), a `default_role` naming a role that no longer exists (new users get no capability), capabilities given to users one by one outside the declared roles, and what the role declarations could not apply (until now only logged)
- `pollora:roles:list` (`--json`): every WordPress role with its origin (declared by a class, modified by one, or stored), its number of capabilities and of users
- `pollora:roles:show {role}` (`--json`, a slug or a `#[Role]` class): the effective capabilities of a role, each with where it comes from (inherited, granted by the class, by `#[ModifyRole]`, by the super roles), and the capabilities the code removes
- `pollora:roles:prune` (`--reassign=`, `--force`): takes roles removed from the code off the users who still carry them (WordPress's `remove_role()` ignores a role it no longer knows, so through `remove_cap()`), gives the users left with no role the `--reassign` one, and deletes the copies of removed roles a plugin wrote back to the database. Shows the changes unless `--force`; refuses to leave a user with no role
- `pollora:roles:import {role}` (`--inherits=`, `--class=`, `--theme`, `--plugin`, `--module`): generates a `#[Role]` class from a role stored in the database (`add_role()`, a role editor plugin); with `--inherits`, only the differences (`#[Grants]`, `#[Without]`). Sensitive capabilities get `allowSensitive: true` and a note; capabilities stored as denied are listed and left out. Refuses core roles (use `#[ModifyRole]`) and roles the code already declares
- `pollora:roles:dump` (`--force`): writes the roles as the code makes them into the `{prefix}user_roles` option, for tools that read the database without loading the site; what it writes is marked, so a role later removed from the code is still removed. Shows the changes unless `--force`
- `pollora:meta:list` (`--json`): every typed meta by class, with the object it belongs to, its key, type and options; exits with 1 when discovery refused a declaration
- `pollora:meta:audit` (`--limit`, `--json`): reads the stored values of every typed meta and names those that cannot be read as their type (a property whose type changed, a value written outside the meta API), with the objects concerned — exits with 1 then, for CI against a copy of production; and lists the keys stored on the project's own post types and taxonomies that no `#[Meta]` declares, such as the old key of a renamed property
- `pollora:binding:list` (`--json`): the Pollora binding sources, what each one offers (fields, the meta it may show by post type or taxonomy, the listed options), and the blocks whose attributes WordPress lets bind
- In debug mode, a Block Bindings field slower than 50 ms is logged as a warning, with its source, its field and its post: every bound block of the page waits for it

### Changed
- Requires Laravel 13.35 (`illuminate/*` `^13.35`)

## [v13.34.6](https://github.com/Pollora/framework/compare/v13.34.5...v13.34.6) - 2026-10-06

### Added
- Block Bindings sources declared in PHP (**experimental**): a class marked `#[BlockBinding('acme/event')]` is registered with `register_block_bindings_source()`, each public method marked `#[BindingField]` being a field a block chooses with `"args": {"field": "remaining_seats"}` (an `__invoke()` source receives every call). A field receives a `BindingContext` — the post or term of the block context, right in a query loop, the arguments, the bound attribute, `post()` and `meta(Event::class)` for typed meta — and any dependency the container resolves. Every source answers through one resolver, so none can forget its checks: nothing of a post the visitor cannot see (unpublished, password, `read_post`) or of a non-public term, text escaped where WordPress writes it as HTML, `url` fields sanitized, an `HtmlString` filtered like post content, a field that throws logged and the block keeping its content (thrown in debug mode), each value computed once per request. A declaration WordPress would reject or leave silently empty (name, missing or unsupported return type, field declared twice) is reported at discovery. `pollora:make:binding` generates a source
- A server-rendered block becomes bindable by listing attributes under `pollora.bindings` in its `block.json`: the attributes are added to `block_bindings_supported_attributes_{block}` and the Blade view receives the bound value in `$attributes`. A block without `render`, or an attribute the block does not declare, is reported
- Block Bindings sources for typed meta, formatted by their declared type: `pollora/post-meta` and `pollora/term-meta` (a term from the block context or the queried term) read a `#[Meta]` exposed in REST under a key that is not protected, as `core/post-meta` does; `pollora/author-meta` reads a user meta marked `#[Meta(public: true)]` only; `pollora/option` reads the options listed in `block-bindings.options` (none by default). A date shows in the site's format and language (`format` for another), a number with the site's separators (`decimals`), a boolean as Yes/No (`true`, `false` for other words), an enum by its `label()`, an array as a list, `format: raw` gives the stored value (a date in ISO 8601) and `fallback` the text of an empty meta
- The editor side of Pollora's binding sources: the block's "Attributes" panel offers the fields of every `#[BlockBinding]` class (only on the post types it names) and, for `pollora/post-meta`, `term-meta` and `author-meta`, the meta of the post type being edited that the source may show (an attachment also to `number` attributes, for an image ID); `pollora/option` offers the listed options. A bound block shows its value in the editor, computed on the server by the same resolver as the page, escaped the same way and formatted in the site's language whatever the user's, through `POST /wp-json/pollora/v1/block-bindings/resolve`: one request for the blocks waiting for a value, allowed to who can edit the post (`edit_posts` without one). The values are read-only; the field's label shows while a value loads or when there is none. The script is `resources/js/block-bindings.js`, printed inline after `wp-blocks` with no build
- `#[Meta(media: true)]` on an `int` property marks an attachment ID: bound to an image, it gives the URL (`size`), the alternative text, the title or the caption depending on the attribute; its input control is `Media`. `#[Meta(public: true)]` marks a meta anyone may see

## [v13.34.5](https://github.com/Pollora/framework/compare/v13.34.4...v13.34.5) - 2026-10-06

### Added
- Input fields for typed meta, through a contract (**experimental**): `#[Meta(control: Control::Color, group: 'Profile', hints: ['acf' => [...]])]` describes the field in neutral terms, a control being derived from the type otherwise (`Text`, `RichText` with `sanitize: 'wp_kses_post'`, `Number`, `Toggle`, `DateTime`, `Select`). A package implements `MetaUiDriver` and registers it with `Meta::extend('acf', AcfDriver::class)`; the project picks it in `meta.ui` (none by default), and the driver receives each schema on `init`, with only the meta it supports. `Meta::schemas()`, `Meta::schemaFor('post', 'event')`, the `MetaSchemasRegistered` event, and `MetaUiDriverConformance::check($driver)` for driver authors. The framework names no field plugin
- Arrays and data objects as typed meta: an `array` property declares its item type with `items: 'int'` (or a class) or a `@var list<string>` docblock, and is stored as one serialized array or, with `single: false`, one row per item (`whereMeta()` then matches a model by one of its items). A class with public typed properties (scalars, dates, backed enums) is stored as an array, never as a PHP object, and read back as an instance; absent, it reads as an instance with its own defaults. REST publishes `items` and `properties` schemas, so WordPress refuses an item or a property of the wrong type; strings inside are sanitized like a string meta
- Typed meta: a post type declared with `#[PostType]` gets `custom-fields` support when one of its `#[Meta]` has `showInRest: true`, without which WordPress leaves `meta` out of its REST responses. A post type targeted by `#[PostMeta]` is left as it is
- Typed meta validation: `#[Meta(rules: ['min:0', 'max:5000'])]` checks a value with Laravel's validator, the type rule implied (`integer` for an int, so `max` compares numbers). A write from PHP (`Meta::of()->set()`, a model attribute) throws a `MetaValidationException` naming the meta; a REST write to a post, term, user or comment answers 400 with the message of the rule (`params` → `meta.<key>`) before anything is stored. Writes through WordPress's own functions (`update_post_meta()`) are only sanitized
- Typed meta for every object (**experimental**): `#[PostMeta('product')]` or `#[PostMeta(['post', 'page'])]` for post types the project does not declare, `#[TermMeta('category')]`, `#[UserMeta]` and `#[CommentMeta]` (every comment type: WordPress has no per-type comment meta). `Meta::of()` reads and writes them by object ID; a key two classes declare for the same objects is refused at discovery
- Typed meta on the Eloquent models (**experimental**): `Pollora\Models\Post`, `Page`, `Term`, `User` and `Comment` read the `#[Meta]` their object carries as attributes, with their PHP type (`$event->capacity`, or by key `$event->sold_out`), check a write at once and store it through `update_metadata()` when the model is saved; `whereMeta('capacity', '>=', 100)` compares numbers as numbers. A post model with `protected $postType = 'event'` is bound to its post type at discovery, so `Post::find()` returns it. A class known to carry typed meta stops eager loading the `meta` relation and primes WordPress's meta cache once per collection (one query instead of the relation); other models and undeclared keys keep Colt's behaviour
- Roles in Laravel (**experimental**), a role being named by its slug or by the class of a `#[Role]`: `hasRole()`, `assignRole()`, `removeRole()` and `roles()` on `Pollora\Models\User` (trait `HasRoles`; writes go through `WP_User`, an unknown role is refused); the `role:` route middleware (`role:event_manager,editor`, or `EnsureUserHasRole::using(EventManager::class)`), which refuses with a 403 a user who has none of the roles, an alias the application already uses being kept; `@role` accepts role classes (`@role(EventManager::class)`) and keeps the behaviour of Sage Directives' `@role` for slugs
- REST permission `Can` for `#[WpRestRoute]` and `#[Method]`: `permissionCallback: new Can('edit_posts')`, a `#[CapabilitySet]` enum case, or `new Can('edit_post', parameter: 'id')` to check a meta capability on the object in the request. `permissionCallback` now accepts a `Permission` instance as well as a class name; a refusal answers 401 to a guest and 403 to a logged-in user
- Translated role labels: `#[Role(…, textDomain: 'my-theme')]` translates the label with that domain wherever WordPress shows role names (`translate_user_role()`: users list, role dropdowns). Translation happens when the admin displays the role, through `gettext_with_context_default`, so no translation is loaded early; a label WordPress already translates is left alone

## [v13.34.4](https://github.com/Pollora/framework/compare/v13.34.3...v13.34.4) - 2026-10-05

### Added
- Typed meta (**experimental**): a public typed property of a `#[PostType]` or `#[Taxonomy]` class marked `#[Meta]` is registered with `register_meta()` — type, default, sanitization, REST schema (dates as `date-time`, enums as `enum`), `capability` as `auth_callback`, `revisions`. `Meta::of(Event::class, $postId)` reads each meta with its PHP type (`int`, `float`, `bool`, `string`, dates, backed enums) and writes through WordPress's meta API (`->fill([...])->save()`). A declaration WordPress cannot register (union or array type, no default, protected key in REST without a capability, a key declared twice) is reported at discovery with the class and property named. The API may change before it is declared stable
- Roles declared in code (**experimental**): `#[Role('event_manager', inherits: 'author')]` with `#[Grants]`, `#[Without]`, `#[GrantsPostType(Event::class, Access::Editor)]` and `#[GrantsTaxonomy]`; `#[ModifyRole('editor')]` for roles the project does not own; `#[CapabilitySet]` enums for the project's own capabilities; `pollora:make:role`. Roles are injected into WordPress on `wp_roles_init`, never written to the database: the code is the only source of truth, a role or a capability removed from the code is gone even after a plugin wrote the roles back. The roles in `roles.super_roles` (`administrator`) receive every declared capability, so a post type with `#[CapabilityType]` no longer disappears from the admin. Sensitive capabilities need `allowSensitive: true`; a core role cannot be redeclared, a super role cannot be inherited from

### Fixed
- WordPress capabilities answer Laravel's authorization again: `$user->can('edit_posts')`, `Gate::allows('edit_post', $post)`, `@can` and the `can:` middleware. The `Gate::after()` bridge to `user_can()` was only added when WordPress was already loaded, which it never is when providers register, so every WordPress capability was denied. The bridge now converts the Gate's user (`Pollora\Models\User`, `WP_User` or ID) and Eloquent model arguments for `user_can()`, and `Pollora\Models\User` uses Laravel's `Authorizable` (`can()`, `cannot()`). Abilities defined with `Gate::define()` and policies keep priority (#390)

### Changed
- Dependency minimums: `pollora/ajax`, `pollora/hook`, `pollora/option` `^1.1`, `laravel/prompts` `^0.3.24` (#394)
- Discoveries also receive the enums that carry attributes (needed by `#[CapabilitySet]`); enums without attributes are still skipped

### Removed
- `src/Theme/Infrastructure/Services/Directives.php`: `@usercan`, `@template` and `@gravityform` were never registered (the file was loaded nowhere, and `@usercan` called a `User::current()` that does not exist). Use `@can` for capabilities

## [v13.34.3](https://github.com/Pollora/framework/compare/v13.34.2...v13.34.3) - 2026-10-05

### Fixed
- Each discovered item is applied once per request. The engine applied every discovery again for each scanned location and module engine (5 times per request on a typical project), with all the items found so far: each `#[Schedule]` task had 5 callbacks on its cron hook and **ran 5 times per cron run**, each `#[WpRestRoute]` route exposed 5 identical endpoints, `cron_schedules` and `init` collected duplicate closures. Measured on a project with WooCommerce: `apply()` time per request 6.6 ms → 2.6 ms, 80 fewer hook callbacks; registered post types, taxonomies, REST routes, cron events, WP-CLI commands and rendered pages unchanged (#386)

## [v13.34.2](https://github.com/Pollora/framework/compare/v13.34.1...v13.34.2) - 2026-10-05

### Security
- `pollora/colt` `^10.0.1`: meta and option values are unserialized without allowing classes, so a tampered value can no longer instantiate PHP objects (Pollora/colt#1)
- The `api_plugins` bootstrap reads `active_plugins` with `unserialize()` restricted to no classes: a tampered option can no longer instantiate PHP objects (#382)

### Fixed
- `saveMeta()` and `createMeta()` on `Pollora\Models` go through `update_metadata()` / `add_metadata()` when WordPress is loaded: sanitize callbacks, meta hooks and object cache invalidation now apply, and `get_post_meta()` no longer returns the previous value under a persistent object cache (Pollora/colt#1)
- `$post->acf`, `$term->acf` and `$user->acf` no longer end in a fatal error: Colt's ACF trait referenced a class that was never shipped (Pollora/colt#1)

## [v13.34.1](https://github.com/Pollora/framework/compare/v13.34.0...v13.34.1) - 2026-10-02

### Removed
- The `use_default_wp_theme_directory` key of `config/wordpress.php`. Nothing ever read it: setting it to `true` changed nothing, and themes always live in `themes/` (#297)

### Fixed
- Under WordPress 7, a classic theme's block styles and `global-styles` were printed at the bottom of every page, after the content they style — a flash of unstyled content on slow connections — and the head kept two empty placeholders. WordPress loads those styles on demand at `wp_footer`, then moves them back into the head through its template enhancement output buffer, which only starts when `template-loader.php` includes a template: a Blade page includes none. A `WordPressTemplateEnhancement` middleware now plays the buffer's part on the response — `wp_template_enhancement_output_buffer_started` before the view renders, the `wp_template_enhancement_output_buffer` filter and `wp_finalized_template_enhancement_output_buffer` on the HTML — for `Route::wp()` routes and the template hierarchy, so any plugin built on that filter sees Pollora's pages too. A plain Laravel route that prints `wp_head()`/`wp_footer()` can add the middleware itself
- `pollora:install` without a terminal — `--no-interaction`, CI, or `pollora new` driving it — stopped on "Site title is required" unless every option was passed: the prompts it could not show were still required. It now fills what is missing with a working local site — the project name as title (the first label of the `APP_URL` host: under DDEV the directory is always `html`), `admin` at `admin@<APP_URL host>`, a generated password shown once (also with `--install`), `en_US`, not indexed — and keeps every option it is given
- `pollora:status` and the dashboard reported a post type or taxonomy under a slug derived from its class name, ignoring the attribute: `#[PostType('synthese-presse')] class SyntheseDePresse` was listed as `synthese-de-presse`, a post type that does not exist, and its `plural` label was ignored too. Both read the attribute now, through `PostType::resolveSlug()` / `Taxonomy::resolveSlug()`, the rule discovery registers with, so they cannot disagree again (#298)

## [v13.34.0](https://github.com/Pollora/framework/compare/v13.34.0-beta.2...v13.34.0) - 2026-09-30

The first stable release since v13.4.4, on Laravel 13.34. It gathers every change from v13.32.0-beta to v13.34.0-beta.2 below; coming from 13.4, read those entries, or run Nectar's `upgrade-pollora-v13-32` prompt ([full comparison](https://github.com/Pollora/framework/compare/v13.4.4...v13.34.0)).

### Fixed
- A plugin with neither `app/` nor `src/` — one that only ships blocks, which need no class — was discovered from its root, `node_modules` included: 2 to 7 seconds on every request in debug mode, measured on a blocks-only plugin with a Vite build. Its other top-level directories are scanned instead, never `node_modules`, `vendor`, `bower_components`, `build`, `dist`, `public`, `resources`, `assets`, `languages`, `lang` or a hidden directory

## [v13.34.0-beta.2](https://github.com/Pollora/framework/compare/v13.34.0-beta...v13.34.0-beta.2) - 2026-09-30

### Added
- `pollora:doctor`: checks a project for the failures that stay silent — the site renders, the command exits 0 — and prints, under each, the command that fixes it. Each check comes from a failure met in practice: WordPress core not patched or `__()` not Pollora's; `patches.lock.json` missing or older than the framework's patches; `.env` names Pollora does not read (`DB_NAME`, `WP_HOME`…) or MySQL settings on a sqlite connection; configuration or routes cached outside production; classes missing from the discovery cache; for the theme, every Pollora plugin and every enabled module: a build missing, written to another folder than Pollora reads, or a hot file pointing at a dev server that is stopped or not exposed, a directory symlinked under another name, `%theme_*%`/`%plugin_*%` placeholders or `.stub` files left from a copied template, blocks still in the legacy `resources/blocks`; pattern files WordPress never registers or has not cached; `Route::wp()` routes answering in place of a block theme's templates. `--json` for scripts; exits 1 on an error
- The same checks in WordPress's **Site Health** (Tools › Site Health), with a "Pollora" badge, plus one that only a web request can make: every block of the theme, the Pollora plugins and the modules is registered. That is the boot a visitor gets — blocks were once registered under WP-CLI but not over HTTP, which a console check would have passed

### Fixed
- Deleting a navigation menu (`wp menu delete`, or the Menus screen) raised a `TypeError` once the menu was already gone: `delete_nav_menu` is the `delete_{$taxonomy}` hook, which passes the term ID first, and the listener expected a `WP_Term`. `MenuDeleted` now receives the menu WordPress copied before deleting it
- While Vite ran hot, its client was enqueued with WordPress's version appended (`@vite/client?ver=7.1.2`). The modules Vite serves import `/@vite/client` by its bare URL, so the browser loaded the client twice, as two modules with two HMR connections. It is enqueued with no version, like the entries (regression from v13.34.0-beta)
- On a branch install (`dev-develop`, `13.x-dev`), Site Health and the admin notice announced "Pollora 13.4.4 is available": `version_compare()` ranks a branch name below every release. A development build is no longer compared with releases — Site Health says it is one, the notice stays silent — and the dashboard, the admin menu badge and `pollora:status` share that one rule, which they each duplicated and missed `13.x-dev`. Site Health's info tab now labels the compared version "Latest stable version", since pre-releases are not counted

### Changed
- `pollora:make:theme` activates the generated theme only where the site needs one. A site with no usable theme — a first install — gets it without a question; a site that already has one keeps it unless the answer is "yes", now the default "no", so `--no-interaction` never replaces a working theme. `--activate` and `--no-activate` settle it without asking, and `pollora:install` passes `--activate`. Activation goes through `switch_theme()`, which fires `switch_theme` and `after_switch_theme`; the options were written directly before, so those hooks never ran

## [v13.34.0-beta](https://github.com/Pollora/framework/compare/v13.32.0-beta.9...v13.34.0-beta) - 2026-09-29

The framework's version tracks Laravel's: this beta requires Laravel 13.34.

### Added
- A third `pollora:make:theme` template, **Magazine** (`magazine` → `pollora/theme-buzz`): a Full Site Editing block theme whose templates, parts and patterns are edited in the Site Editor, next to `default` and `ecommerce`. The missing-theme page and admin notice list it too

### Fixed
- A Vite script was printed before WordPress's import map, which Firefox and Safari then ignore: any WordPress script module on the page — the navigation block's, the search block's, the image lightbox's — failed on `@wordpress/interactivity was a bare specifier`, so the block did nothing. Chromium tolerates the order, which hid it. In a classic theme the import map is always in the footer, so any theme with a Vite script in the head was affected as soon as an author inserted such a block. The Vite client of the dev server had the same problem
- A block theme's own `404.html` answered with HTTP 200. WordPress core resolves it to `wp-includes/template-canvas.php`, which is never a Blade view, so it always rendered through `FrontendController`'s raw-PHP-template branch — the only branch that never looked at `is_404()`. Measured on a fresh block theme: right content, wrong status
- A real 404 lost its `error404` body class, and every page served by the template hierarchy carried a meaningless one built from its path (`any-no-such-page`). The `WordPressBodyClass` middleware was meant for Laravel routes, which WordPress's own resolution calls a 404, but it only ran on WordPress routes — the `{any}` fallback included — where WordPress's verdict is the right one. So it did the opposite of its job on both sides: a Laravel route (`Route::get('/dashboard/{tab}')`) kept `error404`, `is_404()` true and a "Page not found" title over its 200 response

### Changed
- Requires Laravel 13.34: `illuminate/*` `^13.34` (was `^13.32`). Measured on `laravel/framework` v13.34.0: the full suite, Pint, PHPStan and Rector pass unchanged
- The `WordPressBodyClass` middleware is replaced by a `RouteMatched` listener, `ApplyApplicationRouteContext`, which runs on every route: a route WordPress answers (`Route::wp()` and the template-hierarchy fallback, both flagged `isWordPressRoute()`) keeps WordPress's classes and verdict untouched; any other route has `is_404()` cleared and its URI segments added as body classes (`dashboard tab-settings`). A middleware could not do this — Laravel routes are not given the WordPress middleware stack
- On the front end and in the admin, a Vite script is enqueued as a WordPress script module (`wp_enqueue_script_module`), so WordPress places it after its import map, as it does its own modules: in the head of a block theme (the footer with `loadInFooter()`), always in the footer of a classic theme. What a module cannot take — `dependencies()`, `localize()`, `inline()` — goes on a classic companion script, `{handle}-data`, which runs before the module. The editor, login screen and Customizer are unchanged

## [v13.32.0-beta.9](https://github.com/Pollora/framework/compare/v13.32.0-beta.8...v13.32.0-beta.9) - 2026-09-28

### Added
- `<InnerBlocks />` in a block's `render.blade.php`: the block's inner blocks are edited in place in the editor, inside the rendered template, and printed in place of the tag on the page, in a `div` carrying the tag's `class` (`pollora-inner-blocks` by default). The tag takes Gutenberg's inner blocks options — `allowedBlocks`, `template`, `templateLock`, `orientation`… — as attributes, JSON for arrays and objects. Modelled on ACF's `<InnerBlocks />`. A `render.php` template gets it too
- The block editor runtime `window.pollora.blocks` (script handle `pollora-block-editor`, a dependency of the editor script of every block with a `render` template): `bladeEdit(metadata)` previews the template through the core block-renderer route and makes its `<InnerBlocks />` editable; `save` stores the inner blocks. Shipped inline, as nothing under `vendor/` has a public URL
- `$isPreview` in a block template: true while it renders for the editor's preview
- `develop` is aliased to `13.x-dev` (`extra.branch-alias`). Without it, `dev-develop` satisfied no version constraint: a project on `dev-develop` could not install a package requiring `pollora/framework` `^13.0` — `pollora/nectar` 1.1 does — without an inline alias of its own

### Fixed
- `pollora:make:block --inner-blocks` made a dynamic block whose inner blocks were neither editable in its preview, saved in the post, nor printed by its template. It now writes `<InnerBlocks />` in `render.blade.php`
- `TemplateMarker`'s documentation no longer says every response goes through `template_include`: responses from `Route::wp()` and Laravel routes bypass it and carry no marker, as the hierarchy browser tests assert
- "Validate Changelog" no longer fails the pull request of every release. It required a non-empty `[Unreleased]` on any pull request to `main`, which a release from `develop` or `release/*` has emptied into the version's section by construction; it now checks hotfixes only

### Changed
- `pollora:make:block` generates dynamic blocks on the runtime: `edit.jsx` is `window.pollora.blocks.bladeEdit(metadata)` instead of `ServerSideRender`, `save` is `window.pollora.blocks.save` instead of `() => null`, and `@wordpress/server-side-render` is no longer added to `package.json`. Blocks made before keep working
- The framework no longer declares the wpackagist repository, from which it required nothing. Composer still fetched its metadata on every install, so a wpackagist network error failed the build — measured: the nightly of 2026-09-27 failed "Code Quality" on `curl error 56` from wpackagist.org
- The installed package no longer carries the test suite, the CI workflows and the tooling configs: `.gitattributes` leaves them out of the archive Composer installs. The browser tests stay reachable by cloning the repository, which is how theme CI fetches them

### Removed
- `get`, a grep output committed by mistake

## [v13.32.0-beta.8](https://github.com/Pollora/framework/compare/v13.32.0-beta.7...v13.32.0-beta.8) - 2026-09-25

No change to the framework's code: this beta ships the browser test suite that now guards it, 73 tests per browser.

### Added
- Browser tests of the template hierarchy. Two fixture themes: one has a template for every case, the other `index.blade.php` alone. Each URL is read in the framework's template marker, in the template's own output and in the HTTP status: `front-page`, `home`, `page-{slug}`, `page-{id}`, a custom page template, `page`, `single`, `single-{type}`, `archive-{type}`, `archive`, `taxonomy-{tax}-{term}`, `taxonomy-{tax}`, `category-{slug}`, `tag`, `author-{nicename}`, `date`, `search`, and `404` with a 404 status; a Blade view over a PHP template of the same name; `Route::wp()` and Laravel routes over the hierarchy. With `index` alone every case falls back to it, and an unknown URL still answers 404. Replayed: without the 404 view, or with the marker disabled, the suite fails
- Browser tests of the framework's features, through a fixture plugin that declares each by attribute and checks it by its effect: `#[Filter]` and `#[Action]`, a `#[PostType]` (REST type, archive, admin menu), `#[WpRestRoute]` (a public route; an `IsAdmin` one that refuses a visitor and answers an administrator), `#[Ajax]` for visitors and logged-in users, a script enqueued through the `Asset` facade, every script and stylesheet of the home page loading with nothing over plain `http://`, `get_theme_file_uri()` giving the active theme's built entry a URL that answers, no server path in the page a visitor gets, the theme's menu locations and login screen, and `__()` sending a text domain to WordPress's catalogues and replacements to Laravel. Replayed: with the v13.32.0-beta.6 theme URI fix undone, or with WordPress's side of `__()` disabled, the suite fails
- The browser tests run in Firefox and WebKit as well as Chromium every night, and on a manual run of the workflow (`E2E_BROWSERS`). Pull requests keep Chromium alone. The schedule runs from `main`, so it starts with this release

## [v13.32.0-beta.7](https://github.com/Pollora/framework/compare/v13.32.0-beta.6...v13.32.0-beta.7) - 2026-09-24

### Fixed
- `pollora:make:block` refuses a theme or plugin that cannot build a block, and says why. A plugin made without assets has neither `package.json` nor `vite.config.js`: the block was written anyway, could not be built, and the `npm install` the command advised walked up to the site's own `package.json` and installed there. It now stops before writing anything and names the missing files
- `pollora:make:plugin --asset` includes the asset files. The option takes a value, so the bare flag read as null, which the defaults applied without a terminal turned into `false`: `--asset` alone left the assets out. `--asset=false` still leaves them out, and the other options keep their defaults
- A block title holding a quote (`--title="Owner's Hero"`) no longer breaks the JavaScript `pollora:make:block` writes. `render.blade.php` escaped it; `edit.jsx` and `save.jsx` printed it raw inside a single-quoted string, so the block failed to build
- A block's editor script depends on every WordPress script its code imports. `BlockRegistrar` gave each editor script a fixed list — `wp-blocks`, `wp-element`, `wp-block-editor`, `wp-i18n` — while `@roots/vite-plugin` turns every `@wordpress/*` import into a global and records the matching handles in `editor.deps.json`. A block importing `@wordpress/components` or `@wordpress/server-side-render` worked only when something else happened to load that script. The handles in the build's `editor.deps.json` are now added to the defaults; in dev mode, which has no build, the defaults stand
- Blocks shipped by themes, plugins and modules exist in the block editor, on the page and in the REST API. They were registered by a `BlocksServiceProvider` of the module's own, and over HTTP no shape of that provider works: WordPress is loaded, and `init` has fired, before theme and plugin providers boot, so the provider `pollora:make:block` wrote — hooking `init` from `boot()` — was never called, and a REST request is answered before those providers boot at all. Blocks existed in WP-CLI only, which is where they had been checked. Measured on a fresh install: theme-default's `hero` and `call-to-action` were missing from the editor and from `/wp/v2/block-types`. The framework now registers every module's `resources/views/blocks` (and the former `resources/blocks`) itself on `init`, from a hook set while it boots — before WordPress loads — and creates the asset container of a Laravel module that ships blocks. `pollora:make:block` no longer writes a provider. A `BlocksServiceProvider` kept from an earlier release is harmless: a block WordPress already holds is skipped. Covered by browser tests that insert each block in the editor, reload it, and find it on the published page
- Themes and plugins keep working on a site whose autoloader was dumped with `--classmap-authoritative`. Their namespaces (`Theme\…`, `Plugin\…`) were added at runtime to Composer's root loader, and an authoritative loader answers from its classmap alone: it never looked at them, so every front-end page answered 404 (`Class "Theme\Apiary\Walkers\MenuPrimary" not found`) while `wp-login.php` still worked. Module namespaces now live in a class loader of their own, registered after Composer's, and shared by the theme and plugin autoloaders under the `ModuleAutoloader::CLASS_LOADER` container key. It has no vendor directory, so it stays out of `ClassLoader::getRegisteredLoaders()` and cannot move `Application::inferBasePath()`. Measured on a live site in both modes: pages, the PHPUnit and HTTP suites, and the theme sweep all pass. The root loader is no longer bound to `Composer\Autoload\ClassLoader` in the container as a side effect
- `php artisan test`, and anything else that asks Laravel for its base path, no longer resolves it to a plugin's directory. `ModuleAutoloader::register()` registered the root Composer loader again although it was already active, and Composer answers that by moving it to the end of `ClassLoader::getRegisteredLoaders()` — behind the loader of any plugin shipping its own `vendor/`, such as Query Monitor. `Application::inferBasePath()` reads the first entry of that list, so on such a site 38 of 40 of its PHPUnit tests failed opening `plugins/query-monitor/bootstrap/app.php`. Composer's `InstalledVersions::getRootPackage()` read the same list and reported the plugin as the root package, over HTTP, in artisan and in WP-CLI. Namespaces added with `addPsr4()` take effect on an active loader, so the loader is now only registered when it is not already. The bug dates back to June 2025 and shipped in v13.4.4
- `patches/mockery-php84-nullable.patch` is back on `main`, byte for byte as v13.4.4 shipped it. The v13.4.x line declares that patch by the URL `refs/heads/main/patches/mockery-php84-nullable.patch`, and a released `composer.json` cannot change; removing the file from `main` on 2026-09-17 made the URL answer 404, and composer-patches v1 skips a patch it cannot fetch with only a warning — so every v13.4.x install since went without it. Nothing on the 13.32 line references the file: its patch URLs are pinned to commits
- The patches this package asks its consumers to apply are pinned to the commit that produced them, instead of being served from `refs/heads/main`. A released `composer.json` cannot be changed, so a branch URL moves under every version already published: removing `mockery-php84-nullable.patch` from `main` on 2026-09-17 turned it into a 404 for every v13.4.x install, which composer-patches v1 skips with only a warning. With composer-patches v2 a moved patch is worse — its checksum no longer matches `patches.lock.json` and the install fails. A **Patches** CI job now proves each URL pins a commit in the branch's history whose file matches the working tree. Versions already released keep the URLs they shipped with
- Generators write a theme's, plugin's or module's classes where its autoloader reads them. The autoloaders map a namespace onto `app/` when it exists and onto `src/` otherwise — one directory, never both — while every `--plugin`, `--theme` and `--module` generator wrote into `app/` unconditionally. On a target keeping its classes in `src/`, that was worse than one misplaced file: creating `app/` flipped the autoloader and discovery over to it, and every class already in `src/` stopped being loaded. They now resolve the directory with the autoloaders' own precedence, and a target with neither still gets `app/`
- The `BlocksServiceProvider` the scaffolder writes registers its blocks on `init`, which is when WordPress accepts block registrations at all. It called `registerDirectory()` straight from `boot()`, and providers boot before WordPress has defined `register_block_type()` — `BlockRegistrar` answers that by returning immediately, with no error and no notice, so the blocks simply never existed. `theme-default` hit this, shipped v1.4.0 with it, and fixed its own copy by hand; the stub that writes every other provider kept the broken shape, so each new theme and plugin was born with the bug
- `pollora:make:block` writes the `BlocksServiceProvider` when the target has none. A blocks directory that is not empty was taken as proof that the infrastructure was in place, and it usually is — but blocks registered by something else live there too, and none of them needs the provider that registers Vite-built blocks. In a target like `theme-apiary`, whose only shipped block is an ACF one, every block ever scaffolded was written to disk, built by Vite, and registered by nobody: nothing failed, nothing reached the log, and the block simply never appeared in the editor — permanently, since the directory only gets less empty. Measured on a live site, then pinned end to end in the theme's CI. Only the provider is created; the npm dependencies and the initial Vite patch still belong to a genuinely first block
- `composer install` and `composer update` no longer fail on a Pollora site that has no terminal. `pollora:env:setup` runs from composer's `post-autoload-dump` hook, so it fires inside container builds, deployments and CI; when the database was not reachable it reached for Laravel Prompts, which throws where there is nothing to prompt, and composer exited 1 reporting a prompting problem rather than a database one. Nothing in that command is a gate — `pollora:install` is what refuses to continue without a database — so with no terminal it now names what is wrong, names the command to run once the database is up, and lets composer finish

### Changed
- The block editor shows what the page shows for a block made by `pollora:make:block`. A dynamic block's `edit.jsx` renders `render.blade.php` through `ServerSideRender` for the block's current attributes, and a static block's mirrors the markup `save.jsx` writes; both used to show a placeholder ("… – Block Editor") the page never displayed. A block with `--inner-blocks` keeps the `InnerBlocks` editor, which a server render cannot provide. `@wordpress/server-side-render` joins the npm dependencies added with a first block. Checked in a browser: the preview holds the rendered text, and the old stub fails the same test
- `cweagans/composer-patches` moves from `^1.7` to `^2.0`. It is the plugin that applies the WordPress l10n patch — renaming WordPress's `__()` to `__wp()` so Laravel's helper can have the name — on every Pollora site. Measured before merging: on a fresh install, v2 resolves the framework's patch as a dependency patch and applies it, and the skeleton's check that WordPress core carries it passes. Two things change for a project. v2 writes a `patches.lock.json` recording each patch's sha256, and on a machine without the patch cached it downloads the patch again and fails with `HashMismatchException` when the file no longer matches — so a patch served from a moving URL can break fresh installs of a project that locked an earlier version. And the skeleton's `enable-patching` option is no longer read: v1.7.3 checked it and defaulted to off, v2 resolves dependency patches unconditionally
- The commit-hook tooling is declared where it belongs. `@commitlint/cli`, `@commitlint/config-conventional`, `husky`, `lint-staged` and `prettier` sat under `dependencies` rather than `devDependencies`, so every advisory in their tree was reported against this repository at **runtime** scope — ten high-severity alerts describing packages no Pollora site has ever loaded. Nothing installs differently: `npm ci` installs devDependencies by default, and the commit hook was checked after the move
- Every open npm advisory clears: `fast-uri` moves to 3.1.8 and `js-yaml` to 4.3.2, past the 3.1.6 and 4.3.2 that patch them. `npm audit` goes from 2 high-severity vulnerabilities to **0**
- The contribution guide documents the pull request title convention. CI validates the title of every pull request against the conventional commit format, and rejected one said only that the check had failed — a rule enforced on a first contribution and published nowhere. The allowed types are listed, along with the fact that **Validate Changelog** only runs on release pull requests into `main` and never concerns a contribution to `develop`

## [v13.32.0-beta.6](https://github.com/Pollora/framework/compare/v13.32.0-beta.5...v13.32.0-beta.6) - 2026-09-22

### Fixed
- `get_theme_file_uri()` answers the URL the build gave a theme file, instead of an empty string. It returned `''` for every path there is — measured on a live site, on the front end as much as on wp-login.php. WordPress hands the `theme_file_uri` filter both the URL it built and the file it was asked for; the file was thrown away and rebuilt by subtracting `get_stylesheet_directory_uri()` from the URL, then handed to the asset resolver, which prefixes the container's own root a second time. `resources/assets/app.js` was looked up as `resources/assets/resources/assets/app.js`, never found, and the failure was logged and swallowed — one line in `laravel.log` per call. Both spellings now resolve: the path from the theme root a caller would write, and the path relative to the container root the manifest is keyed on. A theme's own directory is not web-served on a Pollora project — measured, `/themes/…` and `/content/themes/…` both 404 while `/build/theme/…` serves — so the build is the only address a theme file has. Anything the build does not know about is handed back untouched rather than emptied
- The server's filesystem path no longer reaches the public HTML. `get_theme_root_uri()` can only turn a theme root into a URL when it sits under `WP_CONTENT_DIR`; a Pollora project registers its themes at the project root, and for a root it cannot map WordPress returns the path verbatim — so `get_stylesheet_directory_uri()` answered `/var/www/html/themes/apiary`, and WordPress's speculative-loading rules printed it into the `<head>` of every front-end page. Measured: one occurrence per page before, zero after. Only an answer that is not a URL is replaced, so a project keeping its themes under content is untouched

## [v13.32.0-beta.5](https://github.com/Pollora/framework/compare/v13.32.0-beta.4...v13.32.0-beta.5) - 2026-09-22

### Added
- The login screen wears the theme's design, from the theme's own theme.json. WordPress loads the theme on `wp-login.php` but emits none of its design there — measured: zero occurrences of `wp--preset--color` in the HTML of a login screen — so every site logs in through the same grey form whatever it looks like elsewhere. A theme that ships a `config/login.php` now gets its colours, radii and typography printed on `login_head`, its own logo above the form, and its home page behind that logo instead of wordpress.org. Nothing is duplicated: the design stays in theme.json, and restyling a theme restyles its login screen. Sign-in, lost password, reset, register and the confirm-admin-email prompt are all covered, being one screen as far as `login_head` is concerned. Strictly opt-in — a theme with no `config/login.php` gets WordPress's screen, byte for byte, so upgrading the framework never changes the page people sign in through. See [Theming → Login screen](documentation/theming.md#login-screen)
- `pollora/login/palette`, `pollora/login/logo`, `pollora/login/styles` and `pollora/login/credit` filters, for a module or a plugin to take over any part of the login screen without touching the theme
- Discovery says so when one location takes more than 250ms to scan, naming the location, the time and how many structures it found. The cost above was absorbed in complete silence for as long as it existed — no log line, no notice, nothing that measured it. Debug mode only: with the cache on, the cost is paid once

### Changed
- A theme's `config/login.php` is loaded on `init`, like `menus.php`, `sidebars.php` and `templates.php`, so `__()` works in it. WordPress fires `init` through `wp-load.php` before `wp-login.php` fires `login_init`, so the config is in place well before anything reads it

### Fixed
- Attribute discovery no longer walks a plugin's `node_modules`. Themes and modules have always been scanned at `app/`, falling back to `src/` — the two directories the autoloader maps `Plugin\{Name}\` onto — while plugins were scanned at their root, which is where `node_modules/` lands as soon as a plugin has a Vite build. Symfony's Finder enumerates every file before filtering by extension, so the walk costs everything and the extension check costs nothing: measured on a demo plugin with a block build, 69,741 files walked on every request to reach the three PHP files the plugin owns — 1,691 ms against 1 ms for the same directory without `node_modules`. It also discovered five WordPress core classes shipped inside `@wordpress/style-engine` and handed them to the discovery pipeline, which is its own kind of wrong. With `APP_DEBUG` on, discovery keeps no cache, so a site paid this on every request: the home page of a site with one such plugin went from 3.0s to 0.78s, and from 691MB of peak memory to 37MB under Blackfire. A plugin shipping neither `app/` nor `src/` is still scanned at its root, so one keeping its classes at the top level is unaffected

## [v13.32.0-beta.4](https://github.com/Pollora/framework/compare/v13.32.0-beta.3...v13.32.0-beta.4) - 2026-09-22

### Added
- Every page says which template answered it, as an HTML comment on `wp_head`, whenever `WP_DEBUG` is on. WordPress offers no way to see which template rendered a request short of reading the code and guessing, and a Blade hierarchy on top makes the guess harder — several files could plausibly have answered, and which one did is the whole question when a page comes back wrong. Themes had started marking their own views by hand, one at a time, and drifting: theme-apiary marks most of its templates and not its front page. This is derived from the template the request actually resolved to, so it cannot be forgotten, and it reaches every theme without one of its own. A comment changes no markup and no styling; nothing at all is emitted in production, and the path is relative to the project so it never says where the site lives on disk

### Fixed
- A failed starter download says what happened instead of raising a TypeError. `make:theme` and `make:plugin` fetch their template from GitHub and, when that fails, fall back to copying one bundled with the framework — except none is bundled: neither `src/Theme/stubs/` nor `src/Plugin/stubs/` exists. `getTemplatePath()` declared `string` and returned `realpath()`'s `false`, so a transient network failure surfaced as `getTemplatePath(): Return value must be of type string, false returned`, naming a method the user has never heard of and saying nothing about the download. Measured on CI the first time GitHub did not serve an archive. Both commands now fail with a sentence that names the cause
- A REST controller declaring `WP_REST_Request $request` receives it. Handler arguments were built from the route parameters alone, so that type hint had `get_param('request')` looked up — no route declares a parameter by that name — and the method was invoked with `null`, fatalling on a TypeError before a line of it ran. Every endpoint whose handler asked for the request answered 500. A parameter type-hinted `WP_REST_Request` now gets the request; everything else still comes from the route, and builtin types are left alone since they name route values
- WordPress's own entry points answer their real status again. `wp-login.php`, `wp-links-opml.php` and the rest are run directly by PHP, with Pollora loaded along the way through `wp-config.php`; it resolved the URL as a content request anyway, and `/cms/wp-login.php` matches the attachment rewrite rule `[^/]+/([^/]+)/?$`. No such attachment exists, so WordPress sent a 404 header — and then rendered a perfectly good login form underneath it. The query now runs only when Laravel's front controller is the script being executed, which covers any entry point WordPress or a project adds later without naming it. `pollora_loaded` still fires either way
- `/cms/` no longer answers with the source of a Blade template. The WordPress installation root is served by WordPress's own `index.php`, whose `template-loader.php` `include`s whatever the template hierarchy hands it — and Pollora puts Blade sources in that hierarchy, since it renders them through Laravel. PHP printed one verbatim, directives and all. A front-end request that reaches that loader has bypassed Laravel and was looking for the site, so it is redirected to the home URL
- `make:theme` and `make:plugin` download the highest version of a starter, not whichever tag GitHub listed first. That order follows what was pushed most recently, so a fix tagged on an older line — 1.2.1 published after 1.4.0 — would have been handed to everyone scaffolding, a downgrade with nothing to notice it by. Tags are now compared as versions, pre-releases lose to any stable version so tagging a beta does not push it onto people who asked for nothing in particular, and a tag that is not a version at all is left out of the comparison rather than winning it. A repository whose tags follow some other scheme keeps its previous behaviour. The request also asks for 100 tags instead of the default 30, which could leave the highest version on an unread second page

## [v13.32.0-beta.3](https://github.com/Pollora/framework/compare/v13.32.0-beta.2...v13.32.0-beta.3) - 2026-09-18

### Fixed
- The block editor now shows the theme's own styles, so a block looks in the back office much like it does on the front. Both default themes declare `editor-styles` support, but that support only tells WordPress how to treat the styles it is handed — it loads none, and nothing named any: theme assets are registered with `toFrontend()`, leaving the editor with theme.json's variables and none of the rules built from them. The theme's built stylesheets are read from its Vite manifest and passed to `add_editor_style()`, which is what reaches inside the editor iframe; enqueueing on `enqueue_block_editor_assets` lands in the admin page around it instead. Any theme declaring the support gets this, with no change of its own
- Multisite is usable again. `Bootstrap::rewriteNetworkUrl()` is hooked to the `network_site_url` filter, which WordPress applies with a `$scheme` of `null` whenever no explicit scheme is requested — the common case — while the method declared a non-nullable `string $scheme`. Every request fatalled as soon as `MULTISITE` was enabled, the admin included. `$path` and `$scheme` now carry defaults matching the filter's own signature; single-site installs never reach this path ([#296](https://github.com/Pollora/framework/pull/296))
- `pollora:install` no longer leaves a site whose articles answer 404. It set the permalink structure and flushed, but the rule set WordPress can build mid-install is incomplete — taxonomies and post types are not all registered at that point — so flushing stored exactly that, and every single-post URL 404'd until something flushed again later. The option is dropped instead, letting WordPress rebuild it on the first request. This is the same reasoning `completeWebInstall()` already applied to the WordPress web installer; that hook is registered only outside the console, so the command-line install never went through it. Measured on a fresh install: 404 on an article before, 200 after
- The missing-theme guidance page now reaches the case it was written for. It was wired only onto the exception handler, catching the `View [home] not found` that `view()` used to throw; since the skeleton stopped declaring WordPress routes the template hierarchy decides, nothing calls `view()`, nothing throws, and a site with no theme answered a bare 404 instead — the crash the page exists to replace, wearing a different status code. The request is now taken over on `template_redirect`, which WordPress fires before any template is chosen and which `runWp()` reaches before Laravel routes, alongside the existing handling for robots, favicons, feeds and trackbacks. The exception path stays for anything still routing through `view()`, and its registration no longer sits behind a guard that could skip the hook. The admin, AJAX and REST keep their normal responses: the admin is where the user goes to fix this

## [v13.32.0-beta.2](https://github.com/Pollora/framework/compare/v13.32.0-beta...v13.32.0-beta.2) - 2026-09-17

### Added
- [pollora.dev](https://pollora.dev) as the project website and documentation: `homepage` and `support.docs` in `composer.json` (shown on Packagist), `homepage` in `package.json`, the README, and a Documentation link in the Pollora admin dashboard header
- Gutenberg blocks render with Blade: a `block.json` `"render": "file:./render.blade.php"` renders through the view factory with `$attributes`, `$content` and `$block`, Blade components included. `pollora:make:block` now creates dynamic Blade blocks by default — their markup is not stored in `post_content`, so changing it never invalidates existing content — and `--static` creates a block with `save.jsx`
- `BlockRegistrar::registerDirectory()` and `registerBlock()` accept an optional `basePath`, the Vite project root the asset entry points are resolved from; it defaults to the closest directory holding a `vite.config` file, or else the one containing `resources/`

### Changed
- Blocks live in `resources/views/blocks/{slug}` instead of `resources/blocks/{slug}`, next to the Blade views, for `pollora:make:block`, its `BlocksServiceProvider` stub and the Vite entries it generates. See [Migrating from `resources/blocks`](documentation/blocks.md#migrating-from-resourcesblocks)
- `pollora:make:block` limits Vite full reloads under `resources/views` to Blade files: laravel-vite-plugin's `refreshPaths` and a `resources/views/**` glob would reload the page on every block JSX change instead of hot-replacing it
- **BREAKING** for custom `BlockRegistrarInterface` implementations: both methods gained the optional `?string $basePath = null` parameter
- Relicensed under MIT, like the other Pollora packages: `composer.json` and the README declared `GPL-2.0-or-later`, and the only license files were the 0BSD/WTFPL texts inherited from the original WordPress integration by Jordan Doyle, now credited in the README
- Development against WordPress 7.1 stubs (`php-stubs/wordpress-stubs` `^7.1`); `patches/wordpress-stubs.patch` regenerated for them and reduced to the `__()` → `__wp()` rename. Its `wp_mail()` hunk no longer matched the stubs (WordPress added an `$embeds` parameter) and renamed a function nothing overrides
- `mockery/mockery` `^1.6.11` in development

### Deprecated
- Blocks in `resources/blocks` are still registered, with a notice in the log, until Pollora v15. A theme or plugin blocks directory scans both locations, and a block present in both is taken from `resources/views/blocks`
- `pollora:make:block --dynamic`, now the default

### Fixed
- A block `render` file outside the block directory is no longer included: WordPress built its own render callback from `block.json` whenever Pollora's check rejected the path
- Blocks built with `vite build` get their view script and stylesheets again: the Vite entries generated by `pollora:make:block` only listed each block's `index` script, so `viewScript`, `style` and `editorStyle` were missing from the production manifest. Running the command again in a configured theme or plugin rewrites the entries
- `pollora:make:block` adds `wordpressPlugin()` to the Vite plugins on first use: it imported the plugin, then skipped adding it because the name was already in the file
- The Artisan commands renamed to the Laravel colon convention in v13.32.0-beta answer to their previous names again. The rename left no alias, so a project whose `composer.json` still ran `pollora:env-setup` in `post-autoload-dump` failed `composer install` right after upgrading. Kept as aliases: `pollora:env-setup`, `pollora:make-theme`, `pollora:delete-theme`, `pollora:make-plugin`, `pollora:make-block`, `pollora:make-model`, `pollora:make-action`, `pollora:make-filter`, `pollora:make-posttype`, `pollora:make-taxonomy`, `pollora:make-wp-cli`
- `pollora:install` pointed to a non-existent `wp:env-setup` command when the database connection failed
- Asset containers no longer share one Vite configuration. Each `ViteManager` reconfigured Laravel's `Vite` singleton in place, so the last container set up — typically the theme — imposed its hot file on every other one: with the theme on `npm run dev` and a plugin built for production, the plugin's assets resolved as built but were enqueued as hot, and the block editor crashed with `forceFullUrl(): Argument #1 ($path) must be of type string, array given`. The `getAssetUrls` macro likewise read the build directory of the last manager registered instead of its own, and the Vite client tag was rendered from the unconfigured singleton
- `pollora:install` completes without interaction (`--no-interaction`, CI, piped stdin). It called `pollora:make:theme` without a name, which failed with `Not enough arguments (missing: "name")` after WordPress was installed; it now generates the `default` theme from `pollora/theme-default` — the theme WordPress activates on install — or the one named by the new `--theme` option
- `pollora:install` runs its migrations with `--force` and fails when they fail. In production, `migrate` asks for confirmation and cancels when it cannot prompt, yet the install reported `Migration completed successfully`: a non-interactive production install left the sessions and cache tables missing and every page answered 500
- Commands using `PromptsForMissingOption` (`pollora:make:theme`, `pollora:make:plugin`) apply their prompt defaults when they cannot prompt, instead of leaving the options empty: a theme generated without interaction had a `style.css` with no author, URI, description or version

### Removed
- `patches/mockery-php84-nullable.patch` — Mockery fixed the PHP 8.4 implicit nullable deprecations upstream, so the patch no longer applied and printed `Could not apply patch!` on every `composer install`, including in projects built on the skeleton. `patches/wordpress-core.patch` stays: it is what lets `pollora/helper-overrider` declare `__()`

## [v13.32.0-beta](https://github.com/Pollora/framework/compare/v13.4.3...v13.32.0-beta) - 2026-09-17

Pollora now follows Laravel's version numbers: this release requires Laravel 13.32.

### Added
- Translation diagnostics in `pollora:status` and the admin dashboard — reports whether the `__()` override is the one actually installed, alongside the WordPress and Laravel locales. `laravel/framework` declares `__()` behind the same `function_exists()` guard as [`pollora/helper-overrider`](https://github.com/Pollora/helper-overrider) and Composer emits `autoload.files` in dependency order, so whichever loads first wins; when Laravel wins nothing errors, WordPress catalogues simply stop resolving and every core, theme and plugin string silently renders untranslated. Detection compares the file declaring `__()` against the one declaring `pollora_translation_resolver()` — they ship in the same `helpers.php`, so matching paths prove the package won the race whatever the install layout
- WordPress Abilities API support through the new [`pollora/abilities`](https://github.com/Pollora/abilities) package (requires WordPress 6.9)
  - `Ability` facade for fluent declaration: `Ability::define('acme/get-posts')->description(…)->category(…)->can(…)->using(…)`
  - `#[Ability]` attribute on classes implementing `AbilityHandler`, discovered automatically
  - `Ability::category()` for the categories abilities file under, declared for you when an ability names one nobody registered
  - Behaviour annotations (`reads`/`creates`/`updates`/`deletes`) published to AI clients as `readOnlyHint`, `destructiveHint` and `idempotentHint`
  - Typed `SchemaBuilder` for input and output JSON Schema, and a defensive `Input` reader
  - Permission checks receive the same input as the body, allowing per-object capability checks; they default to refusing
- `#[SkipDiscovery]` attribute to exclude classes from the discovery engine
  - Classes annotated with `#[SkipDiscovery]` are completely invisible to all discoveries — no reflection loaded, no attributes scanned
  - `except` parameter for selective exclusion: `#[SkipDiscovery(except: [HookDiscovery::class])]` skips all discoveries except the listed ones
- Publishable `config/discovery.php` with `skip_classes` and `skip_paths` arrays for config-level exclusions (third-party packages, vendor classes)
- `DiscoveryRegistrar` — automatically registers Discovery classes from the service container, eliminating manual `addDiscovery()` calls in ServiceProviders
- `pollora_register()` helper with `ModuleType` enum for simplified theme/plugin registration
  - Themes: `pollora_register(ModuleType::Theme)` — 3 lines in `functions.php`, auto-detects theme name and path
  - Plugins: `pollora_register(ModuleType::Plugin, 'my-plugin', __DIR__)` — replaces manual `PluginRegistrar` wiring
- `#[Ajax]` attribute for declarative AJAX action registration with security-by-default
- Discovery system performance benchmark suite (`tests/Benchmark/`) with realistic attribute complexity and multi-location DDD scenarios
- Public method caching in `ReflectionCache::getPublicMethods()` — avoids redundant `getMethods(IS_PUBLIC)` reflection calls

### Changed
- **BREAKING**: requires Laravel 13.32 (`illuminate/*` `^13.32`). The framework version now tracks the Laravel release it targets, hence the jump from v13.4.3
- **BREAKING**: `Pollora\Services\Translater` now requires its `$domain` argument. The old `'wordpress'` default existed only to pair with the `wordpress.` key prefix that [`pollora/helper-overrider`](https://github.com/Pollora/helper-overrider) 1.2.0 removed — it prefixed every lookup as `__('wordpress.'.$value)` and relied on the resolver stripping it before the gettext call, so with 1.2.0 installed it silently returned values untranslated. Nothing in the framework used it (`Sidebar` and `Menus` both pass `'sidebars'`/`'menus'` explicitly); pass `__($value, 'default')` if you want WordPress's core catalogue. Two latent bugs went with it: the prefix was stripped with an unanchored `str_replace()`, so a value such as `'Go to menus.example'` came back as `'Go to example'`, and `translateItem()` was typed `string` under `declare(strict_types=1)`, so a wildcard `translate(['*'])` over a config array holding an int or bool raised a `TypeError`
- **BREAKING**: Ajax module extracted to `pollora/ajax` package
- **BREAKING**: Option module extracted to `pollora/option` package
- **BREAKING**: Hook domain and adapters extracted to `pollora/hook` package
- Domain layer paths restored for hexagonal architecture consistency
- Public API types exposed for Theme and Option modules
- All manual `addDiscovery()` calls removed from ServiceProviders — replaced by `DiscoveryRegistrar` auto-registration
- Empty `boot()` methods removed from `LaravelPluginModule` and `LaravelThemeModule` (Rector `RemoveParentDelegatingClassMethodRector`)
- Artisan command signatures renamed to Laravel colon convention (e.g. `pollora:make:theme`)
- `DiscoveryItems::all()` optimized — replaced spread-in-loop with `array_merge`
- Redundant reflection pre-loading removed from `DiscoveryEngine`

### Fixed
- `WordPressHeaders` middleware now respects the `DONOTCACHEPAGE` constant set by WooCommerce and compatible cache plugins, preventing public cache headers on cart, checkout, and account pages
- **`__()` no longer fatals on a translation with replacements whose key is absent from the current locale.** `__('Shipping :brand', ['brand' => 'Test'])` raised `TypeError: Cannot access offset of type array in isset or empty` whenever `Lang::has()` answered no: the guard normalised only the empty array to the `default` text domain, so a non-empty replacement array travelled into WordPress's `translate()` as the domain and reached `isset($l10n[$domain])`. It hit every `__($key, [...])` call whose key was not in the locale's catalogue — typically a site whose sources and language are both English, where no `en_US.json` exists at all, taking down every string with a placeholder. Requires [`pollora/helper-overrider`](https://github.com/Pollora/helper-overrider) 1.2, which routes on the caller's intent — a string second argument is a WordPress text domain, a non-empty array is a Laravel call — instead of on whether Laravel happens to hold the key. The same release fixes an unguarded `Lang::has()` that raised `A facade root has not been set.` wherever `__()` runs before or without an application, a `wordpress.` prefix strip that rewrote the substring anywhere it appeared (`__('Go to wordpress.org')` returned `Go to org`), Laravel group keys returning an array to callers typed against WordPress's `string`, and a missing base-language locale fallback that kept a `fr_FR` site from ever reading `lang/fr.json`
- **The `Loop` and `Query` facade aliases no longer crash a page that uses them.** Both were still declared in `extra.laravel.aliases` after their facade classes had been deleted — `Loop` since `9a50cac` (2026-04-21), `Query` since `9c0cb42` (2024-08-05). Laravel registers an alias without checking its target and only calls `class_alias()` the first time the short name is used, so the package installed and booted cleanly and then threw `Class "Pollora\Support\Facades\Loop" not found` on whichever page happened to call it. Present in every v13.4.x release. See the migration note below for what replaces `Loop`.
- `PluginManagerTest` isolation — real `Container` with dynamic `WP_PLUGIN_DIR` replaces fragile `ContainerInterface` mock
- WooCommerce hooks test updated for `ComingSoonHandler` dependency
- PHPStan dead catches widened, redundant `@return $this` docblocks removed
- `OptionService` namespace aligned with extracted package
- GitHub releases are created again on tag push — the Deploy workflow lacked `contents: write`; suffixed tags (`-beta`, `-rc.1`) are now published as pre-releases

### Removed
- The `Loop` and `Query` entries in `extra.laravel.aliases`, whose facade classes no longer exist

### Migrating from `Loop`

`Loop::` was removed in `9a50cac` as a breaking change, but the alias stayed
behind and the removal was never written down — so a project only found out when
a page 500'd. This is that note, late.

In Blade, the replacement is [Sage Directives](https://github.com/Log1x/sage-directives)
(`log1x/sage-directives`, registered by `PolloraServiceProvider`): `@title`,
`@content`, `@excerpt`, `@permalink`, `@published`, `@posts` and the rest.

In PHP, `Pollora\View\Loop` was only ever a proxy over WordPress functions. The
full mapping, read off the deleted source rather than reconstructed:

| Removed | Replacement |
|---|---|
| `Loop::id()` | `get_the_ID()` |
| `Loop::title($post)` | `get_the_title($post)` |
| `Loop::author()` | `get_the_author()` |
| `Loop::authorMeta($field, $userId)` | `get_the_author_meta($field, $userId)` |
| `Loop::content($moreText, $stripTeaser)` | `apply_filters('the_content', get_the_content($moreText, $stripTeaser))`, then `str_replace(']]>', ']]&gt;', …)` |
| `Loop::excerpt($post)` | `apply_filters('the_excerpt', get_the_excerpt($post))` |
| `Loop::thumbnail($size, $attr, $post)` | `get_the_post_thumbnail($post, $size, $attr)` |
| `Loop::thumbnailUrl($size, $icon)` | `wp_get_attachment_image_src(get_post_thumbnail_id(), $size, $icon)[0] ?? null` |
| `Loop::link($post, $leavename)` | `get_permalink($post, $leavename)` |
| `Loop::category($id)` | `get_the_category($id)` |
| `Loop::tags($id)` | `get_the_tags($id) ?: []` |
| `Loop::terms($taxonomy, $post)` | `get_the_terms($post, $taxonomy) ?: []` |
| `Loop::date($format, $post)` | `get_the_date($format, $post)` |
| `Loop::postClass($class, $postId)` | `'class="'.implode(' ', get_post_class($class, $postId)).'"'` |
| `Loop::nextPage($label, $maxPage)` | `get_next_posts_link($label, $maxPage)` |
| `Loop::previousPage($label)` | `get_previous_posts_link($label)` |
| `Loop::paginate($args)` | `paginate_links($args)` |

Four of these are not straight renames, and a blind substitution breaks them:

- `thumbnail()` and `terms()` **reorder their arguments** — the post moves from
  last to first — and both defaulted the post to the one in the loop.
- `postClass()` returned a ready-made `class="…"` attribute string, where
  `get_post_class()` returns an array.
- `content()` and `excerpt()` applied `the_content` / `the_excerpt` themselves;
  dropping the filter silently strips whatever other plugins add there.
- `tags()` and `terms()` normalised `false` to an empty array.

`Query::` has no replacement to document — the facade was already gone before
v13, and the alias outlived it by two years.
- Unfinished Admin Pages module
- Manual `addDiscovery()` boot logic in HookServiceProvider, PostTypeServiceProvider, TaxonomyServiceProvider, WpRestAttributeServiceProvider, SchedulerDiscoveryServiceProvider
- `RegisterScheduleDiscoveryUseCase` (superseded by `DiscoveryRegistrar`)

## [v13.4.3](https://github.com/Pollora/framework/compare/v13.4.2...v13.4.3) - 2026-08-31

### Fixed
- Theme Gutenberg patterns are registered again ([#295](https://github.com/Pollora/framework/issues/295)) — `PatternService` resolved the pattern directory from `WP_Theme::get_theme_root()`, which bypasses the `theme_root` filter and pointed at `WP_CONTENT_DIR/themes` instead of the configured `theme.path`; the directory is now derived from `ThemeMetadata`
- Patterns are discovered across the full theme ancestry (ancestors first, so the active theme can override an inherited slug) instead of a single parent level

### Removed
- `Pollora\BlockPattern\Infrastructure\Registrars\PatternRegistrar` — dead duplicate of `PatternService` carrying the same theme-root resolution bug

## [v13.4.2](https://github.com/Pollora/framework/compare/v13.4.1...v13.4.2) - 2026-06-29

### Fixed
- Force `$_SERVER['HTTPS']` when `APP_URL` uses HTTPS scheme

## [v13.4.1](https://github.com/Pollora/framework/compare/v13.4.0...v13.4.1) - 2026-06-29

### Fixed
- Use `config('app.url')` for `WP_HOME`/`WP_SITEURL` instead of `url()` helper

## [v13.4.0](https://github.com/Pollora/framework/compare/v13.3.0...v13.4.0) - 2026-04-22

### Added
- `WordPressRouteInterface` in `Route\Domain\Contracts` — pure domain contract for WordPress routing capabilities (`isWordPressRoute`, `setCondition`, `hasCondition`, etc.), decoupling the Domain layer from `Illuminate\Routing`
- Trailing slash removal at URL source via `user_trailingslashit` filter
  - All WordPress-generated URLs (posts, pages, terms, archives, feeds, pagination) are now consistent with no trailing slash
  - Previously only canonical redirects were handled, leaving in-page links with trailing slashes
  - Refactored `Permalink` module to DDD architecture (Domain contracts, services, Infrastructure providers)
  - `RewriteServiceProvider` renamed to `PermalinkServiceProvider` with DI for hook services
- Dynamic `theme.json` resolution via `wp_theme_json_data_theme` WordPress filter (`ThemeJsonResolver`)
  - Reads the Vite-built `theme.json` from `public/build/theme/{slug}/assets/theme.json` at runtime
  - Injects Tailwind-enriched settings (colors, fonts, border-radius) into WordPress without file copy
  - In-memory caching avoids repeated filesystem reads
  - Eliminates the `copy-theme-json` Vite plugin hack — source and built `theme.json` are no longer mixed
- Routing refactoring with dedicated `WordPressRoutingService` for cleaner separation of concerns
  - Simplified `ExtendedRouter` with extracted WordPress-specific routing logic
  - Configurable `cache-control` max-age via `wordpress.headers.cache_max_age`
  - Fixed route parameters shadowing WordPress globals in Blade loaders
- Gutenberg block registration system with Vite integration (`BlockRegistrar`, `BlockServiceProvider`)
  - Scans `resources/blocks/` directories and pre-registers script/style handles via ViteManager
  - Creates `{parent}.blocks` asset container (no basePath) for direct manifest resolution
  - Adds `type="module"` and `crossorigin` attributes for Vite-compiled scripts
  - Works identically for themes (`theme`), plugins (`plugin.{slug}`), and modules (`module.{slug}`)
- `pollora:make-block` Artisan command for scaffolding Gutenberg blocks
  - Generates block.json, index.jsx, edit.jsx, save.jsx, CSS, and view.js
  - Supports `--dynamic` (render.php), `--inner-blocks`, `--no-view-script` options
  - First-run bootstrap: creates `BlocksServiceProvider`, patches `vite.config.js`, adds npm dependencies
  - Publishable stubs via `--tag=pollora-block-stubs`
- JSX/TSX/TS support in `AssetEnqueuer::determineFileType()` (mapped to `js` type)
- [Blocks documentation](documentation/blocks.md) covering the full workflow
- Admin dashboard page under **Tools > Pollora** with Pollora branding and inline SVG logo
  - Framework version status (current vs latest, dev branch detection)
  - Environment info (PHP, Laravel, WordPress versions)
  - WordPress config (WP_DEBUG, multisite, permalink structure)
  - Discovered post types and taxonomies with labels, slugs, and class names
  - Discovered hooks count (actions and filters)
  - Discovered REST API routes, WP-CLI commands, and scheduled tasks
  - Auto-discovered service providers list
  - Laravel modules status (enabled/disabled via nwidart/laravel-modules)
  - Discovery cache state and performance stats (cache hits/misses, classes processed)
  - Active theme info (name, version, template)
  - Notification badge on menu item when a framework update is available (Site Health pattern)
- `php artisan pollora:status` CLI command with the same information
  - `--json` flag for machine-readable output (AI agents, CI pipelines)
- Update notifications for new Pollora versions ([#162](https://github.com/Pollora/framework/issues/162))
  - Dismissable admin notice when a newer version is available
  - Site Health debug information section (installed version, latest version, update status)
  - Site Health status test reporting whether Pollora is up to date
  - Version data fetched from Packagist API v2, cached via WordPress transients (12h)
- Brain Monkey (`brain/monkey`) for structured WordPress function mocking in tests
- Type coverage check in CI (`pest --type-coverage --min=98`)
- Testbench integration tests for `DiscoveryServiceProvider`, `HookServiceProvider`, and `VersionCheckServiceProvider`
- Text domain `pollora` for all framework UI strings (AdminNotice, SiteHealthCheck, auto-generated labels)
- `#[Labels]` sub-attribute now accepts named parameters for partial label overrides with extractible `__()` calls
- `load_textdomain('pollora')` in `PolloraServiceProvider::boot()` with user override via `wp-content/languages/pollora/`
- Generated `pollora.pot` translation template with all framework strings
- Translations: French (fr_FR), Spanish (es_ES), German (de_DE), Portuguese Brazil (pt_BR), Italian (it_IT), Dutch (nl_NL), Japanese (ja)
- DDD Application layer (UseCases) for Route, Modules, and Schedule modules
  - **Route**: `RegisterWordPressTypesUseCase` and `BindWordPressParametersUseCase` extracted from `WordPressRoutingService`
  - **Modules**: `DiscoverModulesUseCase` and `ApplyModulesUseCase` extracted from `ModuleServiceProvider` boot logic
  - **Schedule**: `RegisterSchedulerFiltersUseCase` and `RegisterScheduleDiscoveryUseCase` extracted from `SchedulerServiceProvider`
  - All three service providers restructured with `registerDomainContracts()` / `registerUseCases()` / `registerApplicationServices()` pattern (following View module architecture)
  - 31 new unit tests covering all use cases
- `setArg()` / `getArg()` methods on `PostTypeAttributeInterface` and `TaxonomyAttributeInterface` for type-safe attribute argument access
- `ModuleDiscoveryInterface` extracted from `ModuleDiscoveryOrchestratorInterface` for specialized discovery services
- Missing methods added to domain interfaces: `ModuleRepositoryInterface::resetCache()`, `ThemeService::hasTheme()/getActiveTheme()`, `DiscoveryItemsInterface::__serialize()`, `DiscoveryEngineInterface::clearCache()/clearLocations()/runDiscovery()`
- `$priority` parameter added to `PostTypeFactoryInterface::make()` and `TaxonomyFactoryInterface::make()` (matching existing implementations)
- `WordPressConditionManagerInterface` now extends `ConditionResolverInterface`

### Added
- `Support\Domain\StringHelper` — framework-agnostic string utilities (`studly`, `kebab`, `snake`, `headline`, `singular`, `plural`) replacing `Illuminate\Support\Str` in the Domain layer
- `Modules\Infrastructure\Services\ModuleScaffolderService` — shared service for file scaffolding, eliminating ~300 lines of duplication between `MakePluginCommand` and `MakeThemeCommand`
- `Discovery\Infrastructure\Services\DiscoveryCacheManager` — extracted Spatie cache orchestration from `DiscoveryEngine` (665 → 560 lines)
- Unit tests for `Filesystem`, `Mailer` (headers, attachments, from parsing), `WordPressGuard` (attempt, once, login), `PageServiceProvider`, `SchedulerServiceProvider`, `BlockServiceProvider`, `PluginServiceProvider`, `DiscoveryEngine`, `PluginManager`, `StringHelper` (+92 unit tests)
- Feature tests for `AssetEnqueuer` (fluent builder, type detection, context hooks, localize, Vite skip) (+23 feature tests)
- Backward-compatible class alias for `Pollora\Theme\Domain\Models\LaravelThemeModule` (moved to Infrastructure)
- Type hints on closure parameters in 17 ServiceProviders (type coverage 98.1% → 98.7%)

### Fixed
- Flaky `VersionCheckServiceProviderTest` — narrowed mock assertions to specific hook names instead of blanket `shouldNotReceive('add')`
- Risky `AssetEnqueuerTest` — replaced manual `__destruct` invocation with full chain integration test
- `RecursiveMenuIterator` invalid `@extends` PHPDoc tag removed
- `WordPressTaxonomyRegistry::getAll()` return type annotation corrected to `array<int|string, WP_Taxonomy>`
- `WordPressThemeParser` — replaced `app()` service locator with constructor-injected `Container`
- PHP 8.2+ deprecation warning for dynamic property creation on `Spatie\StructureDiscoverer\Data\DiscoveredClass` in `DiscoveryEngine` — replaced dynamic `$structure->location` assignment with an associative array pairing structures with their discovery locations
- `WordPressHeaders` middleware no longer overwrites response headers set by application code or plugins
  - Content-Type is preserved (was incorrectly removed, breaking PDF/JSON/binary responses)
  - Public cache directives are only applied to cacheable HTML responses (skip JSON, PDF, binary, streamed, redirects)
  - Explicit cache directives (`no-store`, `max-age`, `s-maxage`) from plugins or controllers are respected
  - `Expires` header removed when applying public cache (prevents conflict with WordPress's `Expires: 1984` on WP routes)
  - Per-condition cache TTL via `wordpress.cache.ttl` config (e.g. `is_front_page: 600`, `is_single: 7200`)
  - Optional CDN/reverse proxy `s-maxage` directive via `wordpress.cache.shared_max_age` config
- WordPress `shutdown` hook output now reaches the browser
  - Plugins relying on `shutdown` (Query Monitor toolbar, WP Rocket cache processing) were broken because Laravel's `Response::send()` calls `fastcgi_finish_request()` before PHP shutdown
  - `WordPressShutdown` middleware now fires `do_action('shutdown')` within a controlled output buffer before the response is returned, injecting captured output (e.g. QM toolbar) before `</body>` in HTML responses
  - Prevents double execution by clearing shutdown callbacks after firing; `wp_cache_close()` remains unaffected
  - Exception-safe buffer management following Laravel's `PhpEngine` pattern
- Typo `isOrchastraTest` → `isOrchestraTest` in `SchedulerServiceProvider`
- `ThemeRegistrar` container type restored to `ContainerInterface` (was incorrectly narrowed, causing TypeError at boot)
- `WpCli\WordpressCommand` accessing non-existent `$attribute->name` and `$attribute->description` on `WpCli` attribute
- `PluginDeleted` redundant readonly property redeclaration removed
- Dead catches widened from `ReflectionException` to `Throwable` in PostTypeDiscovery/TaxonomyDiscovery
- `WordPressDatabase::$dbh` PHPDoc type aligned with parent `wpdb`
- `LaunchPadInstallCommand` exception imports fixed
- `Ajax` and `Mail` facade `@method` PHPDoc annotations fixed
- `BlockRegistrar` crash in WP-CLI context (`wp_register_script()` called before WordPress script API loaded)

### Changed
- **DDD Domain purity**: `Route` moved from `Route\Domain\Models` to `Route\Infrastructure\Models` — extends `Illuminate\Routing\Route`, now implements `WordPressRouteInterface`. Consumers type-hint the interface (Domain) or concrete class (Infrastructure) depending on layer. Middlewares use `instanceof WordPressRouteInterface` for condition checks
- **DDD Domain purity**: `LaravelPluginModule` and `LaravelThemeModule` moved from `Domain/Models/` to `Infrastructure/Models/` — they use `config()`, `env()`, `add_action()`, `AliasLoader` directly, which are infrastructure concerns
- **DDD Domain purity**: `SystemInfoCollector` refactored — `Application::VERSION` replaced with injected `$laravelVersion`, `Illuminate\Contracts\Container\Container` replaced with `Psr\Container\ContainerInterface`
- **DDD Domain purity**: `Illuminate\Support\Str` replaced with `Support\Domain\StringHelper` in `AbstractModule`, `AbstractTaxonomy`, `SystemInfoCollector` — only `AbstractTaxonomy` retains `Str` for `singular`/`plural` (Doctrine Inflector, now also in StringHelper)
- **DDD Domain purity**: `add_action()` direct calls in `LaravelPluginModule`/`LaravelThemeModule` replaced with framework `Action` service via container
- `MakePluginCommand` reduced from 782 → 447 lines, `MakeThemeCommand` from 568 → 307 lines (shared `ModuleScaffolderService`)
- `DiscoveryEngine` reduced from 665 → 560 lines (extracted `DiscoveryCacheManager`)
- `ThemeInitializer::register()` cleaned up — anonymous closure replaced with method reference, unused `overrideThemeDirectory()` removed
- PHPStan baseline reduced from 186 to 36 entries (−81%), fixing ~150 real type errors
- Rector auto-fixes applied: arrow function return types and newline-after-statement across 34 files
- All 74 PostType/Taxonomy attribute classes refactored from direct `$attributeArgs` property access to `setArg()`/`getArg()` method calls
- Exception classes `ModuleException`, `PluginException`, `DiscoveryNotFoundException`, `InvalidDiscoveryException` made `final`
- `FrameworkModuleDiscovery` and `LaravelModuleDiscovery` now implement `ModuleDiscoveryInterface` instead of the full `ModuleDiscoveryOrchestratorInterface`
- All 65 `error_log()` calls replaced with PSR-3 `LoggerInterface` across 27 files
- Renamed `src/Taxonomy/config/post-types.php` to `taxonomies.php` (fixes inconsistent naming)
- Added comprehensive PHPDoc to `WordPressShutdown` and `WordPressHeaders` middlewares

### Removed
- Legacy `ModuleBootstrap` and `ModuleManifest` classes (empty shells with no dependents)
- Defensive `method_exists()` checks and redundant `bound()` guards in `ModuleServiceProvider`
- **BREAKING**: `Pollora\Route\Domain\Models\Route` moved to `Pollora\Route\Infrastructure\Models\Route` — update imports in any code referencing the old namespace
- **BREAKING**: `@theme` Blade directive removed — conflicted with Tailwind CSS v4 `@theme` at-rule, had zero usage. Use `app('theme.service')->hasTheme($name)` if needed
- Config-based post type and taxonomy registration (`config/post-types.php`, `config/taxonomies.php`) — use `#[PostType]` / `#[Taxonomy]` attributes instead
- Replaced `'textdomain'` placeholder with `sprintf(__('Edit %s', 'pollora'), $singular)` pattern for extractible i18n
- Replaced manual WordPress mock system with Brain Monkey (`tests/Unit/helpers.php`: 1302 → 416 lines)
- Tests now use `Brain\Monkey\Functions\when()` / `stubs()` instead of `WP::$wpFunctions` + global function stubs
- Migrated all 24 PHPUnit-style test files to Pest closure format (~1000 lines removed)
- Enabled Rector on `tests/` directory (previously excluded)
- Excluded `helpers.php` from Rector to prevent mock logic corruption

## [v13.3.0](https://github.com/Pollora/framework/compare/v13.2.0...v13.3.0) - 2026-04-22

### Added
- SECURITY.md security policy with GitHub Security Advisories reporting
- Larastan (PHPStan for Laravel) and Orchestra Testbench for improved static analysis and testing
- PHPUnit XML configuration (`phpunit.xml.dist`)
- Real integration tests for ThemeRegistrar (replacing skipped tests)
- Consolidated CI workflow (`ci.yml`) with tests, code-quality, coverage-upload, and changelog validation jobs
- Composer cache in CI workflows for faster builds
- `composer audit` in code-quality CI job
- Security scan workflow (`security.yml`) with weekly schedule
- Deploy workflow now extracts changelog body for GitHub releases

### Changed
- Replaced all `dev-main` dependencies with stable version constraints (`pollora/helper-overrider ^1.0`, `pollora/entity ^1.2`, `pollora/query ^1.0`, `spatie/php-structure-discoverer ^2.4`, `laravel/prompts ^0.3.17`, `wp-cli/wp-cli ^2.12`)
- Removed `minimum-stability: dev` (no longer needed)
- Configured `driftingly/rector-laravel` with Laravel-specific rule sets (UP_TO_LARAVEL_130, code quality, collections, type declarations)
- Applied Rector Laravel refactoring: `app()` → `resolve()`, collection filter/reject improvements
- Replaced deprecated `strictBooleans` Rector set with `codingStyle`

### Fixed
- Patched Mockery 1.x for PHP 8.4 implicit nullable parameter deprecations
- Fixed npm vulnerabilities (picomatch, ajv, yaml)
- Fixed Pint code style issues

## [v13.2.0](https://github.com/Pollora/framework/compare/v13.1.0...v13.2.0) - 2026-04-22

### Added
- `pollora:make-theme` now removes `bin/` directory from generated themes (dev-only files)
- CHANGELOG.md and versioning guidelines in CLAUDE.md and CONTRIBUTING.md
- Documentation reference (online links) in CLAUDE.md

### Fixed
- Rewrite rules now flush correctly after permalink setup during installation
- `ThemeMetadata::getThemeNamespace()` now returns `Theme\{Name}` instead of just `{Name}`, consistent with autoloader conventions

### Changed
- Upgraded Illuminate dependencies to `^13.5`
- Upgraded laravel/pint to `^1.29.1`

### Removed
- **BREAKING**: `Loop` facade and `Pollora\View\Loop` class — use [Sage Directives](https://log1x.github.io/sage-directives-docs/) (`@title`, `@content`, `@excerpt`, `@permalink`, `@published`) instead

## [v13.1.0](https://github.com/Pollora/framework/compare/v13.0.0...v13.1.0) - 2026-04-20

### Added
- CLI options for `pollora:install` command (`--title`, `--description`, `--admin-user`, `--admin-email`, `--admin-password`, `--locale`, `--public`) for non-interactive installation
- Updated documentation submodule with CLI options reference

### Changed
- `InstallationConfig::fromPrompts()` now accepts optional parameters to bypass interactive prompts
- Renamed `wp:env-setup` → `pollora:env-setup` and `wp:install` → `pollora:install` in documentation

## [v13.0.0](https://github.com/Pollora/framework/compare/v12.0.0...v13.0.0) - 2026-04-20

### Changed
- **BREAKING**: Target Laravel 13 exclusively (`illuminate/* ^13.0`)
- Upgraded all Illuminate dependencies to `^13.0`

## [v12.0.0](https://github.com/Pollora/framework/releases/tag/v12.0.0)

Previous stable release targeting Laravel 12.