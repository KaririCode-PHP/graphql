<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Language\Variable;

use function is_string;
use function strlen;

// ── Validation: Allowance ────────────────────────────────────────────
// What one operation may still hold, while LimitChecker walks it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Counts down the values that an operation may still hold and keeps the
 * first name longer than `maxNameLength`.
 *
 * @internal
 *
 * Preconditions: none.
 *
 * Thread-safety: holds the state of one check; never shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $allowance->spend(count($arguments));
 *     $allowance->isExceeded(); // more values than maxValues
 *
 * References: OWASP ASVS 5.0 V4.3.1; ADR-011.
 */
final class Allowance
{
    /** The first name over the limit. */
    public private(set) ?string $longName = null;

    private int $values;

    private readonly int $nameLength;

    public function __construct(ExecutionLimits $limits)
    {
        $this->values = $limits->maxValues;
        $this->nameLength = $limits->maxNameLength;
    }

    public function spend(int $values): void
    {
        $this->values -= $values;
    }

    public function isExceeded(): bool
    {
        return $this->values < 0;
    }

    public function name(string $name): void
    {
        if (strlen($name) > $this->nameLength) {
            $this->longName ??= $name;
        }
    }

    /** The names a selection writes itself: of a field, its alias, or a type condition. */
    public function selection(Selection $selection): void
    {
        if ($selection instanceof Field) {
            if (strlen($selection->name) > $this->nameLength || strlen($selection->alias ?? '') > $this->nameLength) {
                $this->longName ??= strlen($selection->name) > $this->nameLength ? $selection->name : $selection->alias;
            }
        } elseif ($selection instanceof InlineFragment && $selection->typeCondition !== null) {
            $this->name($selection->typeCondition);
        }
    }

    /** One member of a list, an input object or the arguments, without the members inside it. */
    public function member(int|string $key, mixed $value): void
    {
        if (is_string($key) && strlen($key) > $this->nameLength) {
            $this->longName ??= $key;
        }

        if ($value instanceof Variable || $value instanceof EnumLiteral) {
            $this->name($value->name);
        }
    }
}
