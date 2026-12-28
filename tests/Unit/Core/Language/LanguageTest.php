<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Language;

use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Enum\DocumentElement;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Exception\EmptySelectionSetException;
use KaririCode\GraphQL\Exception\InvalidDocumentNameException;
use KaririCode\GraphQL\Exception\InvalidLocationException;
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
use PHPUnit\Framework\Attributes\Group;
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
        $this->expectException(InvalidDocumentNameException::class);
        $this->expectExceptionMessage('[GQL_2630] Argument name is not a GraphQL name');

        Name::check(DocumentElement::Argument, 0);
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

    /** @return iterable<string, array{\Closure(): object, class-string<InvalidOperationException>, non-empty-string, array<string, mixed>}> */
    public static function invalidModels(): iterable
    {
        yield 'field name' => [static fn(): Field => new Field('1st'), InvalidDocumentNameException::class, 'Field name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Field, 'name' => '1st']];
        yield 'alias' => [static fn(): Field => new Field('a', alias: 'b c'), InvalidDocumentNameException::class, 'Alias name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Alias, 'name' => 'b c']];
        yield 'argument name' => [static fn(): Field => new Field('a', ['x-y' => 1]), InvalidDocumentNameException::class, 'Argument name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Argument, 'name' => 'x-y']];
        yield 'empty selection set' => [static fn(): Field => new Field('a', selectionSet: []), EmptySelectionSetException::class, 'The selection set of a field is empty; GraphQL requires at least one selection.', ['field' => 'a']];
        yield 'empty fragment' => [static fn(): InlineFragment => new InlineFragment([]), EmptySelectionSetException::class, 'The selection set of an inline fragment is empty; GraphQL requires at least one selection.', []];
        yield 'type condition' => [static fn(): InlineFragment => new InlineFragment([new Field('a')], 'Bad Type'), InvalidDocumentNameException::class, 'Type condition name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::TypeCondition, 'name' => 'Bad Type']];
        yield 'directive name' => [static fn(): Directive => new Directive('@skip'), InvalidDocumentNameException::class, 'Directive name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Directive, 'name' => '@skip']];
        yield 'directive argument' => [static fn(): Directive => new Directive('skip', ['if!' => true]), InvalidDocumentNameException::class, 'Argument name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Argument, 'name' => 'if!']];
        yield 'variable' => [static fn(): Variable => new Variable('$id'), InvalidDocumentNameException::class, 'Variable name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Variable, 'name' => '$id']];
        yield 'enum literal' => [static fn(): EnumLiteral => new EnumLiteral('1'), InvalidDocumentNameException::class, 'Enum literal name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::EnumLiteral, 'name' => '1']];
        yield 'enum literal true' => [static fn(): EnumLiteral => new EnumLiteral('true'), InvalidDocumentNameException::class, 'Enum literal name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::EnumLiteral, 'name' => 'true']];
        yield 'enum literal false' => [static fn(): EnumLiteral => new EnumLiteral('false'), InvalidDocumentNameException::class, 'Enum literal name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::EnumLiteral, 'name' => 'false']];
        yield 'enum literal null' => [static fn(): EnumLiteral => new EnumLiteral('null'), InvalidDocumentNameException::class, 'Enum literal name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::EnumLiteral, 'name' => 'null']];
        yield 'variable definition' => [static fn(): VariableDefinition => new VariableDefinition('a.b', 'Int'), InvalidDocumentNameException::class, 'Variable name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Variable, 'name' => 'a.b']];
        yield 'operation name' => [static fn(): Operation => new Operation(OperationType::Query, [new Field('a')], 'my-query'), InvalidDocumentNameException::class, 'Operation name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Operation, 'name' => 'my-query']];
        yield 'empty operation' => [static fn(): Operation => new Operation(OperationType::Query, []), EmptySelectionSetException::class, 'The selection set of the operation is empty; GraphQL requires at least one selection.', []];
        yield 'line zero' => [static fn(): Location => new Location(0, 1), InvalidLocationException::class, 'The lines and columns of a source location start at 1.', ['locationLine' => 0, 'locationColumn' => 1]];
        yield 'column zero' => [static fn(): Location => new Location(1, 0), InvalidLocationException::class, 'The lines and columns of a source location start at 1.', ['locationLine' => 1, 'locationColumn' => 0]];
    }

    /**
     * The document is what the client sent: a name it got wrong stays out of
     * the message and lives in the typed data of the failure (E-047).
     *
     * @param \Closure(): object $build
     * @param class-string<InvalidOperationException> $class
     * @param non-empty-string $message
     * @param array<string, mixed> $data
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidModels')]
    public function aModelNoDocumentCanProduceIsRejected(\Closure $build, string $class, string $message, array $data): void
    {
        try {
            $build();
            self::fail('expected an InvalidOperationException');
        } catch (InvalidOperationException $error) {
            self::assertInstanceOf($class, $error);
            self::assertStringEndsWith($message, $error->getMessage());

            foreach ($data as $property => $value) {
                self::assertSame($value, (new \ReflectionProperty($error, $property))->getValue($error), $property);
            }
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
