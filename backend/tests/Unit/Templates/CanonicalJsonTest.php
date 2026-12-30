<?php

namespace Tests\Unit\Templates;

use App\Services\Templates\CanonicalJson;
use PHPUnit\Framework\TestCase;

final class CanonicalJsonTest extends TestCase
{
    public function test_object_keys_are_canonicalized(): void
    {
        $first = [
            'b' => 2,
            'a' => 1,
        ];

        $second = [
            'a' => 1,
            'b' => 2,
        ];

        $this->assertSame(
            CanonicalJson::hash($first),

            CanonicalJson::hash($second)
        );
    }

    public function test_list_order_is_preserved(): void
    {
        $this->assertNotSame(
            CanonicalJson::hash([1, 2]),

            CanonicalJson::hash([2, 1])
        );
    }

    public function test_nested_objects_are_canonicalized(): void
    {
        $first = [
            'data' => [
                'z' => 1,
                'a' => 2,
            ],
        ];

        $second = [
            'data' => [
                'a' => 2,
                'z' => 1,
            ],
        ];

        $this->assertSame(
            CanonicalJson::hash($first),

            CanonicalJson::hash($second)
        );
    }
}
