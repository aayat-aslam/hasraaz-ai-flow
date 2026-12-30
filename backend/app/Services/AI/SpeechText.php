<?php

namespace App\Services\AI;

use App\Exceptions\Execution\NodeFailedException;

/** The text that a speech model reads aloud: what the node before returns. */
class SpeechText
{
    // Every speech model takes this much in one request.
    public const MAX_CHARACTERS = 5000;

    public static function from(mixed $input): string
    {
        if (is_array($input)) {
            $input = $input['text']
                ?? (count($input) === 1 ? reset($input) : null);
        }

        $text = is_string($input) || is_int($input) || is_float($input)
            ? trim((string) $input)
            : '';

        if ($text === '') {
            throw new NodeFailedException(
                'There is no text to read aloud. Connect a node that returns a text, or map the text to a field named "text".'
            );
        }

        if (mb_strlen($text) > self::MAX_CHARACTERS) {
            throw new NodeFailedException(
                'The text to read aloud is longer than '
                .number_format(self::MAX_CHARACTERS).' characters.'
            );
        }

        return $text;
    }
}
