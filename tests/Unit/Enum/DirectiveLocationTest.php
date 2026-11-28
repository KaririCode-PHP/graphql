<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Enum;

use KaririCode\GraphQL\Enum\DirectiveLocation;
use PHPUnit\Framework\TestCase;

final class DirectiveLocationTest extends TestCase
{
    public function testCaseCount(): void
    {
        $this->assertCount(19, DirectiveLocation::cases());
    }

    public function testExecutableLocations(): void
    {
        $this->assertTrue(DirectiveLocation::Query->isExecutable());
        $this->assertTrue(DirectiveLocation::Field->isExecutable());
        $this->assertFalse(DirectiveLocation::Schema->isExecutable());
        $this->assertFalse(DirectiveLocation::Object->isExecutable());
    }

    public function testTypeSystemLocations(): void
    {
        $this->assertTrue(DirectiveLocation::Schema->isTypeSystem());
        $this->assertTrue(DirectiveLocation::FieldDefinition->isTypeSystem());
        $this->assertFalse(DirectiveLocation::Query->isTypeSystem());
    }

    public function testSdlName(): void
    {
        $this->assertSame('QUERY', DirectiveLocation::Query->sdlName());
        $this->assertSame('FRAGMENT_SPREAD', DirectiveLocation::FragmentSpread->sdlName());
        $this->assertSame('INPUT_FIELD_DEFINITION', DirectiveLocation::InputFieldDefinition->sdlName());
    }

    public function testFromSdlName(): void
    {
        $this->assertSame(DirectiveLocation::Query, DirectiveLocation::fromSdlName('QUERY'));
        $this->assertSame(DirectiveLocation::Field, DirectiveLocation::fromSdlName('field'));
        $this->assertNull(DirectiveLocation::fromSdlName('UNKNOWN'));
    }

    public function testExecutableAndTypeSystemAreExhaustive(): void
    {
        foreach (DirectiveLocation::cases() as $case) {
            $this->assertTrue(
                $case->isExecutable() xor $case->isTypeSystem(),
                "Case {$case->name} must be exactly one of executable or type-system",
            );
        }
    }
}
