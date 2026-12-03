# 🧩 Twig Extensions

Twig extensions let you add custom functions, filters, and globals to the Twig templating environment. They're the rigging of your PressGang ship — connecting the PHP engine room to the Twig deck where templates do their work.

## How They Work

Twig extensions are classes listed in `config/twig-extensions.php` and wired up by the `TimberServiceProvider`. A class can register its functions, filters and tests in two ways, and one class may use both:

* **Twig attributes** — mark a method with `#[AsTwigFunction]`, `#[AsTwigFilter]` or `#[AsTwigTest]`. Prefer this for new extensions: the class needs no interface, and it is only instantiated when a template first calls one of its methods.
* **The manager interface** — implement `TwigExtensionManagerInterface` and register against the Twig `Environment` yourself. Use this for globals (Twig has no attribute for them) and for callables that are not methods of the class, such as plain WordPress functions.

### Attributes

{% code title="src/TwigExtensions/SocialExtension.php" %}
```php
namespace MyTheme\TwigExtensions;

use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

class SocialExtension {

    #[AsTwigFunction( 'share_url' )]
    public function share_url( string $platform, string $url ): string {
        return match ( $platform ) {
            'twitter'  => 'https://twitter.com/intent/tweet?url=' . urlencode( $url ),
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . urlencode( $url ),
            default    => $url,
        };
    }

    #[AsTwigFilter( 'handle' )]
    public function handle( string $name ): string {
        return '@' . ltrim( $name, '@' );
    }
}
```
{% endcode %}

These are Twig's own attributes (Twig 3.21+, which PressGang requires), so every option Twig documents — `needsEnvironment`, `needsContext`, `isSafe` and the rest — is available as a named argument. The class must have a constructor that takes no arguments.

### The Interface

{% code title="src/TwigExtensions/TwigExtensionManagerInterface.php" %}
```php
namespace PressGang\TwigExtensions;

use Twig\Environment;

interface TwigExtensionManagerInterface {
    public function add_twig_functions(Environment $twig): void;
    public function add_twig_filters(Environment $twig): void;
    public function add_twig_globals(Environment $twig): void;
}
```
{% endcode %}

Each method receives the Twig `Environment` and can register any number of functions, filters, or globals.

### Convenience Traits

If your extension only needs to implement one or two of the three methods, PressGang provides no-op traits to keep your code clean:

* `HasNoFunctions` — provides an empty `add_twig_functions()`.
* `HasNoFilters` — provides an empty `add_twig_filters()`.
* `HasNoGlobals` — provides an empty `add_twig_globals()`.

## Built-in Extension Managers

### GeneralExtensionManager

Registers general-purpose functions and globals:

**Functions:**

* `get_search_query()` — returns the current search query string.
* `get_option(name)` — retrieves a WordPress option.
* `get_theme_mod(name)` — retrieves a theme modification value.

**Globals:**

* `THEMENAME` — the text domain constant, for use in translation calls.

{% code title="views/search-form.twig" %}
```twig
<form action="/">
    <input type="search" value="{{ get_search_query() }}">
</form>

<p>{{ __('Welcome aboard!', THEMENAME) }}</p>
```
{% endcode %}

### MetaDescriptionExtensionManager

**Functions:**

* `meta_description()` — generates an SEO-friendly meta description for the current page, via the `MetaDescriptionService`.

{% code title="views/layouts/base.twig" %}
```twig
<meta name="description" content="{{ meta_description() }}">
```
{% endcode %}

See [SEO](SEO.md) for details on the meta description fallback chain.

### SinglePostExtensionManager

Only active on single post pages. Requires the post to be mapped to `PressGang\Post` via the `timber-class-map` config.

**Functions:**

* `get_latest_posts(count)` — fetches the latest posts (excluding the current one).
* `get_related_posts(count)` — fetches posts related to the current one by shared taxonomy terms.

{% code title="views/partials/related-posts.twig" %}
```twig
{% for post in get_related_posts(3) %}
    <a href="{{ post.link }}">{{ post.title }}</a>
{% endfor %}
```
{% endcode %}

### WidgetExtensionManager

Registers a Twig function for rendering WordPress widgets in templates.

### WooCommerceExtensionManager

Registers WooCommerce-specific Twig functions when WooCommerce is active.

## Creating a Custom Extension Manager

For functions, filters and tests that are methods of your class, the [attribute form](#attributes) above is shorter. The steps below use the interface, which you need for globals and closures; registration in config and use in Twig are the same for both.

{% stepper %}
{% step %}
#### Create the class

{% code title="src/TwigExtensions/SocialExtensionManager.php" lineNumbers="true" %}
```php
namespace MyTheme\TwigExtensions;

use PressGang\TwigExtensions\HasNoFilters;
use PressGang\TwigExtensions\HasNoGlobals;
use PressGang\TwigExtensions\TwigExtensionManagerInterface;
use Twig\Environment;
use Twig\TwigFunction;

class SocialExtensionManager implements TwigExtensionManagerInterface {

    use HasNoFilters;
    use HasNoGlobals;

    public function add_twig_functions(Environment $twig): void {
        $twig->addFunction(new TwigFunction('share_url', function (string $platform, string $url): string {
            return match ($platform) {
                'twitter'  => "https://twitter.com/intent/tweet?url=" . urlencode($url),
                'facebook' => "https://www.facebook.com/sharer/sharer.php?u=" . urlencode($url),
                default    => $url,
            };
        }));
    }
}
```
{% endcode %}
{% endstep %}

{% step %}
#### Register in config

Add to your child theme's `config/twig-extensions.php`:

{% code title="config/twig-extensions.php" %}
```php
return [
    \PressGang\TwigExtensions\GeneralExtensionManager::class,
    \PressGang\TwigExtensions\MetaDescriptionExtensionManager::class,
    \PressGang\TwigExtensions\SinglePostExtensionManager::class,
    \PressGang\TwigExtensions\WidgetExtensionManager::class,
    \MyTheme\TwigExtensions\SocialExtensionManager::class,
];
```
{% endcode %}
{% endstep %}

{% step %}
#### Use in Twig

{% code title="views/partials/share-buttons.twig" %}
```twig
<a href="{{ share_url('twitter', post.link) }}">Share on Twitter</a>
```
{% endcode %}
{% endstep %}
{% endstepper %}

## Rules for Twig Functions

{% hint style="danger" %}
Twig is for presentation only. Keep your Twig functions pure and side-effect free!
{% endhint %}

* **No database queries** — if you need data, provide it via a controller or context manager.
* **No writes** — no `update_option()`, `wp_insert_post()`, or similar.
* **No remote requests** — no `wp_remote_get()` or API calls.
* **Deterministic** — same inputs should always produce the same outputs.
* **Pure** — no side effects, no mutation of global state.

{% hint style="info" %}
The one documented exception is `WooCommerceExtensionManager::timber_set_product()`, which sets `global $product` as required by WooCommerce's template system.
{% endhint %}
