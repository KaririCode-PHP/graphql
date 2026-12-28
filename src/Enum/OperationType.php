<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Enum;

// ── Enum: OperationType ──────────────────────────────────────────────
// query, mutation or subscription.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the three kinds of operation and what follows from each: the
 * keyword of the document, the root type it runs against, whether its
 * root fields run one after another (mutations), and the pseudo-method
 * GraphQLNormalizer gives kariricode/router.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $type = OperationType::fromKeyword('mutation');
 *
 * assert($type === OperationType::Mutation && $type->isSerial());
 * assert($type->routerMethod() === 'GRAPHQL_MUTATION');
 * ```
 *
 * References: GraphQL October 2021 §2.3 (operations) and §6.2
 * (executing operations); ADR-002.
 *
 * @api
 */
enum OperationType
{
    case Query;
    case Mutation;
    case Subscription;

    public static function fromKeyword(string $keyword): ?self
    {
        return match ($keyword) {
            'query' => self::Query,
            'mutation' => self::Mutation,
            'subscription' => self::Subscription,
            default => null,
        };
    }

    public function keyword(): string
    {
        return strtolower($this->name);
    }

    public function routerMethod(): string
    {
        return 'GRAPHQL_' . strtoupper($this->name);
    }

    /** Mutations run their root fields serially, in document order (§6.2.2). */
    public function isSerial(): bool
    {
        return $this === self::Mutation;
    }
}
