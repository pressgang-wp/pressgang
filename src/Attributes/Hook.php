<?php

namespace PressGang\Attributes;

/**
 * Shared shape of #[Action] and #[Filter]: a WordPress hook declared on the
 * public method it calls.
 *
 * Why: declares the hook on the method, in place of an `add_action()` /
 * `add_filter()` line in a constructor. The number of arguments WordPress
 * passes is taken from the method's own parameter list.
 * Boundaries: the hook name is fixed at declaration; call `add_action()` /
 * `add_filter()` for names built at runtime. Repeat the attribute to hook one
 * method several times.
 *
 * @see \PressGang\Hooks\HookRegistrar
 */
abstract class Hook {

	/**
	 * @param string   $hook          Action or filter name.
	 * @param int      $priority      Execution order; lower runs earlier.
	 * @param int|null $accepted_args Overrides the count derived from the method's parameters.
	 */
	public function __construct(
		public readonly string $hook,
		public readonly int $priority = 10,
		public readonly ?int $accepted_args = null,
	) {}
}
