<?php

namespace PressGang\Attributes;

/**
 * Requires the current user to hold a capability before a hooked #[Action]
 * method runs.
 *
 * Why: makes the "state changes need a capability check" rule declarative.
 * Boundaries: enforced only when WordPress calls the method through its
 * #[Action] hook — a direct call is not guarded. Repeat the attribute to
 * require several capabilities; all must pass.
 *
 * @see \PressGang\Hooks\GuardedCallback
 */
#[\Attribute( \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE )]
final class RequiresCapability {

	/**
	 * @param string $capability Capability passed to current_user_can().
	 */
	public function __construct( public readonly string $capability ) {}
}
