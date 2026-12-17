<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Execution;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Execution\Deferred;
use KaririCode\GraphQL\Core\Execution\ExecutionResult;
use KaririCode\GraphQL\Core\Execution\FieldCollector;
use KaririCode\GraphQL\Core\Execution\Position;
use KaririCode\GraphQL\Core\Execution\ResolveInfo;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Tests\Support\Blog;
use KaririCode\GraphQL\Core\Type\ObjectType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExecutionPartsTest extends TestCase
{
    #[Test]
    public function aRejectedResultHasErrorsAndNoData(): void
    {
        $error = new GraphQLError('Bad.');
        $result = ExecutionResult::rejected([$error]);

        self::assertFalse($result->executed);
        self::assertTrue($result->hasErrors());
        self::assertSame(['errors' => [['message' => 'Bad.']]], $result->toResponse());
    }

    #[Test]
    public function anExecutedResultAlwaysHasData(): void
    {
        self::assertSame(['data' => ['a' => 1]], ExecutionResult::executed(['a' => 1], [])->toResponse());
        self::assertSame(['data' => null], ExecutionResult::executed(null, [])->toResponse());
        self::assertFalse(ExecutionResult::executed(['a' => 1], [])->hasErrors());
        self::assertSame(['errors' => [['message' => 'X.']], 'data' => ['a' => null]], ExecutionResult::executed(['a' => null], [new GraphQLError('X.')])->toResponse());
    }

    #[Test]
    public function aDeferredRunsItsThunkEachTimeItIsAsked(): void
    {
        $calls = 0;
        $deferred = new Deferred(static function () use (&$calls): int {
            return ++$calls;
        });

        self::assertSame(1, $deferred->run());
        self::assertSame(2, $deferred->run());
    }

    #[Test]
    public function theCollectorGroupsFieldsByResponseKeyInDocumentOrder(): void
    {
        $blog = new Blog();
        $user = self::object($blog->schema, 'User');
        $collector = new FieldCollector($blog->schema, ['yes' => true, 'no' => false]);
        $name = new Field('name');
        $again = new Field('name', directives: [new Directive('include', ['if' => new Variable('yes')])]);
        $hidden = new Field('role', directives: [new Directive('include', ['if' => new Variable('no')])]);
        $skipped = new Field('id', directives: [new Directive('skip', ['if' => true])]);
        $kept = new Field('id', alias: 'key', directives: [new Directive('skip', ['if' => new Variable('missing')])]);
        $fromNode = new Field('id');
        $fromPost = new Field('title');

        $fields = $collector->collect($user, [
            $name, $hidden, $skipped, $kept,
            new InlineFragment([$again, $fromNode], 'Node'),
            new InlineFragment([$fromPost], 'Post'),
            new InlineFragment([new Field('secret')], 'SearchResult', [new Directive('include', ['if' => false])]),
        ]);

        self::assertSame(['name' => [$name, $again], 'key' => [$kept], 'id' => [$fromNode]], $fields);
    }

    #[Test]
    public function aDirectiveWithoutItsConditionCountsAsFalse(): void
    {
        $blog = new Blog();
        $kept = new Field('name', directives: [new Directive('skip')]);

        self::assertSame(['name' => [$kept]], (new FieldCollector($blog->schema, []))->collect(self::object($blog->schema, 'User'), [$kept, new Field('role', directives: [new Directive('include')])]));
    }

    #[Test]
    public function fragmentConditionsApplyByTypeInterfaceOrUnion(): void
    {
        $blog = new Blog();
        $post = self::object($blog->schema, 'Post');
        $collector = new FieldCollector($blog->schema, []);
        $a = new Field('id');
        $b = new Field('title');
        $c = new Field('__typename');

        self::assertSame(['id' => [$a], 'title' => [$b], '__typename' => [$c]], $collector->collect($post, [new InlineFragment([$a], 'Post'), new InlineFragment([$b], 'Node'), new InlineFragment([$c], 'SearchResult'), new InlineFragment([new Field('name')], 'User'), new InlineFragment([new Field('x')], 'Ghost')]));
    }

    #[Test]
    public function subfieldsMergeTheSelectionsOfEveryNode(): void
    {
        $blog = new Blog();
        $user = self::object($blog->schema, 'User');
        $collector = new FieldCollector($blog->schema, []);
        $name = new Field('name');
        $role = new Field('role');

        self::assertSame(['name' => [$name], 'role' => [$role]], $collector->subfields($user, [new Field('user', selectionSet: [$name]), new Field('user'), new Field('user', selectionSet: [$role])]));
    }

    #[Test]
    public function aPositionExtendsItsPathAndNamesItsField(): void
    {
        $blog = new Blog();
        $location = new Location(5, 9);
        $info = new ResolveInfo(
            fieldName: 'friends',
            fields: [new Field('friends', selectionSet: [new Field('id')], location: $location)],
            returnType: $blog->schema->resolve('User'),
            parentType: self::object($blog->schema, 'User'),
            path: ['user', 'friends'],
            schema: $blog->schema,
            operation: new Operation(OperationType::Query, [new Field('user')]),
            variables: [],
            rootValue: null,
        );
        $position = new Position($info, ['user', 'friends']);

        self::assertSame(['user', 'friends', 3], $position->at(3)->path);
        self::assertSame(['user', 'friends'], $position->path);
        self::assertSame('User.friends', $position->field());
        self::assertSame([$location], $position->locations());
        self::assertSame([], (new Position(new ResolveInfo(fieldName: 'a', fields: [new Field('a')], returnType: $info->returnType, parentType: $info->parentType, path: ['a'], schema: $blog->schema, operation: $info->operation, variables: [], rootValue: null), ['a']))->locations());
    }

    private static function object(Schema $schema, string $name): ObjectType
    {
        $type = $schema->type($name);
        self::assertInstanceOf(ObjectType::class, $type);

        return $type;
    }
}
