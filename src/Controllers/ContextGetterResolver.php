<?php

namespace PressGang\Controllers;

use PressGang\Attributes\Context;

/**
 * Works out which methods a controller class publishes with #[Context].
 *
 * Why: keeps reflection and its per-class cache out of AbstractController,
 * which only merges this map with `$context_getters` and calls the getters.
 * Boundaries: reads class metadata only — never instantiates or calls a controller.
 *
 * @see \PressGang\Attributes\Context
 */
final class ContextGetterResolver {

	/**
	 * Discovered maps, one per controller class per process.
	 *
	 * @var array<class-string, array<string, string>>
	 */
	private static array $cache = [];

	/**
	 * Maps context keys to the methods marked #[Context] on a controller class.
	 *
	 * @param class-string $class
	 *
	 * @return array<string, string>
	 * @throws \LogicException When a marked method is private or has required parameters.
	 */
	public static function for_class( string $class ): array {
		return self::$cache[ $class ] ??= self::discover( $class );
	}

	/**
	 * @param class-string $class
	 *
	 * @return array<string, string>
	 * @throws \LogicException When a marked method is private or has required parameters.
	 */
	private static function discover( string $class ): array {

		$getters = [];

		foreach ( ( new \ReflectionClass( $class ) )->getMethods() as $method ) {
			$attribute = self::find_attribute( $method );

			if ( null === $attribute ) {
				continue;
			}

			$name = $method->getName();

			if ( $method->isPrivate() || $method->getNumberOfRequiredParameters() > 0 ) {
				throw new \LogicException( sprintf( 'PressGang: %s::%s() is marked #[Context] so it must be public or protected and take no required parameters.', $class, $name ) );
			}

			$key = $attribute->key ?? ( str_starts_with( $name, 'get_' ) ? substr( $name, 4 ) : $name );

			$getters[ $key ] = $name;
		}

		return $getters;
	}

	/**
	 * Finds #[Context] on a method or on the parent method it overrides.
	 *
	 * PHP does not inherit attributes through overrides; without this walk an
	 * overriding child would silently drop the context key.
	 *
	 * @param \ReflectionMethod $method
	 *
	 * @return Context|null
	 */
	private static function find_attribute( \ReflectionMethod $method ): ?Context {

		while ( true ) {
			$attributes = $method->getAttributes( Context::class );

			if ( [] !== $attributes ) {
				return $attributes[0]->newInstance();
			}

			$parent = $method->getDeclaringClass()->getParentClass();

			if ( false === $parent || ! $parent->hasMethod( $method->getName() ) ) {
				return null;
			}

			$method = $parent->getMethod( $method->getName() );
		}
	}
}
