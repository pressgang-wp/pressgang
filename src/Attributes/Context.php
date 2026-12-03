<?php

namespace PressGang\Attributes;

/**
 * Marks a controller getter as template context: its return value is published
 * under the method name minus `get_`, or under an explicit key.
 *
 * Why: declares the template contract on the getter itself, so there is no
 * separate manifest entry to keep in sync.
 * Extend via: the `$context_getters` array remains supported and wins on a key clash.
 *
 * @see \PressGang\Controllers\AbstractController::apply_context_getters()
 */
#[\Attribute( \Attribute::TARGET_METHOD )]
final class Context {

	/**
	 * @param string|null $key Context key; defaults to the method name without `get_`.
	 */
	public function __construct( public readonly ?string $key = null ) {}
}
