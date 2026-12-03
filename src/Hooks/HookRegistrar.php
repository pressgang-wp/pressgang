<?php

namespace PressGang\Hooks;

use PressGang\Attributes\Filter;
use PressGang\Attributes\Hook;
use PressGang\Attributes\MethodAttributes;

/**
 * Registers an object's #[Action] and #[Filter] methods with WordPress.
 *
 * Why: lets a class declare its hooks on the methods themselves. Snippets are
 * registered automatically; any other class can call `register( $this )`.
 * Boundaries: only wires hooks — it never calls the methods, and it leaves
 * `add_action()` / `add_filter()` calls made elsewhere untouched.
 *
 * @see \PressGang\Attributes\Action
 * @see \PressGang\Attributes\Filter
 */
final class HookRegistrar {

	/**
	 * Adds every hook the object's class declares, bound to this instance.
	 *
	 * @param object $instance
	 *
	 * @throws \LogicException When a hooked method is not public.
	 */
	public static function register( object $instance ): void {

		foreach ( ( new \ReflectionObject( $instance ) )->getMethods() as $method ) {
			$hooks = MethodAttributes::all( $method, Hook::class );

			if ( [] === $hooks ) {
				continue;
			}

			if ( ! $method->isPublic() ) {
				throw new \LogicException( sprintf( 'PressGang: %s::%s() is hooked with #[Action] or #[Filter] so it must be public.', $instance::class, $method->getName() ) );
			}

			// An array, not a closure, so remove_action( $hook, [ $instance, 'method' ] )
			// still matches. The assert tells PHPStan what the public check above proved.
			$callback = [ $instance, $method->getName() ];
			assert( is_callable( $callback ) );

			foreach ( $hooks as $hook ) {
				$accepted_args = $hook->accepted_args ?? $method->getNumberOfParameters();

				if ( $hook instanceof Filter ) {
					\add_filter( $hook->hook, $callback, $hook->priority, $accepted_args );
				} else {
					\add_action( $hook->hook, $callback, $hook->priority, $accepted_args );
				}
			}
		}
	}
}
