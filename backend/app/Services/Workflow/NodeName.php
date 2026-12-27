<?php

namespace App\Services\Workflow;

use Illuminate\Support\Str;

class NodeName
{
    /**
     * The node's label, or its type when it has none, for use in messages.
     */
    public static function for(array $node): string
    {
        $label = $node['data']['label'] ?? null;

        return is_string($label) && trim($label) !== ''
            ? Str::limit(trim($label), 60)
            : ucfirst($node['type']);
    }
}
