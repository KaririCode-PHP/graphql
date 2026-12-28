<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Type;

use KaririCode\GraphQL\Core\Definition\EnumValue;
use KaririCode\GraphQL\Exception\CoercionException;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use KaririCode\GraphQL\Exception\SchemaException;
use KaririCode\GraphQL\Core\Type\EnumType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

enum Suit
{
    case Hearts;
    case Spades;
}

final class EnumTypeTest extends TestCase
{
    #[Test]
    public function aListOfNamesMakesEachNameItsOwnValue(): void
    {
        $status = new EnumType('Status', ['ACTIVE', 'SUSPENDED'], 'Account status.');

        self::assertSame(['ACTIVE', 'SUSPENDED'], array_keys($status->values));
        self::assertSame('ACTIVE', $status->values['ACTIVE']->value);
        self::assertSame('SUSPENDED', $status->serialize('SUSPENDED'));
        self::assertSame('ACTIVE', $status->parseValue('ACTIVE'));
        self::assertSame('Account status.', $status->description);
    }

    #[Test]
    public function namesMapToInternalValuesOrToEnumValueDefinitions(): void
    {
        $priority = new EnumType('Priority', ['LOW' => 1, 'HIGH' => new EnumValue(2, 'Urgent.', 'Use CRITICAL.')]);

        self::assertSame(1, $priority->parseValue('LOW'));
        self::assertSame(2, $priority->parseValue('HIGH'));
        self::assertSame('HIGH', $priority->serialize(2));
        self::assertSame('LOW', $priority->serialize(1));
        $high = $priority->value('HIGH');
        $low = $priority->value('LOW');
        self::assertNotNull($high);
        self::assertNotNull($low);
        self::assertSame('Urgent.', $high->description);
        self::assertTrue($high->isDeprecated());
        self::assertFalse($low->isDeprecated());
        self::assertNull($priority->value('MEDIUM'));
    }

    #[Test]
    public function fromEnumMapsTheCasesOfAPhpEnum(): void
    {
        $suit = EnumType::fromEnum('Suit', Suit::class, 'Card suits.');

        self::assertSame(['Hearts', 'Spades'], array_keys($suit->values));
        self::assertSame('Spades', $suit->serialize(Suit::Spades));
        self::assertSame(Suit::Hearts, $suit->parseValue('Hearts'));
        self::assertSame('Card suits.', $suit->description);
    }

    #[Test]
    public function serializeComparesWithIdentity(): void
    {
        $priority = new EnumType('Priority', ['LOW' => 1]);

        $this->expectException(CoercionException::class);
        $this->expectExceptionMessage('Enum "Priority" cannot represent a value of type string.');

        $priority->serialize('1');
    }

    #[Test]
    #[Group('fail-closed')]
    public function parseRejectsUnknownNamesAndNonStrings(): void
    {
        $status = new EnumType('Status', ['ACTIVE']);

        foreach (['PAUSED' => '"PAUSED"', 'x' => '"x"'] as $input => $printed) {
            try {
                $status->parseValue($input);
                self::fail('expected a CoercionException');
            } catch (CoercionException $error) {
                self::assertSame(GqlCode::InvalidInputValue, $error->errorCode);
                self::assertSame("Value {$printed} does not exist in \"Status\" enum.", $error->clientMessage());
            }
        }

        try {
            $status->parseValue(1);
            self::fail('expected an InvalidInputValueException');
        } catch (InvalidInputValueException $error) {
            self::assertSame('Value 1 does not exist in "Status" enum.', $error->clientMessage());
            self::assertSame('[GQL_2640] The value does not exist in enum "Status".', $error->getMessage());
            self::assertSame(1, $error->value);
        }
    }

    #[Test]
    public function aRepeatedNameIsRejected(): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('[GQL_2605] Enum value "ACTIVE" is defined more than once in "Status".');

        new EnumType('Status', ['ACTIVE', 'ACTIVE']);
    }

    #[Test]
    public function aNameAlsoGivenAsAKeyIsRejected(): void
    {
        $this->expectException(SchemaException::class);

        new EnumType('Status', ['ACTIVE', 'ACTIVE' => 1]);
    }
}
