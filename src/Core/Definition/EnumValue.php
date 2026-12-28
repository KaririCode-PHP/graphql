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
 * ```php
 * use KaririCode\GraphQL\Core\Definition\EnumValue;
 * use KaririCode\GraphQL\Core\Type\EnumType;
 *
 * $status = new EnumType('OrderStatus', [
 *     'PAID' => new EnumValue(2),
 *     'OPEN' => new EnumValue(1, deprecationReason: 'Use PENDING.'),
 * ]);
 *
 * assert($status->serialize(2) === 'PAID');
 * assert($status->value('OPEN')?->isDeprecated() === true);
 * ```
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
