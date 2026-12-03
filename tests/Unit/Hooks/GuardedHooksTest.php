<?php

namespace PressGang\Tests\Unit\Hooks;

use Brain\Monkey\Functions;
use PressGang\Attributes\Action;
use PressGang\Attributes\Filter;
use PressGang\Attributes\RequiresCapability;
use PressGang\Attributes\VerifyNonce;
use PressGang\Hooks\GuardedCallback;
use PressGang\Hooks\HookRegistrar;
use PressGang\Tests\Unit\TestCase;

/**
 * Tests #[VerifyNonce] / #[RequiresCapability] enforcement on hooked actions.
 */
class GuardedHooksTest extends TestCase {

	protected function tear_down(): void {
		unset( $_REQUEST['_wpnonce'], $_REQUEST['token'] );
		parent::tear_down();
	}

	/**
	 * Registers the subject and returns the callbacks WordPress received, by hook.
	 *
	 * @return array<string, array{callback: mixed, priority: int, accepted_args: int}>
	 */
	private function register( object $subject ): array {
		$registered = [];

		Functions\expect( 'add_action' )->andReturnUsing(
			function ( string $hook, mixed $callback, int $priority, int $accepted_args ) use ( &$registered ): bool {
				$registered[ $hook ] = compact( 'callback', 'priority', 'accepted_args' );

				return true;
			}
		);

		HookRegistrar::register( $subject );

		return $registered;
	}

	private function stub_request_helpers(): void {
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'esc_html__' )->returnArg();
	}

	/**
	 * Registers a fresh GuardedSubject with the request helpers stubbed.
	 *
	 * @return array{0: GuardedSubject, 1: array<string, array{callback: mixed, priority: int, accepted_args: int}>}
	 */
	private function guarded_subject(): array {
		$subject    = new GuardedSubject();
		$registered = $this->register( $subject );
		$this->stub_request_helpers();

		return [ $subject, $registered ];
	}

	/** @test */
	public function unguarded_methods_are_still_registered_as_arrays(): void {
		$subject    = new GuardedSubject();
		$registered = $this->register( $subject );

		$this->assertSame( [ $subject, 'open' ], $registered['init']['callback'] );
	}

	/** @test */
	public function guarded_methods_are_registered_as_guarded_callbacks_with_derived_arguments(): void {
		$registered = $this->register( new GuardedSubject() );

		$this->assertInstanceOf( GuardedCallback::class, $registered['admin_post_save']['callback'] );
		$this->assertSame( 20, $registered['admin_post_save']['priority'] );
		$this->assertSame( 2, $registered['admin_post_save']['accepted_args'] );
	}

	/** @test */
	public function the_method_runs_with_its_arguments_when_nonce_and_capabilities_pass(): void {
		[ $subject, $registered ] = $this->guarded_subject();

		$_REQUEST['_wpnonce'] = 'good';

		Functions\expect( 'wp_verify_nonce' )->once()->with( 'good', 'save_thing' )->andReturn( 1 );
		Functions\expect( 'current_user_can' )->once()->with( 'edit_posts' )->andReturn( true );
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );
		Functions\expect( 'wp_die' )->never();

		$registered['admin_post_save']['callback']( 'a', 'b' );

		$this->assertSame( [ [ 'a', 'b' ] ], $subject->calls );
	}

	/** @test */
	public function a_failed_nonce_denies_with_403_before_capabilities_are_checked(): void {
		[ $subject, $registered ] = $this->guarded_subject();

		Functions\expect( 'wp_verify_nonce' )->once()->with( '', 'save_thing' )->andReturn( false );
		Functions\expect( 'current_user_can' )->never();
		Functions\expect( 'wp_die' )->once()->with( \Mockery::type( 'string' ), '', [ 'response' => 403 ] );

		$registered['admin_post_save']['callback']( 'a', 'b' );

		$this->assertSame( [], $subject->calls );
	}

	/** @test */
	public function every_repeated_capability_must_pass(): void {
		[ $subject, $registered ] = $this->guarded_subject();

		$_REQUEST['_wpnonce'] = 'good';

		Functions\expect( 'wp_verify_nonce' )->andReturn( 1 );
		Functions\expect( 'current_user_can' )->once()->with( 'edit_posts' )->andReturn( true );
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );
		Functions\expect( 'wp_die' )->once()->with( \Mockery::type( 'string' ), '', [ 'response' => 403 ] );

		$registered['admin_post_save']['callback']( 'a', 'b' );

		$this->assertSame( [], $subject->calls );
	}

	/** @test */
	public function a_capability_only_guard_does_not_touch_the_nonce(): void {
		[ $subject, $registered ] = $this->guarded_subject();

		Functions\expect( 'wp_verify_nonce' )->never();
		Functions\expect( 'current_user_can' )->once()->with( 'delete_posts' )->andReturn( true );

		$registered['admin_post_purge']['callback']();

		$this->assertSame( [ [] ], $subject->calls );
	}

	/** @test */
	public function a_nonce_only_guard_reads_its_custom_field(): void {
		[ $subject, $registered ] = $this->guarded_subject();

		$_REQUEST['token'] = 'abc';

		Functions\expect( 'wp_verify_nonce' )->once()->with( 'abc', 'ping_thing' )->andReturn( 2 );
		Functions\expect( 'current_user_can' )->never();

		$registered['admin_post_ping']['callback']();

		$this->assertSame( [ [] ], $subject->calls );
	}

	/** @test */
	public function a_non_string_nonce_value_is_treated_as_missing(): void {
		[ $subject, $registered ] = $this->guarded_subject();

		$_REQUEST['token'] = [ 'abc' ];

		Functions\expect( 'wp_verify_nonce' )->once()->with( '', 'ping_thing' )->andReturn( false );
		Functions\expect( 'wp_die' )->once();

		$registered['admin_post_ping']['callback']();

		$this->assertSame( [], $subject->calls );
	}

	/** @test */
	public function an_override_inherits_the_parent_guards(): void {
		$subject    = new GuardedChild();
		$registered = $this->register( $subject );
		$this->stub_request_helpers();

		$this->assertInstanceOf( GuardedCallback::class, $registered['admin_post_purge']['callback'] );

		Functions\expect( 'current_user_can' )->once()->with( 'delete_posts' )->andReturn( false );
		Functions\expect( 'wp_die' )->once();

		$registered['admin_post_purge']['callback']();

		$this->assertSame( [], $subject->calls );
	}

	/** @test */
	public function a_guard_on_an_unhooked_method_is_rejected(): void {
		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'unhooked()' );

		HookRegistrar::register( new GuardWithoutHook() );
	}

	/** @test */
	public function a_guard_on_a_filter_is_rejected(): void {
		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'filtered()' );

		HookRegistrar::register( new GuardOnFilter() );
	}
}

class GuardedSubject {

	/** @var array<int, array<int, mixed>> */
	public array $calls = [];

	#[Action( 'init' )]
	public function open(): void {
	}

	#[Action( 'admin_post_save', priority: 20 )]
	#[VerifyNonce( 'save_thing' )]
	#[RequiresCapability( 'edit_posts' )]
	#[RequiresCapability( 'manage_options' )]
	public function save( string $first, string $second ): void {
		$this->calls[] = [ $first, $second ];
	}

	#[Action( 'admin_post_purge' )]
	#[RequiresCapability( 'delete_posts' )]
	public function purge(): void {
		$this->calls[] = [];
	}

	#[Action( 'admin_post_ping' )]
	#[VerifyNonce( 'ping_thing', field: 'token' )]
	public function ping(): void {
		$this->calls[] = [];
	}
}

class GuardedChild extends GuardedSubject {

	public function purge(): void {
		$this->calls[] = [];
	}
}

class GuardWithoutHook {

	#[RequiresCapability( 'edit_posts' )]
	public function unhooked(): void {
	}
}

class GuardOnFilter {

	#[Filter( 'the_title' )]
	#[VerifyNonce( 'title' )]
	public function filtered( string $title ): string {
		return $title;
	}
}
