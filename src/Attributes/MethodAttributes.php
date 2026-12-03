<?php

namespace PressGang\Attributes;

/**
 * Reads PressGang attributes from methods, following overrides.
 *
 * Why: PHP does not inherit attributes through method overrides, so a child
 * class that overrides a marked method would silently lose the behaviour.
 * Every PressGang method attribute is read through here so they all inherit
 * the same way.
 */
final class MethodAttributes {

	/**
	 * Finds an attribute on a method or on the parent method it overrides.
	 *
	 * @template T of object
	 *
	 * @param \ReflectionMethod $method
	 * @param class-string<T>   $attribute
	 *
	 * @return T|null
	 */
	public static function find( \ReflectionMethod $method, string $attribute ): ?object {
		return self::all( $method, $attribute )[0] ?? null;
	}

	/**
	 * Returns every instance of a repeatable attribute from the nearest
	 * declaration that carries it: the method itself, else the parent method
	 * it overrides. Subclasses of the attribute match too.
	 *
	 * @template T of object
	 *
	 * @param \ReflectionMethod $method
	 * @param class-string<T>   $attribute
	 *
	 * @return list<T>
	 */
	public static function all( \ReflectionMethod $method, string $attribute ): array {

		while ( true ) {
			$attributes = $method->getAttributes( $attribute, \ReflectionAttribute::IS_INSTANCEOF );

			if ( [] !== $attributes ) {
				return array_map( static fn( \ReflectionAttribute $found ): object => $found->newInstance(), $attributes );
			}

			$parent = $method->getDeclaringClass()->getParentClass();

			if ( false === $parent || ! $parent->hasMethod( $method->getName() ) ) {
				return [];
			}

			$method = $parent->getMethod( $method->getName() );
		}
	}
}
