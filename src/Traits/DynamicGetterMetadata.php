<?php

namespace PressGang\Traits;

use PressGang\Attributes\Memoize;
use PressGang\Attributes\MethodAttributes;

/**
 * Describes a model getter for HandlesDynamicGetters: its parameters and
 * whether it is marked #[Memoize].
 *
 * Why: keeps reflection and its per-class cache out of the trait, which only
 * dispatches reads and holds per-instance state.
 * Boundaries: reads class metadata only — never instantiates or calls a model.
 *
 * @see \PressGang\Attributes\Memoize
 */
final class DynamicGetterMetadata {

	/**
	 * Reflected getter details, per class and method, for the life of the process.
	 *
	 * @var array<class-string, array<string, array{parameters: \ReflectionParameter[], memoize: bool}>>
	 */
	private static array $cache = [];

	/**
	 * @param class-string $class
	 * @param string       $method The getter method name (e.g. 'get_news').
	 *
	 * @return array{parameters: \ReflectionParameter[], memoize: bool}
	 * @throws \LogicException When a #[Memoize] getter takes parameters.
	 */
	public static function for_method( string $class, string $method ): array {
		return self::$cache[ $class ][ $method ] ??= self::describe( $class, $method );
	}

	/**
	 * @param class-string $class
	 * @param string       $method
	 *
	 * @return array{parameters: \ReflectionParameter[], memoize: bool}
	 * @throws \LogicException When a #[Memoize] getter takes parameters.
	 */
	private static function describe( string $class, string $method ): array {
		$reflection = new \ReflectionMethod( $class, $method );
		$parameters = $reflection->getParameters();
		$memoize    = null !== MethodAttributes::find( $reflection, Memoize::class );

		if ( $memoize && [] !== $parameters ) {
			throw new \LogicException( sprintf( 'PressGang: %s::%s() is marked #[Memoize] so it must take no parameters.', $class, $method ) );
		}

		return [
			'parameters' => $parameters,
			'memoize'    => $memoize,
		];
	}
}
