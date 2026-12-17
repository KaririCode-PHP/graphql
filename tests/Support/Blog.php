<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Support;

use ArrayObject;
use KaririCode\GraphQL\Core\DataLoader\DataLoader;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Execution\Deferred;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;
use RuntimeException;

// ── Support: Blog ────────────────────────────────────────────────────
// A small blog schema with users, posts, a search union and mutations.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds the schema the executor and integration tests share, over
 * in-memory rows. Users load through a DataLoader whose batches are
 * recorded; `log` records the order mutations ran in.
 */
final class Blog
{
    /** @var array<int, array{id: int, name: string, role: string, friends: list<int>}> */
    public array $users = [
        1 => ['id' => 1, 'name' => 'Ana', 'role' => 'ADMIN', 'friends' => [2, 3]],
        2 => ['id' => 2, 'name' => 'Bia', 'role' => 'GUEST', 'friends' => [1, 3]],
        3 => ['id' => 3, 'name' => 'Caio', 'role' => 'GUEST', 'friends' => []],
    ];

    /** @var array<int, array{id: int, title: string, authorId: int}> */
    public array $posts = [
        10 => ['id' => 10, 'title' => 'First', 'authorId' => 1],
        11 => ['id' => 11, 'title' => 'Second', 'authorId' => 2],
        12 => ['id' => 12, 'title' => 'Third', 'authorId' => 1],
    ];

    /** @var list<list<array-key>> */
    public array $batches = [];

    /** @var list<string> */
    public array $log = [];

    public readonly DataLoader $loader;

    public readonly Schema $schema;

    public function __construct()
    {
        $this->loader = new DataLoader(function (array $ids): array {
            $this->batches[] = $ids;

            return array_intersect_key($this->users, array_flip($ids));
        });
        $this->schema = $this->build();
    }

    private function build(): Schema
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', new NonNullType('ID'))]);
        $role = new EnumType('Role', ['ADMIN', 'GUEST']);
        $user = new ObjectType('User', [
            new FieldDefinition('id', new NonNullType('ID')),
            new FieldDefinition('name', 'String'),
            new FieldDefinition('role', 'Role'),
            new FieldDefinition('friends', new ListType('User'), resolver: fn(array $user): array => array_map(fn(int $id): Deferred => $this->loader->load($id), self::ids($user['friends'] ?? []))),
            new FieldDefinition('posts', new NonNullType(new ListType(new NonNullType('Post'))), resolver: fn(array $user): array => array_values(array_filter($this->posts, static fn(array $post): bool => $post['authorId'] === self::int($user['id'] ?? 0)))),
            new FieldDefinition('secret', new NonNullType('String'), resolver: static fn(): never => throw new RuntimeException('SQLSTATE[42S02]: table users_secret is missing')),
        ], interfaces: ['Node'], isTypeOf: static fn(mixed $value): bool => is_array($value) && array_key_exists('name', $value));
        $post = new ObjectType('Post', [
            new FieldDefinition('id', new NonNullType('ID')),
            new FieldDefinition('title', new NonNullType('String')),
            new FieldDefinition('author', 'User', resolver: fn(array $post): Deferred => $this->loader->load(self::int($post['authorId'] ?? 0))),
        ], interfaces: [$node], isTypeOf: static fn(mixed $value): bool => is_array($value) && array_key_exists('title', $value));
        $search = new UnionType('SearchResult', ['User', 'Post']);
        $filter = new InputObjectType('UserFilter', [new Argument('role', 'Role'), new Argument('first', 'Int', defaultValue: 10)]);
        $postInput = new InputObjectType('PostInput', [new Argument('title', new NonNullType('String')), new Argument('authorId', new NonNullType('ID'))]);

        $query = new ObjectType('Query', [
            new FieldDefinition('user', 'User', [new Argument('id', new NonNullType('ID'))], resolver: fn(mixed $root, array $args): Deferred => $this->loader->load(self::int($args['id'] ?? 0))),
            new FieldDefinition('users', new NonNullType(new ListType(new NonNullType('User'))), [new Argument('filter', 'UserFilter')], resolver: fn(mixed $root, array $args): array => $this->filter($args)),
            new FieldDefinition('post', 'Post', [new Argument('id', new NonNullType('ID'))], resolver: fn(mixed $root, array $args): ?array => $this->posts[self::int($args['id'] ?? 0)] ?? null),
            new FieldDefinition('posts', new ListType('Post'), resolver: fn(): array => array_values($this->posts)),
            new FieldDefinition('search', new ListType('SearchResult'), [new Argument('term', 'String', defaultValue: '')], resolver: fn(): array => [$this->users[1], $this->posts[11]]),
            new FieldDefinition('node', 'Node', [new Argument('id', new NonNullType('ID'))], resolver: fn(mixed $root, array $args): ?array => $this->users[self::int($args['id'] ?? 0)] ?? $this->posts[self::int($args['id'] ?? 0)] ?? null),
            new FieldDefinition('settings', 'Settings', resolver: static fn(): ArrayObject => new ArrayObject(['theme' => 'dark'])),
        ]);
        $settings = new ObjectType('Settings', [new FieldDefinition('theme', 'String'), new FieldDefinition('missing', 'String')]);
        $mutation = new ObjectType('Mutation', [
            new FieldDefinition('createPost', new NonNullType('Post'), [new Argument('input', new NonNullType('PostInput'))], resolver: fn(mixed $root, array $args): Deferred => $this->createPost($args)),
            new FieldDefinition('rename', 'User', [new Argument('id', new NonNullType('ID')), new Argument('name', new NonNullType('String'))], resolver: fn(mixed $root, array $args): array => $this->rename($args)),
        ]);

        return new Schema(query: $query, mutation: $mutation, types: [$user, $post, $node, $search, $role, $filter, $postInput, $settings]);
    }

    /**
     * @param array<mixed> $args
     *
     * @return list<array{id: int, name: string, role: string, friends: list<int>}>
     */
    private function filter(array $args): array
    {
        $filter = is_array($args['filter'] ?? null) ? $args['filter'] : [];
        $users = array_values(array_filter($this->users, static fn(array $user): bool => !isset($filter['role']) || $user['role'] === $filter['role']));

        return array_slice(array: $users, offset: 0, length: is_int($filter['first'] ?? null) ? $filter['first'] : null);
    }

    /** @param array<mixed> $args */
    private function createPost(array $args): Deferred
    {
        $this->log[] = 'createPost:start';

        return new Deferred(function () use ($args): array {
            $input = is_array($args['input'] ?? null) ? $args['input'] : [];
            $id = max([0, ...array_keys($this->posts)]) + 1;
            $title = $input['title'] ?? '';
            $this->posts[$id] = ['id' => $id, 'title' => is_string($title) ? $title : '', 'authorId' => self::int($input['authorId'] ?? 0)];
            $this->log[] = 'createPost:done';

            return $this->posts[$id];
        });
    }

    /**
     * @param array<mixed> $args
     *
     * @return array{id: int, name: string, role: string, friends: list<int>}
     */
    private function rename(array $args): array
    {
        $this->log[] = 'rename';
        $user = $this->users[self::int($args['id'] ?? 0)] ?? throw new RuntimeException('no such user');
        $name = $args['name'] ?? '';
        $user['name'] = is_string($name) ? $name : '';
        $this->users[$user['id']] = $user;

        return $user;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(self::int(...), $value)) : [];
    }
}
