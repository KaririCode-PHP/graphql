<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Definition;

use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\EnumValue;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DefinitionsTest extends TestCase
{
    #[Test]
    public function anArgumentWithoutDefaultHasUndefinedAsItsDefault(): void
    {
        $argument = new Argument('first', 'Int');

        self::assertSame(Undefined::Value, $argument->defaultValue);
        self::assertFalse($argument->hasDefault());
        self::assertFalse($argument->isRequired());
        self::assertSame('', $argument->description);
    }

    #[Test]
    public function nullIsADefaultOfItsOwn(): void
    {
        $argument = new Argument('after', 'String', defaultValue: null, description: 'Cursor.');

        self::assertTrue($argument->hasDefault());
        self::assertNull($argument->defaultValue);
        self::assertSame('Cursor.', $argument->description);
    }

    #[Test]
    public function onlyANonNullArgumentWithoutDefaultIsRequired(): void
    {
        self::assertTrue((new Argument('id', new NonNullType('ID')))->isRequired());
        self::assertFalse((new Argument('id', new NonNullType('ID'), defaultValue: '1'))->isRequired());
        self::assertFalse((new Argument('ids', new ListType(new NonNullType('ID'))))->isRequired());
    }

    #[Test]
    public function anEnumValueIsDeprecatedWhenItHasAReason(): void
    {
        $value = new EnumValue(3, 'Third.', 'Use FOURTH.');

        self::assertSame(3, $value->value);
        self::assertSame('Third.', $value->description);
        self::assertTrue($value->isDeprecated());
        self::assertFalse((new EnumValue(1))->isDeprecated());
    }

    #[Test]
    public function aFieldFindsItsArgumentsByName(): void
    {
        $first = new Argument('first', 'Int');
        $after = new Argument('after', 'String');
        $resolver = static fn(): array => [];
        $field = new FieldDefinition('posts', new ListType('Post'), [$first, $after], $resolver, 'The posts.', 'Use feed.');

        self::assertSame($first, $field->argument('first'));
        self::assertSame($after, $field->argument('after'));
        self::assertNull($field->argument('before'));
        self::assertSame($resolver, $field->resolver);
        self::assertSame('The posts.', $field->description);
        self::assertTrue($field->isDeprecated());
        self::assertFalse((new FieldDefinition('id', 'ID'))->isDeprecated());
        self::assertNull((new FieldDefinition('id', 'ID'))->resolver);
    }
}
