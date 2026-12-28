<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Contract\AbstractType;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\ObjectType;

// ── Execution: FieldCollector ────────────────────────────────────────
// CollectFields: the fields to execute for one object type.
// ─────────────────────────────────────────────────────────────────────

/**
 * Groups the fields of a selection set by response key for a given
 * object type, in document order: a selection under @skip(if: true) or
 * under @include(if: false) is left out, and an inline fragment
 * contributes its fields only when its type condition applies to the
 * object type (the same type, an interface it implements, a union that
 * includes it).
 * Fields with one response key merge, and the executor resolves them
 * once.
 *
 * Preconditions: the selections passed validation.
 *
 * Thread-safety: immutable; one per execution.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\FieldCollector;
 * use KaririCode\GraphQL\Core\Language\Directive;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Variable;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $query = new ObjectType('Query', [new FieldDefinition('total', 'Int')]);
 * $collector = new FieldCollector(new Schema($query), variables: ['withTax' => false]);
 *
 * $fields = $collector->collect($query, [
 *     new Field('total'),
 *     new Field('total', alias: 'gross', directives: [
 *         new Directive('include', ['if' => new Variable('withTax')]),
 *     ]),
 * ]);
 *
 * assert(array_keys($fields) === ['total']);
 * ```
 *
 * References: GraphQL October 2021 §6.3.2 (CollectFields,
 * DoesFragmentTypeApply) and §3.13 (@skip, @include).
 *
 * @api
 */
final readonly class FieldCollector
{
    /** @param array<string, mixed> $variables */
    public function __construct(
        private Schema $schema,
        private array $variables,
    ) {}

    /**
     * @param list<Selection> $selections
     *
     * @return array<string, non-empty-list<Field>>
     */
    public function collect(ObjectType $type, array $selections): array
    {
        $fields = [];
        $this->into(type: $type, selections: $selections, fields: $fields);

        return $fields;
    }

    /**
     * The merged sub-selections of the fields of one response key.
     *
     * @param list<Field> $nodes
     *
     * @return array<string, non-empty-list<Field>>
     */
    public function subfields(ObjectType $type, array $nodes): array
    {
        $fields = [];

        foreach ($nodes as $node) {
            if ($node->selectionSet !== null) {
                $this->into(type: $type, selections: $node->selectionSet, fields: $fields);
            }
        }

        return $fields;
    }

    /**
     * @param list<Selection> $selections
     * @param array<string, non-empty-list<Field>> $fields
     */
    private function into(ObjectType $type, array $selections, array &$fields): void
    {
        foreach ($selections as $selection) {
            if (!$this->included($selection->directives)) {
                continue;
            }

            if ($selection instanceof Field) {
                $fields[$selection->responseKey()][] = $selection;
            } elseif ($selection instanceof InlineFragment && $this->applies($type, $selection->typeCondition)) {
                $this->into(type: $type, selections: $selection->selectionSet, fields: $fields);
            }
        }
    }

    private function applies(ObjectType $type, ?string $condition): bool
    {
        if ($condition === null || $condition === $type->name) {
            return true;
        }

        $conditionType = $this->schema->type($condition);

        return $conditionType instanceof AbstractType && $this->schema->isPossibleType($conditionType, $type);
    }

    /** @param list<Directive> $directives */
    private function included(array $directives): bool
    {
        foreach ($directives as $directive) {
            $condition = $this->condition($directive);

            if (($directive->name === 'skip' && $condition) || ($directive->name === 'include' && !$condition)) {
                return false;
            }
        }

        return true;
    }

    private function condition(Directive $directive): bool
    {
        /** @var mixed $value Psalm reports a mixed assignment without it; the if argument of @skip and @include is any literal, checked below (E-077). */
        $value = $directive->arguments['if'] ?? false;

        if ($value instanceof Variable) {
            /** @var mixed $value Psalm reports a mixed assignment without it; a variable holds any coerced value, checked below (E-077). */
            $value = $this->variables[$value->name] ?? false;
        }

        return $value === true;
    }
}
