<?php

namespace Tests\Feature\Templates;

use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\IntegrationConnection;
use App\Services\Connectors\ConnectorNodeRunner;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\NodeRegistry;
use App\Services\Workflow\WorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;

final class SubworkflowApiTest extends TemplateApiTestCase
{
    public function test_the_selector_lists_what_can_be_reused(): void
    {
        $this->onlyOnPostgres();

        $one = $this->publish($this->row());
        $two = $this->publish($this->row(['transform', ['expression' => '$']]), $one->workflow->fresh());
        $this->draft($this->row());
        // Publishing would refuse this one.
        $scheduled = $this->row();
        $scheduled['nodes'][0]['data'] = ['mode' => 'schedule', 'cron' => '0 9 * * *'];
        $this->publish($scheduled);
        $gone = $this->publish($this->row());
        app(WorkflowService::class)->delete($gone->workflow);
        $list = $this->ids($this->mine('GET', '/subworkflows'));
        $this->assertSame([$two->id, $one->id], $list);
        $this->assertSame([], $this->ids($this->mine('GET', "/subworkflows?exclude_workflow_id={$one->workflow_id}")));
        $this->assertSame([], $this->ids($this->theirs('GET', '/subworkflows')));
    }

    public function test_one_workflow_used_twice_keeps_its_branches_apart(): void
    {
        $child = $this->publish($this->graph([
            't' => ['trigger'], 'c' => ['condition', ['field' => 'n', 'operator' => 'equals', 'value_json' => '1']],
            'yes' => ['transform', ['expression' => 'a']], 'no' => ['transform', ['expression' => 'b']],
            'join' => ['merge'], 'o' => ['output'],
        ], [['t', 'c'], ['c', 'yes', 'true'], ['c', 'no', 'false'], ['yes', 'join'], ['no', 'join'], ['join', 'o']]));
        $parent = $this->publish($this->graph([
            't' => ['trigger'], 'first' => $this->using($child),
            'second' => $this->using($child, ['input_mapping' => '{"n":"m","a":"a","b":"b"}']),
            'join' => ['merge'], 'o' => ['output'],
        ], [['t', 'first'], ['t', 'second'], ['first', 'join'], ['second', 'join'], ['join', 'o']]));

        $nodes = $parent->definition['nodes'];
        $this->assertCount(3 + 2 * 8, $nodes);
        $this->assertCount(19, array_unique(array_column($nodes, 'id')));
        $edges = array_column($parent->definition['edges'], 'id');
        $this->assertCount(count($edges), array_unique($edges));

        $run = $this->execute($parent, ['n' => 1, 'm' => 2, 'a' => 'A', 'b' => 'B']);
        $this->assertSame('succeeded', $run->status, (string) $run->error_message);
        $this->assertEquals(['first' => ['yes' => 'A'], 'second' => ['no' => 'B']], $run->nodes()->where('node_key', 'o')->sole()->output_data['value']);
    }

    public function test_unsuitable_graphs_are_refused(): void
    {
        $two = $this->publish($this->graph(['t' => ['trigger'], 'o' => ['output'], 'p' => ['output']], [['t', 'o'], ['t', 'p']]));
        $this->assertStringContainsString('exactly one trigger and one output', $this->refusal($this->row($this->using($two))));

        $big = $this->publish($this->row(...array_fill(0, 45, ['transform', ['expression' => '$']])));
        $this->publish($this->row($this->using($big)));
        $this->assertStringContainsString('exceeds execution limits', $this->refusal($this->row($this->using($big), $this->using($big), $this->using($big))));

        $w = $this->draft($this->row());
        foreach ([$this->row(['subflow_boundary']), $this->row(['transform', ['expression' => '$', '_subflow_origin' => ['a' => 1]]])] as $graph) {
            $this->mine('PUT', "/workflows/{$w->id}/draft", ['definition' => $graph, 'revision' => $w->revision])->assertUnprocessable();
        }

        // A > B > C, then C may not use A.
        $c = $this->publish($this->row());
        $b = $this->publish($this->row($this->using($c)));
        $a = $this->publish($this->row($this->using($b)));
        $draft = $this->draft($this->row($this->using($a)), $c->workflow->fresh());
        $this->mine('POST', "/workflows/{$draft->id}/publish", ['revision' => $draft->revision])
            ->assertUnprocessable()->assertJsonPath('message', 'Recursive sub-workflow dependency detected.');
        $this->assertCount(2, $a->subflow_dependencies);
    }

    public function test_ai_and_connector_calls_happen_once_per_use(): void
    {
        $credential = AiCredential::create(['organization_id' => $this->company->id, 'created_by' => $this->owner->id, 'provider' => 'openai', 'name' => 'K', 'api_key' => 'k', 'enabled' => true]);
        AiModel::create(['provider' => 'openai', 'model' => 'm', 'name' => 'M', 'enabled' => true, 'supports_structured_output' => true, 'max_output_tokens' => 512, 'input_price_micros_per_million' => 2000000, 'output_price_micros_per_million' => 8000000]);
        $slack = IntegrationConnection::create(['organization_id' => $this->company->id, 'created_by' => $this->owner->id, 'provider' => 'slack', 'name' => 'S', 'status' => 'active', 'settings' => [], 'scopes' => ['chat:write'], 'secrets' => ['access_token' => 't']]);
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/v1/responses' => Http::response(['id' => 'r', 'status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Hello']]]], 'usage' => ['input_tokens' => 1000, 'output_tokens' => 500]])]);
        $transport = Mockery::mock(ConnectorTransport::class);
        $transport->shouldReceive('send')->twice()->andReturn(new ConnectorResponse(200, '{"ok":true,"channel":"C0123456789","ts":"1.2"}'));
        $this->app->instance(ConnectorTransport::class, $transport);
        // Built before, with the real one.
        $this->app->forgetInstance(NodeRegistry::class);
        $this->app->forgetInstance(ExecutionEngine::class);
        $this->app->forgetInstance(ConnectorNodeRunner::class);

        $child = $this->publish($this->row(
            ['ai', ['provider' => 'openai', 'model' => 'm', 'prompt' => 'Hi', 'credential_id' => $credential->id, 'response_format' => 'text', 'max_output_tokens' => 512, 'output_mapping' => '{"text":"$"}']],
            ['connector', ['connector_action' => 'slack.send_message', 'connection_id' => $slack->id, 'parameters_json' => '{"channel_id":"C0123456789"}']],
        ));
        $parent = $this->publish($this->graph([
            't' => ['trigger'], 'one' => $this->using($child), 'two' => $this->using($child), 'j' => ['merge'], 'o' => ['output'],
        ], [['t', 'one'], ['t', 'two'], ['one', 'j'], ['two', 'j'], ['j', 'o']]));
        $run = $this->execute($parent, ['q' => 'x']);
        $this->assertSame('succeeded', $run->status, (string) $run->error_message);

        // Delivered again, nothing is sent again.
        foreach ($run->nodes as $node) {
            app(ExecutionEngine::class)->executeNode($node->id);
        }
        Http::assertSentCount(2);
        foreach (['ai_calls', 'connector_calls'] as $table) {
            $calls = DB::table($table)->where('execution_id', $run->id)->get();
            $this->assertCount(2, $calls, $table);
            $this->assertCount(2, $calls->pluck('node_execution_id')->unique());
            $this->assertSame(['completed'], $calls->pluck('status')->unique()->values()->all());
        }
        $this->assertSame([1000, 1000], DB::table('ai_calls')->pluck('input_tokens')->all());
        $this->assertSame(2, DB::table('billing_ai_reservations')->where('status', 'settled')->count());
        $this->assertSame(1, (int) DB::table('billing_usage_months')->where('organization_id', $this->company->id)->value('execution_count'));
    }

    public function test_a_run_can_be_watched_and_cancelled(): void
    {
        $child = $this->publish($this->row(['delay', ['seconds' => '60']]));
        $parent = $this->publish($this->row($this->using($child)));
        $run = $this->execute($parent, ['a' => 1]);
        $this->assertSame('running', $run->status);
        // In the order they run, although the output was added before the rest.
        $this->assertSame(
            ['Trigger', 'Sub-workflow input', 'Trigger', 'Delay', 'Output', 'Sub-workflow output', 'Output'],
            array_column($this->mine('GET', "/executions/{$run->id}/monitor")->assertOk()->json('data.nodes'), 'name')
        );
        $this->mine('POST', "/executions/{$run->id}/cancel")->assertOk();
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertSame(0, $run->nodes()->whereNotIn('status', ['succeeded', 'cancelled', 'skipped'])->count());
        $this->assertGreaterThan(0, $run->nodes()->where('status', 'cancelled')->count());
        foreach ($run->nodes as $node) {
            app(ExecutionEngine::class)->executeNode($node->id);
        }
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->mine('GET', "/executions/{$run->id}/monitor")->assertOk();
        $this->theirs('GET', "/executions/{$run->id}/monitor")->assertNotFound();
    }
}
