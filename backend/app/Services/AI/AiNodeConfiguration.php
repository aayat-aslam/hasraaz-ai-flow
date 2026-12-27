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

        $data['max_output_tokens'] =
            $data['max_output_tokens'] ?? 512;

        $validated = Validator::make($data, [
            'provider' => [
                'required',
                Rule::in(config('ai.providers')),
            ],

            'model' => [
                'required',
                'string',
                'max:150',
                'regex:/^[A-Za-z0-9._-]+$/',
            ],

            'credential_id' => [
                'required',
                'uuid',
            ],

            'prompt' => [
                'required',
                'string',
                'max:16000',
            ],

            'max_output_tokens' => [
                'required',
                'integer',
                'min:1',
                'max:' . config('ai.max_output_tokens'),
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
        ])->validate();

        $validated['schema'] =
            $validated['response_format'] === 'json'
                ? StructuredSchema::compile(
                $validated['schema_fields']
            )
                : null;

        $validated['max_output_tokens'] =
            (int) $validated['max_output_tokens'];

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

        if (!$credential) {
            throw ValidationException::withMessages([
                'credential_id' => [
                    'AI credential is unavailable in this organization.',
                ],
            ]);
        }

        $model = AiModel::query()
            ->where('provider', $configuration['provider'])

            ->where('model', $configuration['model'])

            ->where('enabled', true)

            ->first();

        if (!$model) {
            throw ValidationException::withMessages([
                'model' => [
                    'AI model is unavailable in the approved catalog.',
                ],
            ]);
        }

        if (
            $configuration['schema'] !== null &&
            !$model->supports_structured_output
        ) {
            throw ValidationException::withMessages([
                'model' => [
                    'The selected model does not support structured output.',
                ],
            ]);
        }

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
