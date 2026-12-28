<?php

namespace Tests\Feature;

use App\Models\WorkflowExecution;
use App\Services\Automation\Triggers\TriggerManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkflowTriggerTest extends AutomationTestCase
{
    public function test_webhook_secret_is_encrypted(): void
    {
        [$user, , $workflow] =
            $this->publishedWorkflow('webhook');

        $result = app(TriggerManager::class)->configure(
            $workflow,
            $user,
            'webhook'
        );

        $trigger = $result['trigger'];

        $rawSecret = DB::table('workflow_triggers')
            ->where('id', $trigger->id)
            ->value('secret');

        $this->assertNotSame(
            $result['secret'],
            $rawSecret
        );

        $this->assertSame(
            $result['secret'],
            $trigger->fresh()->secret
        );

        $this->assertArrayNotHasKey(
            'secret',
            $trigger->toArray()
        );
    }

    public function test_duplicate_webhook_creates_one_execution(): void
    {
        [$user, , $workflow] =
            $this->publishedWorkflow('webhook');

        $manager = app(TriggerManager::class);

        $configuration = $manager->configure(
            $workflow,
            $user,
            'webhook'
        );

        $trigger = $configuration['trigger'];

        $secret = $configuration['secret'];

        $timestamp = (string) now()->timestamp;

        $eventId = (string) Str::uuid();

        $body = '{"event":"customer.created"}';

        $signature = hash_hmac(

            'sha256',

            "{$timestamp}.{$eventId}.{$body}",

            $secret
        );

        $first = $manager->receiveWebhook(

            $trigger->id,

            $timestamp,

            $eventId,

            $signature,

            $body
        );

        $second = $manager->receiveWebhook(

            $trigger->id,

            $timestamp,

            $eventId,

            $signature,

            $body
        );

        $this->assertFalse($first['replayed']);

        $this->assertTrue($second['replayed']);

        $this->assertSame(

            $first['execution']->id,

            $second['execution']->id
        );

        $this->assertSame(

            1,

            WorkflowExecution::query()
                ->where('workflow_id', $workflow->id)
                ->count()
        );
    }

    public function test_invalid_public_webhook_signature_is_rejected(): void
    {
        [$user, , $workflow] =
            $this->publishedWorkflow('webhook');

        $configuration = app(
            TriggerManager::class
        )->configure(
            $workflow,
            $user,
            'webhook'
        );

        $id = $configuration['trigger']->id;

        $this->postJson(

            "/api/v1/webhooks/workflows/{$id}",

            ['event' => 'test'],

            [
                'X-Webhook-Timestamp' =>
                    (string) now()->timestamp,

                'X-Webhook-Event-Id' =>
                    (string) Str::uuid(),

                'X-Webhook-Signature' =>
                    str_repeat('0', 64),
            ]

        )->assertStatus(401);
    }

    public function test_due_schedule_runs_once(): void
    {
        [$user, , $workflow] =
            $this->publishedWorkflow('schedule');

        $manager = app(TriggerManager::class);

        $configuration = $manager->configure(

            $workflow,

            $user,

            'schedule',

            '* * * * *'
        );

        $trigger = $configuration['trigger'];

        $trigger->update([
            'next_run_at' => now()->subMinute(),
        ]);

        $this->assertTrue(
            $manager->runDue($trigger->id)
        );

        $this->assertFalse(
            $manager->runDue($trigger->id)
        );

        $this->assertDatabaseHas(
            'workflow_executions',
            [
                'workflow_id' => $workflow->id,
                'trigger_type' => 'schedule',
            ]
        );

        $this->assertSame(

            1,

            WorkflowExecution::query()
                ->where('workflow_id', $workflow->id)
                ->count()
        );
    }

    public function test_disabled_schedule_does_not_execute(): void
    {
        [$user, , $workflow] =
            $this->publishedWorkflow('schedule');

        $manager = app(TriggerManager::class);

        $configuration = $manager->configure(

            $workflow,

            $user,

            'schedule',

            '* * * * *'
        );

        $manager->disable(
            $workflow,
            $user
        );

        $this->assertFalse(

            $manager->runDue(
                $configuration['trigger']->id
            )
        );

        $this->assertDatabaseCount(
            'workflow_executions',
            0
        );
    }

    public function test_trigger_configuration_is_tenant_scoped(): void
    {
        [$owner, $organization, $workflow] =
            $this->publishedWorkflow('webhook');

        [$otherUser, $otherOrganization] =
            $this->publishedWorkflow('webhook');

        $this->actingAs($otherUser, 'api');

        $this->getJson(

            "/api/v1/workflows/{$workflow->id}/trigger",

            [
                'X-Organization-Id' =>
                    $otherOrganization->id,
            ]

        )->assertNotFound();
    }
}
