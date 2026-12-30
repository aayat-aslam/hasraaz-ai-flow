<?php

namespace Tests\Feature\Templates;

use App\Models\Workflow;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTemplateVersion;
use App\Services\Templates\CanonicalJson;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TemplateApiTest extends TemplateApiTestCase
{
    public function test_library_relations_versions_conflict_and_archive(): void
    {
        $first = $this->template();
        $this->assertSame([$first['version_id']], $this->ids($this->mine('GET', '/templates?scope=library')));
        $this->assertSame([], $this->ids($this->theirs('GET', '/templates?scope=library')));

        $second = $this->newVersion($first)->assertCreated()->json('data');
        $this->newVersion($first)->assertConflict();
        $this->assertSame(2, $second['version']);
        $this->mine('GET', "/templates/{$first['template_id']}/versions/{$first['version_id']}")
            ->assertOk()->assertJsonPath('data.name', 'Mail helper');
        $this->assertSame([2, 1], array_column($this->mine('GET', "/templates/{$first['template_id']}/versions")->json('data'), 'version'));

        $model = WorkflowTemplate::sole();
        $this->assertTrue($model->organization->is($this->company));
        $this->assertTrue($model->creator->is($this->owner));
        $this->assertCount(2, $model->versions);
        $this->approve($first);
        $this->assertSame($first['version_id'], $model->fresh()->marketplaceVersion->id);
        $this->assertTrue(WorkflowTemplateVersion::first()->template->is($model));

        $path = "/templates/{$first['template_id']}";
        $this->assertSame([$first['version_id']], $this->ids($this->theirs('GET', '/templates')));
        $this->mine('POST', "$path/shares", ['version_id' => $second['version_id'], 'recipient_organization_id' => $this->other->id, 'confirmed' => true])->assertNoContent();
        $this->mine('DELETE', $path)->assertNoContent();
        $this->assertDatabaseCount('workflow_template_versions', 2);
        foreach (['marketplace', 'shared'] as $scope) {
            $this->assertSame([], $this->ids($this->theirs('GET', "/templates?scope=$scope")), $scope);
        }
        $this->theirs('GET', "$path/versions/{$first['version_id']}")->assertNotFound();
        $this->theirs('POST', "$path/versions/{$first['version_id']}/install", ['name' => 'Late'])->assertNotFound();
    }

    public function test_the_database_itself_refuses_changes(): void
    {
        $this->onlyOnPostgres();

        $this->template();
        foreach (['update' => fn ($q) => $q->update(['name' => 'x']), 'delete' => fn ($q) => $q->delete()] as $what => $change) {
            try {
                DB::transaction(fn () => $change(DB::table('workflow_template_versions')));
                $this->fail("$what was accepted");
            } catch (QueryException $e) {
                $this->assertStringContainsString('immutable', $e->getMessage());
            }
        }
    }

    public function test_marketplace_listing_search_category_and_approval(): void
    {
        $mail = $this->template('Mail helper', 'support');
        $shop = $this->template('Shop report', 'data');
        $this->assertSame([], $this->ids($this->theirs('GET', '/templates')));
        $this->theirs('GET', "/templates/{$mail['template_id']}/versions/{$mail['version_id']}")->assertNotFound();

        $this->artisan('templates:review', ['versionId' => $mail['version_id'], '--publish' => str_repeat('0', 64)])->assertFailed();
        $this->assertSame([], $this->ids($this->theirs('GET', '/templates')));
        $this->artisan('templates:review', ['versionId' => $mail['version_id'], '--publish' => $mail['checksum']])
            ->expectsConfirmation('Approve this reviewed version for marketplace publication?', 'no')->assertFailed();
        $this->approve($mail);
        $this->approve($shop);

        $this->assertCount(2, $this->ids($this->theirs('GET', '/templates')));
        $this->assertSame([$shop['version_id']], $this->ids($this->theirs('GET', '/templates?search=SHOP')));
        $this->assertCount(2, $this->ids($this->theirs('GET', '/templates?search=letters')));
        $this->assertSame([$mail['version_id']], $this->ids($this->theirs('GET', '/templates?category=support')));
        $this->assertSame([], $this->ids($this->theirs('GET', '/templates?category=support&search=shop')));
        $this->theirs('GET', '/templates?category=nope')->assertUnprocessable();

        $second = $this->newVersion($mail)->assertCreated()->json('data');
        $this->assertNotContains($second['version_id'], $this->ids($this->theirs('GET', '/templates')));
        $this->theirs('GET', "/templates/{$mail['template_id']}/versions/{$second['version_id']}")->assertNotFound();
        $this->mine('POST', "/templates/{$mail['template_id']}/unlist")->assertNoContent();
        $this->assertSame([$shop['version_id']], $this->ids($this->theirs('GET', '/templates')));
    }

    public function test_sharing_is_pinned_and_revocable(): void
    {
        $first = $this->template();
        $path = "/templates/{$first['template_id']}";
        $this->mine('POST', "$path/shares", ['version_id' => $first['version_id'], 'recipient_organization_id' => $this->other->id, 'confirmed' => true])->assertNoContent();
        $second = $this->newVersion($first)->json('data');

        $this->assertSame([$first['version_id']], $this->ids($this->theirs('GET', '/templates?scope=shared')));
        $this->theirs('GET', "$path/versions/{$first['version_id']}")->assertOk();
        $this->theirs('GET', "$path/versions/{$second['version_id']}")->assertNotFound();
        $id = $this->theirs('POST', "$path/versions/{$first['version_id']}/install", ['name' => 'Theirs'])->assertCreated()->json('data.workflow_id');
        $this->assertSame($this->other->id, Workflow::find($id)->organization_id);

        [$third, $thirdOrg] = $this->tenant('Third');
        $this->send($third, $thirdOrg, 'GET', "$path/versions/{$first['version_id']}")->assertNotFound();
        $this->mine('GET', "$path/shares")->assertOk()->assertJsonPath('data.0.recipient_organization_id', $this->other->id)
            ->assertJsonPath('data.0.recipient_name', 'Other');

        $this->mine('DELETE', "$path/shares/{$this->other->id}")->assertNoContent();
        $this->assertSame([], $this->ids($this->theirs('GET', '/templates?scope=shared')));
        $this->theirs('GET', "$path/versions/{$first['version_id']}")->assertNotFound();
        $this->theirs('POST', "$path/versions/{$first['version_id']}/install", ['name' => 'Again'])->assertNotFound();
        $this->assertNotNull(Workflow::find($id));
    }

    public function test_only_the_right_roles_manage_templates(): void
    {
        $version = $this->template();
        $path = "/templates/{$version['template_id']}";
        $share = ['version_id' => $version['version_id'], 'recipient_organization_id' => $this->other->id, 'confirmed' => true];
        $create = ['workflow_id' => $this->draft($this->row())->id, 'name' => 'X', 'category' => 'data', 'confirmed' => true];

        foreach (['member', 'viewer'] as $role) {
            $user = $this->member($role);
            $this->send($user, $this->company, 'POST', "$path/shares", $share)->assertForbidden();
            $this->send($user, $this->company, 'POST', "$path/unlist")->assertForbidden();
            $this->send($user, $this->company, 'DELETE', $path)->assertForbidden();
            $this->send($user, $this->company, 'GET', "$path/shares")->assertForbidden();
        }
        $this->send($user, $this->company, 'POST', '/templates', $create)->assertForbidden();
        $this->send($user, $this->company, 'POST', "$path/versions/{$version['version_id']}/install", ['name' => 'V'])->assertForbidden();
        foreach ([['POST', "$path/shares", $share], ['POST', "$path/unlist", []], ['DELETE', $path, []], ['GET', "$path/versions", []]] as [$m, $u, $d]) {
            $this->theirs($m, $u, $d)->assertNotFound();
            $this->send($this->stranger, $this->company, $m, $u, $d)->assertForbidden();
        }
    }

    public function test_export_leaves_out_everything_private(): void
    {
        $credential = (string) Str::uuid();
        $connection = (string) Str::uuid();
        $w = $this->draft($this->graph([
            't' => ['trigger', ['mode' => 'schedule', 'cron' => '5 4 * * *', 'webhook_url' => 'https://SECRET.test']],
            'a' => ['ai', ['provider' => 'openai', 'model' => 'm-SECRET', 'prompt' => 'SECRET', 'credential_id' => $credential]],
            'h' => ['http', ['method' => 'POST', 'url' => 'https://SECRET.test', 'headers' => ['Authorization' => 'Bearer SECRET']]],
            'c' => ['connector', ['connector_action' => 'slack.send_message', 'connection_id' => $connection, 'parameters_json' => '{"channel_id":"SECRET"}']],
            'x' => ['transform', ['expression' => 'keep.me', 'apiKey' => 'SECRET', 'deep' => ['password' => 'SECRET']]],
            'o' => ['output'],
        ], [['t', 'a'], ['a', 'h'], ['h', 'c'], ['c', 'x'], ['x', 'o']]));
        $response = $this->mine('GET', "/workflows/{$w->id}/export")->assertOk();
        $package = $response->json('data');
        foreach (['SECRET', $credential, $connection, 'schedule', 'cron', '5 4', 'slack', 'openai'] as $word) {
            $this->assertStringNotContainsString($word, $response->getContent());
        }
        $this->assertStringContainsString('keep.me', $response->getContent());
        $this->assertSame(['hasraaz.workflow', 1], [$package['format'], $package['format_version']]);
        $this->assertSame(CanonicalJson::hash($package['definition']), $package['checksum']);

        $import = fn (array $p, string $name, ?string $key = null) => $this->mine('POST', '/workflows/import', ['name' => $name, 'package' => $p], $key);
        $key = (string) Str::uuid();
        $id = $import($package, 'Copy', $key)->assertCreated()->json('data.workflow_id');
        $copy = Workflow::find($id);
        $this->assertSame(['draft', null], [$copy->status, $copy->published_version_id]);
        $this->assertDatabaseMissing('workflow_triggers', ['workflow_id' => $id]);
        foreach ($copy->draft_definition['nodes'] as $node) {
            $this->assertSame(in_array($node['type'], ['ai', 'http', 'connector']), $node['data']['needs_configuration'] ?? false);
        }
        $this->mine('POST', "/workflows/{$id}/publish", ['revision' => $copy->revision])->assertUnprocessable();

        $import($package, 'Copy', $key)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.workflow_id', $id);
        $import($package, 'Different', $key)->assertConflict();
        $this->mine('POST', '/workflows/import', ['name' => 'No key', 'package' => $package], 'x')->assertUnprocessable();

        $import([...$package, 'checksum' => str_repeat('a', 64)], 'Bad 1')->assertUnprocessable();
        $import([...$package, 'format_version' => 2], 'Bad 2')->assertUnprocessable();
        $big = $package['definition'];
        $big['nodes'][4]['data']['expression'] = str_repeat('a', 270000);
        $import([...$package, 'definition' => $big, 'checksum' => CanonicalJson::hash($big)], 'Bad 3')->assertUnprocessable();
        $big['nodes'][4]['data']['expression'] = str_repeat('a', 530000);
        $import([...$package, 'definition' => $big], 'Bad 4')->assertStatus(413);
        $this->forgetAuth();
        $this->call('POST', '/api/v1/workflows/import', [], [], [], $this->transformHeadersToServerVars([
            'Authorization' => 'Bearer '.$this->tokenFor($this->owner), 'Accept' => 'application/json',
            'Content-Type' => 'application/json', 'X-Organization-Id' => $this->company->id, 'Idempotency-Key' => (string) Str::uuid(),
        ]), '{broken')->assertUnprocessable();
        $this->assertSame(0, Workflow::where('name', 'like', 'Bad%')->count());

        $child = $this->publish($this->row());
        $parent = $this->draft($this->row($this->using($child)));
        $this->mine('GET', "/workflows/{$parent->id}/export")->assertUnprocessable();

        $template = $this->template(w: $w);
        $installed = Workflow::find($this->mine('POST', "/templates/{$template['template_id']}/versions/{$template['version_id']}/install", ['name' => 'Inst'])->assertCreated()->json('data.workflow_id'));
        $this->assertSame(['draft', null], [$installed->status, $installed->published_version_id]);
    }
}
