<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Schema;

use KaririCode\GraphQL\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Schema\GraphQLSchema;
use KaririCode\GraphQL\Type\ObjectType;
use PHPUnit\Framework\TestCase;

final class GraphQLSchemaTest extends TestCase
{
    private ObjectType $queryType;
    private ObjectType $mutationType;

    protected function setUp(): void
    {
        $this->queryType = new ObjectType('Query', [
            'hello' => new FieldDefinition('hello', 'String'),
        ]);

        $this->mutationType = new ObjectType('Mutation', [
            'setName' => new FieldDefinition('setName', 'String'),
        ]);
    }

    public function testQueryOnly(): void
    {
        $schema = new GraphQLSchema($this->queryType);
        $this->assertSame($this->queryType, $schema->queryType());
        $this->assertNull($schema->mutationType());
        $this->assertNull($schema->subscriptionType());
    }

    public function testWithMutation(): void
    {
        $schema = new GraphQLSchema($this->queryType, $this->mutationType);
        $this->assertSame($this->mutationType, $schema->mutationType());
    }

    public function testRootTypeFor(): void
    {
        $schema = new GraphQLSchema($this->queryType, $this->mutationType);
        $this->assertSame($this->queryType, $schema->rootTypeFor(OperationType::Query));
        $this->assertSame($this->mutationType, $schema->rootTypeFor(OperationType::Mutation));
        $this->assertNull($schema->rootTypeFor(OperationType::Subscription));
    }

    public function testBuiltInScalarsAreRegistered(): void
    {
        $schema = new GraphQLSchema($this->queryType);
        $this->assertTrue($schema->hasType('Int'));
        $this->assertTrue($schema->hasType('String'));
        $this->assertTrue($schema->hasType('Boolean'));
        $this->assertTrue($schema->hasType('Float'));
        $this->assertTrue($schema->hasType('ID'));
    }

    public function testCustomTypeRegistration(): void
    {
        $userType = new ObjectType('User');
        $schema = new GraphQLSchema($this->queryType, types: ['User' => $userType]);
        $this->assertTrue($schema->hasType('User'));
        $this->assertSame($userType, $schema->type('User'));
    }

    public function testTypesIncludesRootTypes(): void
    {
        $schema = new GraphQLSchema($this->queryType);
        $types = $schema->types();
        $this->assertArrayHasKey('Query', $types);
    }
}
