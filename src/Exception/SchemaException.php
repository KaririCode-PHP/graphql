<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

// ── Exception: SchemaException ───────────────────────────────────────
// The type system is not a valid GraphQL schema (codes 2601–2612).
// ─────────────────────────────────────────────────────────────────────

/**
 * The type system is not a valid GraphQL schema: a bad or reserved name, a
 * type defined twice or never defined, an output type where an input type
 * belongs or the reverse, an empty type, a union member that is not an
 * object type, an interface an object does not implement as the
 * specification requires. Thrown while types and the schema are built, so
 * a broken schema never serves a request.
 *
 * Implemented by the final failures DuplicateMemberException (GQL_2605),
 * DuplicateTypeException (GQL_2603), EmptyTypeException (GQL_2606),
 * InvalidImplementationException (GQL_2611), InvalidInterfaceException
 * (GQL_2610), InvalidTypeSystemNameException (GQL_2601),
 * InvalidUnionMemberException (GQL_2609), NestedNonNullException
 * (GQL_2612), NotAnInputTypeException (GQL_2608), NotAnOutputTypeException
 * (GQL_2607), ReservedTypeSystemNameException (GQL_2602),
 * UnknownTypeException (GQL_2604). Since 6.0.0 it is an interface: each
 * failure is its own final class (ADR-009), and a catch of this name keeps
 * working.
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
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\GqlCode;
 * use KaririCode\GraphQL\Exception\SchemaException;
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('__total', 'Int')]));
 * } catch (SchemaException $refused) {
 *     assert($refused->errorCode === GqlCode::ReservedTypeSystemName);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
interface SchemaException extends GraphQLException {}
