<?php

declare(strict_types=1);

/*
 * The workload of the lane graphql-query, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): every GraphQL request an application
 * serves is validated, its variables are coerced and its selection set is
 * resolved and completed. Devkit passes the number of passes in $argv[1] and
 * counts the instructions of one steady pass. A pass serves 100 requests, each
 * built as a parser builds its operation model, against a blog of 60 users and
 * 120 posts: a feed of 20 posts with their tags, their author (through a
 * DataLoader made per request, as the README asks), three comments with their
 * authors, a fragment behind @include, and five users of a role given as an
 * enum variable. Each response is encoded to JSON. A run whose totals differ
 * from the expected ones fails.
 */

namespace KaririCode\GraphQL\Tools\Quality;

use KaririCode\GraphQL\Core\DataLoader\DataLoader;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Execution\Deferred;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Enum\OperationType;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// the execution, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 100;
const ROLES = ['ADMIN', 'EDITOR', 'GUEST'];

$users = [];
for ($id = 1; $id <= 60; ++$id) {
    $users[$id] = ['id' => $id, 'name' => 'User ' . $id, 'role' => ROLES[$id % 3]];
}

$posts = [];
for ($i = 0; $i < 120; ++$i) {
    $posts[] = [
        'id' => 1000 + $i,
        'title' => 'Post number ' . $i,
        'tags' => ['php', 'graphql', 'tag-' . ($i % 9)],
        'score' => $i / 8,
        'published' => $i % 4 !== 0,
        'authorId' => 1 + ($i * 7) % 60,
        'comments' => [
            ['body' => 'First comment on ' . $i, 'authorId' => 1 + ($i * 11) % 60],
            ['body' => 'Second comment on ' . $i, 'authorId' => 1 + ($i * 13) % 60],
            ['body' => 'Third comment on ' . $i, 'authorId' => 1 + ($i * 17) % 60],
            ['body' => 'Fourth comment on ' . $i, 'authorId' => 1 + ($i * 19) % 60],
        ],
    ];
}

$author = static fn(array $row, array $arguments, DataLoader $loader): Deferred => $loader->load($row['authorId']);

$user = new ObjectType('User', [
    new FieldDefinition('id', new NonNullType('ID')),
    new FieldDefinition('name', new NonNullType('String')),
    new FieldDefinition('role', new NonNullType('Role')),
]);
$comment = new ObjectType('Comment', [
    new FieldDefinition('body', new NonNullType('String')),
    new FieldDefinition('author', 'User', resolver: $author),
]);
$post = new ObjectType('Post', [
    new FieldDefinition('id', new NonNullType('ID')),
    new FieldDefinition('title', new NonNullType('String')),
    new FieldDefinition('tags', new NonNullType(new ListType(new NonNullType('String')))),
    new FieldDefinition('score', new NonNullType('Float')),
    new FieldDefinition('published', new NonNullType('Boolean')),
    new FieldDefinition('author', 'User', resolver: $author),
    new FieldDefinition(
        'comments',
        new NonNullType(new ListType(new NonNullType('Comment'))),
        [new Argument('first', 'Int', defaultValue: 3)],
        resolver: static fn(array $row, array $arguments): array => array_slice(array: $row['comments'], offset: 0, length: $arguments['first']),
    ),
]);
$query = new ObjectType('Query', [
    new FieldDefinition(
        'feed',
        new NonNullType(new ListType(new NonNullType('Post'))),
        [new Argument('first', new NonNullType('Int')), new Argument('offset', 'Int', defaultValue: 0)],
        resolver: static fn(mixed $root, array $arguments): array => array_slice(array: $posts, offset: $arguments['offset'], length: $arguments['first']),
    ),
    new FieldDefinition(
        'users',
        new NonNullType(new ListType(new NonNullType('User'))),
        [new Argument('role', 'Role'), new Argument('first', 'Int', defaultValue: 10)],
        resolver: static fn(mixed $root, array $arguments): array => array_slice(
            array: array_values(array_filter($users, static fn(array $row): bool => !isset($arguments['role']) || $row['role'] === $arguments['role'])),
            offset: 0,
            length: $arguments['first'],
        ),
    ),
]);
$executor = new Executor(new Schema(query: $query, types: [$user, $comment, $post, new EnumType('Role', ROLES)]));

// query Feed($first: Int!, $offset: Int, $role: Role, $details: Boolean!) {
//   feed(first: $first, offset: $offset) { id title tags ... on Post @include(if: $details) { score published }
//     author { id name role } comments(first: 3) { body author { name } } }
//   users(role: $role, first: 5) { id name } }
$operation = static fn(): Operation => new Operation(OperationType::Query, [
    new Field('feed', ['first' => new Variable('first'), 'offset' => new Variable('offset')], [
        new Field('id'),
        new Field('title'),
        new Field('tags'),
        new InlineFragment([new Field('score'), new Field('published')], 'Post', [new Directive('include', ['if' => new Variable('details')])]),
        new Field('author', selectionSet: [new Field('id'), new Field('name'), new Field('role')]),
        new Field('comments', ['first' => 3], [new Field('body'), new Field('author', selectionSet: [new Field('name')])]),
    ]),
    new Field('users', ['role' => new Variable('role'), 'first' => 5], [new Field('id'), new Field('name')]),
], 'Feed', [
    new VariableDefinition('first', new NonNullType('Int')),
    new VariableDefinition('offset', 'Int'),
    new VariableDefinition('role', 'Role'),
    new VariableDefinition('details', new NonNullType('Boolean')),
]);

$passes = (int) ($argv[1] ?? 1);
$totals = ['posts' => 0, 'comments' => 0, 'users' => 0, 'details' => 0, 'errors' => 0, 'bytes' => 0];

for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_REQUESTS; ++$i) {
        $loader = new DataLoader(static fn(array $ids): array => array_intersect_key($users, array_flip($ids)));
        $variables = ['first' => 20, 'offset' => ($i * 20) % 100, 'role' => ROLES[$i % 3], 'details' => $i % 2 === 0];
        $response = $executor->execute($operation(), $variables, context: $loader)->toResponse();
        $feed = $response['data']['feed'] ?? [];

        $totals['posts'] += count($feed);
        $totals['comments'] += array_sum(array_map(static fn(array $post): int => count($post['comments']), $feed));
        $totals['details'] += count(array_filter($feed, static fn(array $post): bool => array_key_exists('score', $post)));
        $totals['users'] += count($response['data']['users'] ?? []);
        $totals['errors'] += count($response['errors'] ?? []);
        $totals['bytes'] += strlen(json_encode($response, JSON_THROW_ON_ERROR));
    }
}

$expected = ['posts' => 2_000, 'comments' => 6_000, 'users' => 500, 'details' => 1_000, 'errors' => 0];

foreach ($expected as $total => $count) {
    if ($totals[$total] !== $count * $passes) {
        fwrite(STDERR, sprintf("graphql-query: %s over %d passes: %s\n", json_encode($totals), $passes, $total));
        exit(1);
    }
}
