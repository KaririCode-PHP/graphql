<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;
use KaririCode\GraphQL\Exception\EmptySelectionSetException;

// ── Language: InlineFragment ─────────────────────────────────────────
// A selection set that applies when the value has a given type.
// ─────────────────────────────────────────────────────────────────────

/**
 * Groups selections under an optional type condition: they apply when
 * the object type of the value is the condition, implements it (an
 * interface) or belongs to it (a union). Without a condition they always
 * apply, which with @skip or @include lets a group be toggled. A named
 * fragment spread becomes one of these, with the fragment's condition.
 *
 * Preconditions: the selection set is not empty and the condition
 * follows the GraphQL name syntax; InvalidOperationException otherwise.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new InlineFragment([new Field('title')], typeCondition: 'Post');
 *
 * References: GraphQL October 2021 §2.8.2 (inline fragments) and
 * §6.3.2 (DoesFragmentTypeApply).
 *
 * @api
 */
final readonly class InlineFragment implements Selection
{
    /**
     * @param list<Selection> $selectionSet
     * @param list<Directive> $directives
     */
    public function __construct(
        public array $selectionSet,
        public ?string $typeCondition = null,
        public array $directives = [],
    ) {
        if ($selectionSet === []) {
            throw EmptySelectionSetException::ofInlineFragment();
        }

        if ($typeCondition !== null) {
            Name::check(DocumentElement::TypeCondition, $typeCondition);
        }
    }
}
