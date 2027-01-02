<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Contract\CompositeType;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\ObjectType;

// ── Validation: MergeChecker ─────────────────────────────────────────
// Fields with one response key must be the same field.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks the fields of one selection set, inline fragments included,
 * that share a response key: the executor merges them and resolves the
 * first, so they must select the same field with the same arguments. Two
 * fields whose parents are different object types never apply to the
 * same value and may differ. A field that conflicts is reported once.
 * Simplified from the specification: the sub-selections of merged fields
 * and their response shapes are not compared (ADR-007). In each scope a
 * field is compared with the first of its key and type, and with the first
 * of each type whose values may be its own: for an object type those are
 * the interfaces and unions, for one of these every type.
 *
 * Preconditions: the operation is within the limits (LimitChecker ran):
 * the check recurses as deep as the fragments and the arguments nest.
 *
 * Thread-safety: immutable; reports into the context of one validation.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Core\Validation\Context;
 * use KaririCode\GraphQL\Core\Validation\MergeChecker;
 *
 * $query = new ObjectType('Query', [new FieldDefinition('order', 'Int', [new Argument('id', 'ID')])]);
 * $context = new Context();
 *
 * // { order(id: 1) order(id: 2) }
 * (new MergeChecker(new Schema($query), $context))->check($query, [
 *     new Field('order', ['id' => 1]),
 *     new Field('order', ['id' => 2]),
 * ]);
 *
 * assert(str_contains($context->errors()[0]->message, 'they have differing arguments'));
 * ```
 *
 * References: GraphQL October 2021 §5.3.2 (field selection merging).
 *
 * @api
 */
final readonly class MergeChecker
{
    public function __construct(
        private Schema $schema,
        private Context $context,
    ) {}

    /** @param list<Selection> $selections */
    public function check(CompositeType $parent, array $selections): void
    {
        if (self::areDistinct($selections)) {
            return;
        }

        $fields = [];
        $this->flatten(parent: $parent, selections: $selections, scopes: [0], fields: $fields);
        $first = [];
        $abstract = [];

        foreach ($fields as $entry) {
            [$field, $type, $scopes] = $entry;
            $key = $field->responseKey();
            $conflict = null;

            foreach ($scopes as $scope) {
                $place = $scope . ':' . $key;
                $id = spl_object_id($type);
                // The first field of each type: a later one of its type that agrees with it conflicts with the same fields
                $first[$place][$id] ??= $field;
                if (!$type instanceof ObjectType) {
                    $abstract[$place][$id] ??= $field;
                }

                $others = $type instanceof ObjectType ? [$first[$place][$id], ...$abstract[$place] ?? []] : $first[$place];

                foreach ($others as $other) {
                    $conflict ??= self::conflict($other, $field);
                }
            }

            if ($conflict !== null) {
                $this->context->error("Fields \"{$key}\" conflict because {$conflict}. Use different aliases on the fields to fetch both if this was intentional.", $field->location);
            }
        }
    }

    /**
     * Fields only, each with a response key of its own: nothing to merge.
     *
     * @param list<Selection> $selections
     */
    private static function areDistinct(array $selections): bool
    {
        $keys = [];

        foreach ($selections as $selection) {
            if (!$selection instanceof Field || isset($keys[$selection->alias ?? $selection->name])) {
                return false;
            }

            $keys[$selection->alias ?? $selection->name] = true;
        }

        return true;
    }

    /**
     * Lists the fields in document order, each with its scopes: the selection
     * set and the inline fragments that hold it. A field is compared with the
     * first of its key and of each type in each scope, so a scope is known by
     * the position of its first field, and fragments that start together are one
     * scope.
     *
     * @param list<Selection> $selections
     * @param non-empty-list<int> $scopes
     * @param list<array{Field, CompositeType, non-empty-list<int>}> $fields
     */
    private function flatten(CompositeType $parent, array $selections, array $scopes, array &$fields): void
    {
        foreach ($selections as $selection) {
            if ($selection instanceof Field) {
                $fields[] = [$selection, $parent, $scopes];
            } elseif ($selection instanceof InlineFragment) {
                $type = $selection->typeCondition === null ? $parent : $this->schema->type($selection->typeCondition);
                $start = count($fields);
                $this->flatten(
                    parent: $type instanceof CompositeType ? $type : $parent,
                    selections: $selection->selectionSet,
                    scopes: $scopes[count($scopes) - 1] === $start ? $scopes : [...$scopes, $start],
                    fields: $fields,
                );
            }
        }
    }

    /** Why two fields of one response key cannot merge, or null when they can. */
    private static function conflict(Field $first, Field $second): ?string
    {
        if ($first === $second) {
            return null;
        }

        if ($first->name !== $second->name) {
            return "\"{$first->name}\" and \"{$second->name}\" are different fields";
        }

        return self::same($first->arguments, $second->arguments) ? null : 'they have differing arguments';
    }

    /** Structural equality of two argument values, variables and enum literals by name. */
    private static function same(mixed $left, mixed $right): bool
    {
        if (is_array($left) && is_array($right)) {
            if (array_keys($left) !== array_keys($right)) {
                return false;
            }

            /** @var mixed $value Psalm reports a mixed assignment without it; argument literals hold any values (E-077). */
            foreach ($left as $key => $value) {
                if (!self::same($value, $right[$key])) {
                    return false;
                }
            }

            return true;
        }

        if (($left instanceof Variable && $right instanceof Variable) || ($left instanceof EnumLiteral && $right instanceof EnumLiteral)) {
            return $left->name === $right->name;
        }

        return $left === $right;
    }
}
