<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Schema;

use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Exception\SchemaException;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\Scalars;
use KaririCode\GraphQL\Core\Type\ScalarType;
use KaririCode\GraphQL\Core\Type\UnionType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    #[Test]
    public function theTypeMapHoldsReachableTypesAndTheBuiltInScalars(): void
    {
        $post = new ObjectType('Post', [new FieldDefinition('title', 'String')]);
        $user = new ObjectType('User', [new FieldDefinition('posts', new ListType(new NonNullType($post)))]);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('me', $user)]));

        self::assertSame(['Query', 'User', 'Post', 'Int', 'Float', 'String', 'Boolean', 'ID'], array_keys($schema->types()));
        self::assertSame($user, $schema->type('User'));
        self::assertSame($post, $schema->type('Post'));
        self::assertNull($schema->type('Comment'));
    }

    #[Test]
    public function typesReferencedByNameComeFromTheTypesList(): void
    {
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')]);
        $role = new EnumType('Role', ['ADMIN']);
        $filter = new InputObjectType('Filter', [new Argument('role', 'Role')]);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('users', new ListType('User'), [new Argument('filter', 'Filter')])]), types: [$user, $filter, $role]);

        self::assertSame($user, $schema->type('User'));
        self::assertSame($filter, $schema->type('Filter'));
        self::assertSame($role, $schema->type('Role'));
    }

    #[Test]
    public function aScalarNamedLikeABuiltInReplacesIt(): void
    {
        $id = new ScalarType('ID', static fn(mixed $value): string => 'id:' . (is_scalar($value) ? (string) $value : ''), static fn(mixed $value): mixed => $value);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('id', 'ID')]), types: [$id]);

        self::assertSame($id, $schema->type('ID'));
    }

    #[Test]
    public function rootTypesAnswerByOperation(): void
    {
        $query = new ObjectType('Query', [new FieldDefinition('a', 'Int')]);
        $mutation = new ObjectType('Mutation', [new FieldDefinition('b', 'Int')]);
        $subscription = new ObjectType('Subscription', [new FieldDefinition('c', 'Int')]);
        $schema = new Schema($query, $mutation, $subscription);
        $queryOnly = new Schema($query);

        self::assertSame($query, $schema->rootType(OperationType::Query));
        self::assertSame($mutation, $schema->rootType(OperationType::Mutation));
        self::assertSame($subscription, $schema->rootType(OperationType::Subscription));
        self::assertNull($queryOnly->rootType(OperationType::Mutation));
        self::assertNull($queryOnly->rootType(OperationType::Subscription));
        self::assertSame($mutation, $schema->mutation);
    }

    #[Test]
    public function referencesResolveAndUnwrap(): void
    {
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')]);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('me', 'User')]), types: [$user]);
        $wrapped = new NonNullType(new ListType('User'));

        self::assertSame($user, $schema->resolve('User'));
        self::assertSame($wrapped, $schema->resolve($wrapped));
        self::assertSame($user, $schema->named($wrapped));
        self::assertSame($user, $schema->named('User'));
        self::assertSame('ID', $schema->named(new ListType(new ListType('ID')))->name);

        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('[GQL_2604] Type "Ghost" is not defined in the schema.');
        $schema->resolve('Ghost');
    }

    #[Test]
    public function possibleTypesFollowUnionsAndImplementations(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: ['Node']);
        $post = new ObjectType('Post', [new FieldDefinition('id', 'ID')], interfaces: [$node]);
        $tag = new ObjectType('Tag', [new FieldDefinition('id', 'ID')]);
        $result = new UnionType('Result', ['Post', 'Tag']);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', 'Node'), new FieldDefinition('result', 'Result')]), types: [$user, $post, $tag, $result, $node]);

        self::assertSame([$user, $post], $schema->possibleTypes($node));
        self::assertSame([$post, $tag], $schema->possibleTypes($result));
        self::assertSame([$tag], $schema->possibleTypes($tag));
        self::assertTrue($schema->isPossibleType($node, $user));
        self::assertFalse($schema->isPossibleType($node, $tag));
        self::assertTrue($schema->isPossibleType($result, $tag));
        self::assertFalse($schema->isPossibleType($result, $user));
    }

    #[Test]
    public function eachInterfaceKeepsItsOwnImplementations(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
        $named = new InterfaceType('Named', [new FieldDefinition('name', 'String')]);
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID'), new FieldDefinition('name', 'String')], interfaces: ['Node', 'Named']);
        $tag = new ObjectType('Tag', [new FieldDefinition('name', 'String')], interfaces: ['Named']);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', $node), new FieldDefinition('named', $named)]), types: [$user, $tag]);

        self::assertSame([$user], $schema->possibleTypes($node));
        self::assertSame([$user, $tag], $schema->possibleTypes($named));
    }

    #[Test]
    public function typesOutsideThePackageAreNeitherNamedNorPossible(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int')]));
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')]);
        $composite = new class implements \KaririCode\GraphQL\Contract\AbstractType {
            public string $name = 'Odd';

            public string $description = '';

            public ?\Closure $resolveType = null;
        };

        self::assertSame([], $schema->possibleTypes($composite));
        self::assertFalse($schema->isPossibleType($composite, $user));

        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('@anonymous" is not defined in the schema.');
        $schema->named(new class implements \KaririCode\GraphQL\Contract\Type {});
    }

    #[Test]
    public function anInterfaceNobodyImplementsHasNoPossibleTypes(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', $node)]));

        self::assertSame([], $schema->possibleTypes($node));
    }

    /** @return iterable<string, array{\Closure(): Schema, GqlCode, string}> */
    public static function invalidSchemas(): iterable
    {
        $id = static fn(string $name = 'id'): FieldDefinition => new FieldDefinition($name, 'ID');
        $query = static fn(FieldDefinition ...$fields): ObjectType => new ObjectType('Query', $fields === [] ? [$id()] : array_values($fields));

        yield 'unknown reference' => [static fn(): Schema => new Schema($query(new FieldDefinition('me', 'User'))), GqlCode::UnknownType, 'Type "User" referenced by "Query.me" is not defined in the schema.'];
        yield 'unknown argument type' => [static fn(): Schema => new Schema($query(new FieldDefinition('me', 'ID', [new Argument('f', 'Filter')]))), GqlCode::UnknownType, 'Type "Filter" referenced by "Query.me(f:)" is not defined'];
        yield 'unknown interface' => [static fn(): Schema => new Schema($query(new FieldDefinition('u', new ObjectType('User', [$id()], interfaces: ['Node'])))), GqlCode::UnknownType, 'Type "Node" referenced by "User"'];
        yield 'unknown union member' => [static fn(): Schema => new Schema($query(new FieldDefinition('r', new UnionType('R', ['Ghost'])))), GqlCode::UnknownType, 'Type "Ghost" referenced by "R"'];
        yield 'unknown input field type' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'ID', [new Argument('f', new InputObjectType('F', [new Argument('x', 'Ghost')]))]))), GqlCode::UnknownType, 'referenced by "F.x"'];
        yield 'two types one name' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', new ObjectType('User', [$id()])), new FieldDefinition('b', new ObjectType('User', [$id()])))), GqlCode::DuplicateType, 'Type "User" is defined more than once.'];
        yield 'invalid type name' => [static fn(): Schema => new Schema(new ObjectType('Bad-Name', [$id()])), GqlCode::InvalidTypeSystemName, 'Type name "Bad-Name"'];
        yield 'reserved type name' => [static fn(): Schema => new Schema(new ObjectType('__Query', [$id()])), GqlCode::ReservedTypeSystemName, 'Type name "__Query" is reserved'];
        yield 'invalid field name' => [static fn(): Schema => new Schema($query($id('my-id'))), GqlCode::InvalidTypeSystemName, 'Field name "my-id"'];
        yield 'reserved field name' => [static fn(): Schema => new Schema($query($id('__id'))), GqlCode::ReservedTypeSystemName, 'Field name "__id"'];
        yield 'empty object' => [static fn(): Schema => new Schema(new ObjectType('Query', [])), GqlCode::EmptyType, 'Type "Query" must define at least one field.'];
        yield 'empty interface' => [static fn(): Schema => new Schema($query(new FieldDefinition('n', new InterfaceType('Node', [])))), GqlCode::EmptyType, 'Interface "Node" must define at least one field.'];
        yield 'empty union' => [static fn(): Schema => new Schema($query(new FieldDefinition('r', new UnionType('R', [])))), GqlCode::EmptyType, 'Union "R" must define at least one member type.'];
        yield 'empty enum' => [static fn(): Schema => new Schema($query(new FieldDefinition('e', new EnumType('E', [])))), GqlCode::EmptyType, 'Enum "E" must define at least one value.'];
        yield 'empty input' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'ID', [new Argument('f', new InputObjectType('F', []))]))), GqlCode::EmptyType, 'Input "F" must define at least one field.'];
        yield 'input as output' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', new ListType(new InputObjectType('F', [new Argument('x', 'Int')]))))), GqlCode::NotAnOutputType, 'The type of "Query.a" must be an output type; "F" is an input object.'];
        yield 'input by name as output' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'F')), types: [new InputObjectType('F', [new Argument('x', 'Int')])]), GqlCode::NotAnOutputType, 'The type of "Query.a" must be an output type'];
        yield 'object as argument' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'ID', [new Argument('u', new ListType(new ObjectType('User', [$id()])))]))), GqlCode::NotAnInputType, 'The type of "Query.a(u:)" must be an input type; "User" is'];
        yield 'object by name in input field' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'ID', [new Argument('f', new InputObjectType('F', [new Argument('u', 'User')]))]), new FieldDefinition('u', new ObjectType('User', [$id()])))), GqlCode::NotAnInputType, 'The type of "F.u" must be an input type'];
        yield 'invalid argument name' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'ID', [new Argument('1', 'Int')]))), GqlCode::InvalidTypeSystemName, 'Argument name "1"'];
        yield 'invalid input field name' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'ID', [new Argument('f', new InputObjectType('F', [new Argument('__x', 'Int')]))]))), GqlCode::ReservedTypeSystemName, 'Input field name "__x"'];
        yield 'repeated argument' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', 'ID', [new Argument('x', 'Int'), new Argument('x', 'Int')]))), GqlCode::DuplicateMember, 'Argument "x" is defined more than once in "Query.a".'];
        yield 'union of interface' => [static fn(): Schema => new Schema($query(new FieldDefinition('r', new UnionType('R', ['Node'])), new FieldDefinition('n', new InterfaceType('Node', [$id()])))), GqlCode::InvalidUnionMember, 'Union "R" can only include object types; "Node" is not one.'];
        yield 'repeated union member' => [static fn(): Schema => new Schema($query(new FieldDefinition('r', new UnionType('R', [new ObjectType('A', [$id()]), 'A'])))), GqlCode::DuplicateMember, 'Member "A" is defined more than once in "R".'];
        yield 'implements a non-interface' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', new ObjectType('A', [$id()], interfaces: ['B'])), new FieldDefinition('b', new ObjectType('B', [$id()])))), GqlCode::InvalidInterface, 'Type "A" can only implement interfaces; "B" is not one.'];
        yield 'implements twice' => [static fn(): Schema => new Schema($query(new FieldDefinition('a', new ObjectType('A', [$id()], interfaces: [new InterfaceType('N', [$id()]), 'N'])))), GqlCode::DuplicateMember, 'Interface "N" is defined more than once in "A".'];
        yield 'enum value name' => [static fn(): Schema => new Schema($query(new FieldDefinition('e', new EnumType('E', ['ok', 'not-ok'])))), GqlCode::InvalidTypeSystemName, 'Enum value name "not-ok"'];
        yield 'enum value true' => [static fn(): Schema => new Schema($query(new FieldDefinition('e', new EnumType('E', ['true'])))), GqlCode::ReservedTypeSystemName, 'Enum value name "true" is reserved'];
        yield 'enum value null' => [static fn(): Schema => new Schema($query(new FieldDefinition('e', new EnumType('E', ['null'])))), GqlCode::ReservedTypeSystemName, 'Enum value name "null" is reserved'];
        yield 'enum value with int key' => [static fn(): Schema => new Schema($query(new FieldDefinition('e', new EnumType('E', [3 => 1])))), GqlCode::InvalidTypeSystemName, 'Enum value name "3"'];
    }

    /** @param \Closure(): Schema $build */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidSchemas')]
    public function anInvalidTypeSystemIsRejectedWhenBuilt(\Closure $build, GqlCode $code, string $message): void
    {
        try {
            $build();
            self::fail('expected a SchemaException');
        } catch (SchemaException $error) {
            self::assertSame($code, $error->errorCode);
            self::assertStringContainsString($message, $error->getMessage());
        }
    }

    /** @return iterable<string, array{InterfaceType, ObjectType, string}> */
    public static function brokenImplementations(): iterable
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', new NonNullType('ID'), [new Argument('format', 'String')])]);

        yield 'missing field' => [$node, new ObjectType('User', [new FieldDefinition('name', 'String')], interfaces: ['Node']), 'Field "User.id" is missing, but interface "Node" defines it.'];
        yield 'wider type' => [$node, new ObjectType('User', [new FieldDefinition('id', 'ID', [new Argument('format', 'String')])], interfaces: ['Node']), 'Field "User.id" returns "ID", not "ID!" or a subtype of it, as interface "Node" requires.'];
        yield 'missing argument' => [$node, new ObjectType('User', [new FieldDefinition('id', new NonNullType('ID'))], interfaces: ['Node']), 'Argument "User.id(format:)" is missing, but interface "Node" defines it.'];
        yield 'argument of another type' => [$node, new ObjectType('User', [new FieldDefinition('id', new NonNullType('ID'), [new Argument('format', 'Int')])], interfaces: ['Node']), 'Argument "User.id(format:)" takes "Int", not "String", as interface "Node" requires.'];
        yield 'extra required argument' => [$node, new ObjectType('User', [new FieldDefinition('id', new NonNullType('ID'), [new Argument('format', 'String'), new Argument('locale', new NonNullType('String'))])], interfaces: ['Node']), 'Argument "User.id(locale:)" is required, but interface "Node" does not define it.'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('brokenImplementations')]
    public function anObjectMustImplementItsInterfacesAsTheSpecificationSays(InterfaceType $interface, ObjectType $object, string $message): void
    {
        try {
            new Schema(new ObjectType('Query', [new FieldDefinition('node', $interface)]), types: [$object]);
            self::fail('expected a SchemaException');
        } catch (SchemaException $error) {
            self::assertSame(GqlCode::InvalidImplementation, $error->errorCode);
            self::assertStringContainsString($message, $error->getMessage());
        }
    }

    #[Test]
    public function covariantFieldsAndOptionalExtraArgumentsImplementAnInterface(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID'), new FieldDefinition('related', new ListType('Node'))]);
        $user = new ObjectType('User', [
            new FieldDefinition('id', new NonNullType('ID'), [new Argument('format', 'String'), new Argument('locale', new NonNullType('String'), defaultValue: 'en')]),
            new FieldDefinition('related', new NonNullType(new ListType(new NonNullType('User')))),
        ], interfaces: ['Node']);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', $node)]), types: [$user]);

        self::assertSame([$user], $schema->possibleTypes($node));
    }

    #[Test]
    public function builtInScalarInstancesPassedTwiceAreTwoTypes(): void
    {
        $this->expectExceptionMessage('[GQL_2603] Type "Int" is defined more than once.');

        new Schema(new ObjectType('Query', [new FieldDefinition('a', Scalars::int()), new FieldDefinition('b', Scalars::int())]));
    }
}
