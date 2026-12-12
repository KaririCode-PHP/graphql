<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: SchemaException ───────────────────────────────────────
// The type system is not a valid GraphQL schema (codes 2601–2612).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a type system that GraphQL does not allow: a bad or reserved
 * name, a type defined twice or never defined, an output type where an
 * input type belongs or the reverse, an empty type, a union member that
 * is not an object type, an interface an object does not implement as
 * the specification requires. Thrown while types and the schema are
 * built, so a broken schema never serves a request.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw SchemaException::unknownType('Usr', 'field Query.user');
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10
 * (type validation); ADR-004.
 *
 * @api
 */
final class SchemaException extends ConfigurationBase implements GraphQLException
{
    public static function invalidName(string $kind, string $name): self
    {
        return new self(GqlCode::InvalidTypeSystemName, ucfirst($kind) . ' name ' . self::quote($name) . ' is not a GraphQL name: a letter or "_" followed by letters, digits or "_".');
    }

    public static function reservedName(string $kind, string $name): self
    {
        return new self(GqlCode::ReservedTypeSystemName, ucfirst($kind) . ' name ' . self::quote($name) . ' is reserved: names starting with "__" belong to introspection, and enum values cannot be true, false or null.');
    }

    public static function duplicateType(string $name): self
    {
        return new self(GqlCode::DuplicateType, 'Type ' . self::quote($name) . ' is defined more than once.');
    }

    public static function unknownType(string $name, string $where): self
    {
        return new self(GqlCode::UnknownType, 'Type ' . self::quote($name) . " referenced by {$where} is not defined in the schema.");
    }

    public static function duplicateMember(string $kind, string $owner, string $name): self
    {
        return new self(GqlCode::DuplicateMember, ucfirst($kind) . ' ' . self::quote($name) . " is defined more than once in {$owner}.");
    }

    public static function emptyType(string $kind, string $name): self
    {
        $member = match ($kind) {
            'enum' => 'value',
            'union' => 'member type',
            default => 'field',
        };

        return new self(GqlCode::EmptyType, ucfirst($kind) . ' ' . self::quote($name) . " must define at least one {$member}.");
    }

    public static function notAnOutputType(string $where, string $type): self
    {
        return new self(GqlCode::NotAnOutputType, "The type of {$where} must be an output type; " . self::quote($type) . ' is an input object.');
    }

    public static function notAnInputType(string $where, string $type): self
    {
        return new self(GqlCode::NotAnInputType, "The type of {$where} must be an input type; " . self::quote($type) . ' is an object, interface or union.');
    }

    public static function invalidUnionMember(string $union, string $member): self
    {
        return new self(GqlCode::InvalidUnionMember, 'Union ' . self::quote($union) . ' can only include object types; ' . self::quote($member) . ' is not one.');
    }

    public static function invalidInterface(string $type, string $interface): self
    {
        return new self(GqlCode::InvalidInterface, 'Type ' . self::quote($type) . ' can only implement interfaces; ' . self::quote($interface) . ' is not one.');
    }

    public static function invalidImplementation(string $type, string $interface, string $reason): self
    {
        return new self(GqlCode::InvalidImplementation, 'Type ' . self::quote($type) . ' does not implement interface ' . self::quote($interface) . ": {$reason}.");
    }

    public static function nestedNonNull(): self
    {
        return new self(GqlCode::NestedNonNull, 'A non-null type cannot wrap another non-null type.');
    }
}
