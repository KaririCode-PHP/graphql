<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Type;

use KaririCode\GraphQL\Definition\Argument;
use KaririCode\GraphQL\Definition\FieldDefinition;
use KaririCode\GraphQL\Type\InputObjectType;
use KaririCode\GraphQL\Type\InterfaceType;
use PHPUnit\Framework\TestCase;

final class InputObjectInterfaceTypeTest extends TestCase
{
    // ── InputObjectType ───────────────────────────────────────────────

    public function testInputObjectTypeConstruction(): void
    {
        $type = new InputObjectType('CreateUserInput', [
            'name' => new Argument('name', 'String'),
            'email' => new Argument('email', 'String'),
        ], 'Creates a user');

        self::assertSame('CreateUserInput', $type->name);
        self::assertSame('Creates a user', $type->description);
        self::assertCount(2, $type->fields);
    }

    public function testInputObjectHasField(): void
    {
        $type = new InputObjectType('Input', [
            'title' => new Argument('title', 'String'),
        ]);

        self::assertTrue($type->hasField('title'));
        self::assertFalse($type->hasField('missing'));
    }

    public function testInputObjectFieldReturnsArgument(): void
    {
        $arg = new Argument('age', 'Int');
        $type = new InputObjectType('Input', ['age' => $arg]);

        self::assertSame($arg, $type->field('age'));
        self::assertNull($type->field('missing'));
    }

    public function testInputObjectEmptyFields(): void
    {
        $type = new InputObjectType('Empty');

        self::assertSame([], $type->fields);
        self::assertFalse($type->hasField('anything'));
    }

    // ── InterfaceType ─────────────────────────────────────────────────

    public function testInterfaceTypeConstruction(): void
    {
        $type = new InterfaceType('Node', [
            'id' => new FieldDefinition('id', 'ID'),
        ], 'Relay Node interface');

        self::assertSame('Node', $type->name);
        self::assertSame('Relay Node interface', $type->description);
        self::assertCount(1, $type->fields);
    }

    public function testInterfaceHasField(): void
    {
        $type = new InterfaceType('Timestamped', [
            'createdAt' => new FieldDefinition('createdAt', 'DateTime'),
        ]);

        self::assertTrue($type->hasField('createdAt'));
        self::assertFalse($type->hasField('deletedAt'));
    }

    public function testInterfaceFieldReturnsFieldDefinition(): void
    {
        $field = new FieldDefinition('name', 'String');
        $type = new InterfaceType('Named', ['name' => $field]);

        self::assertSame($field, $type->field('name'));
        self::assertNull($type->field('missing'));
    }

    public function testInterfaceEmptyFields(): void
    {
        $type = new InterfaceType('Empty');

        self::assertSame([], $type->fields);
    }
}
