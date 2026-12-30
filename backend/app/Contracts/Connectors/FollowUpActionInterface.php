<?php

namespace App\Contracts\Connectors;

use App\Models\IntegrationConnection;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;

/**
 * An action that needs more than one request to do its work.
 */
interface FollowUpActionInterface extends ConnectorActionInterface
{
    /**
     * The request to send after a successful one, or null when that was the
     * last. The same request again means that the service needs more time.
     */
    public function followUp(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input,
        ConnectorRequest $sent,
        ConnectorResponse $response
    ): ?ConnectorRequest;
}
