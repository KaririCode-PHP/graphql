<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use Closure;

// ── Contract: AbstractType ───────────────────────────────────────────
// An interface or union, resolved to an object type for each value.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets the executor find the object type of a value returned for an
 * interface or union field. resolveType, when given, receives the value,
 * the context and the ResolveInfo and returns an object type or its
 * name; without it the executor asks the possible types' isTypeOf, then
 * reads a "__typename" key or public property of the value.
 *
 * Preconditions: resolveType returns a type the schema lists as possible
 * for this abstract type, or the field fails.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: those of resolveType, which should have none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\InlineFragment;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Core\Type\UnionType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $search = new UnionType(
 *     'SearchResult',
 *     ['Book', 'Author'],
 *     resolveType: static fn (mixed $value): string => isset($value['isbn']) ? 'Book' : 'Author',
 * );
 * $book = new ObjectType('Book', [new FieldDefinition('title', 'String')]);
 * $author = new ObjectType('Author', [new FieldDefinition('name', 'String')]);
 * $schema = new Schema(
 *     new ObjectType('Query', [
 *         new FieldDefinition('hit', $search, resolver: static fn (): array => [
 *             'isbn' => '978',
 *             'title' => 'Dune',
 *         ]),
 *     ]),
 *     types: [$book, $author],
 * );
 * $query = new Operation(OperationType::Query, [
 *     new Field('hit', selectionSet: [new InlineFragment([new Field('title')], 'Book')]),
 * ]);
 *
 * assert((new Executor($schema))->execute($query)->data === ['hit' => ['title' => 'Dune']]);
 * ```
 *
 * References: GraphQL October 2021 §3.7 (interfaces), §3.8 (unions) and
 * §6.4.3 (ResolveAbstractType); ADR-001.
 *
 * @api
 */
interface AbstractType extends CompositeType
{
    public ?Closure $resolveType { get; }
}
