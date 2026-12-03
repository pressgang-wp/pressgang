<?php

namespace PressGang\Attributes;

/**
 * Exposes a Timber model method as a readable property: `get_full_name()`
 * marked #[Property] answers `{{ post.full_name }}` and `meta( 'full_name' )`.
 *
 * Why: gives a model computed properties without the HandlesDynamicGetters
 * trait, and makes each exposed method explicit, as #[Context] does on
 * controllers.
 * Boundaries: the method must be public or protected and take no required
 * parameters. In PHP, `$post->full_name` follows Timber's own rules: an empty
 * result reads as `false`, and the first read is stored on the object.
 * Combine with #[Memoize] to compute once per instance for Twig reads too.
 *
 * @see \PressGang\Models\PropertyBridge
 */
#[\Attribute( \Attribute::TARGET_METHOD )]
final class Property {

	/**
	 * @param string|null $name Property name; defaults to the method name without `get_`.
	 */
	public function __construct( public readonly ?string $name = null ) {}
}
