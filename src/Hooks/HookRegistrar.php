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
 * An #[Action] method carrying #[VerifyNonce] or #[RequiresCapability] is
 * registered as a GuardedCallback, so the guards run on every invocation.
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
	 * @throws \LogicException When a hooked method is not public, or a guard
	 *                         attribute sits on a method that is not hooked with #[Action] alone.
	 */
	public static function register( object $instance ): void {

		foreach ( ( new \ReflectionObject( $instance ) )->getMethods() as $method ) {
			$hooks = MethodAttributes::all( $method, Hook::class );
			$guard = GuardedCallback::for_method( $instance, $method );

			// A guard that never runs is worse than no guard.
			if ( null !== $guard && ! self::is_action_only( $hooks ) ) {
				throw new \LogicException( sprintf( 'PressGang: %s::%s() carries #[VerifyNonce] or #[RequiresCapability], which are only enforced on methods hooked with #[Action] alone.', $instance::class, $method->getName() ) );
			}

			if ( [] === $hooks ) {
				continue;
			}

			if ( ! $method->isPublic() ) {
				throw new \LogicException( sprintf( 'PressGang: %s::%s() is hooked with #[Action] or #[Filter] so it must be public.', $instance::class, $method->getName() ) );
			}

			// Unguarded hooks stay an array, not a closure, so
			// remove_action( $hook, [ $instance, 'method' ] ) still matches. The
			// assert tells PHPStan what the public check above proved.
			$callback = $guard ?? [ $instance, $method->getName() ];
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

	/**
	 * Whether a method is hooked, and only as an action: the one place guards are enforced.
	 *
	 * @param list<Hook> $hooks
	 *
	 * @return bool
	 */
	private static function is_action_only( array $hooks ): bool {
		foreach ( $hooks as $hook ) {
			if ( $hook instanceof Filter ) {
				return false;
			}
		}

		return [] !== $hooks;
	}
}
