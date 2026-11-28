<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Definition;

use KaririCode\GraphQL\Definition\Argument;
use KaririCode\GraphQL\Definition\FieldDefinition;
use PHPUnit\Framework\TestCase;

final class FieldDefinitionTest extends TestCase
{
    public function testBasicField(): void
    {
        $field = new FieldDefinition('name', 'String');
        $this->assertSame('name', $field->name);
        $this->assertSame('String', $field->type);
        $this->assertFalse($field->isDeprecated());
        $this->assertFalse($field->hasResolver());
        $this->assertFalse($field->hasArguments());
    }

    public function testFieldWithResolver(): void
    {
        $resolver = fn () => 'test';
        $field = new FieldDefinition('name', 'String', resolver: $resolver);
        $this->assertTrue($field->hasResolver());
    }

    public function testFieldWithArguments(): void
    {
        $field = new FieldDefinition('user', 'User', arguments: [
            'id' => new Argument('id', 'ID'),
        ]);
        $this->assertTrue($field->hasArguments());
    }

    public function testDeprecatedField(): void
    {
        $field = new FieldDefinition('old', 'String', deprecationReason: 'Use new');
        $this->assertTrue($field->isDeprecated());
        $this->assertSame('Use new', $field->deprecationReason);
    }
}
