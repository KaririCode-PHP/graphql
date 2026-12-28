<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Contract\LeafType;
use KaririCode\GraphQL\Core\Definition\EnumValue;
use KaririCode\GraphQL\Enum\SchemaElement;
use KaririCode\GraphQL\Exception\DuplicateMemberException;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use KaririCode\GraphQL\Exception\InvalidOutputValueException;
use UnitEnum;

// ── Type: EnumType ───────────────────────────────────────────────────
// A leaf type with a closed set of names.
// ─────────────────────────────────────────────────────────────────────

/**
 * Maps each name of an enum to an internal value. The values may be
 * given as a list of names (each name is its own value), as name =>
 * value, or as name => EnumValue for a description or deprecation;
 * fromEnum() maps the cases of a PHP enum. serialize() returns the name
 * whose value is identical (===) to the resolved value; parseValue()
 * returns the value of a name. An argument literal must be an enum
 * literal (EnumLiteral), a variable a string.
 *
 * Preconditions: names are distinct; a repeated name in the list form
 * throws SchemaException.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Type\EnumType;
 *
 * enum Role: string
 * {
 *     case Admin = 'a';
 *     case Guest = 'g';
 * }
 *
 * $role = EnumType::fromEnum('Role', Role::class);
 *
 * assert($role->serialize(Role::Admin) === 'Admin');
 * assert($role->parseValue('Guest') === Role::Guest);
 * ```
 *
 * References: GraphQL October 2021 §3.9 (enums).
 *
 * @api
 */
final readonly class EnumType implements LeafType
{
    /** @var array<array-key, EnumValue> */
    public array $values;

    /** @param array<array-key, mixed> $values */
    public function __construct(
        public string $name,
        array $values,
        public string $description = '',
    ) {
        $this->values = self::normalize($name, $values);
    }

    /** @param class-string<UnitEnum> $enum */
    public static function fromEnum(string $name, string $enum, string $description = ''): self
    {
        $values = [];

        foreach ($enum::cases() as $case) {
            $values[$case->name] = new EnumValue($case);
        }

        return new self(name: $name, values: $values, description: $description);
    }

    #[\Override]
    public function serialize(mixed $value): string
    {
        foreach ($this->values as $name => $definition) {
            if ($definition->value === $value) {
                return (string) $name;
            }
        }

        throw InvalidOutputValueException::notAnEnumValue(value: $value, type: $this->name);
    }

    #[\Override]
    public function parseValue(mixed $value): mixed
    {
        if (is_string($value) && array_key_exists($value, $this->values)) {
            return $this->values[$value]->value;
        }

        throw InvalidInputValueException::notAnEnumValue(value: $value, type: $this->name);
    }

    public function value(string $name): ?EnumValue
    {
        return $this->values[$name] ?? null;
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, EnumValue>
     */
    private static function normalize(string $name, array $values): array
    {
        $normalized = [];

        /** @var mixed $value Psalm reports a mixed assignment without it; an enum value maps to any internal value (E-077). */
        foreach ($values as $key => $value) {
            [$valueName, $definition] = is_int($key) && is_string($value)
                ? [$value, new EnumValue($value)]
                : [$key, $value instanceof EnumValue ? $value : new EnumValue($value)];

            if (array_key_exists($valueName, $normalized)) {
                throw DuplicateMemberException::of(element: SchemaElement::EnumValue, owner: $name, name: (string) $valueName);
            }

            $normalized[$valueName] = $definition;
        }

        return $normalized;
    }
}
