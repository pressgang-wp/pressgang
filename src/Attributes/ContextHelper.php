<?php

namespace PressGang\Attributes;

/**
 * Marks a controller `get_*` method as an internal helper that is deliberately
 * not template context.
 *
 * Why: tells readers, and the PHPStan extension's orphan-getter advice, that
 * the method is called by other getters and was left unpublished on purpose.
 * Boundaries: it has no runtime effect. Do not combine it with #[Context].
 *
 * @see \PressGang\Attributes\Context
 */
#[\Attribute( \Attribute::TARGET_METHOD )]
final class ContextHelper {}
