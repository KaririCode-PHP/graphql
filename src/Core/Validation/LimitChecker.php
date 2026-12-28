<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;

use function count;
use function is_array;

// ── Validation: LimitChecker ─────────────────────────────────────────
// Rejects an operation deeper or larger than the limits allow.
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects an operation that exceeds a limit: fields nested more than
 * `maxDepth` levels deep; more than `maxFields` selections, fields and
 * inline fragments counted alike; more inline fragments on one path than
 * twice `maxDepth`; more than `maxValues` values in arguments, directives
 * and variable defaults, each member of a list or input object and each
 * directive counted; an argument value or variable default nested more than
 * 512 levels deep, the nesting json_decode() reads by default; a variable
 * type with more than 32 list and non-null wrappers; or a name longer than
 * `maxNameLength` characters, of which the first one met is reported. It runs
 * before any other rule, visits at most `maxFields` selections and
 * `maxValues` values and follows nothing past a limit, so the walks after
 * it go no further than that.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Validation\LimitChecker;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $query = new Operation(OperationType::Query, [new Field('id'), new Field('total')]);
 *
 * $errors = (new LimitChecker(new ExecutionLimits(maxFields: 1)))->check($query);
 *
 * assert($errors[0]->message === 'The operation selects more than 1 fields.');
 * ```
 *
 * References: OWASP ASVS 5.0 V4.3.1; ADR-007, ADR-011.
 *
 * @api
 */
final readonly class LimitChecker
{
    /** A path of maxDepth fields may hold this many inline fragments per level. */
    private const int FRAGMENTS_PER_LEVEL = 2;

    /** The nesting json_decode() reads by default: a literal goes no deeper than a variable can. */
    private const int MAX_VALUE_NESTING = 512;

    /** Sixteen nested lists of non-null items. */
    private const int MAX_TYPE_WRAPPERS = 32;

    public function __construct(
        private ExecutionLimits $limits,
    ) {}

    /** @return list<GraphQLError> */
    public function check(Operation $operation): array
    {
        $allowance = new Allowance($this->limits);
        [$depth, $fragments, $size, $deepValue] = $this->measure($operation->selectionSet, $allowance);
        $deepValue = self::hasDeepDefault($operation->variables, $allowance) || $deepValue;
        $deepType = self::hasDeepType($operation->variables, $allowance);
        $maxFragments = $this->limits->maxDepth * self::FRAGMENTS_PER_LEVEL;
        $errors = [];

        if ($depth > $this->limits->maxDepth) {
            $errors[] = GraphQLError::validation("The operation nests fields more than {$this->limits->maxDepth} levels deep.");
        }

        if ($fragments > $maxFragments) {
            $errors[] = GraphQLError::validation("The operation nests inline fragments more than {$maxFragments} levels deep.");
        }

        if ($size > $this->limits->maxFields) {
            $errors[] = GraphQLError::validation("The operation selects more than {$this->limits->maxFields} fields.");
        }

        if ($allowance->isExceeded()) {
            $errors[] = GraphQLError::validation("The operation holds more than {$this->limits->maxValues} values.");
        }

        if ($deepValue) {
            $errors[] = GraphQLError::validation('The operation nests a value more than ' . self::MAX_VALUE_NESTING . ' levels deep.');
        }

        if ($deepType) {
            $errors[] = GraphQLError::validation('The operation wraps a variable type more than ' . self::MAX_TYPE_WRAPPERS . ' times.');
        }

        if ($allowance->longName !== null) {
            $errors[] = GraphQLError::validation("The name \"{$allowance->longName}\" is longer than {$this->limits->maxNameLength} characters.");
        }

        return $errors;
    }

    /**
     * Visits the selections with a list of the sets still open instead of
     * recursion, and opens no set past a limit.
     *
     * @param list<Selection> $selections
     *
     * @return array{int, int, int, bool} the deepest field level, the most fragments on one path, the
     *                                    selections counted, and whether an argument value is nested too deep
     */
    private function measure(array $selections, Allowance $allowance): array
    {
        $open = [[$selections, 1, 0]];
        $depth = 1;
        $fragments = 0;
        $size = 0;
        $deepValue = false;

        while (($set = array_pop($open)) !== null) {
            foreach ($set[0] as $selection) {
                if (++$size > $this->limits->maxFields) {
                    return [$depth, $fragments, $size, $deepValue];
                }

                $allowance->selection($selection);

                if ($selection instanceof Field && $selection->selectionSet === null && $selection->arguments === [] && $selection->directives === []) {
                    continue;
                }

                $deepValue = self::hasDeepArgument($selection, $allowance) || $deepValue;
                $inner = self::inner(selection: $selection, level: $set[1], fragments: $set[2]);
                $depth = max($depth, $inner[1]);
                $fragments = max($fragments, $inner[2]);

                if ($this->allows($inner[1], $inner[2])) {
                    $open[] = $inner;
                }
            }
        }

        return [$depth, $fragments, $size, $deepValue];
    }

    private function allows(int $level, int $fragments): bool
    {
        return $level <= $this->limits->maxDepth && $fragments <= $this->limits->maxDepth * self::FRAGMENTS_PER_LEVEL;
    }

    /** @return array{list<Selection>, int, int} the selections inside this one, their level and the fragments around them */
    private static function inner(Selection $selection, int $level, int $fragments): array
    {
        return match (true) {
            $selection instanceof Field && $selection->selectionSet !== null => [$selection->selectionSet, $level + 1, $fragments],
            $selection instanceof InlineFragment => [$selection->selectionSet, $level, $fragments + 1],
            default => [[], $level, $fragments],
        };
    }

    private static function hasDeepArgument(Selection $selection, Allowance $allowance): bool
    {
        if ($selection instanceof Field && $selection->arguments !== [] && self::nests(value: $selection->arguments, levels: self::MAX_VALUE_NESTING, allowance: $allowance)) {
            return true;
        }

        $allowance->spend(count($selection->directives));

        foreach ($allowance->isExceeded() ? [] : $selection->directives as $directive) {
            $allowance->name($directive->name);

            if (self::nests(value: $directive->arguments, levels: self::MAX_VALUE_NESTING, allowance: $allowance)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<VariableDefinition> $variables */
    private static function hasDeepDefault(array $variables, Allowance $allowance): bool
    {
        foreach ($variables as $variable) {
            if ($variable->hasDefault() && self::nests(value: [$variable->defaultValue], levels: self::MAX_VALUE_NESTING, allowance: $allowance)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<VariableDefinition> $variables */
    private static function hasDeepType(array $variables, Allowance $allowance): bool
    {
        foreach ($variables as $variable) {
            $allowance->name($variable->name);
            $type = $variable->type;

            for ($wrappers = 0; $type instanceof ListType || $type instanceof NonNullType; ++$wrappers) {
                if ($wrappers === self::MAX_TYPE_WRAPPERS) {
                    return true;
                }

                $type = $type->ofType;
            }

            if (!$type instanceof Type) {
                $allowance->name($type);
            }
        }

        return false;
    }

    /**
     * Does an array hold arrays nested more than `$levels` deep? The recursion ends at that level, and
     * where the operation holds more values than it may.
     *
     * @param array<array-key, mixed> $value
     */
    private static function nests(array $value, int $levels, Allowance $allowance): bool
    {
        $allowance->spend(count($value));

        if ($allowance->isExceeded()) {
            return false;
        }

        /** @var mixed $item Psalm reports a mixed assignment without it; argument literals hold any values (E-077). */
        foreach ($value as $key => $item) {
            $allowance->member($key, $item);

            if (is_array($item) && ($levels === 0 || self::nests(value: $item, levels: $levels - 1, allowance: $allowance))) {
                return true;
            }
        }

        return false;
    }
}
