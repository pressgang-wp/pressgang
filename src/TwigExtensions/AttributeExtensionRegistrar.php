<?php

namespace PressGang\TwigExtensions;

use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Attribute\AsTwigTest;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * Registers classes whose methods carry Twig's #[AsTwigFunction],
 * #[AsTwigFilter] or #[AsTwigTest] attributes.
 *
 * Why: Twig stores attributed callables by class name, so something must
 * supply the instance at call time. This pairs each class with a runtime
 * factory; TimberServiceProvider only decides which classes to pass.
 * Boundaries: classes without Twig attributes are ignored.
 *
 * @see https://twig.symfony.com/doc/3.x/advanced.html
 */
final class AttributeExtensionRegistrar {

	/**
	 * @param Environment              $twig
	 * @param array<int, object>       $instances Existing objects; attributed methods run on these.
	 * @param array<int, class-string> $classes   Classes instantiated when a template first calls them.
	 */
	public static function register( Environment $twig, array $instances, array $classes ): void {

		$factories = [];

		foreach ( $instances as $instance ) {
			$factories[ $instance::class ] ??= static fn(): object => $instance;
		}

		foreach ( $classes as $class ) {
			$factories[ $class ] ??= static fn(): object => new $class();
		}

		$factories = array_filter( $factories, self::has_twig_attributes( ... ), ARRAY_FILTER_USE_KEY );

		foreach ( array_keys( $factories ) as $class ) {
			$twig->addExtension( new AttributeExtension( $class ) );
		}

		if ( [] !== $factories ) {
			$twig->addRuntimeLoader( new FactoryRuntimeLoader( $factories ) );
		}
	}

	/**
	 * @param class-string $class
	 *
	 * @return bool
	 */
	private static function has_twig_attributes( string $class ): bool {

		foreach ( ( new \ReflectionClass( $class ) )->getMethods() as $method ) {
			foreach ( [ AsTwigFunction::class, AsTwigFilter::class, AsTwigTest::class ] as $attribute ) {
				if ( [] !== $method->getAttributes( $attribute ) ) {
					return true;
				}
			}
		}

		return false;
	}
}
