<?php

namespace PressGang\Attributes;

/**
 * Hooks a public method to a WordPress action.
 *
 * @see \PressGang\Attributes\Hook for arguments and limits.
 */
#[\Attribute( \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE )]
final class Action extends Hook {}
