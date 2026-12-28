<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Schema\TypeComparator;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;

// ── Validation: VariableValidator ────────────────────────────────────
// Variable definitions, and the places that use them.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks the variables of an operation: names are unique, types are
 * input types the schema defines, defaults are constant values of the
 * type; every variable used is defined and every one defined is used;
 * each usage is allowed, i.e. the variable's type fits the position,
 * where a nullable variable may fill a non-null position only if the
 * variable or the position has a default.
 *
 * Preconditions: usages() runs after the selections were walked, so the
 * context holds every usage.
 *
 * Thread-safety: immutable; reports into the context of one validation.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Language\VariableDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Core\Validation\Context;
 * use KaririCode\GraphQL\Core\Validation\VariableValidator;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $context = new Context();
 * $variables = new VariableValidator($schema, $context);
 * $definitions = [new VariableDefinition('id', new NonNullType('ID'))];
 *
 * $variables->definitions($definitions);
 * // the selections are walked here, which records each use in the context
 * $variables->usages($definitions);
 *
 * assert($context->errors()[0]->message === 'Variable "$id" is never used.');
 * ```
 *
 * References: GraphQL October 2021 §5.8.1–§5.8.5 (variables).
 *
 * @api
 */
final readonly class VariableValidator
{
    private TypeComparator $types;

    public function __construct(
        private Schema $schema,
        private Context $context,
    ) {
        $this->types = new TypeComparator($schema);
    }

    /** @param list<VariableDefinition> $definitions */
    public function definitions(array $definitions): void
    {
        foreach (Duplicates::of(array_map(static fn(VariableDefinition $definition): string => $definition->name, $definitions)) as $name) {
            $this->context->error("There can be only one variable named \"\${$name}\".");
        }

        foreach ($definitions as $definition) {
            if (!$this->isKnownInputType($definition)) {
                $this->context->invalidate($definition->name);

                continue;
            }

            if ($definition->hasDefault()) {
                $this->defaultValue($definition);
            }
        }
    }

    /** @param list<VariableDefinition> $definitions */
    public function usages(array $definitions): void
    {
        $defined = [];

        foreach ($definitions as $definition) {
            $defined[$definition->name] ??= $definition;
        }

        $used = [];

        foreach ($this->context->usages() as $usage) {
            $used[$usage->name] = true;
            $definition = $defined[$usage->name] ?? null;

            if ($definition === null) {
                $this->context->error("Variable \"\${$usage->name}\" is not defined.", $usage->location);
            } elseif (!$this->context->isInvalid($usage->name) && !$this->allowed($definition, $usage)) {
                $this->context->error("Variable \"\${$usage->name}\" of type \"" . Notation::of($definition->type) . '" used in position expecting type "' . Notation::of($usage->type) . '".', $usage->location);
            }
        }

        foreach ($defined as $name => $definition) {
            if (!array_key_exists($name, $used)) {
                $this->context->error("Variable \"\${$name}\" is never used.");
            }
        }
    }

    private function isKnownInputType(VariableDefinition $definition): bool
    {
        $type = $definition->type;

        while ($type instanceof ListType || $type instanceof NonNullType) {
            $type = $type->ofType;
        }

        $name = $type instanceof NamedType ? $type->name : (is_string($type) ? $type : '');
        $known = $this->schema->type($name);

        if ($known === null || ($type instanceof NamedType && $known !== $type)) {
            $this->context->error("Unknown type \"{$name}\".");

            return false;
        }

        if (!$known instanceof InputType) {
            $this->context->error("Variable \"\${$definition->name}\" cannot be non-input type \"" . Notation::of($definition->type) . '".');

            return false;
        }

        return true;
    }

    private function defaultValue(VariableDefinition $definition): void
    {
        $scratch = new Context();
        (new ValueValidator($this->schema, $scratch))->validate(value: $definition->defaultValue, type: $definition->type, locationDefault: false, location: null);

        foreach ($scratch->errors() as $error) {
            $this->context->error("Variable \"\${$definition->name}\" has an invalid default value: {$error->message}");
        }

        if ($scratch->usages() !== []) {
            $this->context->error("Variable \"\${$definition->name}\" has a default value that uses a variable; defaults must be constant.");
        }
    }

    private function allowed(VariableDefinition $definition, VariableUsage $usage): bool
    {
        $location = $usage->type;

        if ($location instanceof NonNullType && !$definition->type instanceof NonNullType) {
            $hasDefault = $definition->hasDefault() && $definition->defaultValue !== null;

            return ($hasDefault || $usage->hasLocationDefault) && $this->types->isCompatible($definition->type, $location->ofType);
        }

        return $this->types->isCompatible($definition->type, $location);
    }
}
