<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

// ── Exception: InvalidOperationException ─────────────────────────────
// The operation document breaks the GraphQL syntax (codes 2630–2632).
// ─────────────────────────────────────────────────────────────────────

/**
 * The operation document breaks the GraphQL language: a name that is not a
 * GraphQL name, an empty selection set, a source location before line 1.
 *
 * Implemented by the final failures EmptySelectionSetException (GQL_2631),
 * InvalidDocumentNameException (GQL_2630), InvalidLocationException
 * (GQL_2632). Since 6.0.0 it is an interface: each failure is its own
 * final class (ADR-009), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $field = new Field(name: $name);
 *     } catch (InvalidOperationException) {
 *         return $badRequest;
 *     }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
interface InvalidOperationException extends GraphQLException {}
