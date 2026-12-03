<?php

namespace PressGang\Tests\Unit\Traits;

use PressGang\Attributes\Memoize;
use PressGang\Tests\Unit\TestCase;
use PressGang\Traits\HandlesDynamicGetters;

/**
 * Tests getter dispatch, the self-read guard and #[Memoize] on the model trait.
 */
class HandlesDynamicGettersTest extends TestCase {

	/** @test */
	public function property_and_meta_reads_dispatch_to_the_getter(): void {
		$model = new GetterModel();

		$this->assertSame( 'Dr Ada', $model->title );
		$this->assertSame( 'Dr Ada', $model->meta( 'title' ) );
	}

	/** @test */
	public function fields_without_a_getter_fall_through_to_the_parent(): void {
		$model = new GetterModel();

		$this->assertSame( 'property:unknown', $model->unknown );
		$this->assertSame( 'meta:unknown', $model->meta( 'unknown' ) );
	}

	/** @test */
	public function default_parameter_values_are_passed_to_the_getter(): void {
		$this->assertSame( 3, ( new GetterModel() )->limit );
	}

	/** @test */
	public function a_getter_can_read_its_own_meta_field_without_recursing(): void {
		$this->assertSame( 'meta:reference_name!', ( new GetterModel() )->reference_name );
	}

	/** @test */
	public function a_getter_can_read_its_own_property_without_recursing(): void {
		$this->assertSame( 'property:slug!', ( new GetterModel() )->meta( 'slug' ) );
	}

	/** @test */
	public function the_self_read_guard_is_released_when_a_getter_throws(): void {
		$model = new GetterModel();

		try {
			$model->broken;
			$this->fail( 'Expected the getter to throw.' );
		} catch ( \RuntimeException ) {
			$model->fail = false;
		}

		$this->assertSame( 'recovered', $model->broken );
	}

	/** @test */
	public function unmarked_getters_run_on_every_read(): void {
		$model = new GetterModel();

		$model->counted;
		$model->counted;

		$this->assertSame( 2, $model->calls['counted'] );
	}

	/** @test */
	public function memoized_getters_run_once_per_instance_across_property_and_meta_reads(): void {
		$model = new GetterModel();

		$this->assertSame( 'expensive', $model->expensive );
		$this->assertSame( 'expensive', $model->meta( 'expensive' ) );
		$this->assertSame( 1, $model->calls['expensive'] );

		$other = new GetterModel();
		$other->expensive;

		$this->assertSame( 1, $other->calls['expensive'] );
	}

	/** @test */
	public function a_memoized_null_is_not_recomputed(): void {
		$model = new GetterModel();

		$this->assertNull( $model->nothing );
		$this->assertNull( $model->nothing );
		$this->assertSame( 1, $model->calls['nothing'] );
	}

	/** @test */
	public function a_direct_method_call_bypasses_the_memo(): void {
		$model = new GetterModel();

		$model->expensive;
		$model->get_expensive();

		$this->assertSame( 2, $model->calls['expensive'] );
	}

	/** @test */
	public function an_override_inherits_memoize_from_the_parent_getter(): void {
		$model = new GetterChildModel();

		$this->assertSame( 'child', $model->expensive );
		$model->expensive;

		$this->assertSame( 1, $model->calls['expensive'] );
	}

	/** @test */
	public function a_memoized_getter_with_parameters_is_rejected(): void {
		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'get_bad()' );

		( new InvalidMemoizeModel() )->bad;
	}
}

/**
 * Stands in for Timber\CoreEntity: the magic reads the trait falls back to.
 */
class FakeEntity {

	public function __get( $field ) {
		return "property:{$field}";
	}

	public function meta( $field_name = '', $args = [] ) {
		return "meta:{$field_name}";
	}
}

class GetterModel extends FakeEntity {

	use HandlesDynamicGetters;

	/** @var array<string, int> */
	public array $calls = [
		'counted'   => 0,
		'expensive' => 0,
		'nothing'   => 0,
	];

	public bool $fail = true;

	public function get_title(): string {
		return 'Dr Ada';
	}

	public function get_limit( int $limit = 3 ): int {
		return $limit;
	}

	public function get_reference_name(): string {
		return $this->meta( 'reference_name' ) . '!';
	}

	public function get_slug(): string {
		return $this->slug . '!';
	}

	public function get_broken(): string {
		if ( $this->fail ) {
			throw new \RuntimeException( 'broken' );
		}

		return 'recovered';
	}

	public function get_counted(): int {
		return ++$this->calls['counted'];
	}

	#[Memoize]
	public function get_expensive(): string {
		++$this->calls['expensive'];

		return 'expensive';
	}

	#[Memoize]
	public function get_nothing(): ?string {
		++$this->calls['nothing'];

		return null;
	}
}

class GetterChildModel extends GetterModel {

	public function get_expensive(): string {
		++$this->calls['expensive'];

		return 'child';
	}
}

class InvalidMemoizeModel extends FakeEntity {

	use HandlesDynamicGetters;

	#[Memoize]
	public function get_bad( int $limit = 3 ): int {
		return $limit;
	}
}
