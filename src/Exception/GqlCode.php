<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

// ── Exception: GqlCode ───────────────────────────────────────────────
// Every code this package throws, inside block GQL 2600–2699.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names each failure the package can throw, inside the block
 * kariricode/exception's CODE-BLOCKS.md records for kariricode/graphql:
 * 2600–2629 the type system, 2630–2639 the operation model, 2640–2649
 * coercion, 2650–2659 execution, 2680–2689 the router normalizer,
 * 2690–2699 settings.
 *
 * ARFA 1.3 E-003: backed because getCode() reads the integer through
 * kariricode/exception's ErrorCode; every other enum of the package is
 * pure.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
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
 * use KaririCode\GraphQL\Exception\UnknownTypeException;
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('user', 'Usr')]));
 * } catch (UnknownTypeException $refused) {
 *     assert($refused->errorCode === GqlCode::UnknownType);
 * }
 * assert(isset($refused));
 * assert(GqlCode::prefix() === 'GQL' && GqlCode::UnknownType->value === 2604);
 * ```
 *
 * References: ADR-004; kariricode/exception CODE-BLOCKS.md.
 *
 * @api
 */
enum GqlCode: int implements ErrorCode
{
    case InvalidTypeSystemName = 2601;
    case ReservedTypeSystemName = 2602;
    case DuplicateType = 2603;
    case UnknownType = 2604;
    case DuplicateMember = 2605;
    case EmptyType = 2606;
    case NotAnOutputType = 2607;
    case NotAnInputType = 2608;
    case InvalidUnionMember = 2609;
    case InvalidInterface = 2610;
    case InvalidImplementation = 2611;
    case NestedNonNull = 2612;
    case InvalidDocumentName = 2630;
    case EmptySelectionSet = 2631;
    case InvalidLocation = 2632;
    case InvalidInputValue = 2640;
    case InvalidOutputValue = 2641;
    case NullForNonNullField = 2642;
    case InvalidBatchResult = 2650;
    case UnsupportedRequest = 2680;
    case InvalidSetting = 2690;

    #[\Override]
    public static function prefix(): string
    {
        return 'GQL';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(2600, 2699);
    }
}
