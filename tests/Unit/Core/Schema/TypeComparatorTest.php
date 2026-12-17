<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Schema;

use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Schema\TypeComparator;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TypeComparatorTest extends TestCase
{
    private TypeComparator $types;

    private Schema $schema;

    protected function setUp(): void
    {
        $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: ['Node']);
        $post = new ObjectType('Post', [new FieldDefinition('id', 'ID')], interfaces: ['Node']);
        $tag = new ObjectType('Tag', [new FieldDefinition('id', 'ID')]);
        $result = new UnionType('Result', ['User', 'Tag']);
        $this->schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', $node), new FieldDefinition('result', $result)]), types: [$user, $post, $tag]);
        $this->types = new TypeComparator($this->schema);
    }

    #[Test]
    public function equalityComparesWrappersAndNames(): void
    {
        self::assertTrue($this->types->isEqual('ID', 'ID'));
        self::assertTrue($this->types->isEqual(new NonNullType(new ListType('ID')), new NonNullType(new ListType('ID'))));
        self::assertTrue($this->types->isEqual('User', $this->schema->resolve('User')));
        self::assertFalse($this->types->isEqual('ID', 'String'));
        self::assertFalse($this->types->isEqual(new NonNullType('ID'), 'ID'));
        self::assertFalse($this->types->isEqual('ID', new NonNullType('ID')));
        self::assertFalse($this->types->isEqual(new ListType('ID'), 'ID'));
        self::assertFalse($this->types->isEqual('ID', new ListType('ID')));
        self::assertFalse($this->types->isEqual(new ListType('ID'), new ListType('String')));
        self::assertFalse($this->types->isEqual(new NonNullType('ID'), new ListType('ID')));
    }

    #[Test]
    public function subtypesAreCovariant(): void
    {
        self::assertTrue($this->types->isSubType('ID', 'ID'));
        self::assertTrue($this->types->isSubType(new NonNullType('ID'), 'ID'));
        self::assertTrue($this->types->isSubType('User', 'Node'));
        self::assertTrue($this->types->isSubType(new NonNullType('User'), new NonNullType('Node')));
        self::assertTrue($this->types->isSubType('User', 'Result'));
        self::assertTrue($this->types->isSubType(new ListType(new NonNullType('Post')), new ListType('Node')));
        self::assertFalse($this->types->isSubType('ID', new NonNullType('ID')));
        self::assertFalse($this->types->isSubType('Post', 'Result'));
        self::assertFalse($this->types->isSubType('Node', 'User'));
        self::assertFalse($this->types->isSubType(new ListType('User'), 'User'));
        self::assertFalse($this->types->isSubType('User', new ListType('User')));
        self::assertFalse($this->types->isSubType('Tag', 'Node'));
        self::assertFalse($this->types->isSubType('User', 'Post'));
        self::assertFalse($this->types->isSubType(new ListType('User'), new NonNullType('User')));
        self::assertFalse($this->types->isSubType(new NonNullType(new ListType('User')), 'User'));
    }

    #[Test]
    public function aVariableFitsAPositionOfTheSameTypeOrALooserOne(): void
    {
        self::assertTrue($this->types->isCompatible('ID', 'ID'));
        self::assertTrue($this->types->isCompatible(new NonNullType('ID'), 'ID'));
        self::assertTrue($this->types->isCompatible(new NonNullType('ID'), new NonNullType('ID')));
        self::assertTrue($this->types->isCompatible(new ListType(new NonNullType('ID')), new ListType('ID')));
        self::assertFalse($this->types->isCompatible('ID', new NonNullType('ID')));
        self::assertFalse($this->types->isCompatible('ID', 'String'));
        self::assertFalse($this->types->isCompatible('ID', new ListType('ID')));
        self::assertFalse($this->types->isCompatible(new ListType('ID'), 'ID'));
        self::assertFalse($this->types->isCompatible('User', 'Node'));
        self::assertFalse($this->types->isCompatible(new NonNullType(new ListType('ID')), 'ID'));
    }

    #[Test]
    public function compositeTypesOverlapWhenTheyShareAnObjectType(): void
    {
        $type = fn(string $name): \KaririCode\GraphQL\Contract\CompositeType => $this->composite($name);

        self::assertTrue($this->types->overlap($type('Node'), $type('User')));
        self::assertTrue($this->types->overlap($type('Node'), $type('Result')));
        self::assertTrue($this->types->overlap($type('User'), $type('User')));
        self::assertFalse($this->types->overlap($type('Post'), $type('Result')));
        self::assertFalse($this->types->overlap($type('User'), $type('Tag')));
    }

    private function composite(string $name): \KaririCode\GraphQL\Contract\CompositeType
    {
        $type = $this->schema->type($name);
        self::assertInstanceOf(\KaririCode\GraphQL\Contract\CompositeType::class, $type);

        return $type;
    }
}
