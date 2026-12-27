<?php

namespace App\Exceptions\AI;

use RuntimeException;

class ProviderRequestException extends RuntimeException
{
    public function __construct(
        public readonly string $outcome,

        public readonly string $errorCode
    ) {
        parent::__construct($errorCode);
    }
}
