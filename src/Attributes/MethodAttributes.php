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

		while ( true ) {
			$attributes = $method->getAttributes( $attribute );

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
