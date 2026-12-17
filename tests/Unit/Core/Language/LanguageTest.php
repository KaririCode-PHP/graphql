<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Language;

use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Exception\InvalidOperationException;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Name;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Type\NonNullType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function names(): iterable
    {
        yield 'letters' => ['user', true];
        yield 'underscore first' => ['_id', true];
        yield 'digits after' => ['field2', true];
        yield 'one letter' => ['a', true];
        yield 'double underscore' => ['__typename', true];
        yield 'digit first' => ['2nd', false];
        yield 'dash' => ['first-name', false];
        yield 'space' => ['a b', false];
        yield 'empty' => ['', false];
        yield 'non-ascii' => ['ação', false];
        yield 'trailing newline' => ["user\n", false];
    }

    #[Test]
    #[DataProvider('names')]
    public function namesFollowTheGraphQLSyntax(string $name, bool $valid): void
    {
        self::assertSame($valid, Name::isValid($name));
    }

    #[Test]
    public function anIntegerKeyIsNotAName(): void
    {
        $this->expectException(InvalidOperationException::class);
        $this->expectExceptionMessage('[GQL_2630] Argument name "0" is not a GraphQL name');

        Name::check('argument', 0);
    }

    #[Test]
    public function aFieldKeepsItsPartsAndAnswersWithItsResponseKey(): void
    {
        $location = new Location(2, 3);
        $directive = new Directive('include', ['if' => true]);
        $field = new Field('user', ['id' => 1], [new Field('name')], 'author', [$directive], $location);

        self::assertSame('author', $field->responseKey());
        self::assertSame('user', (new Field('user'))->responseKey());
        self::assertSame(['id' => 1], $field->arguments);
        self::assertSame([$directive], $field->directives);
        self::assertSame($location, $field->location);
        self::assertNull((new Field('name'))->selectionSet);
    }

    /** @return iterable<string, array{\Closure(): object, string}> */
    public static function invalidModels(): iterable
    {
        yield 'field name' => [static fn(): Field => new Field('1st'), 'Field name "1st"'];
        yield 'alias' => [static fn(): Field => new Field('a', alias: 'b c'), 'Alias name "b c"'];
        yield 'argument name' => [static fn(): Field => new Field('a', ['x-y' => 1]), 'Argument name "x-y"'];
        yield 'empty selection set' => [static fn(): Field => new Field('a', selectionSet: []), 'The selection set of field a is empty'];
        yield 'empty fragment' => [static fn(): InlineFragment => new InlineFragment([]), 'The selection set of an inline fragment is empty'];
        yield 'type condition' => [static fn(): InlineFragment => new InlineFragment([new Field('a')], 'Bad Type'), 'Type condition name "Bad Type"'];
        yield 'directive name' => [static fn(): Directive => new Directive('@skip'), 'Directive name "@skip"'];
        yield 'directive argument' => [static fn(): Directive => new Directive('skip', ['if!' => true]), 'Argument name "if!"'];
        yield 'variable' => [static fn(): Variable => new Variable('$id'), 'Variable name "$id"'];
        yield 'enum literal' => [static fn(): EnumLiteral => new EnumLiteral('1'), 'Enum literal name "1"'];
        yield 'enum literal true' => [static fn(): EnumLiteral => new EnumLiteral('true'), 'Enum literal name "true"'];
        yield 'enum literal false' => [static fn(): EnumLiteral => new EnumLiteral('false'), 'Enum literal name "false"'];
        yield 'enum literal null' => [static fn(): EnumLiteral => new EnumLiteral('null'), 'Enum literal name "null"'];
        yield 'variable definition' => [static fn(): VariableDefinition => new VariableDefinition('a.b', 'Int'), 'Variable name "a.b"'];
        yield 'operation name' => [static fn(): Operation => new Operation(OperationType::Query, [new Field('a')], 'my-query'), 'Operation name "my-query"'];
        yield 'empty operation' => [static fn(): Operation => new Operation(OperationType::Query, []), 'The selection set of the operation is empty'];
        yield 'line zero' => [static fn(): Location => new Location(0, 1), 'Source location 0:1 is invalid'];
        yield 'column zero' => [static fn(): Location => new Location(1, 0), 'Source location 1:0 is invalid'];
    }

    /** @param \Closure(): object $build */
    #[Test]
    #[DataProvider('invalidModels')]
    public function aModelNoDocumentCanProduceIsRejected(\Closure $build, string $message): void
    {
        try {
            $build();
            self::fail('expected an InvalidOperationException');
        } catch (InvalidOperationException $error) {
            self::assertStringContainsString($message, $error->getMessage());
            self::assertContains($error->errorCode, [GqlCode::InvalidDocumentName, GqlCode::EmptySelectionSet, GqlCode::InvalidLocation]);
        }
    }

    #[Test]
    public function theSmallestValidModelsAreAccepted(): void
    {
        self::assertSame(1, (new Location(1, 1))->line);
        self::assertSame('ACTIVE', (new EnumLiteral('ACTIVE'))->name);
        self::assertSame('trueish', (new EnumLiteral('trueish'))->name);
        self::assertSame('id', (new Variable('id'))->name);
        self::assertSame('Post', (new InlineFragment([new Field('a')], 'Post'))->typeCondition);
        self::assertNull((new InlineFragment([new Field('a')]))->typeCondition);
        self::assertSame('skip', (new Directive('skip'))->name);
        self::assertSame([], (new Directive('skip'))->arguments);
    }

    #[Test]
    public function aVariableDefinitionTellsAnAbsentDefaultFromNull(): void
    {
        $required = new VariableDefinition('id', new NonNullType('ID'));
        $nullDefault = new VariableDefinition('after', 'String', defaultValue: null);

        self::assertFalse($required->hasDefault());
        self::assertSame(Undefined::Value, $required->defaultValue);
        self::assertTrue($nullDefault->hasDefault());
        self::assertNull($nullDefault->defaultValue);
    }

    #[Test]
    public function anOperationKeepsItsParts(): void
    {
        $variables = [new VariableDefinition('id', 'ID')];
        $selection = [new Field('user')];
        $operation = new Operation(OperationType::Mutation, $selection, 'Rename', $variables);

        self::assertSame(OperationType::Mutation, $operation->type);
        self::assertSame($selection, $operation->selectionSet);
        self::assertSame('Rename', $operation->name);
        self::assertSame($variables, $operation->variables);
        self::assertNull((new Operation(OperationType::Query, $selection))->name);
    }
}
