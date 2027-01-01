<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Validation;

use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Tests\Support\Blog;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Validation\OperationValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OperationValidatorTest extends TestCase
{
    #[Test]
    public function aValidOperationHasNoErrors(): void
    {
        $operation = self::query([
            new Field('user', ['id' => new Variable('id')], [
                new Field('name'),
                new Field('friends', selectionSet: [new Field('__typename'), new Field('id', directives: [new Directive('include', ['if' => new Variable('withIds')])])]),
            ]),
            new Field('users', ['filter' => ['role' => new EnumLiteral('ADMIN'), 'first' => 2]], [new Field('id')], alias: 'admins'),
            new Field('search', selectionSet: [new Field('__typename'), new InlineFragment([new Field('name')], 'User'), new InlineFragment([new Field('title')], 'Post')]),
            new Field('node', ['id' => '10'], [new Field('id'), new InlineFragment([new Field('title')], 'Post'), new InlineFragment([new Field('id')], directives: [new Directive('skip', ['if' => false])])]),
        ], [new VariableDefinition('id', new NonNullType('ID')), new VariableDefinition('withIds', new NonNullType('Boolean'), defaultValue: true)]);

        self::assertSame([], self::validate($operation));
    }

    /** @return iterable<string, array{list<Selection>, list<string>}> */
    public static function selectionErrors(): iterable
    {
        yield 'unknown field' => [[new Field('nope')], ['Cannot query field "nope" on type "Query".']];
        yield 'unknown nested field' => [[new Field('posts', selectionSet: [new Field('body')])], ['Cannot query field "body" on type "Post".']];
        yield 'field on a union' => [[new Field('search', selectionSet: [new Field('name')])], ['Cannot query field "name" on type "SearchResult".']];
        yield 'introspection' => [[new Field('__schema', selectionSet: [new Field('types')])], ['Introspection is not supported by this executor.']];
        yield 'type introspection' => [[new Field('__type', ['name' => 'User'], [new Field('name')])], ['Introspection is not supported by this executor.']];
        yield 'unknown meta field' => [[new Field('__secret')], ['Cannot query field "__secret" on type "Query".']];
        yield 'typename with arguments' => [[new Field('__typename', ['x' => 1])], ['Unknown argument "x" on field "Query.__typename".']];
        yield 'typename with selection' => [[new Field('__typename', selectionSet: [new Field('a')])], ['Field "__typename" must not have a selection since type "String!" has no subfields.']];
        yield 'unknown argument' => [[new Field('posts', ['first' => 1], [new Field('id')])], ['Unknown argument "first" on field "Query.posts".']];
        yield 'missing required argument' => [[new Field('user', selectionSet: [new Field('id')])], ['Field "Query.user" argument "id" of type "ID!" is required, but it was not provided.']];
        yield 'null for a required argument' => [[new Field('user', ['id' => null], [new Field('id')])], ['Expected value of type "ID!", found null.']];
        yield 'selection on a leaf' => [[new Field('user', ['id' => 1], [new Field('name', selectionSet: [new Field('length')])])], ['Field "name" must not have a selection since type "String" has no subfields.']];
        yield 'leaf selection on a composite' => [[new Field('posts')], ['Field "posts" of type "[Post]" must have a selection of subfields.']];
        yield 'unknown fragment type' => [[new Field('search', selectionSet: [new InlineFragment([new Field('id')], 'Comment')])], ['Unknown type "Comment".']];
        yield 'fragment on a scalar' => [[new Field('search', selectionSet: [new InlineFragment([new Field('id')], 'String')])], ['Fragment cannot condition on non composite type "String".']];
        yield 'impossible fragment' => [[new Field('posts', selectionSet: [new InlineFragment([new Field('name')], 'User')])], ['Fragment cannot be spread here as objects of type "Post" can never be of type "User".']];
        yield 'fields inside an impossible fragment are not checked' => [[new Field('posts', selectionSet: [new InlineFragment([new Field('nope')], 'User')])], ['Fragment cannot be spread here as objects of type "Post" can never be of type "User".']];
        yield 'unknown directive' => [[new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('cached')])], ['Unknown directive "@cached".']];
        yield 'repeated directive' => [[new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('skip', ['if' => true]), new Directive('skip', ['if' => false])])], ['The directive "@skip" can only be used once at this location.']];
        yield 'directive without if' => [[new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('include')])], ['Directive "@include" argument "if" of type "Boolean!" is required, but it was not provided.']];
        yield 'directive with another argument' => [[new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('skip', ['if' => true, 'when' => 1])])], ['Unknown argument "when" on directive "@skip".']];
        yield 'directive if of another type' => [[new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('skip', ['if' => 'yes'])])], ['Expected value of type "Boolean", found "yes"; Boolean cannot represent a non boolean value: "yes"']];
        yield 'directive on a fragment' => [[new Field('search', selectionSet: [new InlineFragment([new Field('__typename')], directives: [new Directive('defer')])])], ['Unknown directive "@defer".']];
        yield 'different fields under one key' => [[new Field('posts', selectionSet: [new Field('id'), new Field('title', alias: 'id')])], ['Fields "id" conflict because "id" and "title" are different fields. Use different aliases on the fields to fetch both if this was intentional.']];
        yield 'different fields under one alias' => [[new Field('posts', selectionSet: [new Field('id', alias: 'x'), new Field('title', alias: 'x')])], ['Fields "x" conflict because "id" and "title" are different fields.']];
        yield 'different arguments under one key' => [[new Field('user', ['id' => 1], [new Field('id')]), new Field('user', ['id' => 2], [new Field('id')])], ['Fields "user" conflict because they have differing arguments. Use different aliases on the fields to fetch both if this was intentional.']];
        yield 'different arguments through a fragment' => [[new Field('user', ['id' => 1], [new Field('id')]), new InlineFragment([new Field('user', ['id' => 2], [new Field('id')])])], ['Fields "user" conflict because they have differing arguments.']];
    }

    /**
     * @param list<Selection> $selections
     * @param list<string> $messages
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('selectionErrors')]
    public function selectionErrorsAreReported(array $selections, array $messages): void
    {
        $errors = self::validate(self::query($selections));

        self::assertCount(count($messages), $errors);

        foreach ($messages as $index => $message) {
            self::assertNotSame('', $message);
            self::assertStringStartsWith($message, $errors[$index]->message);
            self::assertSame(['code' => GraphQLError::VALIDATION_FAILED], $errors[$index]->extensions);
        }
    }

    /** @return iterable<string, array{list<Selection>, list<string>}> */
    public static function moreSelectionErrors(): iterable
    {
        $node = static fn(Selection ...$selections): Field => new Field('node', ['id' => '1'], array_values($selections));

        yield 'interface and object parents must agree' => [[$node(new Field('id'), new InlineFragment([new Field('name', alias: 'id')], 'User'))], ['Fields "id" conflict because "id" and "name" are different fields.']];
        yield 'a conflict after two object parents that may differ' => [[new Field('search', selectionSet: [new InlineFragment([new Field('name', alias: 'x')], 'User'), new InlineFragment([new Field('title', alias: 'x')], 'Post'), new Field('__typename', alias: 'k'), new InlineFragment([new Field('id', alias: 'k')], 'Post')])], ['Fields "k" conflict because "__typename" and "id" are different fields.']];
        yield 'every field of a fragment counts' => [[new Field('posts', selectionSet: [new Field('id'), new InlineFragment([new Field('title'), new Field('title', alias: 'id')])])], ['Fields "id" conflict because "id" and "title" are different fields.']];
        yield 'a list argument against a scalar' => [[new Field('search', ['term' => ['a']], [new Field('__typename')]), new Field('search', ['term' => 'a'], [new Field('__typename')])], ['Expected value of type "String", found ["a"]', 'Fields "search" conflict because they have differing arguments.']];
        yield 'a variable against an enum literal of the same name' => [[new Field('users', ['filter' => ['role' => new EnumLiteral('GUEST')]], [new Field('id')]), new Field('users', ['filter' => ['role' => new Variable('GUEST')]], [new Field('id')])], ['Fields "users" conflict because they have differing arguments.', 'Variable "$GUEST" is not defined.']];
        yield 'two unknown arguments' => [[new Field('posts', ['first' => 1, 'last' => 2], [new Field('id')])], ['Unknown argument "first" on field "Query.posts".', 'Unknown argument "last" on field "Query.posts".']];
        yield 'two unknown directives' => [[new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('cached'), new Directive('live')])], ['Unknown directive "@cached".', 'Unknown directive "@live".']];
        yield 'two unknown input fields' => [[new Field('users', ['filter' => ['age' => 1, 'city' => 'x']], [new Field('id')])], ['Field "age" is not defined by type "UserFilter".', 'Field "city" is not defined by type "UserFilter".']];
        yield 'fields inside a valid fragment' => [[new Field('search', selectionSet: [new InlineFragment([new Field('nope')], 'User')])], ['Cannot query field "nope" on type "User".']];
        yield 'a single wrong value for a list' => [[new Field('users', ['filter' => ['role' => 'x']], [new Field('id')])], ['Enum "Role" cannot represent non-enum value: "x".']];
    }

    /**
     * @param list<Selection> $selections
     * @param list<string> $messages
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('moreSelectionErrors')]
    public function everyErrorOfASelectionIsReported(array $selections, array $messages): void
    {
        $errors = self::validate(self::query($selections));

        self::assertCount(count($messages), $errors);

        foreach ($messages as $index => $message) {
            self::assertNotSame('', $message);
            self::assertStringStartsWith($message, $errors[$index]->message);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function variablesInDirectivesAndListItemsNeedNonNullTypes(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('tagged', 'Int', [new Argument('tags', new ListType(new NonNullType('String')))])]));
        $directive = self::query([new Field('posts', selectionSet: [new Field('id')], directives: [new Directive('skip', ['if' => new Variable('flag')])])], [new VariableDefinition('flag', 'Boolean')]);
        $item = new Operation(OperationType::Query, [new Field('tagged', ['tags' => [new Variable('tag')]])], variables: [new VariableDefinition('tag', 'String')]);
        $single = new Operation(OperationType::Query, [new Field('tagged', ['tags' => 5])]);

        self::assertSame(['Variable "$flag" of type "Boolean" used in position expecting type "Boolean!".'], self::messages($directive));
        self::assertSame(['Variable "$tag" of type "String" used in position expecting type "String!".'], self::messages($item, $schema));
        self::assertSame(['Expected value of type "String", found 5; String cannot represent a non string value: 5'], self::messages($single, $schema));
    }

    #[Test]
    public function aRepeatedVariableIsComparedByItsFirstDefinition(): void
    {
        $operation = self::query([new Field('user', ['id' => new Variable('id')], [new Field('id')])], [new VariableDefinition('id', new NonNullType('ID')), new VariableDefinition('id', 'Int')]);

        self::assertSame(['There can be only one variable named "$id".'], self::messages($operation));
    }

    #[Test]
    public function everyRepeatedVariableIsReported(): void
    {
        $operation = self::query([new Field('user', ['id' => new Variable('a')], [new Field('id')]), new Field('node', ['id' => new Variable('b')], [new Field('id')])], [
            new VariableDefinition('a', new NonNullType('ID')), new VariableDefinition('b', new NonNullType('ID')),
            new VariableDefinition('a', new NonNullType('ID')), new VariableDefinition('b', new NonNullType('ID')),
        ]);

        self::assertSame(['There can be only one variable named "$a".', 'There can be only one variable named "$b".'], self::messages($operation));
    }

    #[Test]
    public function aVariableOfUnknownTypeDoesNotHideTheNextDefinition(): void
    {
        $operation = self::query([new Field('user', ['id' => new Variable('a')], [new Field('id')]), new Field('node', ['id' => new Variable('b')], [new Field('id')])], [new VariableDefinition('a', 'Ghost'), new VariableDefinition('b', 'Phantom')]);

        self::assertSame(['Unknown type "Ghost".', 'Unknown type "Phantom".'], self::messages($operation));
    }

    #[Test]
    #[Group('fail-closed')]
    public function bothLimitsAreReportedByTheValidator(): void
    {
        $operation = self::query([new Field('user', ['id' => 1], [new Field('friends', selectionSet: [new Field('name')])]), new Field('posts', selectionSet: [new Field('id')]), new Field('search', selectionSet: [new Field('__typename')])]);
        $validator = new OperationValidator((new Blog())->schema, new ExecutionLimits(maxDepth: 1, maxFields: 2));

        self::assertCount(2, $validator->validate($operation));
    }

    #[Test]
    public function sameFieldsWithEqualArgumentsMerge(): void
    {
        $operation = self::query([
            new Field('user', ['id' => new Variable('id')], [new Field('name')]),
            new Field('user', ['id' => new Variable('id')], [new Field('role')]),
            new Field('users', ['filter' => ['role' => new EnumLiteral('GUEST')]], [new Field('id')]),
            new Field('users', ['filter' => ['role' => new EnumLiteral('GUEST')]], [new Field('name')]),
            new Field('search', selectionSet: [new InlineFragment([new Field('name', alias: 'label')], 'User'), new InlineFragment([new Field('title', alias: 'label')], 'Post')]),
        ], [new VariableDefinition('id', new NonNullType('ID'))]);

        self::assertSame([], self::validate($operation));
    }

    #[Test]
    #[Group('fail-closed')]
    public function argumentsThatDifferOnlyByVariableOrEnumNameConflict(): void
    {
        $byVariable = self::query([new Field('user', ['id' => new Variable('a')], [new Field('id')]), new Field('user', ['id' => new Variable('b')], [new Field('id')])], [new VariableDefinition('a', new NonNullType('ID')), new VariableDefinition('b', new NonNullType('ID'))]);
        $byEnum = self::query([new Field('users', ['filter' => ['role' => new EnumLiteral('GUEST')]], [new Field('id')]), new Field('users', ['filter' => ['role' => new EnumLiteral('ADMIN')]], [new Field('id')])]);
        $byKey = self::query([new Field('users', ['filter' => ['role' => new EnumLiteral('GUEST')]], [new Field('id')]), new Field('users', ['filter' => ['first' => 1]], [new Field('id')])]);
        $byType = self::query([new Field('user', ['id' => 1], [new Field('id')]), new Field('user', ['id' => '1'], [new Field('id')])]);

        foreach ([$byVariable, $byEnum, $byKey, $byType] as $operation) {
            $errors = self::validate($operation);
            self::assertCount(1, $errors);
            self::assertStringContainsString('differing arguments', $errors[0]->message);
        }
    }

    /** @return iterable<string, array{mixed, list<string>}> */
    public static function literalErrors(): iterable
    {
        yield 'string for an input object' => ['x', ['Expected value of type "UserFilter", found "x".']];
        yield 'list for an input object' => [[1], ['Expected value of type "UserFilter", found [1].']];
        yield 'unknown input field' => [['age' => 1], ['Field "age" is not defined by type "UserFilter".']];
        yield 'string for an enum' => [['role' => 'ADMIN'], ['Enum "Role" cannot represent non-enum value: "ADMIN".']];
        yield 'unknown enum value' => [['role' => new EnumLiteral('ROOT')], ['Value "ROOT" does not exist in "Role" enum.']];
        yield 'string for an int' => [['first' => 'ten'], ['Expected value of type "Int", found "ten"; Int cannot represent non-integer value: "ten"']];
        yield 'enum literal for an int' => [['first' => new EnumLiteral('TEN')], ['Expected value of type "Int", found TEN.']];
    }

    /** @param list<string> $messages */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('literalErrors')]
    public function literalArgumentValuesAreCheckedAgainstTheirTypes(mixed $filter, array $messages): void
    {
        $errors = self::validate(self::query([new Field('users', ['filter' => $filter], [new Field('id')], location: new Location(4, 2))]));

        self::assertSame($messages, array_map(static fn(GraphQLError $error): string => $error->message, $errors));
        self::assertEquals([new Location(4, 2)], $errors[0]->locations);
    }

    #[Test]
    #[Group('fail-closed')]
    public function requiredInputFieldsMustBeProvided(): void
    {
        $mutation = new Operation(OperationType::Mutation, [new Field('createPost', ['input' => ['title' => 'Hi']], [new Field('id')])]);

        self::assertSame(['Field "PostInput.authorId" of required type "ID!" was not provided.'], self::messages($mutation));
    }

    #[Test]
    public function aSingleValueStandsForAListOfOne(): void
    {
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('tagged', 'Int', [new Argument('tags', new ListType(new NonNullType('String')))])]));
        $single = new Operation(OperationType::Query, [new Field('tagged', ['tags' => 'php'])]);
        $list = new Operation(OperationType::Query, [new Field('tagged', ['tags' => ['php', 'graphql']])]);
        $badItem = new Operation(OperationType::Query, [new Field('tagged', ['tags' => ['php', null]])]);

        self::assertSame([], self::validate($single, $schema));
        self::assertSame([], self::validate($list, $schema));
        self::assertSame(['Expected value of type "String!", found null.'], self::messages($badItem, $schema));
    }

    /** @return iterable<string, array{list<Selection>, list<VariableDefinition>, list<string>}> */
    public static function variableErrors(): iterable
    {
        $user = static fn(mixed $id): Field => new Field('user', ['id' => $id], [new Field('id')]);

        yield 'undefined variable' => [[$user(new Variable('id'))], [], ['Variable "$id" is not defined.']];
        yield 'unused variable' => [[$user(1)], [new VariableDefinition('id', 'ID')], ['Variable "$id" is never used.']];
        yield 'repeated variable' => [[$user(new Variable('id'))], [new VariableDefinition('id', new NonNullType('ID')), new VariableDefinition('id', new NonNullType('ID'))], ['There can be only one variable named "$id".']];
        yield 'unknown type' => [[$user(new Variable('id'))], [new VariableDefinition('id', 'Identifier')], ['Unknown type "Identifier".']];
        yield 'output type' => [[$user(new Variable('id'))], [new VariableDefinition('id', new NonNullType('User'))], ['Variable "$id" cannot be non-input type "User!".']];
        yield 'nullable into non-null' => [[$user(new Variable('id'))], [new VariableDefinition('id', 'ID')], ['Variable "$id" of type "ID" used in position expecting type "ID!".']];
        yield 'another type' => [[$user(new Variable('id'))], [new VariableDefinition('id', new NonNullType('Int'))], ['Variable "$id" of type "Int!" used in position expecting type "ID!".']];
        yield 'list into scalar' => [[$user(new Variable('id'))], [new VariableDefinition('id', new NonNullType(new ListType('ID')))], ['Variable "$id" of type "[ID]!" used in position expecting type "ID!".']];
        yield 'null default into non-null' => [[$user(new Variable('id'))], [new VariableDefinition('id', 'ID', defaultValue: null)], ['Variable "$id" of type "ID" used in position expecting type "ID!".']];
        yield 'invalid default' => [[$user(new Variable('id'))], [new VariableDefinition('id', new NonNullType('ID'), defaultValue: true)], ['Variable "$id" has an invalid default value: Expected value of type "ID", found true; ID cannot represent value: true']];
        yield 'default with a variable' => [[$user(new Variable('id'))], [new VariableDefinition('other', 'ID', defaultValue: '1'), new VariableDefinition('id', new NonNullType(new ListType('ID')), defaultValue: [new Variable('other')])], ['Variable "$id" has a default value that uses a variable; defaults must be constant.', 'Variable "$id" of type "[ID]!" used in position expecting type "ID!".', 'Variable "$other" is never used.']];
    }

    /**
     * @param list<Selection> $selections
     * @param list<VariableDefinition> $variables
     * @param list<string> $messages
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('variableErrors')]
    public function variableErrorsAreReported(array $selections, array $variables, array $messages): void
    {
        self::assertSame($messages, self::messages(self::query($selections, $variables)));
    }

    #[Test]
    public function aNullableVariableFillsANonNullPositionWhenADefaultCovers(): void
    {
        $withVariableDefault = self::query([new Field('user', ['id' => new Variable('id')], [new Field('id')])], [new VariableDefinition('id', 'ID', defaultValue: '1')]);
        $withLocationDefault = self::query([new Field('search', ['term' => new Variable('term')], [new Field('__typename')])], [new VariableDefinition('term', 'String')]);
        $intoInputField = self::query([new Field('users', ['filter' => ['first' => new Variable('first')]], [new Field('id')])], [new VariableDefinition('first', 'Int')]);
        $intoListItem = self::query([new Field('users', ['filter' => new Variable('filter')], [new Field('id')])], [new VariableDefinition('filter', new InputObjectType('UserFilter', []))]);

        self::assertSame([], self::validate($withVariableDefault));
        self::assertSame([], self::validate($withLocationDefault));
        self::assertSame([], self::validate($intoInputField));
        self::assertSame(['Unknown type "UserFilter".'], self::messages($intoListItem));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aVariableUsedTwiceIsCheckedAtEachUse(): void
    {
        $operation = self::query([
            new Field('user', ['id' => new Variable('id')], [new Field('id')]),
            new Field('node', ['id' => new Variable('id')], [new Field('id')], alias: 'again'),
            new Field('search', ['term' => new Variable('id')], [new Field('__typename')]),
        ], [new VariableDefinition('id', new NonNullType('ID'))]);

        self::assertSame(['Variable "$id" of type "ID!" used in position expecting type "String".'], self::messages($operation));
    }

    #[Test]
    public function variableTypesMayBeGivenAsSchemaTypes(): void
    {
        $blog = new Blog();
        $id = $blog->schema->type('ID');
        self::assertNotNull($id);
        $operation = self::query([new Field('user', ['id' => new Variable('id')], [new Field('id')])], [new VariableDefinition('id', new NonNullType($id))]);

        self::assertSame([], self::validate($operation, $blog->schema));
    }

    #[Test]
    #[Group('fail-closed')]
    public function operationsTheSchemaDoesNotSupportAreRejected(): void
    {
        $subscription = new Operation(OperationType::Subscription, [new Field('posts', selectionSet: [new Field('id')])]);
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int')]));
        $mutation = new Operation(OperationType::Mutation, [new Field('a')]);

        self::assertSame(['Subscriptions are not supported; this executor runs queries and mutations.'], self::messages($subscription));
        self::assertSame(['The schema defines no mutation type.'], self::messages($mutation, $schema));
    }

    /** The number of reports counts the visits of the merge check: once per field selection set, not once per fragment. */
    #[Test]
    #[Group('fail-closed')]
    public function aConflictInsideNestedFragmentsIsReportedOnce(): void
    {
        $selections = [new Field('id'), new Field('title', alias: 'id')];

        for ($level = 0; $level < 20; ++$level) {
            $selections = [new InlineFragment($selections)];
        }

        $errors = self::messages(self::query([new Field('posts', selectionSet: $selections)]));

        self::assertCount(1, $errors);
        self::assertStringStartsWith('Fields "id" conflict because "id" and "title" are different fields.', $errors[0]);
    }

    /** @return iterable<string, array{list<Selection>, int}> */
    public static function mergesInsideFragments(): iterable
    {
        $name = new Field('name', alias: 'x');
        $id = new Field('id', alias: 'x');
        $user = static fn(Selection ...$selections): InlineFragment => new InlineFragment(array_values($selections), 'User');
        $post = static fn(Selection ...$selections): InlineFragment => new InlineFragment(array_values($selections), 'Post');

        yield 'a conflict inside a fragment, after another object type used the key' => [[$user($name), $post(new Field('title', alias: 'x'), $id)], 1];
        yield 'a conflict between an inner fragment and the fields around it' => [[$user($name), $post($id, new InlineFragment([new Field('title', alias: 'x')]))], 1];
        yield 'the same conflict in two sibling fragments' => [[$post(new Field('title', alias: 'x'), $id), $user($name, $id)], 2];
        yield 'three fields of one key, two of them different' => [[$user($name, $name, $id, $id)], 2];
        yield 'a conflict behind a fragment on another type' => [[$post(new Field('title', alias: 'x')), $user($name), $user($id)], 1];
        yield 'a conflict behind fragments on two other types' => [[$post(new Field('title', alias: 'x')), $user($name), $post(new Field('title', alias: 'x')), $user($name), $user($id), $post($id)], 2];
        yield 'a field of every type against one of an object type' => [[$post(new Field('__typename', alias: 'x')), $user($name), new Field('__typename', alias: 'x')], 1];
        yield 'the same field of every type behind a fragment on another type' => [[$post(new Field('__typename', alias: 'x')), $user(new Field('__typename', alias: 'x')), new Field('__typename', alias: 'x')], 0];
        yield 'object types that never apply to the same value' => [[$user($name, new InlineFragment([$name])), $post(new Field('title', alias: 'x'))], 0];
    }

    /** @param list<Selection> $selections */
    #[Test]
    #[DataProvider('mergesInsideFragments')]
    public function fieldsMergeWithinEachFragment(array $selections, int $conflicts): void
    {
        $errors = self::messages(self::query([new Field('search', selectionSet: $selections)]));

        self::assertCount($conflicts, $errors);

        foreach ($errors as $error) {
            self::assertStringStartsWith('Fields "x" conflict because', $error);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function limitsAreCheckedFirstAndAlone(): void
    {
        $deep = self::query([new Field('user', ['id' => 1], [new Field('friends', selectionSet: [new Field('friends', selectionSet: [new Field('nope')])])])]);
        $validator = new OperationValidator((new Blog())->schema, new ExecutionLimits(maxDepth: 2));

        self::assertSame(['The operation nests fields more than 2 levels deep.'], array_map(static fn(GraphQLError $error): string => $error->message, $validator->validate($deep)));
    }

    /** @return iterable<string, array{\Closure(string): Operation}> */
    public static function placesOfALongName(): iterable
    {
        $everywhere = static fn(Selection $shared): Operation => self::query(array_map(static fn(int $index): Field => new Field('user', ['id' => 1], [new InlineFragment([$shared])], alias: 'a' . $index), range(1, 200)));

        yield 'field' => [static fn(string $name): Operation => $everywhere(new Field($name))];
        yield 'argument' => [static fn(string $name): Operation => $everywhere(new Field('name', [$name => 1]))];
        yield 'variable' => [static fn(string $name): Operation => $everywhere(new Field('name', directives: [new Directive('skip', ['if' => new Variable($name)])]))];
        yield 'enum value' => [static fn(string $name): Operation => $everywhere(new Field('name', directives: [new Directive('skip', ['if' => new EnumLiteral($name)])]))];
        yield 'directive' => [static fn(string $name): Operation => $everywhere(new Field('name', directives: [new Directive($name)]))];
        yield 'type condition' => [static fn(string $name): Operation => $everywhere(new InlineFragment([new Field('name')], $name))];
        yield 'alias' => [static fn(string $name): Operation => $everywhere(new InlineFragment([new Field('name', alias: $name), new Field('id', alias: $name)]))];
        yield 'input field' => [static fn(string $name): Operation => self::query(array_map(static fn(int $index): Field => new Field('users', ['filter' => [$name => 1]], [new Field('id')], alias: 'a' . $index), range(1, 200)))];
    }

    /** @param \Closure(string): Operation $operation */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('placesOfALongName')]
    public function aLongNameSharedByManyFieldsDoesNotGrowTheErrors(\Closure $operation): void
    {
        $validator = new OperationValidator((new Blog())->schema, new ExecutionLimits(maxNameLength: 40_000));
        $errors = array_map(static fn(GraphQLError $error): string => $error->message, $validator->validate($operation(str_repeat('n', 40_000))));

        self::assertStringContainsString(str_repeat('n', 64) . '…', $errors[0]);
        self::assertStringNotContainsString(str_repeat('n', 65), implode('', $errors));
        self::assertLessThan(40_000, strlen(implode('', $errors)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function onlyTheFirstHundredErrorsAreListed(): void
    {
        $fields = static fn(int $count): Operation => self::query(array_map(static fn(int $index): Field => new Field('nope' . $index), range(1, $count)));

        self::assertCount(100, self::validate($fields(100)));

        foreach ([101, 400] as $count) {
            $errors = self::validate($fields($count));

            self::assertCount(101, $errors);
            self::assertSame('Cannot query field "nope100" on type "Query".', $errors[99]->message);
            self::assertEquals(GraphQLError::validation('There are more errors; only the first 100 are listed.'), $errors[100]);
        }
    }

    /**
     * @param list<Selection> $selections
     * @param list<VariableDefinition> $variables
     */
    private static function query(array $selections, array $variables = []): Operation
    {
        return new Operation(OperationType::Query, $selections, variables: $variables);
    }

    /** @return list<GraphQLError> */
    private static function validate(Operation $operation, ?Schema $schema = null): array
    {
        return (new OperationValidator($schema ?? (new Blog())->schema, new ExecutionLimits()))->validate($operation);
    }

    /** @return list<string> */
    private static function messages(Operation $operation, ?Schema $schema = null): array
    {
        return array_map(static fn(GraphQLError $error): string => $error->message, self::validate($operation, $schema));
    }
}
