<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Contract\CompositeType;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Schema\TypeComparator;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Core\Type\ObjectType;

// ── Validation: SelectionValidator ───────────────────────────────────
// Fields, arguments, directives and fragments of the selection sets.
// ─────────────────────────────────────────────────────────────────────

/**
 * Walks the selection sets of an operation and checks what execution
 * relies on: each field exists on its parent type (`__typename` on every
 * composite type; introspection is not offered), its arguments are known
 * and the required ones present, with literal values of the right type;
 * leaf fields have no selection set and composite fields have one; inline
 * fragments condition on composite types that can overlap the parent;
 * only @skip and @include appear, once each, with their Boolean "if";
 * fields sharing a response key select the same field with the same
 * arguments (unless their parents are different object types). That last
 * check runs once for each selection set of a field or of the operation,
 * with the fields of its inline fragments.
 *
 * Preconditions: the operation is within the limits (LimitChecker ran):
 * the walk recurses as deep as the fields, fragments and values nest.
 *
 * Thread-safety: immutable; reports into the context of one validation.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Core\Validation\Context;
 * use KaririCode\GraphQL\Core\Validation\SelectionValidator;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $context = new Context();
 *
 * (new SelectionValidator($schema, $context))->selections($schema->query, [
 *     new Field('total', selectionSet: [new Field('cents')]),
 * ]);
 *
 * assert(count($context->errors()) === 1);   // a leaf field takes no selection set
 * ```
 *
 * References: GraphQL October 2021 §5.3 (fields), §5.4 (arguments),
 * §5.5.1–§5.5.2.3 (fragments on composite types, spread is possible) and
 * §5.7 (directives).
 *
 * @api
 */
final readonly class SelectionValidator
{
    private const array DIRECTIVES = ['skip', 'include'];

    private TypeComparator $types;

    private ValueValidator $values;

    public function __construct(
        private Schema $schema,
        private Context $context,
    ) {
        $this->types = new TypeComparator($schema);
        $this->values = new ValueValidator($schema, $context);
    }

    /** @param list<Selection> $selections */
    public function selections(CompositeType $parent, array $selections): void
    {
        $this->walk($parent, $selections);
        (new MergeChecker($this->schema, $this->context))->check($parent, $selections);
    }

    /**
     * The rules of each selection. A fragment comes back here, not through
     * selections(): the merge check of its field already covers its fields.
     *
     * @param list<Selection> $selections
     */
    private function walk(CompositeType $parent, array $selections): void
    {
        foreach ($selections as $selection) {
            $location = $selection instanceof Field ? $selection->location : null;
            $this->directives($selection->directives, $location);

            if ($selection instanceof Field) {
                $this->field($parent, $selection);
            } elseif ($selection instanceof InlineFragment) {
                $this->fragment($parent, $selection);
            }
        }
    }

    private function field(CompositeType $parent, Field $field): void
    {
        if (str_starts_with($field->name, '__')) {
            $this->metaField($parent, $field);

            return;
        }

        $definition = $parent instanceof ObjectType || $parent instanceof InterfaceType ? $parent->field($field->name) : null;

        if ($definition === null) {
            $this->context->error("Cannot query field \"{$field->name}\" on type \"{$parent->name}\".", $field->location);

            return;
        }

        $this->arguments(owner: "{$parent->name}.{$definition->name}", definition: $definition, field: $field);
        $this->subselection($definition, $field);
    }

    private function metaField(CompositeType $parent, Field $field): void
    {
        if ($field->name !== '__typename') {
            $this->context->error(
                in_array(needle: $field->name, haystack: ['__schema', '__type'], strict: true)
                    ? 'Introspection is not supported by this executor.'
                    : "Cannot query field \"{$field->name}\" on type \"{$parent->name}\".",
                $field->location,
            );

            return;
        }

        foreach (array_keys($field->arguments) as $name) {
            $this->context->error("Unknown argument \"{$name}\" on field \"{$parent->name}.__typename\".", $field->location);
        }

        if ($field->selectionSet !== null) {
            $this->context->error('Field "__typename" must not have a selection since type "String!" has no subfields.', $field->location);
        }
    }

    private function arguments(string $owner, FieldDefinition $definition, Field $field): void
    {
        /** @var mixed $value Psalm reports a mixed assignment without it; argument literals hold any values (E-077). */
        foreach ($field->arguments as $name => $value) {
            $argument = $definition->argument($name);

            if ($argument === null) {
                $this->context->error("Unknown argument \"{$name}\" on field \"{$owner}\".", $field->location);

                continue;
            }

            $this->values->validate(value: $value, type: $argument->type, locationDefault: $argument->hasDefault(), location: $field->location);
        }

        foreach ($definition->arguments as $argument) {
            if ($argument->isRequired() && !array_key_exists($argument->name, $field->arguments)) {
                $this->context->error("Field \"{$owner}\" argument \"{$argument->name}\" of type \"" . Notation::of($argument->type) . '" is required, but it was not provided.', $field->location);
            }
        }
    }

    private function subselection(FieldDefinition $definition, Field $field): void
    {
        $type = $this->schema->named($definition->type);

        if (!$type instanceof CompositeType) {
            if ($field->selectionSet !== null) {
                $this->context->error("Field \"{$field->name}\" must not have a selection since type \"" . Notation::of($definition->type) . '" has no subfields.', $field->location);
            }

            return;
        }

        if ($field->selectionSet === null) {
            $this->context->error("Field \"{$field->name}\" of type \"" . Notation::of($definition->type) . '" must have a selection of subfields.', $field->location);

            return;
        }

        $this->selections($type, $field->selectionSet);
    }

    private function fragment(CompositeType $parent, InlineFragment $fragment): void
    {
        $condition = $fragment->typeCondition;
        $type = $condition === null ? $parent : $this->schema->type($condition);

        if ($type === null) {
            $this->context->error("Unknown type \"{$condition}\".");
        } elseif (!$type instanceof CompositeType) {
            $this->context->error("Fragment cannot condition on non composite type \"{$type->name}\".");
        } elseif (!$this->types->overlap($parent, $type)) {
            $this->context->error("Fragment cannot be spread here as objects of type \"{$parent->name}\" can never be of type \"{$type->name}\".");
        } else {
            $this->walk($type, $fragment->selectionSet);
        }
    }

    /** @param list<Directive> $directives */
    private function directives(array $directives, ?Location $location): void
    {
        foreach ($directives as $directive) {
            if (!in_array(needle: $directive->name, haystack: self::DIRECTIVES, strict: true)) {
                $this->context->error("Unknown directive \"@{$directive->name}\".", $location);

                continue;
            }

            $this->condition($directive, $location);
        }

        foreach (Duplicates::of(array_map(static fn(Directive $directive): string => $directive->name, $directives)) as $name) {
            $this->context->error("The directive \"@{$name}\" can only be used once at this location.", $location);
        }
    }

    private function condition(Directive $directive, ?Location $location): void
    {
        foreach (array_keys($directive->arguments) as $name) {
            if ($name !== 'if') {
                $this->context->error("Unknown argument \"{$name}\" on directive \"@{$directive->name}\".", $location);
            }
        }

        if (!array_key_exists('if', $directive->arguments)) {
            $this->context->error("Directive \"@{$directive->name}\" argument \"if\" of type \"Boolean!\" is required, but it was not provided.", $location);

            return;
        }

        $this->values->validate(value: $directive->arguments['if'], type: new NonNullType('Boolean'), locationDefault: false, location: $location);
    }
}
