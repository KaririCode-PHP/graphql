<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Enum;

use KaririCode\GraphQL\Core\Type\Scalars;
use KaririCode\GraphQL\Core\Type\ScalarType;

// ── Enum: ScalarTypeName ─────────────────────────────────────────────
// The five built-in scalars.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the scalars every schema contains, and builds each with the
 * coercion of the specification. A schema adds the ones its types do not
 * define; a ScalarType of the same name passed to the schema replaces
 * the built-in one.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; type() returns a new immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Enum\ScalarTypeName;
 *
 * $id = ScalarTypeName::tryFromName('ID');
 *
 * assert($id === ScalarTypeName::ID);
 * assert($id->type()->serialize(42) === '42');
 * ```
 *
 * References: GraphQL October 2021 §3.5 (scalars).
 *
 * @api
 */
enum ScalarTypeName
{
    case Int;
    case Float;
    case String;
    case Boolean;
    case ID;

    public static function tryFromName(string $name): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        return null;
    }

    public function type(): ScalarType
    {
        return match ($this) {
            self::Int => Scalars::int(),
            self::Float => Scalars::float(),
            self::String => Scalars::string(),
            self::Boolean => Scalars::boolean(),
            self::ID => Scalars::id(),
        };
    }
}
