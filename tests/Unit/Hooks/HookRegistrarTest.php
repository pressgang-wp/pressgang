<?php

namespace PressGang\Tests\Unit\Hooks;

use Brain\Monkey\Functions;
use PressGang\Attributes\Action;
use PressGang\Attributes\Filter;
use PressGang\Hooks\HookRegistrar;
use PressGang\Tests\Unit\TestCase;

/**
 * Tests #[Action] / #[Filter] registration against WordPress's hook functions.
 */
class HookRegistrarTest extends TestCase {

	/**
	 * Lets the fixture's remaining hooks register; call after the expectation under test.
	 */
	private function allow_other_hooks(): void {
		Functions\expect( 'add_action' )->zeroOrMoreTimes();
		Functions\expect( 'add_filter' )->zeroOrMoreTimes();
	}

	/** @test */
	public function an_action_is_added_with_the_arguments_its_method_accepts(): void {
		$subject = new HookedSubject();

		Functions\expect( 'add_action' )->once()->with( 'save_post', [ $subject, 'on_save' ], 10, 2 );
		$this->allow_other_hooks();

		HookRegistrar::register( $subject );
	}

	/** @test */
	public function a_filter_is_added_with_its_declared_priority(): void {
		$subject = new HookedSubject();

		Functions\expect( 'add_filter' )->once()->with( 'query_vars', [ $subject, 'add_query_vars' ], 20, 1 );
		$this->allow_other_hooks();

		HookRegistrar::register( $subject );
	}

	/** @test */
	public function an_explicit_accepted_args_overrides_the_parameter_count(): void {
		$subject = new HookedSubject();

		Functions\expect( 'add_filter' )->once()->with( 'the_title', [ $subject, 'collect' ], 10, 2 );
		$this->allow_other_hooks();

		HookRegistrar::register( $subject );
	}

	/** @test */
	public function a_repeated_attribute_hooks_the_method_once_per_declaration(): void {
		$subject = new HookedSubject();

		Functions\expect( 'add_action' )->once()->with( 'init', [ $subject, 'setup' ], 10, 0 );
		Functions\expect( 'add_action' )->once()->with( 'admin_init', [ $subject, 'setup' ], 5, 0 );
		$this->allow_other_hooks();

		HookRegistrar::register( $subject );
	}

	/** @test */
	public function hooks_are_bound_to_each_instance(): void {
		$first  = new HookedSubject();
		$second = new HookedSubject();

		Functions\expect( 'add_action' )->once()->with( 'save_post', [ $first, 'on_save' ], 10, 2 );
		Functions\expect( 'add_action' )->once()->with( 'save_post', [ $second, 'on_save' ], 10, 2 );
		$this->allow_other_hooks();

		HookRegistrar::register( $first );
		HookRegistrar::register( $second );
	}

	/** @test */
	public function an_override_inherits_the_parent_hooks(): void {
		$subject = new HookedChild();

		Functions\expect( 'add_action' )->once()->with( 'save_post', [ $subject, 'on_save' ], 10, 2 );
		$this->allow_other_hooks();

		HookRegistrar::register( $subject );
	}

	/** @test */
	public function a_class_without_hook_attributes_registers_nothing(): void {
		Functions\expect( 'add_action' )->never();
		Functions\expect( 'add_filter' )->never();

		HookRegistrar::register( new \stdClass() );
	}

	/** @test */
	public function a_hooked_method_that_is_not_public_is_rejected(): void {
		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'hidden()' );

		HookRegistrar::register( new HiddenHookSubject() );
	}
}

class HookedSubject {

	#[Action( 'save_post' )]
	public function on_save( int $post_id, object $post ): void {
	}

	#[Filter( 'query_vars', priority: 20 )]
	public function add_query_vars( array $vars ): array {
		return $vars;
	}

	#[Filter( 'the_title', accepted_args: 2 )]
	public function collect( string ...$args ): string {
		return $args[0];
	}

	#[Action( 'init' )]
	#[Action( 'admin_init', priority: 5 )]
	public function setup(): void {
	}

	public function unhooked(): void {
	}
}

class HookedChild extends HookedSubject {

	public function on_save( int $post_id, object $post ): void {
	}
}

class HiddenHookSubject {

	#[Action( 'init' )]
	protected function hidden(): void {
	}
}
