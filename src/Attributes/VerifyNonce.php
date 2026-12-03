<?php

namespace PressGang\Attributes;

/**
 * Requires a valid nonce in the request before a hooked #[Action] method runs.
 *
 * Why: makes the "state changes need a nonce" rule declarative.
 * Boundaries: enforced only when WordPress calls the method through its
 * #[Action] hook — a direct call is not guarded.
 *
 * @see \PressGang\Hooks\GuardedCallback
 */
#[\Attribute( \Attribute::TARGET_METHOD )]
final class VerifyNonce {

	/**
	 * @param string $action Nonce action passed to wp_verify_nonce().
	 * @param string $field  Request field carrying the nonce.
	 */
	public function __construct(
		public readonly string $action,
		public readonly string $field = '_wpnonce',
	) {}
}
