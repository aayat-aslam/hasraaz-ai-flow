<?php

namespace App\Services\Execution;

use InvalidArgumentException;

class FieldPath
{
    public static function valid(string $path): bool
    {
        return $path === '$' ||
            preg_match(
                '/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/D',
                $path
            ) === 1;
    }

    public static function resolve(
        mixed $input,
        string $path
    ): array {
        if (! self::valid($path)) {
            throw new InvalidArgumentException(
                'Invalid field path.'
            );
        }

        if ($path === '$') {
            return [true, $input];
        }

        $current = $input;

        foreach (explode('.', $path) as $segment) {
            if (
                ! is_array($current) ||
                ! array_key_exists($segment, $current)
            ) {
                return [false, null];
            }

            $current = $current[$segment];
        }

        return [true, $current];
    }
}
