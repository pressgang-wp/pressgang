=== PressGang Parent Theme ===
Contributors: benedict-w
Requires at least: WordPress 6.4
Tested up to: WordPress 6.4.3
Requires PHP: 8.3
Version: 2.1.1
License: MIT
License URI: https://opensource.org/licenses/MIT
Tags: responsive-layout, accessibility-ready, custom-background, custom-logo, custom-menu, featured-images, theme-options, threaded-comments, translation-ready
Text Domain: PressGang

== Description ==
PressGang is a modern WordPress parent theme framework built on Timber and Twig, with MVC-inspired controllers (view models), Laravel-inspired config-driven bootstrapping, and Composer/PSR-4 autoloading. It accelerates custom theme development while keeping code clean, explicit, and maintainable.

PressGang explicitly avoids being a page builder or abstraction-heavy framework. It delivers:

* A clean, opinionated foundation for custom themes
* Clear separation between PHP logic and Twig templates
* Modern development workflow built on Composer and namespaces
* Minimal "magic," prioritising clarity, performance, and developer control

Key features:

* Parent theme framework extended via child themes
* Timber/Twig integration for logic-presentation separation
* MVC-inspired organisation using controllers
* Composer-based dependency management with PSR-4 autoloading (`PressGang\` -> `src/`)
* Configuration-driven approach to reduce boilerplate

Explore more at https://github.com/pressgang-wp/pressgang.

== Installation ==
1. In your WordPress dashboard, go to Appearance > Themes and click the 'Add New' button.
2. Click 'Upload Theme' and Choose File, then select the theme's .zip file. Click 'Install Now'.
3. Click 'Activate' to use your new theme right away.

== Requirements ==
* PHP: 8.3+
* WordPress: 6.4+
* Timber: 2.0+
* Twig: 3.21+

== Changelog ==
= 2.1.1 =
* `#[Property]` on Timber model methods: exposes a method as a readable property (`{{ post.full_name }}`) with no trait or base class, and works with `#[Memoize]`
* New Models documentation page covering `#[Property]`, `#[Memoize]` and the `HandlesDynamicGetters` trait
* Documentation published with GitHub Pages, with guides readable on GitHub
* Clarified Bosun guidance for block editor assets

= 2.1.0 =
* PHP attributes: `#[Context]` and `#[ContextHelper]` on controller getters, `#[Memoize]` on model getters, `#[Action]` / `#[Filter]` hooks for snippets, and `#[VerifyNonce]` / `#[RequiresCapability]` guards on hooked actions
* Twig extension classes can use Twig's own `#[AsTwigFunction]`, `#[AsTwigFilter]` and `#[AsTwigTest]`
* `HandlesDynamicGetters`: a getter can read the field it is named after without recursing
* Opt-in template routing: controllers resolved from the template hierarchy without stub files, and file-less page templates
* Declarative controller context via `$context_getters`
* Service provider system, `ClassResolver`, native resource preloads and configurable Twig environment options
* Opt-in ACF value transformation through Timber
* PHPUnit suite, PHPStan level 8 and a `composer check` script
* Requires PHP 8.3 and Twig 3.21
* Renamed the `HandlesDynamicGetters` hook `default_parameter_resolution()` to `resolve_getter_arguments()`

= 2.0.0 =
* Major architectural refactor from legacy codebase
* PSR-4 autoloading with structured `src/` codebase
* Timber 2.0+ compatibility
* Composer-based dependency management
* Refactored Snippets architecture
* Configuration-driven bootstrapping via `config/`
* Controller-based template rendering

= 1.0.0 =
* Retrospective tag marking the legacy fork baseline

== Upgrade Notice ==
= 2.1.1 =
Adds the `#[Property]` attribute for models. No changes are needed to existing code; `HandlesDynamicGetters` keeps working.

= 2.1.0 =
Requires PHP 8.3 and Twig 3.21. Existing array manifests, Twig extension managers and constructor-registered hooks keep working; the attribute forms are additive.

= 2.0.0 =
Major version reflecting architectural changes. New projects should use v2.x; legacy implementations are unsupported.
