<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Type;

use KaririCode\GraphQL\Definition\FieldDefinition;
use KaririCode\GraphQL\Type\ObjectType;
use PHPUnit\Framework\TestCase;

final class ObjectTypeTest extends TestCase
{
    public function testConstruction(): void
    {
        $type = new ObjectType(
            name: 'User',
            fields: [
                'id' => new FieldDefinition('id', 'ID'),
                'name' => new FieldDefinition('name', 'String'),
            ],
            description: 'A user',
            interfaces: ['Node'],
        );

        $this->assertSame('User', $type->name);
        $this->assertCount(2, $type->fields);
        $this->assertSame('A user', $type->description);
        $this->assertSame(['Node'], $type->interfaces);
    }

    public function testHasField(): void
    {
        $type = new ObjectType('User', ['name' => new FieldDefinition('name', 'String')]);
        $this->assertTrue($type->hasField('name'));
        $this->assertFalse($type->hasField('email'));
    }

    public function testField(): void
    {
        $field = new FieldDefinition('name', 'String');
        $type = new ObjectType('User', ['name' => $field]);
        $this->assertSame($field, $type->field('name'));
        $this->assertNull($type->field('missing'));
    }

    public function testFieldNames(): void
    {
        $type = new ObjectType('User', [
            'id' => new FieldDefinition('id', 'ID'),
            'name' => new FieldDefinition('name', 'String'),
        ]);
        $this->assertSame(['id', 'name'], $type->fieldNames());
    }

    public function testImplementsInterface(): void
    {
        $type = new ObjectType('User', interfaces: ['Node', 'Timestamped']);
        $this->assertTrue($type->implementsInterface('Node'));
        $this->assertFalse($type->implementsInterface('Other'));
    }
}
