<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Definition;

// ── Definition: EnumValue ────────────────────────────────────────────
// The internal value behind one name of an enum type.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds what one enum name stands for inside the application: the value
 * a resolver returns for it and an argument receives for it, compared
 * with ===. It may be a string, an integer or a PHP enum case.
 *
 * Preconditions: the values of one enum type are distinct under ===;
 * otherwise serialize() answers with the first name.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new EnumType('Role', ['ADMIN' => new EnumValue(Role::Admin), 'GUEST' => new EnumValue(Role::Guest, deprecationReason: 'Use VISITOR.')]);
 *
 * References: GraphQL October 2021 §3.9 (enums).
 *
 * @api
 */
final readonly class EnumValue
{
    public function __construct(
        public mixed $value,
        public string $description = '',
        public ?string $deprecationReason = null,
    ) {}

    public function isDeprecated(): bool
    {
        return $this->deprecationReason !== null;
    }
}
