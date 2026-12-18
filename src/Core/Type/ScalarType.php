<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use Closure;
use KaririCode\GraphQL\Contract\LeafType;

// ── Type: ScalarType ─────────────────────────────────────────────────
// A leaf type whose coercion two closures define.
// ─────────────────────────────────────────────────────────────────────

/**
 * Defines a scalar by two conversions: `serializer` turns a resolved
 * internal value into what the response carries, `parser` turns a
 * variable or argument value into the internal value. For a value it
 * cannot represent, the serializer throws, best,
 * InvalidOutputValueException::notRepresentable() and the parser
 * InvalidInputValueException::notRepresentable(): their client messages
 * read as graphql-js words them. Any other exception from the parser
 * reaches the client as 'Expected type "Date".'. The five
 * built-in scalars come from ScalarTypeName::type() and are always part
 * of a schema; fields reference them by name ('Int', 'String').
 *
 * Preconditions: both closures are pure and accept any value.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none, if the closures have none.
 *
 * Example:
 *
 *     $date = new ScalarType(
 *         name: 'Date',
 *         serializer: static fn (mixed $value): string => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : throw InvalidOutputValueException::notRepresentable(value: $value, type: 'Date'),
 *         parser: static fn (mixed $value): \DateTimeImmutable => is_string($value) && ($date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value)) !== false ? $date : throw InvalidInputValueException::notRepresentable(value: $value, type: 'Date'),
 *     );
 *
 * References: GraphQL October 2021 §3.5 (scalars).
 *
 * @api
 */
final readonly class ScalarType implements LeafType
{
    /**
     * @param Closure(mixed): mixed $serializer
     * @param Closure(mixed): mixed $parser
     */
    public function __construct(
        public string $name,
        public Closure $serializer,
        public Closure $parser,
        public string $description = '',
    ) {}

    #[\Override]
    public function serialize(mixed $value): mixed
    {
        return ($this->serializer)($value);
    }

    #[\Override]
    public function parseValue(mixed $value): mixed
    {
        return ($this->parser)($value);
    }
}
