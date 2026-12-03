<?php

namespace PressGang\Hooks;

use PressGang\Attributes\MethodAttributes;
use PressGang\Attributes\RequiresCapability;
use PressGang\Attributes\VerifyNonce;

/**
 * The callable WordPress receives for an #[Action] method that carries
 * #[VerifyNonce] or #[RequiresCapability].
 *
 * Why: runs the guards before the method on every hook invocation, so a
 * state-changing handler cannot be reached without them.
 * Boundaries: a direct call to the method bypasses this object, and the hook
 * cannot be removed with `remove_action( $hook, [ $instance, 'method' ] )`.
 * Final: HookRegistrar always builds this class, so the checks cannot be swapped out.
 *
 * @see \PressGang\Hooks\HookRegistrar
 */
final class GuardedCallback {

	/**
	 * @param object            $instance     Object owning the hooked method.
	 * @param string            $method       Public method to call once the guards pass.
	 * @param VerifyNonce|null  $nonce        Nonce requirement, if any.
	 * @param array<int, string> $capabilities Capabilities the current user must all hold.
	 */
	private function __construct(
		private readonly object $instance,
		private readonly string $method,
		private readonly ?VerifyNonce $nonce,
		private readonly array $capabilities,
	) {}

	/**
	 * Builds the guard for a method from its #[VerifyNonce] and
	 * #[RequiresCapability] attributes, or returns null when it has neither.
	 *
	 * @param object            $instance Object owning the method.
	 * @param \ReflectionMethod $method
	 *
	 * @return self|null
	 */
	public static function for_method( object $instance, \ReflectionMethod $method ): ?self {
		$nonce        = MethodAttributes::find( $method, VerifyNonce::class );
		$capabilities = array_map(
			static fn( RequiresCapability $required ): string => $required->capability,
			MethodAttributes::all( $method, RequiresCapability::class )
		);

		if ( null === $nonce && [] === $capabilities ) {
			return null;
		}

		return new self( $instance, $method->getName(), $nonce, $capabilities );
	}

	/**
	 * Checks the nonce, then the capabilities, then calls the method.
	 *
	 * @param mixed ...$args Arguments WordPress passes to the hook.
	 *
	 * @return mixed
	 */
	public function __invoke( mixed ...$args ): mixed {
		if ( ! $this->passes_nonce() || ! $this->passes_capabilities() ) {
			$this->deny();

			return null;
		}

		return $this->instance->{$this->method}( ...$args );
	}

	/**
	 * @return bool
	 */
	private function passes_nonce(): bool {
		if ( null === $this->nonce ) {
			return true;
		}

		return false !== \wp_verify_nonce( $this->request_value( $this->nonce->field ), $this->nonce->action );
	}

	/**
	 * @return bool
	 */
	private function passes_capabilities(): bool {
		foreach ( $this->capabilities as $capability ) {
			if ( ! \current_user_can( $capability ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Reads the nonce from the request. A deliberate request-global read, as in
	 * Metabox::save_post_meta(): the value is only ever passed to wp_verify_nonce().
	 *
	 * @param string $field
	 *
	 * @return string
	 */
	private function request_value( string $field ): string {
		$value = $_REQUEST[ $field ] ?? '';

		return is_string( $value ) ? \sanitize_text_field( \wp_unslash( $value ) ) : '';
	}

	/**
	 * Ends the request with a 403.
	 *
	 * @return void
	 */
	private function deny(): void {
		\wp_die( \esc_html__( 'You are not allowed to do this.', THEMENAME ), '', [ 'response' => 403 ] );
	}
}
