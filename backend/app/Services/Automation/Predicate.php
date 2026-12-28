<?php

namespace App\Services\Automation;

use App\Services\Execution\FieldPath;
use Illuminate\Validation\ValidationException;
use JsonException;

class Predicate
{
    public const OPERATORS = [
        'equals',
        'not_equals',
        'contains',
        'exists',
        'not_exists',
        'gt',
        'gte',
        'lt',
        'lte',
    ];

    private const NUMERIC = ['gt', 'gte', 'lt', 'lte'];

    public static function rules(array $data): array
    {
        $raw = $data['rules_json'] ?? '';

        if ($raw !== '') {

            if (!is_string($raw) || strlen($raw) > 8192) {
                self::invalid();
            }

            try {
                $rules = json_decode(
                    $raw,
                    true,
                    32,
                    JSON_THROW_ON_ERROR
                );
            } catch (JsonException) {
                self::invalid();
            }

        } else {

            // Compatibility with Phase 5 condition nodes.
            $value = $data['value'] ?? '';

            $valueJson = $data['value_json'] ?? '';

            if ($valueJson !== '') {

                if (
                    !is_string($valueJson)
                    || strlen($valueJson) > 4096
                ) {
                    self::invalid();
                }

                try {
                    $value = json_decode(
                        $valueJson,
                        true,
                        16,
                        JSON_THROW_ON_ERROR
                    );
                } catch (JsonException) {
                    self::invalid();
                }
            }

            // A plain value is typed as text.
            if (
                $valueJson === ''
                && in_array($data['operator'] ?? null, self::NUMERIC, true)
            ) {
                if (!is_numeric($value)) {
                    self::invalid('Enter a number to compare with.');
                }

                $value += 0;
            }

            $rules = [[
                'field' => $data['field'] ?? '$',
                'operator' => $data['operator'] ?? 'equals',
                'value' => $value,
                // "5" must match 5.
                'as_text' => $valueJson === '',
            ]];
        }

        if (
            !is_array($rules)
            || !array_is_list($rules)
            || count($rules) < 1
            || count($rules) > 10
        ) {
            self::invalid();
        }

        foreach ($rules as $rule) {

            if (
                !is_array($rule)
                || !is_string($rule['field'] ?? null)
                || !in_array(
                    $rule['operator'] ?? null,
                    self::OPERATORS,
                    true
                )
            ) {
                self::invalid();
            }

            if (!FieldPath::valid($rule['field'])) {
                self::invalid(
                    'Enter a field path such as customer.name, or $ for the whole input.'
                );
            }

            if (
                !in_array(
                    $rule['operator'],
                    ['exists', 'not_exists'],
                    true
                )
                && !array_key_exists('value', $rule)
            ) {
                self::invalid();
            }

            $value = $rule['value'] ?? null;

            if ($value !== null && !is_scalar($value)) {
                self::invalid();
            }
        }

        if (
            !in_array(
                $data['rules_mode'] ?? 'all',
                ['all', 'any'],
                true
            )
        ) {
            self::invalid();
        }

        return $rules;
    }

    public static function evaluate(
        mixed $input,
        array $data
    ): bool {
        $rules = self::rules($data);

        $mode = $data['rules_mode'] ?? 'all';

        foreach ($rules as $rule) {

            $matches = self::matches($input, $rule);

            if ($mode === 'all' && !$matches) {
                return false;
            }

            if ($mode === 'any' && $matches) {
                return true;
            }
        }

        return $mode === 'all';
    }

    public static function matches(
        mixed $input,
        array $rule
    ): bool {
        [$exists, $actual] = FieldPath::resolve(
            $input,
            $rule['field']
        );

        $operator = $rule['operator'];

        if ($operator === 'exists') {
            return $exists;
        }

        if ($operator === 'not_exists') {
            return !$exists;
        }

        if (!$exists) {
            return false;
        }

        $expected = $rule['value'] ?? null;

        if (
            ($rule['as_text'] ?? false) === true
            && in_array(
                $operator,
                ['equals', 'not_equals', 'contains'],
                true
            )
        ) {
            if (!is_scalar($actual)) {
                return false;
            }

            $actual = self::text($actual);
            $expected = self::text($expected);
        }

        if (in_array($operator, self::NUMERIC, true)) {
            if (
                (!is_int($actual) && !is_float($actual))
                || (!is_int($expected) && !is_float($expected))
            ) {
                return false;
            }

            return match ($operator) {
                'gt' => $actual > $expected,
                'gte' => $actual >= $expected,
                'lt' => $actual < $expected,
                'lte' => $actual <= $expected,
            };
        }

        return match ($operator) {

            'equals' => $actual === $expected,

            'not_equals' => $actual !== $expected,

            'contains' => match (true) {

                is_array($actual) =>
                in_array($expected, $actual, true),

                is_string($actual) && is_string($expected) =>
                str_contains($actual, $expected),

                default => false,
            },

            default => false,
        };
    }

    private static function text(mixed $value): string
    {
        return is_bool($value)
            ? ($value ? 'true' : 'false')
            : (string) $value;
    }

    private static function invalid(
        string $message = 'Invalid conditional rule.'
    ): never
    {
        throw ValidationException::withMessages([
            'definition' => [$message],
        ]);
    }
}
