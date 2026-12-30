<?php

namespace App\Services\Automation;

use App\Services\Automation\Http\UrlPolicy;
use App\Services\Connectors\ConnectorConfiguration;
use App\Services\Execution\FieldPath;
use App\Services\Workflow\NodeName;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

class NodeConfiguration
{
    /**
     * Errors name the node, so the user knows which one to fix.
     */
    public static function validate(array $node): void
    {
        try {
            self::check($node);
        } catch (ValidationException $exception) {
            self::invalidNode(
                $node,
                $exception->validator->errors()->first()
            );
        }
    }

    private static function check(array $node): void
    {
        $type = $node['type'];

        $data = $node['data'] ?? [];

        Mapping::parse($data['input_mapping'] ?? null);
        Mapping::parse($data['output_mapping'] ?? null);

        switch ($type) {

            case 'trigger':

                if (! in_array(
                    $data['mode'] ?? 'manual',
                    ['manual', 'webhook', 'schedule'],
                    true
                )) {
                    self::invalid('Invalid trigger type.');
                }

                // Only a manual run has a form.
                if (($data['mode'] ?? 'manual') === 'manual') {
                    InputFields::validate($data['input_fields'] ?? null);
                }

                break;

            case 'condition':

                Predicate::rules($data);

                break;

            case 'switch':

                self::path($data['switch_field'] ?? '$');

                self::cases($data);

                break;

            case 'loop':

                self::path($data['collection_field'] ?? '$');

                self::path($data['item_field'] ?? '$');

                self::maxItems($data);

                break;

            case 'filter':

                self::path($data['collection_field'] ?? '$');

                self::maxItems($data);

                Predicate::rules($data);

                break;

            case 'delay':

                self::delaySeconds($data);

                break;

            case 'http':

                self::http($data);

                break;

            case 'connector':

                ConnectorConfiguration::parse($node);

                break;

            case 'subworkflow':

                Validator::make($data, [
                    'workflow_version_id' => ['required', 'uuid'],
                ], [
                    'workflow_version_id.*' => 'Choose a published workflow.',
                ])->validate();

                break;

            case 'subflow_boundary':

                break;
        }
    }

    public static function triggerMode(array $definition): string
    {
        $triggers = array_values(array_filter(
            $definition['nodes'] ?? [],
            static fn (array $node) => ($node['type'] ?? null) === 'trigger'
        ));

        if (count($triggers) !== 1) {
            self::invalid('Exactly one trigger is required.');
        }

        self::validate($triggers[0]);

        return $triggers[0]['data']['mode'] ?? 'manual';
    }

    public static function cases(array $data): array
    {
        $raw = $data['cases_json'] ?? '';

        if (! is_string($raw) || strlen($raw) > 8192) {
            self::invalid('Invalid switch cases.');
        }

        try {
            $cases = json_decode(
                $raw,
                true,
                16,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            self::invalid('Invalid switch cases JSON.');
        }

        if (
            ! is_array($cases)
            || ! array_is_list($cases)
            || count($cases) < 1
            || count($cases) > 8
        ) {
            self::invalid('Switch requires one to eight cases.');
        }

        $ids = [];
        $values = [];

        foreach ($cases as $case) {

            if (
                ! is_array($case)
                || ! is_string($case['id'] ?? null)
                || ! preg_match(
                    '/^[a-zA-Z0-9_-]{1,32}$/D',
                    $case['id']
                )
                || ! array_key_exists('value', $case)
            ) {
                self::invalid('Invalid switch case.');
            }

            if (
                $case['value'] !== null
                && ! is_scalar($case['value'])
            ) {
                self::invalid('Switch values must be scalar.');
            }

            if (
                in_array($case['id'], $ids, true)
                || in_array($case['value'], $values, true)
            ) {
                self::invalid('Duplicate switch case.');
            }

            $ids[] = $case['id'];

            $values[] = $case['value'];
        }

        return $cases;
    }

    public static function delaySeconds(array $data): int
    {
        return self::boundedInteger(
            $data['seconds'] ?? 30,
            1,
            config('automation.max_delay_seconds', 3600)
        );
    }

    public static function maxItems(array $data): int
    {
        return self::boundedInteger(
            $data['max_items'] ?? 100,
            1,
            config('automation.max_collection_items', 100)
        );
    }

    public static function http(array $data): array
    {
        $method = $data['method'] ?? 'GET';

        $url = $data['url'] ?? '';

        if (
            ! is_string($method)
            || ! is_string($url)
            || ! in_array(
                $method,
                ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
                true
            )
        ) {
            self::invalid('Invalid HTTP configuration.');
        }

        $host = app(UrlPolicy::class)->host($url);

        return [
            'method' => $method,
            'url' => $url,
            'host' => $host,
        ];
    }

    private static function path(mixed $value): void
    {
        if (! is_string($value) || ! FieldPath::valid($value)) {
            self::invalid('Invalid field path.');
        }
    }

    private static function boundedInteger(
        mixed $value,
        int $min,
        int $max
    ): int {
        if (! is_int($value) && ! is_string($value)) {
            self::invalid('Invalid numeric configuration.');
        }

        $number = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => $min,
                    'max_range' => $max,
                ],
            ]
        );

        if ($number === false) {
            self::invalid('Numeric configuration is out of range.');
        }

        return $number;
    }

    public static function invalidNode(
        array $node,
        string $message
    ): never {
        $name = NodeName::for($node);

        self::invalid("\"{$name}\": {$message}");
    }

    public static function invalid(string $message): never
    {
        throw ValidationException::withMessages([
            'definition' => [$message],
        ]);
    }
}
