<?php

namespace PressGang\Traits;

/**
 * Bridges PHP getter methods to Twig property access for Timber 2 model classes.
 * Models using this trait can define `get_{property}()` methods that are automatically
 * called when accessing `$model->property` in PHP or `{{ model.property }}` in Twig.
 *
 * A getter may read the field it is named after: inside `get_foo()`, both
 * `$this->meta( 'foo' )` and `$this->foo` reach Timber's own value instead of
 * calling the getter again. Mark a getter #[Memoize] to compute it once per instance.
 *
 * This is the convention-based alternative to #[Property], which exposes only
 * the methods it marks and needs no trait. Both are supported; prefer
 * #[Property] for new models.
 *
 * @see \PressGang\Attributes\Property
 * @see \PressGang\Attributes\Memoize
 */
trait HandlesDynamicGetters {

	/**
	 * Results of #[Memoize] getters, by field.
	 *
	 * @var array<string, mixed>
	 */
	private array $memoized_getters = [];

	/**
	 * Fields whose getter is currently running, so nested reads pass through.
	 *
	 * The pressgang-wp/phpstan extension detects this property by name to know
	 * the trait guards self-reads; rename it there too.
	 *
	 * @var array<string, true>
	 */
	private array $resolving_getters = [];

	/**
	 * Intercepts property access to check for custom getter methods.
	 *
	 * Signature intentionally untyped to match Timber's Post::__get($field)
	 * and Term::__get($field) for PHP 8 compatibility.
	 *
	 * @param string $field
	 *
	 * @return mixed
	 */
	public function __get( $field ) {
		if ( $this->has_custom_getter( $field ) ) {
			return $this->call_custom_getter( $field );
		}

		return parent::__get( $field );
	}

	/**
	 * Intercepts meta calls to check for custom getter methods.
	 *
	 * Signature intentionally untyped to match Timber's CoreEntity::meta($field_name, $args)
	 * for PHP 8 compatibility.
	 *
	 * @param string $field_name
	 * @param array  $args
	 *
	 * @return mixed
	 */
	public function meta( $field_name = '', $args = [] ) {
		if ( $field_name && $this->has_custom_getter( $field_name ) ) {
			return $this->call_custom_getter( $field_name );
		}

		return parent::meta( $field_name, $args );
	}

	/**
	 * Checks whether a custom getter should answer for the given field.
	 *
	 * Invariant: false while that field's getter is running, so a getter can
	 * read the underlying value without recursing into itself.
	 *
	 * @param string $field
	 *
	 * @return bool
	 */
	protected function has_custom_getter( string $field ): bool {
		return ! isset( $this->resolving_getters[ $field ] ) && method_exists( $this, "get_{$field}" );
	}

	/**
	 * Calls the custom getter method for the given field.
	 *
	 * @param string $field
	 *
	 * @return mixed
	 */
	protected function call_custom_getter( string $field ): mixed {
		$method   = "get_{$field}";
		$metadata = DynamicGetterMetadata::for_method( static::class, $method );

		if ( $metadata['memoize'] && array_key_exists( $field, $this->memoized_getters ) ) {
			return $this->memoized_getters[ $field ];
		}

		$this->resolving_getters[ $field ] = true;

		try {
			$value = $this->$method( ...$this->resolve_getter_arguments( $method, $metadata['parameters'] ) );
		} finally {
			unset( $this->resolving_getters[ $field ] );
		}

		if ( $metadata['memoize'] ) {
			$this->memoized_getters[ $field ] = $value;
		}

		return $value;
	}

	/**
	 * Resolves arguments for a dynamic getter method.
	 *
	 * Override in consuming classes to inject context-specific values
	 * (e.g. the current post ID) based on parameter name or method.
	 *
	 * @param string                 $method     The getter method name (e.g. 'get_news').
	 * @param \ReflectionParameter[] $parameters The method's reflected parameters.
	 *
	 * @return array
	 */
	protected function resolve_getter_arguments( string $method, array $parameters ): array {
		$resolved = array();

		foreach ( $parameters as $param ) {
			if ( $param->isDefaultValueAvailable() ) {
				$resolved[] = $param->getDefaultValue();
			}
		}

		return $resolved;
	}
}
