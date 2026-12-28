<?php

namespace App\Services\Automation;

use App\Exceptions\Execution\NodeFailedException;
use App\Services\Execution\FieldPath;
use Illuminate\Validation\ValidationException;
use JsonException;

class Mapping
{
    public static function parse(mixed $configuration): array
    {
        if ($configuration === null || $configuration === '') {
            return [];
        }

        if (
            ! is_string($configuration)
            || strlen($configuration) > 4096
        ) {
            self::invalid();
        }

        try {
            $decoded = json_decode(
                $configuration,
                false,
                32,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            self::invalid();
        }

        if (! $decoded instanceof \stdClass) {
            self::invalid();
        }

        $mapping = (array) $decoded;

        if (
            count($mapping) >
            config('automation.max_mapping_fields', 16)
        ) {
            self::invalid();
        }

        foreach ($mapping as $key => $path) {
            if (
                ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/D', $key)
                || ! is_string($path)
                || ! FieldPath::valid($path)
            ) {
                self::invalid();
            }
        }

        return $mapping;
    }

    public static function apply(
        mixed $input,
        mixed $configuration
    ): mixed {
        $mapping = self::parse($configuration);

        if ($mapping === []) {
            return $input;
        }

        $result = [];

        foreach ($mapping as $key => $path) {

            [$exists, $value] = FieldPath::resolve(
                $input,
                $path
            );

            if (! $exists) {
                throw new NodeFailedException(
                    "Mapping field \"{$path}\" is missing."
                );
            }

            $result[$key] = $value;
        }

        return $result;
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages([
            'definition' => ['Invalid input/output mapping.'],
        ]);
    }
}
