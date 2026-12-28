<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Contract\ClientSafe;
use KaririCode\GraphQL\Contract\LeafType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Error\ValuePrinter;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
use Throwable;

// ── Validation: ValueValidator ───────────────────────────────────────
// Literal argument values against their input types.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks a literal value written in the operation against the input type
 * of its position: null only where null is allowed, lists item by item
 * (a single value stands for a list of one), input objects with known
 * fields and every required field present, enum values as enum literals
 * the enum defines, scalars as values the scalar parses. A Variable is
 * not checked here: its usage, with the type of the position, is
 * recorded for VariableValidator.
 *
 * Preconditions: the type names used are defined in the schema.
 *
 * Thread-safety: immutable; reports into the context of one validation.
 *
 * Side effects: none, if the custom scalars' parsers have none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\InputObjectType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Core\Validation\Context;
 * use KaririCode\GraphQL\Core\Validation\ValueValidator;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $context = new Context();
 * $filter = new InputObjectType('OrderFilter', [new Argument('first', 'Int')]);
 *
 * (new ValueValidator($schema, $context))->validate(
 *     value: ['first' => 'ten'],
 *     type: $filter,
 *     locationDefault: false,
 *     location: null,
 * );
 *
 * assert(str_contains($context->errors()[0]->message, 'found "ten"'));
 * ```
 *
 * References: GraphQL October 2021 §5.6.1 (values of correct type) and
 * §5.6.4 (input object required fields).
 *
 * @api
 */
final readonly class ValueValidator
{
    public function __construct(
        private Schema $schema,
        private Context $context,
    ) {}

    public function validate(mixed $value, Type|string $type, bool $locationDefault, ?Location $location): void
    {
        $type = $this->schema->resolve($type);

        if ($value instanceof Variable) {
            $this->context->use(new VariableUsage(name: $value->name, type: $type, hasLocationDefault: $locationDefault, location: $location));
        } else {
            $this->literal(value: $value, type: $type, location: $location);
        }
    }

    /** A literal (not a variable) against its type; nested values go back through validate(). */
    private function literal(mixed $value, Type $type, ?Location $location): void
    {
        if ($type instanceof NonNullType) {
            if ($value === null) {
                $this->context->error('Expected value of type "' . Notation::of($type) . '", found null.', $location);
            } else {
                $this->literal(value: $value, type: $this->schema->resolve($type->ofType), location: $location);
            }
        } elseif ($value !== null) {
            $this->nullable(value: $value, type: $type, location: $location);
        }
    }

    private function nullable(mixed $value, Type $type, ?Location $location): void
    {
        if ($type instanceof ListType) {
            $this->list(value: $value, type: $type, location: $location);
        } elseif ($type instanceof InputObjectType) {
            $this->object(value: $value, type: $type, location: $location);
        } elseif ($type instanceof EnumType) {
            $this->enum(value: $value, type: $type, location: $location);
        } elseif ($type instanceof LeafType) {
            $this->scalar(value: $value, type: $type, location: $location);
        } else {
            $this->context->error('Expected an input type, found "' . Notation::of($type) . '".', $location);
        }
    }

    private function list(mixed $value, ListType $type, ?Location $location): void
    {
        /** @var mixed $item Psalm reports a mixed assignment without it; a list literal holds any literals (E-077). */
        foreach (is_array($value) && array_is_list($value) ? $value : [$value] as $item) {
            $this->validate(value: $item, type: $type->ofType, locationDefault: false, location: $location);
        }
    }

    private function object(mixed $value, InputObjectType $type, ?Location $location): void
    {
        if (is_array($value) && ($value === [] || !array_is_list($value))) {
            $this->fields(value: $value, type: $type, location: $location);

            return;
        }

        $this->context->error("Expected value of type \"{$type->name}\", found " . ValuePrinter::print($value) . '.', $location);
    }

    /** @param array<array-key, mixed> $value */
    private function fields(array $value, InputObjectType $type, ?Location $location): void
    {

        /** @var mixed $fieldValue Psalm reports a mixed assignment without it; an input object literal holds any literals (E-077). */
        foreach ($value as $name => $fieldValue) {
            $field = $type->field((string) $name);

            if ($field === null) {
                $this->context->error("Field \"{$name}\" is not defined by type \"{$type->name}\".", $location);

                continue;
            }

            $this->validate(value: $fieldValue, type: $field->type, locationDefault: $field->hasDefault(), location: $location);
        }

        foreach ($type->fields as $field) {
            if ($field->isRequired() && !array_key_exists($field->name, $value)) {
                $this->context->error("Field \"{$type->name}.{$field->name}\" of required type \"" . Notation::of($field->type) . '" was not provided.', $location);
            }
        }
    }

    private function enum(mixed $value, EnumType $type, ?Location $location): void
    {
        if (!$value instanceof EnumLiteral) {
            $this->context->error("Enum \"{$type->name}\" cannot represent non-enum value: " . ValuePrinter::print($value) . '.', $location);
        } elseif ($type->value($value->name) === null) {
            $this->context->error("Value \"{$value->name}\" does not exist in \"{$type->name}\" enum.", $location);
        }
    }

    private function scalar(mixed $value, LeafType $type, ?Location $location): void
    {
        if ($value instanceof EnumLiteral) {
            $this->unexpected(value: $value, type: $type, why: '.', location: $location);

            return;
        }

        try {
            $type->parseValue($value);
        } catch (Throwable $error) {
            $this->unexpected(value: $value, type: $type, why: $error instanceof ClientSafe ? '; ' . $error->clientMessage() : '.', location: $location);
        }
    }

    private function unexpected(mixed $value, LeafType $type, string $why, ?Location $location): void
    {
        $this->context->error("Expected value of type \"{$type->name}\", found " . ValuePrinter::print($value) . $why, $location);
    }
}
