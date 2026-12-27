<?php

namespace App\Contracts\AI;

use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;

interface AIProviderInterface
{
    public function generate(
        AiRequest $request,

        #[\SensitiveParameter]
        string $apiKey
    ): AiResponse;
}
