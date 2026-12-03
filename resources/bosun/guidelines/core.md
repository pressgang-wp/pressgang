## PressGang 2 (parent theme framework)

<!-- Shipped by pressgang-wp; overrides bosun's built-in baseline. -->

This theme is a PressGang 2 child theme: Composer-autoloaded PSR-4 (`src/`),
Timber 2 + Twig rendering, and config-driven bootstrapping.

- Config files in `config/` return arrays only — registration, never logic.
  Each maps to a `PressGang\Configuration\{Studly}` class by filename.
- Controllers are template-scoped view models in `src/Controllers/`:
  side-effect free, no request globals, no writes, no direct rendering.
- Name single-post/page controllers in the singular (`ConferenceController`)
  and collection/archive controllers in the plural (`ConferencesController`).
  Do not add `Single` to the name or derive it blindly from a legacy template
  filename. A collection landing page uses a plural name even with PageController.
  Taxonomies use their subject; special views keep names such as SearchController.
  On renames, preserve template IDs and update explicit routing and hook consumers.
- Declare a controller's template contract on the getters themselves: mark
  `get_news()` with `#[Context]` (`PressGang\Attributes\Context`) and it is
  published as `news`; `#[Context( 'featured' )]` sets the key. The attribute
  goes on its own line after the doc block, on a public or protected getter
  with no required parameters. The array manifest,
  `protected array $context_getters = [ 'news', 'events' ];`, remains supported
  and wins on a key clash — leave existing manifests alone. Never auto-publish
  getters.
- Data that reaches Twig should be Timber objects. By default, convert raw
  ACF relationship/post-object values with
  `PressGang\ACF\TimberMapper::to_timber_posts( $value )`. A theme may opt
  into Timber's ACF value transformation with `'transform_acf_values' => true`
  in `config/timber.php` after auditing its consumers (docs/ACF-VALUES.md);
  never register the `timber/meta/transform_value` filter by hand.
- Twig is presentation only: no queries, no request globals, no business
  logic. Escape in Twig, sanitise in PHP — never `esc_*` in Twig.
- **Timber ships Twig autoescape off**, so `{{ value }}` prints raw HTML and
  every value a template prints needs escaping by hand: `|e` in text,
  `|e('html_attr')` in attributes, `|e('wp_kses_post')` where the value is
  meant to carry markup. Do not read the rule above as "Twig escapes for
  you". Turning autoescape on globally is not a drop-in fix either — the
  templates that emit markup on purpose would start escaping it.
- Twig functions, filters and tests go in a class listed in
  `config/twig-extensions.php`. For new ones, mark a public method with Twig's
  own `#[AsTwigFunction( 'name' )]`, `#[AsTwigFilter]` or `#[AsTwigTest]`
  (`Twig\Attribute\*`) on a plain class with a no-argument constructor.
  Implement `TwigExtensionManagerInterface` only for globals and for callables
  that are not methods of the class; one class may do both.
- Snippets are self-contained hook-based behaviours registered in
  `config/snippets.php`, not view partials. In a new snippet, declare each hook
  on the public method it calls — `#[Action( 'init' )]`,
  `#[Filter( 'query_vars', priority: 20 )]` (`PressGang\Attributes\*`); the
  accepted-argument count comes from the method's parameters. Keep
  `add_action()` / `add_filter()` in the constructor for hook names built at
  runtime, and never register one method both ways. Library snippets carry their
  sub-namespace (`'Theme\DisableEmojis'`, not `'DisableEmojis'`), and a name
  that resolves to nothing is skipped **silently** — check `wp capstan
  snippets` / `wp capstan doctor` after editing the config.

### Models: derived values belong on the post class

A value built from a post's own data (a person's full name, a formatted date
range, a computed status) belongs on a Timber model in `src/Models/`, not in a
snippet, a Twig filter or a controller getter repeated per template.

- Extend `Timber\Post` (or `Timber\Term`) and mark the method `#[Property]`
  (`PressGang\Attributes\Property`): `#[Property] protected function
  get_full_name(): string`. No trait is needed. On a parent theme without
  `src/Attributes/Property.php`, or in a model that already does so,
  `use PressGang\Traits\HandlesDynamicGetters` instead; it exposes every
  `get_{field}()` method by convention. Twig then reads it as
  a property, `{{ person.full_name|e }}`, and `person.meta('full_name')` returns
  it too. A getter shadows a meta key of the same name for every outside caller;
  inside the getter itself, `$this->meta('full_name')` returns the stored value,
  so a getter can wrap its own field with a fallback.
- Mark a getter `#[Memoize]` (`PressGang\Attributes\Memoize`) when it runs a
  query or builds something costly: it is then computed once per instance for
  property and `meta()` reads. It must take no parameters, and a direct
  `get_x()` call still bypasses the cache.
- Map the class in `config/timber-class-map.php`
  (`'post' => [ 'person' => Person::class ]`). This file replaces the parent's
  map rather than merging with it, so re-declare
  `'post' => \PressGang\Post::class` alongside your own entries.
- Controllers then return these models unchanged: Timber builds the mapped
  class for queries, `Timber::get_post()` and relationship values.

### Verify static PHP changes with Composer

When the theme provides `composer check`, run it before handoff. It is a
local-dev convenience alias for exactly `test:compat` plus `phpstan`; CI may
keep those as separate jobs for clearer failure attribution.

If `composer check` is missing, run the theme's documented test and static
analysis commands separately. Prefer fixing source, PHPDoc, project stubs, or
configuration shape over adding PHPStan ignores. Do not add baselines unless a
maintainer explicitly asks.

### Verify with Capstan, don't guess

When the `wp capstan` WP-CLI package is installed, PressGang's conventions
are inspectable — prefer these over inferring from source:

- `wp capstan resolve <url>` — which controller handles a URL, via which
  hierarchy candidate. Run it after adding a controller or changing
  routing config to confirm resolution.
- `wp capstan context <Controller>` — every key a controller publishes,
  whether via `#[Context]` or the manifest, and which getters are
  unpublished. `--add=<keys> --force` appends to the array manifest (it
  skips getters already marked `#[Context]`); for a new getter, marking it
  `#[Context]` in source is the shorter route. Never hand-expand a manifest
  you haven't read first.
- `wp capstan config dump [<key>]` — the merged config the theme actually
  boots with; `wp capstan snippets` — registered snippets and their args.
- `wp capstan doctor` — run after config or composer changes; it catches
  missing classes and shadowed page templates deterministically. It is
  runtime-only and must not be treated as a PHPStan replacement.

Scaffold rather than hand-write boilerplate — each previews first and
writes with `--force`: `wp capstan make controller <Name> --type=posts|post|page`,
`wp capstan make cpt <slug>`, `wp capstan make block <slug>`.

Do not invent route/controller/context/config validation. Use `wp capstan
resolve`, `wp capstan context`, `wp capstan config dump`, and Shakedown's
`wp capstan matrix --resolve` oracle. A future `wp capstan check` would only
orchestrate the theme's existing `composer check` plus `doctor`; it should not
be built until real child-theme adoption exists.


### Controller template mappings

Use a parent controller when a view needs no additional context. In
`config/controllers.php`, map a hierarchy candidate to a class string or
`[ 'controller' => PageController::class, 'template' => 'page/research-subpage.twig' ]`
(with the appropriate imported or fully qualified controller class). The explicit
Twig path takes precedence over candidate discovery. Omitting `template`, or
setting it to null, retains candidate discovery and constructor defaults.
Candidate specificity and physical child PHP template precedence are unchanged.
Keep custom controllers for additional getters, traits or behaviour. Before
removing a class, check its class-derived rendering filters and action consumers;
reusing the parent changes those hook names. This does not accept arbitrary
constructor arguments.


### Quartermaster search input

Prefer standard search bindings over callbacks that sanitize or URL-decode input.
`Binder::relevanssi('project-search', allowEmpty: true, default: '')` deliberately
applies an empty search when the query variable is missing/null. Without an
explicit default, missing/null inputs remain skipped. Malformed non-scalar input
is skipped; explicit empty values do not use defaults. The builder owns text
sanitization. Never double-decode GET values: literal plus signs must survive.
Keep HTML escaping in Twig. See docs/QUARTERMASTER.md for full semantics.

## Lean controller context

Expose additional prepared data, not a duplicate of every model field. Read
presentation-only metadata with `post.meta('intro_title')` or `term.meta()` in
Twig, retaining the appropriate output escaping. Local Twig variables are useful
for repeated fields. Keep query construction, relationship normalization and
selection/enrichment rules in PHP.

A manifest entry or `#[Context]` getter is invoked once per application; it is
not a general getter cache. Add a cache only when another getter or execution path needs the same
result. Avoid one-use getter/resolver pairs. Before removing context keys, inspect
inherited block bodies, includes, macro arguments, dynamic access and PHP hooks.

For custom page listings, pass the displayed collection's `pagination()` to the
partial explicitly when this removes forwarding getters. Keep PostsController's
inherited pagination for ordinary archives. PostQuery caches pagination itself;
retain collection caches only for actual reuse, including headings/enrichment.
Metadata access on an existing model and pagination on an existing collection
are presentation operations; the prohibition on Twig queries concerns building
or executing independent queries, not these model APIs.

### Theme assets and editor canvas

Declare theme-wide scripts in `config/scripts.php` and styles in
`config/styles.php`. Use `ver` for a script version and `hook` for its enqueue
action. Declare block-specific assets in `block.json`.

Use `enqueue_block_editor_assets` for editor UI scripts. For editor CSS, check
the installed snippets package for `Theme\EditorStyles` and its `path` and
`block_editor_only` options before writing a custom snippet.

For a theme-wide script used by editor content, configure a dedicated enqueue
hook in `config/scripts.php`. Dispatch it from `enqueue_block_assets` in a
snippet guarded by `is_admin()` to keep it off the public frontend. WordPress
can still load the script both inside and outside the editor iframe. Verify it
works in the iframe, handles both contexts, and stays off public pages.
