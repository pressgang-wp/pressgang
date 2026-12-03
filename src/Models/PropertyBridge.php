<?php

namespace PressGang\Models;

use PressGang\Attributes\Memoize;
use PressGang\Attributes\MethodAttributes;
use PressGang\Attributes\Property;

/**
 * Answers Timber meta reads from model methods marked #[Property].
 *
 * Why: Timber resolves `{{ post.field }}` and `$post->field` through `meta()`,
 * which offers a `pre_meta` filter before it reads the database. Answering
 * there gives models computed properties with no trait or base class.
 * Boundaries: runs for every Timber meta read, so it only does a cached
 * per-class lookup unless the class declares the property. It never queries.
 *
 * @see \PressGang\Attributes\Property
 */
final class PropertyBridge {

	private const OBJECT_TYPES = [ 'post', 'term', 'user', 'comment' ];

	/**
	 * Later than Timber's ACF integration (priority 10), which replaces any
	 * value an earlier callback returned.
	 */
	private const PRIORITY = 20;

	/**
	 * Declared properties per model class, for the life of the process.
	 *
	 * @var array<class-string, array<string, array{method: \ReflectionMethod, memoize: bool}>>
	 */
	private static array $properties = [];

	/**
	 * Fields whose method is currently running, so a method can read the
	 * stored meta it is named after.
	 *
	 * @var \WeakMap<object, array<string, true>>|null
	 */
	private static ?\WeakMap $running = null;

	/**
	 * Results of #[Memoize] properties, by object and field.
	 *
	 * @var \WeakMap<object, array<string, mixed>>|null
	 */
	private static ?\WeakMap $memoized = null;

	/**
	 * Stands in for a null result between the two filters; see resolve().
	 */
	private static ?\stdClass $null = null;

	/**
	 * Hooks the bridge into Timber's meta filters for every object type.
	 */
	public static function register(): void {
		foreach ( self::OBJECT_TYPES as $type ) {
			\add_filter( "timber/{$type}/pre_meta", [ self::class, 'resolve' ], self::PRIORITY, 4 );
			\add_filter( "timber/{$type}/meta", [ self::class, 'restore_null' ], PHP_INT_MIN );
		}
	}

	/**
	 * Returns the #[Property] method's result for a field, or the incoming
	 * value when the object declares no such property.
	 *
	 * Invariant: Timber treats a null from this filter as "not answered" and
	 * reads the database, so a null result is passed on as a marker that
	 * restore_null() turns back into null.
	 *
	 * @param mixed $value  Value from earlier callbacks, null when unanswered.
	 * @param mixed $id     Object ID (unused).
	 * @param mixed $field  Meta field name.
	 * @param mixed $object The Timber object being read.
	 *
	 * @return mixed
	 * @throws \LogicException When a marked method is private or has required parameters.
	 */
	public static function resolve( mixed $value, mixed $id, mixed $field, mixed $object ): mixed {
		if ( ! is_string( $field ) || '' === $field || ! is_object( $object ) ) {
			return $value;
		}

		$property = ( self::$properties[ $object::class ] ??= self::discover( $object::class ) )[ $field ] ?? null;

		if ( null === $property ) {
			return $value;
		}

		$running  = self::$running ??= new \WeakMap();
		$memoized = self::$memoized ??= new \WeakMap();

		if ( isset( $running[ $object ][ $field ] ) ) {
			return $value;
		}

		if ( $property['memoize'] && array_key_exists( $field, $memoized[ $object ] ?? [] ) ) {
			return $memoized[ $object ][ $field ];
		}

		$running[ $object ] = [ $field => true ] + ( $running[ $object ] ?? [] );

		try {
			$result = $property['method']->invoke( $object ) ?? self::null_marker();
		} finally {
			$still_running = $running[ $object ];
			unset( $still_running[ $field ] );
			$running[ $object ] = $still_running;
		}

		if ( $property['memoize'] ) {
			$memoized[ $object ] = [ $field => $result ] + ( $memoized[ $object ] ?? [] );
		}

		return $result;
	}

	/**
	 * Turns the null marker back into null once Timber has skipped the database.
	 *
	 * @param mixed $value
	 *
	 * @return mixed
	 */
	public static function restore_null( mixed $value ): mixed {
		return $value === self::$null && null !== self::$null ? null : $value;
	}

	/**
	 * @return \stdClass
	 */
	private static function null_marker(): \stdClass {
		return self::$null ??= new \stdClass();
	}

	/**
	 * @param class-string $class
	 *
	 * @return array<string, array{method: \ReflectionMethod, memoize: bool}>
	 * @throws \LogicException When a marked method is private or has required parameters.
	 */
	private static function discover( string $class ): array {

		$properties = [];

		foreach ( ( new \ReflectionClass( $class ) )->getMethods() as $method ) {
			$attribute = MethodAttributes::find( $method, Property::class );

			if ( null === $attribute ) {
				continue;
			}

			$name = $method->getName();

			if ( $method->isPrivate() || $method->getNumberOfRequiredParameters() > 0 ) {
				throw new \LogicException( sprintf( 'PressGang: %s::%s() is marked #[Property] so it must be public or protected and take no required parameters.', $class, $name ) );
			}

			$field = $attribute->name ?? ( str_starts_with( $name, 'get_' ) ? substr( $name, 4 ) : $name );

			$properties[ $field ] = [
				'method'  => $method,
				'memoize' => null !== MethodAttributes::find( $method, Memoize::class ),
			];
		}

		return $properties;
	}
}
