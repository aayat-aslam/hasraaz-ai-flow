<?php

namespace App\Services\Execution;

final readonly class NodeResult
{
    public function __construct(
        public mixed $value,

        public ?string $branch = null
    ) {}
}
