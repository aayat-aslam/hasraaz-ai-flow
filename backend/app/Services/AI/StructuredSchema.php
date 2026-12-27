<?php

namespace App\Services\AI;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use stdClass;

class StructuredSchema
{
    public static function compile(
        string $fieldsJson
    ): array {
        try {
            $decoded = json_decode(
                $fieldsJson,
                false,
                16,
                JSON_THROW_ON_ERROR
            );

        } catch (JsonException $exception) {
            throw ValidationException::withMessages([
                'schema_fields' => ['Invalid schema JSON.'],
            ]);
        }

        if (!$decoded instanceof stdClass) {
            throw ValidationException::withMessages([
                'schema_fields' => [
                    'Schema fields must be a JSON object.',
                ],
            ]);
        }

        $fields = get_object_vars($decoded);

        if (
            count($fields) < 1 ||
            count($fields) > 12
        ) {
            throw ValidationException::withMessages([
                'schema_fields' => [
                    'Configure between 1 and 12 fields.',
                ],
            ]);
        }

        $properties = [];

        foreach ($fields as $name => $type) {
            if (
                !preg_match(
                    '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/',
                    (string) $name
                )
                || !in_array(
                    $type,
                    [
                        'string',
                        'number',
                        'integer',
                        'boolean',
                    ],
                    true
                )
            ) {
                throw ValidationException::withMessages([
                    'schema_fields' => [
                        'Invalid field name or unsupported type.',
                    ],
                ]);
            }

            $properties[$name] = [
                'type' => $type,
            ];
        }

        return [
            'type' => 'object',

            'properties' => $properties,

            'required' => array_keys($properties),

            'additionalProperties' => false,
        ];
    }

    public static function parse(
        string $text,
        array $schema
    ): array {
        $decoded = json_decode(
            $text,
            false,
            16,
            JSON_THROW_ON_ERROR
        );

        if (!$decoded instanceof stdClass) {
            throw new InvalidArgumentException(
                'Expected structured JSON object.'
            );
        }

        $value = get_object_vars($decoded);

        $expected = array_keys(
            $schema['properties']
        );

        $actual = array_keys($value);

        sort($expected);
        sort($actual);

        if ($expected !== $actual) {
            throw new InvalidArgumentException(
                'Unexpected or missing output fields.'
            );
        }

        foreach ($schema['properties'] as $name => $property) {
            $item = $value[$name];

            $valid = match ($property['type']) {
                'string' => is_string($item),

                'number' =>
                    (is_int($item) || is_float($item))
                    && is_finite((float) $item),

                'integer' => is_int($item),

                'boolean' => is_bool($item),

                default => false,
            };

            if (!$valid) {
                throw new InvalidArgumentException(
                    'Structured output type mismatch.'
                );
            }
        }

        return $value;
    }
}
