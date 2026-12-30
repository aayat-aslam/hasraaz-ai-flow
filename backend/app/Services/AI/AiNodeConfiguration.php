<?php

namespace App\Services\AI;

use App\Models\AiCredential;
use App\Models\AiModel;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AiNodeConfiguration
{
    public static function parse(
        array $data
    ): array {
        $data['response_format'] =
            $data['response_format'] ?? 'text';

        $speech = in_array(
            $data['provider'] ?? null,
            config('ai.speech_providers'),
            true
        );

        if ($speech) {
            // Settings left from another provider.
            $data = [
                ...$data,
                'prompt' => '',
                'response_format' => 'text',
                'max_output_tokens' => null,
            ];
        }

        $validated = Validator::make($data, [
            'provider' => [
                'required',
                Rule::in(config('ai.providers')),
            ],

            'model' => [
                'required',
                'string',
                'max:150',
                'regex:'.config('ai.model_pattern'),
            ],

            'credential_id' => [
                'required',
                'uuid',
            ],

            'prompt' => [
                $speech ? 'nullable' : 'required',
                'string',
                'max:16000',
            ],

            'voice_id' => $speech
                ? ['required', 'string', 'regex:/^[A-Za-z0-9]{10,64}\z/']
                : ['exclude'],

            'max_output_tokens' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.config('ai.max_output_tokens'),
            ],

            'response_format' => [
                'required',
                'in:text,json',
            ],

            'schema_fields' => [
                'required_if:response_format,json',
                'nullable',
                'string',
                'max:4000',
            ],
        ], [
            'credential_id.required' => 'Choose an AI credential.',
            'voice_id.required' => 'Enter the ID of a voice.',
            'voice_id.regex' => 'A voice ID has only letters and digits. Copy it from ElevenLabs.',
            'model.required' => 'Choose an AI model.',
            'schema_fields.required_if' => 'Enter the fields the JSON answer should have.',
        ])->validate();

        $validated['schema'] =
            $validated['response_format'] === 'json'
                ? StructuredSchema::compile(
                    $validated['schema_fields']
                )
                : null;

        $validated['max_output_tokens'] =
            isset($validated['max_output_tokens'])
                ? (int) $validated['max_output_tokens']
                : null;

        return $validated;
    }

    public static function resolveResources(
        array $data,
        string $organizationId
    ): array {
        $configuration = self::parse($data);

        $credential = AiCredential::query()
            ->where('organization_id', $organizationId)

            ->where('provider', $configuration['provider'])

            ->where('enabled', true)

            ->whereNotNull('api_key')

            ->whereKey($configuration['credential_id'])

            ->first();

        if (! $credential) {
            throw ValidationException::withMessages([
                'credential_id' => [
                    'The AI credential was disconnected or does not match the provider.',
                ],
            ]);
        }

        $model = AiModel::query()
            ->where('provider', $configuration['provider'])

            ->where('model', $configuration['model'])

            ->where('enabled', true)

            ->first();

        if (! $model) {
            throw ValidationException::withMessages([
                'model' => [
                    'The AI model is not in the approved catalog.',
                ],
            ]);
        }

        if (
            $configuration['schema'] !== null &&
            ! $model->supports_structured_output
        ) {
            throw ValidationException::withMessages([
                'model' => [
                    'The selected model does not support structured output.',
                ],
            ]);
        }

        $configuration['max_output_tokens'] ??= min(
            config('ai.default_output_tokens'),
            $model->max_output_tokens
        );

        if (
            $configuration['max_output_tokens'] >
            $model->max_output_tokens
        ) {
            throw ValidationException::withMessages([
                'max_output_tokens' => [
                    'Output limit exceeds the model catalog limit.',
                ],
            ]);
        }

        return [
            'configuration' => $configuration,
            'credential' => $credential,
            'model' => $model,
        ];
    }
}
