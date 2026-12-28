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
 * same value and may differ. Simplified from the specification: the
 * sub-selections of merged fields and their response shapes are not
 * compared (ADR-007).
 *
 * Preconditions: none.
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
        $first = [];

        foreach ($this->flatten($parent, $selections) as [$field, $type]) {
            $key = $field->responseKey();

            if (!array_key_exists($key, $first)) {
                $first[$key] = [$field, $type];

                continue;
            }

            [$other, $otherType] = $first[$key];

            if ($type instanceof ObjectType && $otherType instanceof ObjectType && $type !== $otherType) {
                continue;
            }

            if ($other->name !== $field->name) {
                $this->context->error("Fields \"{$key}\" conflict because \"{$other->name}\" and \"{$field->name}\" are different fields. Use different aliases on the fields to fetch both if this was intentional.", $field->location);
            } elseif (!self::same($other->arguments, $field->arguments)) {
                $this->context->error("Fields \"{$key}\" conflict because they have differing arguments. Use different aliases on the fields to fetch both if this was intentional.", $field->location);
            }
        }
    }

    /**
     * @param list<Selection> $selections
     *
     * @return list<array{Field, CompositeType}>
     */
    private function flatten(CompositeType $parent, array $selections): array
    {
        $fields = [];

        foreach ($selections as $selection) {
            if ($selection instanceof Field) {
                $fields[] = [$selection, $parent];
            } elseif ($selection instanceof InlineFragment) {
                $type = $selection->typeCondition === null ? $parent : $this->schema->type($selection->typeCondition);
                array_push($fields, ...$this->flatten($type instanceof CompositeType ? $type : $parent, $selection->selectionSet));
            }
        }

        return $fields;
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
