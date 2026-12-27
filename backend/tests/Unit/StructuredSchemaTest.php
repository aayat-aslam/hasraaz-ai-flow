<?php

namespace Tests\Unit;

use App\Services\AI\StructuredSchema;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;

class StructuredSchemaTest extends TestCase
{
    public function test_valid_structured_output(): void
    {
        $schema = StructuredSchema::compile(
            '{"category":"string","urgent":"boolean"}'
        );

        $result = StructuredSchema::parse(
            '{"category":"sales","urgent":false}',
            $schema
        );

        $this->assertSame(
            'sales',
            $result['category']
        );

        $this->assertFalse($result['urgent']);
    }

    public function test_invalid_type_is_rejected(): void
    {
        $schema = StructuredSchema::compile(
            '{"urgent":"boolean"}'
        );

        $this->expectException(
            InvalidArgumentException::class
        );

        StructuredSchema::parse(
            '{"urgent":"false"}',
            $schema
        );
    }

    public function test_unexpected_fields_are_rejected(): void
    {
        $schema = StructuredSchema::compile(
            '{"category":"string"}'
        );

        $this->expectException(
            InvalidArgumentException::class
        );

        StructuredSchema::parse(
            '{"category":"sales","extra":"value"}',
            $schema
        );
    }
}
