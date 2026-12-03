<?php

namespace Acme\Theme\Resolver {

	use PressGang\Attributes\Context;

	class Marked {

		#[Context]
		protected function get_outputs(): array {
			return [];
		}

		#[Context( 'featured' )]
		protected function get_hero_featured(): string {
			return '';
		}

		#[Context]
		public function summary(): string {
			return '';
		}

		protected function get_helper(): string {
			return '';
		}
	}

	class MarkedChild extends Marked {

		protected function get_outputs(): array {
			return [];
		}
	}

	class Unmarked {

		protected function get_helper(): string {
			return '';
		}
	}
}

namespace PressGang\Tests\Unit\Controllers {

	use PressGang\Controllers\ContextGetterResolver;
	use PressGang\Tests\Unit\TestCase;

	/**
	 * Tests #[Context] discovery directly, without a controller instance.
	 */
	class ContextGetterResolverTest extends TestCase {

		/** @test */
		public function maps_keys_to_marked_methods_only(): void {
			$this->assertSame(
				[
					'outputs'  => 'get_outputs',
					'featured' => 'get_hero_featured',
					'summary'  => 'summary',
				],
				ContextGetterResolver::for_class( \Acme\Theme\Resolver\Marked::class )
			);
		}

		/** @test */
		public function an_override_inherits_the_parent_attribute(): void {
			$map = ContextGetterResolver::for_class( \Acme\Theme\Resolver\MarkedChild::class );

			$this->assertSame( 'get_outputs', $map['outputs'] );
		}

		/** @test */
		public function a_class_without_marked_methods_maps_to_nothing(): void {
			$this->assertSame( [], ContextGetterResolver::for_class( \Acme\Theme\Resolver\Unmarked::class ) );
		}
	}
}
