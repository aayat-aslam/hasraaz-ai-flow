<?php

namespace App\Exceptions\AI;

use RuntimeException;

class ProviderRequestException extends RuntimeException
{
    public function __construct(
        public readonly string $outcome,

        public readonly string $errorCode,

        public readonly ?int $retryAfter = null
    ) {
        parent::__construct($errorCode);
    }

    /**
     * What the user is told. Never includes the provider's own response.
     */
    public function userMessage(): string
    {
        return match ($this->errorCode) {
            'provider_http_401', 'provider_http_403' => 'The AI provider rejected the API key. Check the credential.',
            'provider_http_402' => 'Your account with the AI provider has no credit left, or its plan does not include this.',
            'provider_location_missing' => 'The AI credential has no valid Azure resource name or AWS region. Connect it again.',
            'provider_voice_not_found' => 'ElevenLabs has no such voice for your account. Check the voice ID.',
            'provider_http_404' => 'The AI provider does not offer this model to your account.',
            'provider_http_400', 'provider_http_422' => 'The AI provider rejected the request. Check the model and its settings.',
            'provider_http_429' => "The AI provider's rate limit or quota was reached.",
            default => 'The AI provider gave no usable answer. The request may have been processed, so it was not sent again.',
        };
    }
}
