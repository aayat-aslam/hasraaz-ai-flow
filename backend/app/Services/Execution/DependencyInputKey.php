<?php

namespace App\Services\Execution;

final class DependencyInputKey
{
    public static function resolve(
        array $edge
    ): string {
        return $edge['_subflow_source']
            ?? $edge['source'];
    }
}
