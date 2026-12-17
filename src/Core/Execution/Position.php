<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Core\Language\Location;

// ── Execution: Position ──────────────────────────────────────────────
// Where in the response a value is being completed.
// ─────────────────────────────────────────────────────────────────────

/**
 * Pairs the ResolveInfo of a field with the response path of the value
 * being completed: the field's path, or the path of an item inside a
 * list the field returned.
 *
 * @internal
 *
 * Preconditions: the info describes the field the path starts with.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $item = $position->at(2); // path [..., 'friends', 2]
 *
 * References: GraphQL October 2021 §7.1.2 (response path).
 */
final readonly class Position
{
    /** @param list<string|int> $path */
    public function __construct(
        public ResolveInfo $info,
        public array $path,
    ) {}

    public function at(int $index): self
    {
        return new self($this->info, [...$this->path, $index]);
    }

    /** "Parent.field", for messages. */
    public function field(): string
    {
        return $this->info->parentType->name . '.' . $this->info->fieldName;
    }

    /** @return list<Location> */
    public function locations(): array
    {
        $location = $this->info->fields[0]->location;

        return $location === null ? [] : [$location];
    }
}
