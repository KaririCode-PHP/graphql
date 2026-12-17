<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Type;

use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Exception\SchemaException;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\Members;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TypesTest extends TestCase
{
    #[Test]
    public function anObjectTypeFindsItsFieldsByName(): void
    {
        $id = new FieldDefinition('id', 'ID');
        $name = new FieldDefinition('name', 'String');
        $isTypeOf = static fn(): bool => true;
        $user = new ObjectType('User', [$id, $name], interfaces: ['Node'], isTypeOf: $isTypeOf, description: 'A person.');

        self::assertSame($id, $user->field('id'));
        self::assertSame($name, $user->field('name'));
        self::assertNull($user->field('email'));
        self::assertSame([$id, $name], $user->fields);
        self::assertSame($isTypeOf, $user->isTypeOf);
        self::assertSame('A person.', $user->description);
    }

    #[Test]
    public function anObjectTypeNamesItsInterfacesWhetherGivenAsTypesOrNames(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: [$node, 'Entity']);

        self::assertSame(['Node', 'Entity'], $user->interfaceNames());
        self::assertTrue($user->implements('Node'));
        self::assertTrue($user->implements('Entity'));
        self::assertFalse($user->implements('Post'));
        self::assertSame([], (new ObjectType('Plain', [new FieldDefinition('a', 'Int')]))->interfaceNames());
    }

    #[Test]
    public function aRepeatedFieldIsRejectedWhereTheTypeIsBuilt(): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('[GQL_2605] Field "id" is defined more than once in type User.');

        new ObjectType('User', [new FieldDefinition('id', 'ID'), new FieldDefinition('id', 'String')]);
    }

    #[Test]
    public function anInterfaceFindsItsFieldsAndKeepsItsTypeResolver(): void
    {
        $resolveType = static fn(): string => 'User';
        $id = new FieldDefinition('id', 'ID');
        $node = new InterfaceType('Node', [$id], resolveType: $resolveType, description: 'Has an id.');

        self::assertSame($id, $node->field('id'));
        self::assertNull($node->field('name'));
        self::assertSame($resolveType, $node->resolveType);
        self::assertSame('Has an id.', $node->description);

        $this->expectExceptionMessage('in interface Node');
        new InterfaceType('Node', [$id, $id]);
    }

    #[Test]
    public function aUnionNamesItsMembers(): void
    {
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')]);
        $result = new UnionType('Result', [$user, 'Post'], description: 'Search hits.');

        self::assertSame(['User', 'Post'], $result->memberNames());
        self::assertTrue($result->includes('User'));
        self::assertTrue($result->includes('Post'));
        self::assertFalse($result->includes('Comment'));
        self::assertNull($result->resolveType);
        self::assertSame('Search hits.', $result->description);
    }

    #[Test]
    public function anInputObjectFindsItsFieldsByName(): void
    {
        $first = new Argument('first', 'Int', defaultValue: 10);
        $filter = new InputObjectType('Filter', [$first], 'Paging.');

        self::assertSame($first, $filter->field('first'));
        self::assertNull($filter->field('last'));
        self::assertSame('Paging.', $filter->description);

        $this->expectExceptionMessage('[GQL_2605] Field "first" is defined more than once in input Filter.');
        new InputObjectType('Filter', [$first, $first]);
    }

    #[Test]
    public function wrappersKeepWhatTheyWrap(): void
    {
        $list = new ListType('User');
        $nonNull = new NonNullType($list);

        self::assertSame('User', $list->ofType);
        self::assertSame($list, $nonNull->ofType);
    }

    #[Test]
    public function aNonNullTypeCannotWrapAnother(): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('[GQL_2612]');

        new NonNullType(new NonNullType('ID'));
    }

    #[Test]
    public function notationWritesTypesAsADocumentDoes(): void
    {
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')]);

        self::assertSame('User', Notation::of('User'));
        self::assertSame('User', Notation::of($user));
        self::assertSame('[User!]!', Notation::of(new NonNullType(new ListType(new NonNullType($user)))));
        self::assertSame('[[Int]]', Notation::of(new ListType(new ListType('Int'))));
        self::assertSame('KaririCode\\GraphQL\\Contract\\Type@anonymous', Notation::of(new class implements \KaririCode\GraphQL\Contract\Type {}));
    }

    #[Test]
    public function membersIndexesByNameAndRejectsRepeats(): void
    {
        $a = new FieldDefinition('a', 'Int');
        $b = new FieldDefinition('b', 'Int');

        self::assertSame(['a' => $a, 'b' => $b], Members::index([$a, $b], 'type T'));
        self::assertSame([], Members::index([], 'type T'));

        $this->expectExceptionMessage('[GQL_2605] Field "a" is defined more than once in type T.');
        Members::index([$a, $b, $a], 'type T');
    }
}
