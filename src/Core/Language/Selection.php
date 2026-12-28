<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

// ── Language: Selection ──────────────────────────────────────────────
// A member of a selection set: a field or an inline fragment.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks what a selection set holds. A named fragment spread is not part
 * of the model: a parser expands each spread into an InlineFragment with
 * the fragment's type condition, which executes the same way (ADR-001).
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\InlineFragment;
 * use KaririCode\GraphQL\Core\Language\Selection;
 *
 * $selections = [new Field('id'), new InlineFragment([new Field('title')], typeCondition: 'Post')];
 *
 * $plain = static fn (Selection $selection): bool => $selection->directives === [];
 *
 * assert(array_all($selections, $plain));
 * ```
 *
 * References: GraphQL October 2021 §2.4 (selection sets) and §2.8
 * (fragments).
 *
 * @api
 */
interface Selection
{
    /** @var list<Directive> */
    public array $directives { get; }
}
