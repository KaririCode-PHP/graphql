<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Definition;

use Closure;
use KaririCode\GraphQL\Contract\OutputType;
use KaririCode\GraphQL\Contract\Resolver;

// ── Definition: FieldDefinition ──────────────────────────────────────
// One field of an object or interface type.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes a field: its name, its output type (or the name of one), its
 * arguments and how its value is produced. The resolver is a closure
 * fn (mixed $source, array $arguments, mixed $context, ResolveInfo $info)
 * or a Resolver; without one the executor reads the key of the same name
 * from an array or ArrayAccess source, or the public property of the
 * same name from an object source. It never calls a method the schema
 * names (ADR-001).
 *
 * Preconditions: argument names are distinct and the types are input
 * types; the schema checks both when it is built.
 *
 * Thread-safety: immutable value; the resolver is called for every value
 * of the parent type within a request.
 *
 * Side effects: none; the resolver's are its own.
 *
 * Example:
 *
 *     new FieldDefinition('user', 'User', [new Argument('id', new NonNullType('ID'))], resolver: static fn (mixed $root, array $args): ?array => $users[$args['id']] ?? null);
 *
 * References: GraphQL October 2021 §3.6 (objects) and §6.4.2 (value
 * resolution).
 *
 * @api
 */
final readonly class FieldDefinition
{
    /** @param list<Argument> $arguments */
    public function __construct(
        public string $name,
        public OutputType|string $type,
        public array $arguments = [],
        public Closure|Resolver|null $resolver = null,
        public string $description = '',
        public ?string $deprecationReason = null,
    ) {}

    public function argument(string $name): ?Argument
    {
        foreach ($this->arguments as $argument) {
            if ($argument->name === $name) {
                return $argument;
            }
        }

        return null;
    }

    public function isDeprecated(): bool
    {
        return $this->deprecationReason !== null;
    }
}
