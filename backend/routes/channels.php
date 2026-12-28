<?php

use App\Models\User;
use App\Services\Monitoring\MonitoringAccess;
use Illuminate\Support\Facades\Broadcast;

// The "organization" middleware of the auth route in bootstrap/app.php has
// already checked that the user is an active member of the organization.

Broadcast::channel(
    'organizations.{organizationId}.executions.{executionId}',
    fn (User $user, string $organizationId, string $executionId): bool => app(MonitoringAccess::class)
        ->allowsExecution(request(), $user, $organizationId, $executionId),
    ['guards' => ['api']]
);

Broadcast::channel(
    'organizations.{organizationId}.monitoring',
    fn (User $user, string $organizationId): bool => app(MonitoringAccess::class)
        ->allows(request(), $user, $organizationId),
    ['guards' => ['api']]
);
