<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use Throwable;

// ── Contract: ClientSafe ─────────────────────────────────────────────
// An exception whose message may be sent to the client.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks an exception a resolver may throw to report a failure to the
 * client: the response error carries clientMessage() and extensions().
 * An exception of a kariricode/contract family the caller can act on keeps
 * its category, and a Validation, Protocol or NotFound one its message too
 * (ADR-008). Any other becomes "Internal server error."; the executor's
 * onError callback receives every one.
 *
 * Preconditions: clientMessage() and extensions() hold nothing secret.
 *
 * Thread-safety: implementations are exceptions, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Contract\ClientSafe;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * final class OrderNotFound extends DomainException implements ClientSafe
 * {
 *     public function clientMessage(): string { return 'Order not found.'; }
 *     public function extensions(): array { return ['code' => 'NOT_FOUND']; }
 * }
 *
 * $schema = new Schema(new ObjectType('Query', [
 *     new FieldDefinition('total', 'Int', resolver: static fn () => throw new OrderNotFound('row 7')),
 * ]));
 * $query = new Operation(OperationType::Query, [new Field('total')]);
 * $result = (new Executor($schema))->execute($query);
 *
 * assert($result->errors[0]->message === 'Order not found.');
 * assert($result->errors[0]->extensions === ['code' => 'NOT_FOUND']);
 * ```
 *
 * References: OWASP ASVS 5.0 V16.5.1 (generic errors to the consumer);
 * GraphQL October 2021 §7.1.2 (errors); ADR-005.
 *
 * @api
 */
interface ClientSafe extends Throwable
{
    /** The message the response error carries. */
    public function clientMessage(): string;

    /** @return array<string, mixed> the "extensions" entry of the response error, such as a "code" */
    public function extensions(): array;
}
