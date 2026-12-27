<?php

namespace Tests\Unit;

use App\Services\Execution\FieldPath;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class FieldPathTest extends TestCase
{
    // The editor checks the same paths in fieldPath.test.ts.
    #[TestWith(['$', true])]
    #[TestWith(['message', true])]
    #[TestWith(['customer.name', true])]
    #[TestWith(['items.0.first-name', true])]
    #[TestWith(['', false])]
    #[TestWith(['test contains', false])]
    #[TestWith(["message\n", false])]
    #[TestWith(['customer.', false])]
    #[TestWith(['a..b', false])]
    #[TestWith(['$.name', false])]
    #[TestWith(['upper(name)', false])]
    public function test_only_field_paths_are_valid(
        string $path,
        bool $valid
    ): void {
        $this->assertSame($valid, FieldPath::valid($path));
    }
}
