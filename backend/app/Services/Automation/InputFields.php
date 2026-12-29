<?php

namespace App\Services\Automation;

/**
 * The fields of the form that is filled in to run a workflow by hand. They
 * are saved on the trigger as JSON text.
 */
class InputFields
{
    // The same as in the frontend's inputFields.ts.
    public const TYPES = [
        'text',
        'long_text',
        'number',
        'yes_no',
        'choice',
        'date',
        'email',
        'link',
        'image',
        'text_file',
    ];

    private const MAX_FIELDS = 20;

    public static function validate(mixed $raw): void
    {
        if ($raw === null || $raw === '') {
            return;
        }

        $fields = is_string($raw) && strlen($raw) <= 8192
            ? json_decode($raw, true, 8)
            : null;

        if (! is_array($fields) || ! array_is_list($fields)) {
            NodeConfiguration::invalid('Invalid input fields.');
        }

        if (count($fields) > self::MAX_FIELDS) {
            NodeConfiguration::invalid(
                'A form can have at most '.self::MAX_FIELDS.' input fields.'
            );
        }

        $names = [];

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;

            if (
                ! is_string($name)
                || ! preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $name)
            ) {
                NodeConfiguration::invalid(
                    'Give every input field a name of letters, numbers, _ or -.'
                );
            }

            if (in_array($name, $names, true)) {
                NodeConfiguration::invalid(
                    "Two input fields have the name {$name}."
                );
            }

            $names[] = $name;

            if (! in_array($field['type'] ?? null, self::TYPES, true)) {
                NodeConfiguration::invalid(
                    "Choose a type for the input field {$name}."
                );
            }

            $options = $field['options'] ?? '';

            if (
                $field['type'] === 'choice'
                && (! is_string($options) || trim($options, ", \n\r\t") === '')
            ) {
                NodeConfiguration::invalid(
                    "Enter the choices of the input field {$name}."
                );
            }
        }
    }
}
