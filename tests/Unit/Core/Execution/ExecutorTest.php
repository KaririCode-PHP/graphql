<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Execution;

use ArrayObject;
use KaririCode\GraphQL\Contract\Resolver;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Execution\Deferred;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Execution\ResolveInfo;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Tests\Support\Blog;
use KaririCode\GraphQL\Tests\Support\NotFound;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class ExecutorTest extends TestCase
{
    #[Test]
    public function fieldsResolveInDocumentOrderWithAliases(): void
    {
        $result = self::query([new Field('post', ['id' => '11'], [new Field('title'), new Field('id', alias: 'key')]), new Field('post', ['id' => 10], [new Field('title')], alias: 'first')]);

        self::assertSame(['data' => ['post' => ['title' => 'Second', 'key' => '11'], 'first' => ['title' => 'First']]], $result);
    }

    #[Test]
    public function argumentsTakeVariablesAndDefaults(): void
    {
        $operation = new Operation(OperationType::Query, [
            new Field('users', ['filter' => new Variable('filter')], [new Field('name')]),
            new Field('users', ['filter' => ['role' => new EnumLiteral('ADMIN')]], [new Field('name')], alias: 'admins'),
        ], variables: [new VariableDefinition('filter', 'UserFilter')]);

        self::assertSame(['data' => ['users' => [['name' => 'Ana']], 'admins' => [['name' => 'Ana']]]], self::execute($operation, ['filter' => ['first' => 1]]));
        self::assertSame(['data' => ['users' => [['name' => 'Bia'], ['name' => 'Caio']], 'admins' => [['name' => 'Ana']]]], self::execute($operation, ['filter' => ['role' => 'GUEST']]));
    }

    #[Test]
    public function nestedListsCompleteItemByItem(): void
    {
        $result = self::query([new Field('user', ['id' => '1'], [new Field('friends', selectionSet: [new Field('name'), new Field('friends', selectionSet: [new Field('id')])])])]);

        self::assertSame(['data' => ['user' => ['friends' => [['name' => 'Bia', 'friends' => [['id' => '1'], ['id' => '3']]], ['name' => 'Caio', 'friends' => []]]]]], $result);
    }

    #[Test]
    public function abstractTypesResolveThroughIsTypeOf(): void
    {
        $result = self::query([
            new Field('search', selectionSet: [new Field('__typename'), new InlineFragment([new Field('name')], 'User'), new InlineFragment([new Field('title')], 'Post')]),
            new Field('node', ['id' => '12'], [new Field('__typename'), new Field('id'), new InlineFragment([new Field('title')], 'Post')]),
        ]);

        self::assertSame(['data' => [
            'search' => [['__typename' => 'User', 'name' => 'Ana'], ['__typename' => 'Post', 'title' => 'Second']],
            'node' => ['__typename' => 'Post', 'id' => '12', 'title' => 'Third'],
        ]], $result);
    }

    #[Test]
    public function fragmentFieldsMergeWithTheFieldsAround(): void
    {
        $result = self::query([new Field('node', ['id' => '1'], [
            new Field('id'),
            new InlineFragment([new Field('name'), new Field('friends', selectionSet: [new Field('id')])], 'User'),
            new InlineFragment([new Field('friends', selectionSet: [new Field('name')])], 'User'),
        ])]);

        self::assertSame(['data' => ['node' => ['id' => '1', 'name' => 'Ana', 'friends' => [['id' => '2', 'name' => 'Bia'], ['id' => '3', 'name' => 'Caio']]]]], $result);
    }

    #[Test]
    public function aSelectionWithoutAFieldLeftIsAnObjectAndAnEmptyListAList(): void
    {
        $nothing = new Field('id', directives: [new Directive('skip', ['if' => true])]);

        $response = self::query([new Field('user', ['id' => '1'], [$nothing]), new Field('posts', selectionSet: [$nothing])]);
        $withoutData = self::query([new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('include', ['if' => false])])]);

        self::assertStringStartsWith('{"data":{"user":{},"posts":[{}', json_encode($response, JSON_THROW_ON_ERROR));
        self::assertSame('{"data":{}}', json_encode($withoutData, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function skipAndIncludeFollowTheirConditions(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('post', ['id' => '10'], [
            new Field('id', directives: [new Directive('skip', ['if' => new Variable('hide')])]),
            new Field('title', directives: [new Directive('include', ['if' => new Variable('show')])]),
            new InlineFragment([new Field('author', selectionSet: [new Field('name')])], directives: [new Directive('include', ['if' => true]), new Directive('skip', ['if' => false])]),
            new InlineFragment([new Field('__typename')], directives: [new Directive('skip', ['if' => true])]),
        ])], variables: [new VariableDefinition('hide', new NonNullType('Boolean')), new VariableDefinition('show', new NonNullType('Boolean'))]);

        self::assertSame(['data' => ['post' => ['title' => 'First', 'author' => ['name' => 'Ana']]]], self::execute($operation, ['hide' => true, 'show' => true]));
        self::assertSame(['data' => ['post' => ['id' => '10', 'author' => ['name' => 'Ana']]]], self::execute($operation, ['hide' => false, 'show' => false]));
    }

    #[Test]
    public function enumsSerializeToTheirNames(): void
    {
        self::assertSame(['data' => ['users' => [['role' => 'ADMIN'], ['role' => 'GUEST'], ['role' => 'GUEST']]]], self::query([new Field('users', selectionSet: [new Field('role')])]));
    }

    #[Test]
    public function theDefaultResolverReadsArraysArrayAccessAndPublicProperties(): void
    {
        $object = new class {
            public string $visible {
                get => 'yes';
            }

            public string $unselected {
                get => throw new \LogicException('unexpected read');
            }

            /** It has no value to read. */
            public string $writeOnly {
                set(string $value) {
                    $this->hidden = $value;
                }
            }

            public string $unset;

            private string $hidden = 'no';

            public function hidden(): string
            {
                return $this->hidden;
            }
        };
        $schema = new Schema(new ObjectType('Query', [
            new FieldDefinition('settings', new ObjectType('Settings', [new FieldDefinition('theme', 'String'), new FieldDefinition('missing', 'String')]), resolver: static fn(): ArrayObject => new ArrayObject(['theme' => 'dark'])),
            new FieldDefinition('object', new ObjectType('Thing', [new FieldDefinition('visible', 'String'), new FieldDefinition('hidden', 'String'), new FieldDefinition('writeOnly', 'String'), new FieldDefinition('unset', 'String')]), resolver: static fn(): object => $object),
            new FieldDefinition('scalarSource', new ObjectType('Wrapped', [new FieldDefinition('value', 'String')]), resolver: static fn(): string => 'just a string'),
            new FieldDefinition('fromRoot', 'String'),
        ]));
        $operation = new Operation(OperationType::Query, [
            new Field('settings', selectionSet: [new Field('theme'), new Field('missing')]),
            new Field('object', selectionSet: [new Field('visible'), new Field('hidden'), new Field('writeOnly'), new Field('unset')]),
            new Field('scalarSource', selectionSet: [new Field('value')]),
            new Field('fromRoot'),
        ]);

        self::assertSame(
            ['data' => ['settings' => ['theme' => 'dark', 'missing' => null], 'object' => ['visible' => 'yes', 'hidden' => null, 'writeOnly' => null, 'unset' => null], 'scalarSource' => ['value' => null], 'fromRoot' => 'root value']],
            (new Executor($schema))->execute($operation, rootValue: ['fromRoot' => 'root value'])->toResponse(),
        );
    }

    #[Test]
    public function resolversReceiveSourceArgumentsContextAndInfo(): void
    {
        $resolver = new class implements Resolver {
            /** @var list<mixed> */
            public array $seen = [];

            public function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $info): mixed
            {
                $this->seen[] = [$source, $arguments, $context, $info->fieldName, $info->path, $info->parentType->name, $info->rootValue, $info->variables, count($info->fields)];

                return 'resolved';
            }
        };
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('echo', 'String', [new Argument('times', 'Int', defaultValue: 2), new Argument('word', 'String')], $resolver)]));
        $operation = new Operation(OperationType::Query, [new Field('echo', ['word' => new Variable('w')], alias: 'say'), new Field('echo', ['word' => new Variable('w')], alias: 'say')], variables: [new VariableDefinition('w', 'String')]);

        $result = (new Executor($schema))->execute($operation, ['w' => 'hi'], rootValue: 'ROOT', context: 'CTX');

        self::assertSame(['data' => ['say' => 'resolved']], $result->toResponse());
        self::assertSame([['ROOT', ['times' => 2, 'word' => 'hi'], 'CTX', 'echo', ['say'], 'Query', 'ROOT', ['w' => 'hi'], 2]], $resolver->seen);
    }

    #[Test]
    public function aFaultTheCallerCanActOnKeepsItsCategoryAsTheCode(): void
    {
        $schema = new Schema(new ObjectType('Query', [
            new FieldDefinition('post', 'String', resolver: static fn(): never => throw new class ('[BL_7210] No post has that id.') extends \OutOfBoundsException implements \KaririCode\Contract\Exception\NotFound {}),
            new FieldDefinition('me', 'String', resolver: static fn(): never => throw new class ('token signed with retired key k1') extends \RuntimeException implements \KaririCode\Contract\Exception\Unauthenticated {}),
            new FieldDefinition('feed', 'String', resolver: static fn(): never => throw new class (30) extends \RuntimeException implements \KaririCode\Contract\Exception\ResourceExhausted {
                public function __construct(public readonly ?int $retryAfterSeconds)
                {
                    parent::__construct('quota of the tenant used up');
                }
            }),
        ]));

        $result = (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('post'), new Field('me'), new Field('feed')]));

        self::assertSame([
            'errors' => [
                ['message' => 'No post has that id.', 'path' => ['post'], 'extensions' => ['code' => 'NOT_FOUND', 'reason' => 'BL_7210']],
                ['message' => 'The request is not authenticated.', 'path' => ['me'], 'extensions' => ['code' => 'UNAUTHENTICATED']],
                ['message' => 'Too many requests; try again later.', 'path' => ['feed'], 'extensions' => ['code' => 'RESOURCE_EXHAUSTED', 'retryAfterSeconds' => 30]],
            ],
            'data' => ['post' => null, 'me' => null, 'feed' => null],
        ], $result->toResponse());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFieldErrorBecomesNullWithAnErrorAtItsPath(): void
    {
        $errors = [];
        $schema = new Schema(new ObjectType('Query', [
            new FieldDefinition('boom', 'String', resolver: static fn(): never => throw new RuntimeException('SQLSTATE[HY000] password=hunter2')),
            new FieldDefinition('fine', 'String', resolver: static fn(): string => 'ok'),
        ]));
        $executor = new Executor($schema, onError: static function (Throwable $error, array $path) use (&$errors): void {
            $errors[] = [$error->getMessage(), $path];
        });

        $result = $executor->execute(new Operation(OperationType::Query, [new Field('boom', location: new Location(2, 5)), new Field('fine')]));

        self::assertSame([
            'errors' => [['message' => 'Internal server error.', 'locations' => [['line' => 2, 'column' => 5]], 'path' => ['boom'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]],
            'data' => ['boom' => null, 'fine' => 'ok'],
        ], $result->toResponse());
        self::assertSame([['SQLSTATE[HY000] password=hunter2', ['boom']]], $errors);
    }

    #[Test]
    public function aClientSafeExceptionShowsItsOwnMessageAndExtensions(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('post', 'String', resolver: static fn(): never => throw new NotFound('row 42 missing in posts'))]));

        self::assertSame(
            ['errors' => [['message' => 'Post not found.', 'path' => ['post'], 'extensions' => ['code' => 'NOT_FOUND']]], 'data' => ['post' => null]],
            (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('post')]))->toResponse(),
        );
    }

    #[Test]
    public function aResolverMayReturnAThrowableInsteadOfThrowing(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('post', 'String', resolver: static fn(): NotFound => new NotFound())]));

        self::assertSame('Post not found.', self::firstError($schema, [new Field('post')]));
    }

    #[Test]
    public function aFailingNonNullFieldNullsItsNearestNullableParent(): void
    {
        $result = self::query([new Field('user', ['id' => '1'], [new Field('name'), new Field('secret')]), new Field('post', ['id' => '10'], [new Field('title')])]);

        self::assertSame([
            'errors' => [['message' => 'Internal server error.', 'path' => ['user', 'secret'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]],
            'data' => ['user' => null, 'post' => ['title' => 'First']],
        ], $result);
    }

    #[Test]
    public function aNullForANonNullRootFieldNullsData(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('must', new NonNullType('String'), resolver: static fn(): ?string => null), new FieldDefinition('other', 'String', resolver: static fn(): string => 'x')]));

        self::assertSame(
            ['errors' => [['message' => 'Cannot return null for non-nullable field Query.must.', 'path' => ['must'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]], 'data' => null],
            (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('other'), new Field('must')]))->toResponse(),
        );
    }

    #[Test]
    public function aFailingNonNullListItemNullsTheList(): void
    {
        $schema = new Schema(new ObjectType('Query', [
            new FieldDefinition('strict', new ListType(new NonNullType('Int')), resolver: static fn(): array => [1, null, 3]),
            new FieldDefinition('loose', new ListType('Int'), resolver: static fn(): array => [1, 'x', 3]),
        ]));

        self::assertSame([
            'errors' => [
                ['message' => 'Cannot return null for non-nullable field Query.strict.', 'path' => ['strict', 1], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']],
                ['message' => 'Int cannot represent a non-integer value of type string.', 'path' => ['loose', 1], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']],
            ],
            'data' => ['strict' => null, 'loose' => [1, null, 3]],
        ], (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('strict'), new Field('loose')]))->toResponse());
    }

    #[Test]
    public function aListFieldNeedsAnIterable(): void
    {
        $schema = new Schema(new ObjectType('Query', [
            new FieldDefinition('tags', new ListType('String'), resolver: static fn(): string => 'php'),
            new FieldDefinition('lazy', new ListType('Int'), resolver: static fn(): \Generator => yield from [1, 2]),
        ]));

        self::assertSame('Expected an iterable for the list field Query.tags, got string.', self::firstError($schema, [new Field('tags')]));
        self::assertSame(['data' => ['lazy' => [1, 2]]], (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('lazy')]))->toResponse());
    }

    #[Test]
    #[Group('fail-closed')]
    public function isTypeOfRejectsAValueOfAnotherType(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('user', new ObjectType('User', [new FieldDefinition('id', 'ID')], isTypeOf: static fn(mixed $value): bool => is_array($value) && isset($value['id'])), resolver: static fn(): array => ['name' => 'x'])]));

        self::assertSame('Expected a value of type "User" for the field Query.user.', self::firstError($schema, [new Field('user', selectionSet: [new Field('id')])]));
    }

    #[Test]
    public function resolveTypeMayAnswerWithANameOrAType(): void
    {
        $user = new ObjectType('User', [new FieldDefinition('name', 'String')]);
        $post = new ObjectType('Post', [new FieldDefinition('title', 'String')]);
        $result = new UnionType('Result', ['User', 'Post'], resolveType: static fn(mixed $value, mixed $context, ResolveInfo $info): string|ObjectType => is_array($value) && isset($value['name']) ? 'User' : $post);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('all', new ListType($result), resolver: static fn(): array => [['name' => 'Ana'], ['title' => 'Hi']])]), types: [$user, $post]);

        self::assertSame(
            ['data' => ['all' => [['__typename' => 'User', 'name' => 'Ana'], ['__typename' => 'Post', 'title' => 'Hi']]]],
            (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('all', selectionSet: [new Field('__typename'), new InlineFragment([new Field('name')], 'User'), new InlineFragment([new Field('title')], 'Post')])]))->toResponse(),
        );
    }

    #[Test]
    public function aValueMayNameItsTypeWithTypename(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: ['Node']);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', $node, resolver: static fn(): array => ['__typename' => 'User', 'id' => 7])]), types: [$user]);

        self::assertSame(['data' => ['node' => ['__typename' => 'User', 'id' => '7']]], (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('node', selectionSet: [new Field('__typename'), new Field('id')])]))->toResponse());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAbstractTypeThatCannotBeResolvedFailsTheField(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: ['Node']);
        $tag = new ObjectType('Tag', [new FieldDefinition('id', 'ID')]);
        $schema = new Schema(new ObjectType('Query', [
            new FieldDefinition('unknown', $node, resolver: static fn(): array => ['id' => 1]),
            new FieldDefinition('foreign', $node, resolver: static fn(): array => ['__typename' => 'Tag', 'id' => 1]),
            new FieldDefinition('ghost', $node, resolver: static fn(): array => ['__typename' => 'Ghost', 'id' => 1]),
        ]), types: [$user, $tag]);

        foreach (['unknown', 'foreign', 'ghost'] as $field) {
            self::assertSame("Abstract type \"Node\" must resolve to one of its object types for the field Query.{$field}.", self::firstError($schema, [new Field($field, selectionSet: [new Field('id')])]));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function argumentErrorsAtRunTimeFailTheFieldWithBadUserInput(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('day', 'String', [new Argument('date', new NonNullType(new \KaririCode\GraphQL\Core\Type\ScalarType('Date', static fn(mixed $value): mixed => $value, static fn(mixed $value): never => throw new LogicException('internal parser detail'))))], resolver: static fn(): string => 'never')]));
        $operation = new Operation(OperationType::Query, [new Field('day', ['date' => new Variable('d')])], variables: [new VariableDefinition('d', 'String')]);

        $result = (new Executor($schema))->execute($operation, ['d' => '2026-11-28'])->toResponse();

        self::assertArrayHasKey('errors', $result);
        self::assertSame(['message' => 'Variable "$d" of type "String" used in position expecting type "Date!".', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']], $result['errors'][0]);
    }

    #[Test]
    public function aMissingRequiredArgumentFromAnAbsentVariableFailsTheField(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('echo', 'String', [new Argument('word', new NonNullType('String'), defaultValue: 'x')], resolver: static fn(mixed $root, array $args): mixed => $args['word'])]));
        $operation = new Operation(OperationType::Query, [new Field('echo', ['word' => new Variable('w')])], variables: [new VariableDefinition('w', 'String')]);

        self::assertSame(['data' => ['echo' => 'x']], (new Executor($schema))->execute($operation)->toResponse());
        self::assertSame(
            ['errors' => [['message' => 'Argument "word" of non-null type "String!" must not be null.', 'path' => ['echo'], 'extensions' => ['code' => 'BAD_USER_INPUT']]], 'data' => ['echo' => null]],
            (new Executor($schema))->execute($operation, ['w' => null])->toResponse(),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNullInAListOfNonNullItemsNeverReachesTheResolver(): void
    {
        $words = new ListType(new NonNullType('String'));
        $filter = new InputObjectType('Filter', [new Argument('words', $words)]);
        $literal = ['a', new Variable('w')];

        foreach (['words' => $literal, 'filter' => ['words' => $literal]] as $argument => $value) {
            /** @var ArrayObject<int, mixed> $received */
            $received = new ArrayObject();
            $resolver = static function (mixed $source, array $arguments) use ($received): int {
                $received->append($arguments);

                return 1;
            };
            $schema = new Schema(new ObjectType('Query', [new FieldDefinition('find', 'Int', [new Argument('words', $words), new Argument('filter', $filter)], resolver: $resolver)]));
            $operation = new Operation(OperationType::Query, [new Field('find', [$argument => $value])], variables: [new VariableDefinition('w', 'String', 'b')]);

            self::assertSame(['data' => ['find' => 1]], (new Executor($schema))->execute($operation)->toResponse());
            self::assertSame(
                ['errors' => [['message' => "Argument \"{$argument}\" has invalid value null; Expected non-nullable type \"String!\" not to be null.", 'path' => ['find'], 'extensions' => ['code' => 'BAD_USER_INPUT']]], 'data' => ['find' => null]],
                (new Executor($schema))->execute($operation, ['w' => null])->toResponse(),
            );
            self::assertCount(1, $received);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRejectedRequestHasNoData(): void
    {
        $invalid = self::query([new Field('nope')]);
        $badVariable = self::execute(new Operation(OperationType::Query, [new Field('user', ['id' => new Variable('id')], [new Field('id')])], variables: [new VariableDefinition('id', new NonNullType('ID'))]), ['id' => ['x']]);

        self::assertSame(['errors' => [['message' => 'Cannot query field "nope" on type "Query".', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']]]], $invalid);
        self::assertSame(['errors' => [['message' => 'Variable "$id" got invalid value ["x"]; ID cannot represent value: ["x"]', 'extensions' => ['code' => 'BAD_USER_INPUT']]]], $badVariable);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLongAliasIsCutInThePathOfAnError(): void
    {
        $paths = [];
        $seen = null;
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int', resolver: static function (mixed $source, array $arguments, mixed $context, ResolveInfo $info) use (&$seen): never {
            $seen = $info->path;

            throw new RuntimeException('down');
        })]));
        $executor = new Executor($schema, onError: static function (Throwable $error, array $path) use (&$paths): void {
            $paths[] = $path;
        });
        $name = str_repeat('n', 64);

        $result = $executor->execute(new Operation(OperationType::Query, [new Field('a', alias: $name), new Field('a', alias: $name . 'n')]));

        self::assertSame([[$name], [$name . '…']], array_map(static fn(GraphQLError $error): array => $error->path, $result->errors));
        self::assertSame([[$name], [$name . '…']], $paths);
        self::assertSame([$name . 'n'], $seen);
        self::assertSame([$name => null, $name . 'n' => null], $result->data);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResponseListsTheFirstHundredFieldErrorsAndOnErrorReceivesAll(): void
    {
        $row = new ObjectType('Row', [new FieldDefinition('a', 'Int', resolver: static fn(): never => throw new NotFound('row 7'))]);
        $execute = static function (int $rows) use ($row): array {
            $reported = [];
            $schema = new Schema(new ObjectType('Query', [new FieldDefinition('rows', new ListType($row), resolver: static fn(): array => array_fill(0, $rows, []))]));
            $executor = new Executor($schema, onError: static function (Throwable $error, array $path) use (&$reported): void {
                $reported[] = $path;
            });

            return [$executor->execute(new Operation(OperationType::Query, [new Field('rows', selectionSet: [new Field('a')])]))->errors, $reported];
        };

        [$errors, $reported] = $execute(100);

        self::assertCount(100, $errors);
        self::assertCount(100, $reported);

        [$errors, $reported] = $execute(250);

        self::assertCount(101, $errors);
        self::assertSame(['rows', 99, 'a'], $errors[99]->path);
        self::assertEquals(new GraphQLError('There are more errors; only the first 100 are listed.', extensions: ['code' => (new NotFound())->extensions()['code']]), $errors[100]);
        self::assertCount(250, $reported);
    }

    #[Test]
    #[Group('fail-closed')]
    public function limitsApplyBeforeAnyResolverRuns(): void
    {
        $calls = 0;
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int', resolver: static function () use (&$calls): int {
            return ++$calls;
        }), new FieldDefinition('b', 'Int')]));

        $result = (new Executor($schema, new ExecutionLimits(maxFields: 1)))->execute(new Operation(OperationType::Query, [new Field('a'), new Field('b')]));

        self::assertSame(['errors' => [['message' => 'The operation selects more than 1 fields.', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']]]], $result->toResponse());
        self::assertSame(0, $calls);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLongAliasIsRefusedBeforeAnyResolverRuns(): void
    {
        $calls = 0;
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int', resolver: static function () use (&$calls): int {
            return ++$calls;
        })]));

        $result = (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('a', alias: str_repeat('n', 257))]));

        self::assertSame(['errors' => [['message' => 'The name "' . str_repeat('n', 64) . '…" is longer than 256 characters.', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']]]], $result->toResponse());
        self::assertSame(0, $calls);
    }

    #[Test]
    public function aVariableIsOneValueWhateverItHolds(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('all', new ListType('Int'), [new Argument('numbers', new ListType('Int'))], resolver: static fn(mixed $root, array $arguments): mixed => $arguments['numbers'])]));
        $operation = new Operation(OperationType::Query, [new Field('all', ['numbers' => new Variable('numbers')])], variables: [new VariableDefinition('numbers', new ListType('Int'))]);

        self::assertSame(['data' => ['all' => range(1, 100)]], (new Executor($schema, new ExecutionLimits(maxValues: 1)))->execute($operation, ['numbers' => range(1, 100)])->toResponse());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHostileFragmentNestingIsRefusedBeforeAnyResolverRuns(): void
    {
        $calls = 0;
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int', resolver: static function () use (&$calls): int {
            return ++$calls;
        })]));
        $selection = new Field('a');

        for ($level = 0; $level < 5000; ++$level) {
            $selection = new InlineFragment([$selection]);
        }

        $result = (new Executor($schema))->execute(new Operation(OperationType::Query, [$selection]));

        self::assertSame(['errors' => [['message' => 'The operation nests inline fragments more than 30 levels deep.', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']]]], $result->toResponse());
        self::assertSame(0, $calls);
    }

    #[Test]
    #[Group('fail-closed')]
    public function whatTheClientDidNotSelectStaysOutOfTheResponse(): void
    {
        $account = new ObjectType('Account', [new FieldDefinition('id', 'ID'), new FieldDefinition('token', 'String')]);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('account', $account, resolver: static fn(): array => ['id' => 1, 'token' => 'hunter2', 'internalNote' => 'vip'])]));

        $response = (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('account', selectionSet: [new Field('id')])]))->toResponse();

        self::assertSame(['data' => ['account' => ['id' => '1']]], $response);
    }

    #[Test]
    public function anOnErrorCallbackThatThrowsDoesNotChangeTheResponse(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('boom', 'String', resolver: static fn(): never => throw new RuntimeException('x'))]));
        $executor = new Executor($schema, onError: static function (): never {
            throw new RuntimeException('logger down');
        });

        self::assertSame(['data' => ['boom' => null]], array_diff_key($executor->execute(new Operation(OperationType::Query, [new Field('boom')]))->toResponse(), ['errors' => true]));
    }

    #[Test]
    public function deferredValuesMayChainAndFail(): void
    {
        $schema = new Schema(new ObjectType('Query', [
            new FieldDefinition('chained', 'Int', resolver: static fn(): Deferred => new Deferred(static fn(): Deferred => new Deferred(static fn(): int => 3))),
            new FieldDefinition('failing', 'Int', resolver: static fn(): Deferred => new Deferred(static fn(): never => throw new NotFound())),
            new FieldDefinition('strict', new NonNullType('Int'), resolver: static fn(): Deferred => new Deferred(static fn(): ?int => null)),
            new FieldDefinition('list', new ListType(new NonNullType('Int')), resolver: static fn(): array => [new Deferred(static fn(): int => 1), 2, new Deferred(static fn(): int => 3)]),
            new FieldDefinition('broken', new ListType(new NonNullType('Int')), resolver: static fn(): array => [new Deferred(static fn(): int => 1), new Deferred(static fn(): ?int => null)]),
        ]));
        $executor = new Executor($schema);

        self::assertSame(
            ['errors' => [['message' => 'Post not found.', 'path' => ['failing'], 'extensions' => ['code' => 'NOT_FOUND']], ['message' => 'Cannot return null for non-nullable field Query.broken.', 'path' => ['broken', 1], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]], 'data' => ['chained' => 3, 'failing' => null, 'list' => [1, 2, 3], 'broken' => null]],
            $executor->execute(new Operation(OperationType::Query, [new Field('chained'), new Field('failing'), new Field('list'), new Field('broken')]))->toResponse(),
        );
        self::assertSame(
            ['errors' => [['message' => 'Cannot return null for non-nullable field Query.strict.', 'path' => ['strict'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]], 'data' => null],
            $executor->execute(new Operation(OperationType::Query, [new Field('chained'), new Field('strict')]))->toResponse(),
        );
    }

    #[Test]
    public function aDeferredObjectCompletesItsSubSelection(): void
    {
        $result = self::query([new Field('posts', selectionSet: [new Field('title'), new Field('author', selectionSet: [new Field('name'), new Field('secret')])])]);

        self::assertSame([
            ['message' => 'Internal server error.', 'path' => ['posts', 0, 'author', 'secret'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']],
            ['message' => 'Internal server error.', 'path' => ['posts', 1, 'author', 'secret'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']],
            ['message' => 'Internal server error.', 'path' => ['posts', 2, 'author', 'secret'], 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']],
        ], $result['errors'] ?? null);
        self::assertSame(['posts' => [['title' => 'First', 'author' => null], ['title' => 'Second', 'author' => null], ['title' => 'Third', 'author' => null]]], $result['data'] ?? null);
    }

    #[Test]
    public function mutationRootFieldsRunOneAfterAnother(): void
    {
        $blog = new Blog();
        $operation = new Operation(OperationType::Mutation, [
            new Field('createPost', ['input' => ['title' => 'Fourth', 'authorId' => '3']], [new Field('id'), new Field('author', selectionSet: [new Field('name')])]),
            new Field('rename', ['id' => '3', 'name' => 'Caio S.'], [new Field('name')]),
        ]);

        $result = (new Executor($blog->schema))->execute($operation)->toResponse();

        self::assertSame(['data' => ['createPost' => ['id' => '13', 'author' => ['name' => 'Caio']], 'rename' => ['name' => 'Caio S.']]], $result);
        self::assertSame(['createPost:start', 'createPost:done', 'rename'], $blog->log);
    }

    #[Test]
    public function aFailingNonNullMutationFieldStopsTheRest(): void
    {
        $calls = [];
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int')]), new ObjectType('Mutation', [
            new FieldDefinition('first', new NonNullType('Int'), resolver: static function () use (&$calls): Deferred {
                $calls[] = 'first';

                return new Deferred(static fn(): ?int => null);
            }),
            new FieldDefinition('second', 'Int', resolver: static function () use (&$calls): int {
                $calls[] = 'second';

                return 2;
            }),
        ]));

        $result = (new Executor($schema))->execute(new Operation(OperationType::Mutation, [new Field('first'), new Field('second')]))->toResponse();

        self::assertArrayHasKey('data', $result);
        self::assertNull($result['data']);
        self::assertSame(['first'], $calls);
    }

    #[Test]
    public function aSynchronousMutationFailureAlsoStopsTheRest(): void
    {
        $calls = [];
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int')]), new ObjectType('Mutation', [
            new FieldDefinition('ok', 'Int', resolver: static function () use (&$calls): int {
                $calls[] = 'ok';

                return 1;
            }),
            new FieldDefinition('first', new NonNullType('Int'), resolver: static fn(): ?int => null),
            new FieldDefinition('second', 'Int', resolver: static function () use (&$calls): int {
                $calls[] = 'second';

                return 2;
            }),
        ]));

        $result = (new Executor($schema))->execute(new Operation(OperationType::Mutation, [new Field('ok'), new Field('first'), new Field('second')]))->toResponse();

        self::assertArrayHasKey('data', $result);
        self::assertNull($result['data']);
        self::assertSame(['ok'], $calls);
    }

    #[Test]
    public function aMutationFieldErrorCarriesItsPath(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int')]), new ObjectType('Mutation', [
            new FieldDefinition('ok', 'Int', resolver: static fn(): int => 1),
            new FieldDefinition('boom', 'Int', resolver: static fn(): never => throw new NotFound()),
        ]));

        self::assertSame(
            ['errors' => [['message' => 'Post not found.', 'path' => ['boom'], 'extensions' => ['code' => 'NOT_FOUND']]], 'data' => ['ok' => 1, 'boom' => null]],
            (new Executor($schema))->execute(new Operation(OperationType::Mutation, [new Field('ok'), new Field('boom')]))->toResponse(),
        );
    }

    #[Test]
    public function aTypeTheExecutorCannotCompleteFailsTheField(): void
    {
        $custom = new class implements \KaririCode\GraphQL\Contract\NamedType, \KaririCode\GraphQL\Contract\OutputType {
            public string $name = 'Custom';

            public string $description = '';
        };
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('odd', $custom, resolver: static fn(): string => 'x')]));

        self::assertSame('Field Query.odd has a type the executor cannot complete.', self::firstError($schema, [new Field('odd')]));
    }

    #[Test]
    public function typenameAnswersOnRootAndNestedTypes(): void
    {
        self::assertSame(['data' => ['__typename' => 'Query', 'post' => ['__typename' => 'Post']]], self::query([new Field('__typename'), new Field('post', ['id' => 10], [new Field('__typename')])]));
    }

    #[Test]
    public function enumArgumentsArriveAsInternalValues(): void
    {
        $priority = new EnumType('Priority', ['LOW' => 1, 'HIGH' => 9]);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('level', $priority, [new Argument('at', $priority)], resolver: static fn(mixed $root, array $args): mixed => $args['at'])]));
        $operation = new Operation(OperationType::Query, [new Field('level', ['at' => new EnumLiteral('HIGH')], alias: 'literal'), new Field('level', ['at' => new Variable('p')], alias: 'variable')], variables: [new VariableDefinition('p', 'Priority')]);

        self::assertSame(['data' => ['literal' => 'HIGH', 'variable' => 'LOW']], (new Executor($schema))->execute($operation, ['p' => 'LOW'])->toResponse());
    }

    /**
     * @param list<Selection> $selections
     *
     * @return array<string, mixed>
     */
    private static function query(array $selections): array
    {
        return self::execute(new Operation(OperationType::Query, $selections));
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    private static function execute(Operation $operation, array $variables = []): array
    {
        return (new Executor((new Blog())->schema))->execute($operation, $variables)->toResponse();
    }

    /** @param list<Selection> $selections */
    private static function firstError(Schema $schema, array $selections): string
    {
        $result = (new Executor($schema))->execute(new Operation(OperationType::Query, $selections));
        self::assertNotSame([], $result->errors);

        return $result->errors[0]->message;
    }
}
