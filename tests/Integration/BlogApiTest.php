<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Integration;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Tests\Support\Blog;
use KaririCode\GraphQL\Core\Type\NonNullType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Whole requests against the blog schema: a query a client would send,
 * encoded to JSON as a server would answer it.
 */
final class BlogApiTest extends TestCase
{
    #[Test]
    public function aNestedQueryLoadsEachLevelOfUsersInOneBatch(): void
    {
        $blog = new Blog();
        // query { posts { title author { name friends { name } } } }
        $operation = new Operation(OperationType::Query, [new Field('posts', selectionSet: [
            new Field('title'),
            new Field('author', selectionSet: [new Field('name'), new Field('friends', selectionSet: [new Field('name')])]),
        ])]);

        $json = json_encode((new Executor($blog->schema))->execute($operation)->toResponse(), JSON_THROW_ON_ERROR);

        self::assertSame('{"data":{"posts":[{"title":"First","author":{"name":"Ana","friends":[{"name":"Bia"},{"name":"Caio"}]}},{"title":"Second","author":{"name":"Bia","friends":[{"name":"Ana"},{"name":"Caio"}]}},{"title":"Third","author":{"name":"Ana","friends":[{"name":"Bia"},{"name":"Caio"}]}}]}}', $json);
        self::assertSame([[1, 2], [3]], $blog->batches);
    }

    #[Test]
    public function aQueryWithVariablesFragmentsAndAPartialFailure(): void
    {
        $blog = new Blog();
        $logged = [];
        $executor = new Executor($blog->schema, onError: static function (Throwable $error, array $path) use (&$logged): void {
            $logged[] = implode('.', $path) . ': ' . $error->getMessage();
        });
        // query Profile($id: ID!, $role: Role = GUEST) { user(id: $id) { ...on User { name secret } }
        //   users(filter: {role: $role}) { name } search { __typename ...on Post { title } } }
        $operation = new Operation(OperationType::Query, [
            new Field('user', ['id' => new Variable('id')], [new InlineFragment([new Field('name'), new Field('secret', location: new Location(1, 60))], 'User')]),
            new Field('users', ['filter' => ['role' => new Variable('role')]], [new Field('name')]),
            new Field('search', selectionSet: [new Field('__typename'), new InlineFragment([new Field('title')], 'Post')]),
        ], 'Profile', [new VariableDefinition('id', new NonNullType('ID')), new VariableDefinition('role', 'Role', defaultValue: new EnumLiteral('GUEST'))]);

        $response = $executor->execute($operation, ['id' => '2'])->toResponse();

        self::assertSame([
            'errors' => [['message' => 'Internal server error.', 'locations' => [['line' => 1, 'column' => 60]], 'path' => ['user', 'secret'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]],
            'data' => [
                'user' => null,
                'users' => [['name' => 'Bia'], ['name' => 'Caio']],
                'search' => [['__typename' => 'User'], ['__typename' => 'Post', 'title' => 'Second']],
            ],
        ], $response);
        self::assertSame(['user.secret: SQLSTATE[42S02]: table users_secret is missing'], $logged);
    }

    #[Test]
    public function aMutationCreatesThenReadsBackWithItsDeferredAuthor(): void
    {
        $blog = new Blog();
        // mutation Write($input: PostInput!) { createPost(input: $input) { id title author { name } } }
        $operation = new Operation(OperationType::Mutation, [new Field('createPost', ['input' => new Variable('input')], [new Field('id'), new Field('title'), new Field('author', selectionSet: [new Field('name')])])], 'Write', [new VariableDefinition('input', new NonNullType('PostInput'))]);

        $response = (new Executor($blog->schema))->execute($operation, ['input' => ['title' => 'Fourth', 'authorId' => 2]])->toResponse();

        self::assertSame(['data' => ['createPost' => ['id' => '13', 'title' => 'Fourth', 'author' => ['name' => 'Bia']]]], $response);
        self::assertSame('Fourth', $blog->posts[13]['title']);
    }

    #[Test]
    public function oneExecutorServesManyRequestsWithoutSharingState(): void
    {
        $blog = new Blog();
        $executor = new Executor($blog->schema, new ExecutionLimits(maxDepth: 4, maxFields: 20));
        $byId = new Operation(OperationType::Query, [new Field('user', ['id' => new Variable('id')], [new Field('name')])], variables: [new VariableDefinition('id', new NonNullType('ID'))]);

        self::assertSame(['data' => ['user' => ['name' => 'Ana']]], $executor->execute($byId, ['id' => '1'])->toResponse());
        self::assertSame(['data' => ['user' => ['name' => 'Caio']]], $executor->execute($byId, ['id' => '3'])->toResponse());
        self::assertSame(['data' => ['user' => null]], $executor->execute($byId, ['id' => '99'])->toResponse());
        self::assertSame(
            ['errors' => [['message' => 'Variable "$id" of required type "ID!" was not provided.', 'extensions' => ['code' => 'BAD_USER_INPUT']]]],
            $executor->execute($byId)->toResponse(),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAbusiveQueryIsRejectedBeforeAnyLoad(): void
    {
        $blog = new Blog();
        $field = new Field('name');

        for ($level = 0; $level < 30; ++$level) {
            $field = new Field('friends', selectionSet: [$field]);
        }

        $response = (new Executor($blog->schema))->execute(new Operation(OperationType::Query, [new Field('user', ['id' => '1'], [$field])]))->toResponse();

        self::assertSame(['errors' => [['message' => 'The operation nests fields more than 15 levels deep.', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']]]], $response);
        self::assertSame([], $blog->batches);
    }
}
