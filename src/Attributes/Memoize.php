<?php

namespace PressGang\Attributes;

/**
 * Caches a model getter's result on the instance after its first dynamic read.
 *
 * Why: a template often reads the same computed property several times;
 * this replaces a hand-written `$this->x ??= ...` cache.
 * Boundaries: applies to reads through HandlesDynamicGetters or #[Property]
 * (`$model->field`, `{{ model.field }}`, `meta( 'field' )`). A direct
 * `get_field()` call always runs the method. The getter must take no parameters.
 *
 * @see \PressGang\Traits\HandlesDynamicGetters
 * @see \PressGang\Attributes\Property
 */
#[\Attribute( \Attribute::TARGET_METHOD )]
final class Memoize {}
