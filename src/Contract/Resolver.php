<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use KaririCode\GraphQL\Core\Execution\ResolveInfo;

// ── Contract: Resolver ───────────────────────────────────────────────
// A field resolver written as a class, for injection.
// ─────────────────────────────────────────────────────────────────────

/**
 * Produces the value of one field, as a class a container can build with
 * its dependencies. A closure with the same parameters is the other way
 * to give a field its resolver. The result may be a value, a Deferred, or
 * a Throwable (treated as thrown).
 *
 * Preconditions: an implementation keeps the parameter names `$source`,
 * `$arguments`, `$context` and `$info`: the executor passes them by name, so
 * a renamed one fails the field. `$arguments` are the coerced arguments of
 * the field, keyed by name, with defaults applied. A closure receives the
 * four by position and names them as it likes.
 *
 * Thread-safety: an implementation is called for many fields and values
 * within one request; keep it stateless or scoped to the request.
 *
 * Side effects: the implementation's own; a mutation's resolver changes
 * state, a query's should not.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Contract\Resolver;
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Execution\ResolveInfo;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * final readonly class PriceBySku implements Resolver
 * {
 *     public function __construct(private array $prices) {}
 *
 *     // keep these parameter names: the executor passes them by name
 *     public function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $info): mixed
 *     {
 *         return $this->prices[$arguments['sku']] ?? null;
 *     }
 * }
 *
 * $resolver = new PriceBySku(['A-1' => 990]);
 * $price = new FieldDefinition('price', 'Int', [new Argument('sku', 'ID')], $resolver);
 * $schema = new Schema(new ObjectType('Query', [$price]));
 * $query = new Operation(OperationType::Query, [new Field('price', ['sku' => 'A-1'])]);
 *
 * assert((new Executor($schema))->execute($query)->data === ['price' => 990]);
 * ```
 *
 * References: GraphQL October 2021 §6.4.2 (value resolution).
 *
 * @api
 */
interface Resolver
{
    /** @param array<string, mixed> $arguments */
    public function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $info): mixed;
}
