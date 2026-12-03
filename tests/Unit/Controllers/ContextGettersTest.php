<?php

// Fixture controller with a declared context manifest. Instantiated without
// its constructor in tests (the real constructor initialises Timber).
namespace Acme\Theme\Controllers {

	trait ExposesApply {

		public function exposed_apply( array $context ): array {
			return $this->apply_context_getters( $context );
		}
	}

	class ManifestController extends \PressGang\Controllers\AbstractController {

		protected array $context_getters = [
			'news',
			'featured' => 'get_hero_featured',
		];

		protected function get_news(): array {
			return [ 'a', 'b' ];
		}

		protected function get_hero_featured(): string {
			return 'hero';
		}

		use ExposesApply;
	}

	class AttributedController extends \PressGang\Controllers\AbstractController {

		public int $outputs_calls = 0;

		protected array $context_getters = [
			'events',
			'clash' => 'get_clash_from_manifest',
		];

		#[\PressGang\Attributes\Context]
		protected function get_outputs(): array {
			++$this->outputs_calls;

			return [ 'o' ];
		}

		#[\PressGang\Attributes\Context( 'featured' )]
		protected function get_hero_featured(): string {
			return 'hero';
		}

		#[\PressGang\Attributes\Context]
		public function summary( string $suffix = '!' ): string {
			return 'summary' . $suffix;
		}

		#[\PressGang\Attributes\Context( 'clash' )]
		protected function get_clash_from_attribute(): string {
			return 'attribute';
		}

		protected function get_clash_from_manifest(): string {
			return 'manifest';
		}

		protected function get_events(): array {
			return [ 'e' ];
		}

		protected function get_internal_helper(): string {
			return 'never published';
		}

		use ExposesApply;
	}

	class AttributedChildController extends AttributedController {

		protected function get_outputs(): array {
			return [ 'child' ];
		}
	}

	class RequiredParameterController extends \PressGang\Controllers\AbstractController {

		#[\PressGang\Attributes\Context]
		protected function get_item( int $id ): int {
			return $id;
		}

		use ExposesApply;
	}

	class PrivateGetterController extends \PressGang\Controllers\AbstractController {

		#[\PressGang\Attributes\Context]
		private function get_secret(): string {
			return 'secret';
		}

		use ExposesApply;
	}
}

namespace PressGang\Tests\Unit\Controllers {

	use PressGang\Tests\Unit\TestCase;

	/**
	 * Tests the declarative context manifest on AbstractController.
	 */
	class ContextGettersTest extends TestCase {

		/**
		 * @template T of object
		 * @param class-string<T> $class
		 * @return T
		 */
		private function make( string $class ): object {
			return ( new \ReflectionClass( $class ) )->newInstanceWithoutConstructor();
		}

		/** @test */
		public function plain_entries_call_the_conventional_getter(): void {
			$context = $this->make( \Acme\Theme\Controllers\ManifestController::class )->exposed_apply( [] );

			$this->assertSame( [ 'a', 'b' ], $context['news'] );
		}

		/** @test */
		public function keyed_entries_override_the_getter_name(): void {
			$context = $this->make( \Acme\Theme\Controllers\ManifestController::class )->exposed_apply( [] );

			$this->assertSame( 'hero', $context['featured'] );
		}

		/** @test */
		public function manifest_values_win_over_existing_context_keys(): void {
			$context = $this->make( \Acme\Theme\Controllers\ManifestController::class )->exposed_apply( [ 'news' => 'stale' ] );

			$this->assertSame( [ 'a', 'b' ], $context['news'] );
		}

		/** @test */
		public function unrelated_context_keys_pass_through(): void {
			$context = $this->make( \Acme\Theme\Controllers\ManifestController::class )->exposed_apply( [ 'site' => 'kept' ] );

			$this->assertSame( 'kept', $context['site'] );
		}

		/** @test */
		public function attributed_getters_publish_under_the_conventional_key(): void {
			$context = $this->make( \Acme\Theme\Controllers\AttributedController::class )->exposed_apply( [] );

			$this->assertSame( [ 'o' ], $context['outputs'] );
		}

		/** @test */
		public function attribute_key_overrides_the_conventional_key(): void {
			$context = $this->make( \Acme\Theme\Controllers\AttributedController::class )->exposed_apply( [] );

			$this->assertSame( 'hero', $context['featured'] );
			$this->assertArrayNotHasKey( 'hero_featured', $context );
		}

		/** @test */
		public function attributed_methods_without_the_get_prefix_use_their_own_name(): void {
			$context = $this->make( \Acme\Theme\Controllers\AttributedController::class )->exposed_apply( [] );

			$this->assertSame( 'summary!', $context['summary'] );
		}

		/** @test */
		public function attributes_and_manifest_entries_combine(): void {
			$context = $this->make( \Acme\Theme\Controllers\AttributedController::class )->exposed_apply( [] );

			$this->assertSame( [ 'e' ], $context['events'] );
		}

		/** @test */
		public function manifest_entry_wins_a_key_clash_with_an_attribute(): void {
			$context = $this->make( \Acme\Theme\Controllers\AttributedController::class )->exposed_apply( [] );

			$this->assertSame( 'manifest', $context['clash'] );
		}

		/** @test */
		public function unmarked_getters_are_never_published(): void {
			$context = $this->make( \Acme\Theme\Controllers\AttributedController::class )->exposed_apply( [] );

			$this->assertArrayNotHasKey( 'internal_helper', $context );
		}

		/** @test */
		public function each_attributed_getter_is_called_once_per_application(): void {
			$controller = $this->make( \Acme\Theme\Controllers\AttributedController::class );
			$controller->exposed_apply( [] );

			$this->assertSame( 1, $controller->outputs_calls );
		}

		/** @test */
		public function an_override_without_the_attribute_keeps_the_parent_key(): void {
			$context = $this->make( \Acme\Theme\Controllers\AttributedChildController::class )->exposed_apply( [] );

			$this->assertSame( [ 'child' ], $context['outputs'] );
			$this->assertSame( 'hero', $context['featured'] );
		}

		/** @test */
		public function an_attributed_getter_with_required_parameters_is_rejected(): void {
			$this->expectException( \LogicException::class );
			$this->expectExceptionMessage( 'get_item()' );

			$this->make( \Acme\Theme\Controllers\RequiredParameterController::class )->exposed_apply( [] );
		}

		/** @test */
		public function a_private_attributed_getter_is_rejected(): void {
			$this->expectException( \LogicException::class );
			$this->expectExceptionMessage( 'get_secret()' );

			$this->make( \Acme\Theme\Controllers\PrivateGetterController::class )->exposed_apply( [] );
		}
	}
}
