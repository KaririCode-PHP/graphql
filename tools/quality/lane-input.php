<?php

declare(strict_types=1);

/*
 * The workload of the lane graphql-input, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): a mutation carries its input as
 * variables, which the executor coerces through input objects, lists, enums
 * and scalars before it runs a field. Devkit passes the number of passes in
 * $argv[1] and counts the instructions of one steady pass. A pass serves 200
 * mutations, each built as a parser builds its operation model, with an input
 * object of seven fields, a nested input object and three lists; the field
 * answers what it stored. One request in ten sends a status the enum does not
 * define, which the client reads as BAD_USER_INPUT. A run whose totals differ
 * from the expected ones fails.
 */

namespace KaririCode\GraphQL\Tools\Quality;

use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Enum\OperationType;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// the coercion, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 200;

$meta = new InputObjectType('MetaInput', [
    new Argument('slug', new NonNullType('String')),
    new Argument('priority', 'Int', defaultValue: 0),
    new Argument('labels', new ListType(new NonNullType('String'))),
]);
$input = new InputObjectType('PostInput', [
    new Argument('title', new NonNullType('String')),
    new Argument('body', new NonNullType('String')),
    new Argument('tags', new NonNullType(new ListType(new NonNullType('String')))),
    new Argument('authorId', new NonNullType('ID')),
    new Argument('status', 'Status', defaultValue: 'DRAFT'),
    new Argument('score', 'Float'),
    new Argument('meta', new NonNullType('MetaInput')),
]);
$post = new ObjectType('Post', [
    new FieldDefinition('id', new NonNullType('ID')),
    new FieldDefinition('title', new NonNullType('String')),
    new FieldDefinition('tags', new NonNullType(new ListType(new NonNullType('String')))),
    new FieldDefinition('status', new NonNullType('Status')),
    new FieldDefinition('slug', new NonNullType('String')),
    new FieldDefinition('priority', new NonNullType('Int')),
    new FieldDefinition('notified', new NonNullType('Int')),
]);
$mutation = new ObjectType('Mutation', [
    new FieldDefinition(
        'createPost',
        new NonNullType('Post'),
        [new Argument('input', new NonNullType('PostInput')), new Argument('notify', new ListType(new NonNullType('ID')))],
        resolver: static fn(mixed $root, array $arguments): array => [
            'id' => 5000 + strlen($arguments['input']['title']),
            'title' => $arguments['input']['title'],
            'tags' => $arguments['input']['tags'],
            'status' => $arguments['input']['status'],
            'slug' => $arguments['input']['meta']['slug'],
            'priority' => $arguments['input']['meta']['priority'],
            'notified' => count($arguments['notify'] ?? []),
        ],
    ),
]);
$schema = new Schema(
    query: new ObjectType('Query', [new FieldDefinition('ready', 'Boolean', resolver: static fn(): bool => true)]),
    mutation: $mutation,
    types: [$meta, $input, $post, new EnumType('Status', ['DRAFT', 'PUBLISHED', 'ARCHIVED'])],
);
$executor = new Executor($schema);

// mutation Publish($input: PostInput!, $notify: [ID!]) {
//   createPost(input: $input, notify: $notify) { id title tags status slug priority notified } }
$operation = static fn(): Operation => new Operation(OperationType::Mutation, [
    new Field('createPost', ['input' => new Variable('input'), 'notify' => new Variable('notify')], [
        new Field('id'),
        new Field('title'),
        new Field('tags'),
        new Field('status'),
        new Field('slug'),
        new Field('priority'),
        new Field('notified'),
    ]),
], 'Publish', [new VariableDefinition('input', new NonNullType('PostInput')), new VariableDefinition('notify', new ListType(new NonNullType('ID')))]);

$requests = [];
for ($i = 0; $i < LANE_REQUESTS; ++$i) {
    $requests[] = [
        'input' => [
            'title' => 'A post about coercion, part ' . $i,
            'body' => str_repeat('Lorem ipsum dolor sit amet. ', 12),
            'tags' => ['php', 'graphql', 'tag-' . ($i % 7)],
            'authorId' => (string) (1 + $i % 50),
            'status' => match (true) {
                $i % 10 === 9 => 'DELETED',
                $i % 3 === 0 => 'PUBLISHED',
                default => 'DRAFT',
            },
            'score' => $i / 10,
            'meta' => ['slug' => 'post-' . $i, 'labels' => ['news', 'tech']],
        ],
        'notify' => ['1', '2', 3],
    ];
}

$passes = (int) ($argv[1] ?? 1);
$totals = ['created' => 0, 'notified' => 0, 'rejected' => 0, 'bytes' => 0];

for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($requests as $variables) {
        $response = $executor->execute($operation(), $variables)->toResponse();
        $created = $response['data']['createPost'] ?? null;
        $rejected = array_filter($response['errors'] ?? [], static fn(array $error): bool => ($error['extensions']['code'] ?? '') === 'BAD_USER_INPUT');

        $totals['created'] += $created === null ? 0 : 1;
        $totals['notified'] += $created['notified'] ?? 0;
        $totals['rejected'] += count($rejected);
        $totals['bytes'] += strlen(json_encode($response, JSON_THROW_ON_ERROR));
    }
}

$expected = ['created' => 180, 'notified' => 540, 'rejected' => 20];

foreach ($expected as $total => $count) {
    if ($totals[$total] !== $count * $passes) {
        fwrite(STDERR, sprintf("graphql-input: %s over %d passes: %s\n", json_encode($totals), $passes, $total));
        exit(1);
    }
}
