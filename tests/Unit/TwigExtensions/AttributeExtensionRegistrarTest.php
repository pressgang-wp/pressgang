<?php

namespace PressGang\Tests\Unit\TwigExtensions;

use PressGang\Tests\Unit\TestCase;
use PressGang\TwigExtensions\AttributeExtensionRegistrar;
use Twig\Attribute\AsTwigFunction;
use Twig\Attribute\AsTwigTest;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Tests Twig attribute registration directly, without a service provider.
 */
class AttributeExtensionRegistrarTest extends TestCase {

	private function twig( string $template ): Environment {
		return new Environment( new ArrayLoader( [ 't' => $template ] ) );
	}

	/** @test */
	public function classes_are_built_on_first_use(): void {
		$twig = $this->twig( "{{ label() }} {{ 4 is tiny ? 'tiny' : 'big' }}" );

		AttributeExtensionRegistrar::register( $twig, [], [ LabelExtension::class ] );

		$this->assertSame( 'new tiny', $twig->render( 't' ) );
	}

	/** @test */
	public function attributed_methods_run_on_a_supplied_instance(): void {
		$twig = $this->twig( '{{ label() }}' );

		AttributeExtensionRegistrar::register( $twig, [ new LabelExtension( 'supplied' ) ], [] );

		$this->assertSame( 'supplied', $twig->render( 't' ) );
	}

	/** @test */
	public function a_class_given_twice_is_registered_once(): void {
		$twig = $this->twig( '{{ label() }}' );

		AttributeExtensionRegistrar::register(
			$twig,
			[ new LabelExtension( 'supplied' ) ],
			[ LabelExtension::class, LabelExtension::class ]
		);

		$this->assertSame( 'supplied', $twig->render( 't' ) );
	}

	/** @test */
	public function classes_without_twig_attributes_are_ignored(): void {
		$twig   = $this->twig( 'plain' );
		$before = count( $twig->getExtensions() );

		AttributeExtensionRegistrar::register( $twig, [ new \stdClass() ], [ \ArrayObject::class ] );

		$this->assertCount( $before, $twig->getExtensions() );
	}
}

class LabelExtension {

	public function __construct( private string $label = 'new' ) {}

	#[AsTwigFunction( 'label' )]
	public function label(): string {
		return $this->label;
	}

	#[AsTwigTest( 'tiny' )]
	public function is_tiny( int $value ): bool {
		return $value < 10;
	}
}
