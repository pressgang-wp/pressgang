<?php

namespace PressGang\Tests\Unit\Models;

use Brain\Monkey\Functions;
use PressGang\Attributes\Memoize;
use PressGang\Attributes\Property;
use PressGang\Models\PropertyBridge;
use PressGang\Tests\Unit\TestCase;

/**
 * Tests #[Property] resolution through Timber's pre_meta / meta filter pair.
 */
class PropertyBridgeTest extends TestCase {

	/**
	 * Reads a field the way Timber's meta() does: pre_meta, then the stored
	 * value when unanswered, then the meta filter.
	 */
	private function read( object $model, string $field, mixed $stored = 'stored' ): mixed {
		$value = PropertyBridge::resolve( null, 1, $field, $model );

		return PropertyBridge::restore_null( $value ?? $stored );
	}

	/** @test */
	public function register_hooks_both_filters_for_every_object_type(): void {
		foreach ( [ 'post', 'term', 'user', 'comment' ] as $type ) {
			Functions\expect( 'add_filter' )->once()->with( "timber/{$type}/pre_meta", [ PropertyBridge::class, 'resolve' ], 20, 4 );
			Functions\expect( 'add_filter' )->once()->with( "timber/{$type}/meta", [ PropertyBridge::class, 'restore_null' ], PHP_INT_MIN );
		}

		PropertyBridge::register();
	}

	/** @test */
	public function a_marked_method_answers_its_field(): void {
		$this->assertSame( 'Dr Ada', $this->read( new PropertyModel(), 'full_name' ) );
	}

	/** @test */
	public function an_explicit_name_overrides_the_method_name(): void {
		$model = new PropertyModel();

		$this->assertSame( 'alias', $this->read( $model, 'label' ) );
		$this->assertSame( 'stored', $this->read( $model, 'internal_label' ) );
	}

	/** @test */
	public function unmarked_methods_and_other_fields_fall_through_to_stored_meta(): void {
		$model = new PropertyModel();

		$this->assertSame( 'stored', $this->read( $model, 'helper' ) );
		$this->assertSame( 'stored', $this->read( $model, 'unknown' ) );
	}

	/** @test */
	public function a_value_from_an_earlier_filter_is_replaced_by_the_property(): void {
		$this->assertSame( 'Dr Ada', PropertyBridge::resolve( 'from ACF', 1, 'full_name', new PropertyModel() ) );
	}

	/** @test */
	public function a_null_result_stays_null_instead_of_leaking_stored_meta(): void {
		$this->assertNull( $this->read( new PropertyModel(), 'nothing', 'stored value that must not leak' ) );
	}

	/** @test */
	public function empty_results_are_returned_as_they_are(): void {
		$model = new PropertyModel();

		$this->assertSame( [], $this->read( $model, 'none' ) );
		$this->assertSame( 0, $this->read( $model, 'zero' ) );
	}

	/** @test */
	public function a_method_can_read_the_stored_field_it_is_named_after(): void {
		$model       = new PropertyModel();
		$model->meta = static fn( string $field ): mixed => PropertyBridge::resolve( 'stored ' . $field, 1, $field, $model );

		$this->assertSame( 'stored title!', $this->read( $model, 'title' ) );
	}

	/** @test */
	public function the_self_read_guard_is_released_when_a_method_throws(): void {
		$model = new PropertyModel();

		try {
			$this->read( $model, 'broken' );
			$this->fail( 'Expected the method to throw.' );
		} catch ( \RuntimeException ) {
			$model->fail = false;
		}

		$this->assertSame( 'recovered', $this->read( $model, 'broken' ) );
	}

	/** @test */
	public function memoize_computes_once_per_instance(): void {
		$model = new PropertyModel();

		$this->read( $model, 'expensive' );
		$this->read( $model, 'expensive' );
		$this->read( $model, 'counted' );
		$this->read( $model, 'counted' );

		$this->assertSame( 1, $model->calls['expensive'] );
		$this->assertSame( 2, $model->calls['counted'] );

		$other = new PropertyModel();
		$this->read( $other, 'expensive' );

		$this->assertSame( 1, $other->calls['expensive'] );
	}

	/** @test */
	public function a_memoized_null_is_not_recomputed(): void {
		$model = new PropertyModel();

		$this->assertNull( $this->read( $model, 'memo_null' ) );
		$this->assertNull( $this->read( $model, 'memo_null' ) );
		$this->assertSame( 1, $model->calls['memo_null'] );
	}

	/** @test */
	public function an_override_inherits_the_parent_attribute(): void {
		$this->assertSame( 'child', $this->read( new PropertyChildModel(), 'full_name' ) );
	}

	/** @test */
	public function a_method_with_required_parameters_is_rejected(): void {
		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'get_item()' );

		$this->read( new InvalidPropertyModel(), 'item' );
	}

	/** @test */
	public function non_object_and_empty_field_reads_pass_through(): void {
		$this->assertSame( 'kept', PropertyBridge::resolve( 'kept', 1, '', new PropertyModel() ) );
		$this->assertSame( 'kept', PropertyBridge::resolve( 'kept', 1, 'full_name', null ) );
	}

	/** @test */
	public function restore_null_leaves_ordinary_values_alone(): void {
		$this->assertSame( 'value', PropertyBridge::restore_null( 'value' ) );
		$this->assertFalse( PropertyBridge::restore_null( false ) );
	}
}

class PropertyModel {

	/** @var array<string, int> */
	public array $calls = [
		'expensive' => 0,
		'counted'   => 0,
		'memo_null' => 0,
	];

	public bool $fail = true;

	/** @var \Closure|null Stands in for Timber's meta() on this fixture. */
	public ?\Closure $meta = null;

	#[Property]
	protected function get_full_name(): string {
		return 'Dr Ada';
	}

	#[Property( 'label' )]
	protected function get_internal_label(): string {
		return 'alias';
	}

	#[Property]
	protected function get_nothing(): ?string {
		return null;
	}

	#[Property]
	protected function get_none(): array {
		return [];
	}

	#[Property]
	protected function get_zero(): int {
		return 0;
	}

	#[Property]
	protected function get_title(): string {
		return ( $this->meta )( 'title' ) . '!';
	}

	#[Property]
	protected function get_broken(): string {
		if ( $this->fail ) {
			throw new \RuntimeException( 'broken' );
		}

		return 'recovered';
	}

	#[Property]
	#[Memoize]
	protected function get_expensive(): string {
		++$this->calls['expensive'];

		return 'expensive';
	}

	#[Property]
	protected function get_counted(): int {
		return ++$this->calls['counted'];
	}

	#[Property]
	#[Memoize]
	protected function get_memo_null(): ?string {
		++$this->calls['memo_null'];

		return null;
	}

	protected function get_helper(): string {
		return 'never exposed';
	}
}

class PropertyChildModel extends PropertyModel {

	protected function get_full_name(): string {
		return 'child';
	}
}

class InvalidPropertyModel {

	#[Property]
	protected function get_item( int $id ): int {
		return $id;
	}
}
