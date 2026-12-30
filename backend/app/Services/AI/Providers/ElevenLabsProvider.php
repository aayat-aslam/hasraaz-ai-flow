<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AIProviderInterface;
use App\Exceptions\AI\ProviderRequestException;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\ProviderHttp;

/** Reads the input aloud. The answer is an MP3 file instead of a text. */
class ElevenLabsProvider implements AIProviderInterface
{
    public function __construct(
        private readonly ProviderHttp $http
    ) {}

    public function generate(
        AiRequest $request,

        #[\SensitiveParameter]
        string $apiKey
    ): AiResponse {
        try {
            // This address answers with JSON, the plain one with the file.
            $data = $this->http->post(
                'https://api.elevenlabs.io/v1/text-to-speech/'
                    .rawurlencode((string) $request->voice)
                    .'/with-timestamps?output_format=mp3_44100_128',

                ['xi-api-key' => $apiKey],

                [
                    'text' => $request->input,
                    'model_id' => $request->model,
                ],

                $request->timeout
            );
        } catch (ProviderRequestException $exception) {
            throw $exception->errorCode === 'provider_http_404'
                ? new ProviderRequestException('rejected', 'provider_voice_not_found')
                : $exception;
        }

        $audio = $data['audio_base64'] ?? null;

        $audio = is_string($audio)
            ? (string) base64_decode($audio, true)
            : '';

        return new AiResponse(
            text: '',

            complete: $audio !== '',

            // The price is per character.
            inputTokens: mb_strlen($request->input),

            outputTokens: 0,

            audio: $audio
        );
    }
}
