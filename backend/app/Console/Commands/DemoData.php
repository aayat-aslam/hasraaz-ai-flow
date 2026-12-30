<?php

namespace App\Console\Commands;

use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\IntegrationConnection;
use App\Models\OAuthAttempt;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\Automation\Http\HttpTransport;
use App\Services\Automation\Triggers\TriggerManager;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\BillingEntitlements;
use App\Services\Billing\BillingUsage;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\NodeRegistry;
use App\Services\Monitoring\OperationalIncidents;
use App\Services\OrganizationService;
use App\Services\Templates\TemplateService;
use App\Services\Templates\WorkflowImportService;
use App\Services\Workflow\WorkflowService;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fills a separate demo organization with test data. Runs go through the real
 * engine with made-up AI answers, so the records always fit together.
 */
class DemoData extends Command
{
    private const PASSWORD = 'demo-password';

    // Demo records are recognised by these, so nothing else is ever removed.
    private const USERS = [
        'owner' => 'owner@demo.test',
        'admin' => 'admin@demo.test',
        'member' => 'member@demo.test',
        'viewer' => 'viewer@demo.test',
        'inactive' => 'inactive@demo.test',
        'agency' => 'agency@demo.test',
    ];

    private const MARK = ' (demo)';

    private const API_KEY = 'demo-not-a-real-key';

    private const KEY = 'demo-data';

    private const HTTP_HOST = 'shop.example.com';

    protected $signature = 'demo:data
        {--for= : Add demo AI usage to the organization of this email instead}
        {--fresh : Remove the demo data first, then create it again}
        {--remove : Only remove the demo data}';

    protected $description =
        'Create or remove demo data for local testing';

    private array $answer = [];

    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly WorkflowService $workflows
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Demo data is only for local testing.');

            return self::FAILURE;
        }

        if ($this->option('remove') || $this->option('fresh')) {
            $this->remove();
            $this->info('Demo data removed.');
        }

        if ($this->option('remove')) {
            return self::SUCCESS;
        }

        $email = $this->option('for');
        $account = $email ? User::firstWhere('email', $email) : null;

        if ($email && ! $account?->currentOrganization) {
            $this->error('No account with an organization has this email.');

            return self::FAILURE;
        }

        $exists = $account
            ? DB::table('workflows')
                ->where('organization_id', $account->current_organization_id)
                ->whereIn('id', $this->markedWorkflows())->exists()
            : User::whereIn('email', self::USERS)->exists();

        if ($exists) {
            $this->warn('Demo data already exists. Use --fresh to replace it.');

            return self::SUCCESS;
        }

        // Only for this process: run nodes here instead of on the worker, and
        // never contact a provider.
        config(['queue.default' => 'sync', 'cache.default' => 'array']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->respond($request));
        $this->fakeHttpNodes();
        $this->fakeConnectors();

        // Made-up runs must not use up what the plan includes.
        $this->laravel->instance(
            BillingUsage::class,
            new class(app(BillingAccounts::class), app(BillingEntitlements::class)) extends BillingUsage
            {
                public function reserveExecution(string $organizationId): void {}

                public function reserveAi(
                    string $organizationId,
                    string $nodeExecutionId,
                    int $estimatedInputTokens,
                    int $maxOutputTokens,
                    ?int $inputPriceMicros,
                    ?int $outputPriceMicros,
                    string $subjectType = 'workflow_node'
                ): void {}

                public function settleAi(
                    string $organizationId,
                    string $nodeExecutionId,
                    ?int $actualInputTokens,
                    ?int $actualOutputTokens,
                    string $subjectType = 'workflow_node'
                ): void {}
            }
        );

        try {
            $account ? $this->createUsageFor($account) : $this->create();
        } catch (Throwable $exception) {
            $this->error('Demo data is incomplete. Remove it with --remove.');

            throw $exception;
        } finally {
            Carbon::setTestNow();
            $this->laravel->forgetInstance(BillingUsage::class);
        }

        if ($account) {
            $this->info("Demo AI usage added to {$account->currentOrganization->name}.");

            return self::SUCCESS;
        }

        $this->info('Demo data created. Password for every login: '.self::PASSWORD);
        $this->table(
            ['Login', 'Email'],
            collect(self::USERS)->map(fn ($email, $name) => [$name, $email])
        );

        return self::SUCCESS;
    }

    private function create(): void
    {
        $this->at(days: 30);

        $users = collect(self::USERS)->map(
            function (string $email, string $name) {
                $user = User::create([
                    'name' => 'Demo '.ucfirst($name),
                    'email' => $email,
                    'password' => self::PASSWORD,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();

                return $user;
            }
        );

        $owner = $users['owner'];
        $company = $this->organizations->createForUser($owner, 'Demo Company');
        $company->update(['settings' => ['timezone' => 'UTC']]);

        foreach (['admin', 'member', 'viewer'] as $role) {
            $this->join($company, $users[$role], $role);
        }

        $this->join($company, $users['inactive'], 'member', 'inactive');

        // A second organization, to check that data stays separate.
        $agency = $this->organizations->createForUser(
            $users['agency'],
            'Demo Agency'
        );
        $this->join($agency, $owner, 'viewer');
        $this->workflow($agency, $users['agency'], 'Agency only workflow', [
            ['start', 'trigger', ['mode' => 'manual']],
            ['result', 'output', []],
        ]);

        $this->models();

        $keys = collect([
            'anthropic' => 'Claude key',
            'openai' => 'OpenAI key',
            'gemini' => 'Gemini key',
        ])->map(fn (string $name, string $provider) => $this->credential($company, $owner, $provider, $name));

        $this->credential($company, $owner, 'openai', 'Old OpenAI key')
            ->update(['enabled' => false, 'api_key' => null]);

        $this->workflowsAndRuns($company, $users, $keys);
        $this->templates($company, $agency, $users);
        $this->incidents($company);
        $this->frameworkTables($owner);

        // The organizations are a month old, so their trial would be over.
        Carbon::setTestNow();
        DB::table('organization_billing')
            ->whereIn('organization_id', [$company->id, $agency->id])
            ->update([
                'trial_started_at' => now(),
                'trial_ends_at' => now()->addDays((int) config('billing.trial_days')),
            ]);
    }

    /**
     * AI usage for an organization that also holds real work, so everything
     * added is named "(demo)" and nothing is left running.
     */
    private function createUsageFor(User $user): void
    {
        $organization = $user->currentOrganization;

        $this->at(days: 30);
        $this->models();

        $tasks = [
            ['Support ticket reply', 'anthropic', 'claude-opus-5-6', 'Write a short, friendly reply to this customer.', 'Your order is on its way and should arrive tomorrow.', 410, 90, 2100],
            ['Email summary', 'openai', 'gpt-4.1-mini', 'Summarize this email in one sentence.', 'The customer asks to move the meeting to Friday.', 620, 34, 1150],
            ['Product description', 'gemini', 'gemini-2.5-flash-lite', 'Describe this product in two sentences.', 'A steel bottle that keeps drinks cold all day. It holds one litre.', 180, 48, 820],
        ];

        foreach ($tasks as $index => [$name, $provider, $model, $prompt]) {
            $key = $this->credential($organization, $user, $provider, "{$name} key".self::MARK);

            $workflow = $this->workflow($organization, $user, $name.self::MARK, [
                ['start', 'trigger', ['label' => 'Start', 'mode' => 'manual']],
                ['ai', 'ai', [
                    'label' => $name,
                    'provider' => $provider,
                    'credential_id' => $key->id,
                    'model' => $model,
                    'prompt' => $prompt,
                    'response_format' => 'text',
                ]],
                ['result', 'output', ['label' => 'Result']],
            ], description: 'Demo data for testing. It has no real API key.');
            $this->publish($workflow, $user);
            $tasks[$index]['workflow'] = $workflow;
        }

        $failures = [
            4 => ['status' => 401, 'latency' => 310],
            11 => ['lost' => true, 'latency' => 60000],
            18 => ['stop' => 'max_tokens', 'output' => 2048, 'latency' => 21400],
            24 => ['status' => 500, 'latency' => 8200],
        ];

        // More than one page. At least two days old, so the rate limit
        // counters are ones the app would clean up anyway.
        for ($call = 0; $call < 36; $call++) {
            $task = $tasks[[0, 0, 1, 2, 0, 1][$call % 6]];
            $vary = random_int(80, 130) / 100;

            $this->runWorkflow($task['workflow'], $user, ['text' => 'Demo input'], days: 28 - intdiv($call * 27, 36), answer: ($failures[$call] ?? []) + [
                'answer' => $task[4],
                'input' => (int) ($task[5] * $vary),
                'output' => (int) ($task[6] * $vary),
                'latency' => (int) ($task[7] * $vary),
            ]);
        }
    }

    private function workflowsAndRuns($company, $users, $keys): void
    {
        $owner = $users['owner'];
        $member = $users['member'];

        $this->at(days: 20);

        $ai = fn (string $provider, string $model, string $label, string $prompt, array $extra = []) => [
            'ai', 'ai', $extra + [
                'label' => $label,
                'provider' => $provider,
                'credential_id' => $keys[$provider]->id,
                'model' => $model,
                'prompt' => $prompt,
                'response_format' => 'text',
            ],
        ];
        $start = ['start', 'trigger', ['label' => 'Start', 'mode' => 'manual']];
        $result = ['result', 'output', ['label' => 'Result']];

        $urgent = $this->workflow($company, $member, 'Urgent ticket check', [
            $start,
            ['check', 'condition', ['label' => 'Is it urgent?', 'field' => 'priority', 'operator' => 'equals', 'value' => 'high']],
            ['pick', 'transform', ['label' => 'Get message', 'expression' => 'message']],
            $result,
        ], [
            ['start', 'check'],
            ['check', 'pick', 'true'],
            ['pick', 'result'],
            ['check', 'result', 'false'],
        ], 'Picks out the message of high priority tickets.');
        $this->publish($urgent, $owner);

        $reply = $this->workflow($company, $owner, 'Support ticket reply', [
            $start,
            $ai('anthropic', 'claude-opus-5-6', 'Write reply', 'Write a short, friendly reply to this customer.'),
            $result,
        ], description: 'Drafts an answer to a customer question.');
        $this->publish($reply, $owner);

        $lead = $this->workflow($company, $owner, 'Lead details', [
            $start,
            $ai('openai', 'gpt-4.1-mini', 'Find details', 'Find the name and company in this email.', [
                'response_format' => 'json',
                'schema_fields' => '{"name":"string","company":"string"}',
            ]),
            $result,
        ], description: 'Turns an email into contact details.');
        $this->publish($lead, $owner);

        $summary = $this->workflow($company, $member, 'Product summary', [
            $start,
            $ai('gemini', 'gemini-2.5-flash-lite', 'Summarize', 'Summarize this product in one sentence.'),
            $result,
        ]);
        $this->publish($summary, $owner);

        $this->workflow($company, $member, 'Weekly report', [
            $start,
            ['report', 'transform', ['label' => 'Get numbers', 'expression' => '']],
        ], [['start', 'report']], 'An unfinished draft.');

        $old = $this->workflow($company, $owner, 'Old welcome message', [
            $start,
            ['pick', 'transform', ['label' => 'Get name', 'expression' => 'customer.name']],
            $result,
        ]);
        $this->publish($old, $owner);
        $this->runWorkflow($old, $owner, ['customer' => ['name' => 'Sara']], days: 18);
        $this->workflows->delete($old->fresh());

        foreach ([['high', 13], ['low', 12], ['high', 9], ['low', 4], ['high', 1]] as [$priority, $days]) {
            $this->runWorkflow($urgent, $member, [
                'priority' => $priority,
                'message' => 'The checkout page shows an error.',
            ], days: $days);
        }

        // A field is missing, so the Transform node fails.
        $this->runWorkflow($urgent, $member, ['priority' => 'high'], days: 8);

        // Publish a second version.
        $this->at(days: 7);
        $urgent = $urgent->fresh();
        $draft = $urgent->draft_definition;
        $draft['nodes'][1]['data']['value'] = 'urgent';
        $urgent = $this->workflows->updateDraft($urgent, $draft, $urgent->revision);
        $this->publish($urgent, $owner);
        $this->runWorkflow($urgent, $owner, ['priority' => 'urgent', 'message' => 'We cannot log in.'], days: 2);

        $question = fn (string $text) => ['question' => $text];

        foreach ([
            ['Where is my order?', 'Your order is on its way and should arrive tomorrow.', 412, 96, 2140, 12],
            ['Can I change my address?', 'Yes. Open Settings, then Addresses, to change it.', 398, 71, 1780, 11],
            ['How do I get a refund?', 'You can ask for a refund within 30 days from the Orders page.', 455, 128, 2960, 8],
            ['Do you ship to Canada?', 'Yes, we ship to Canada. Delivery takes about a week.', 377, 64, 1520, 5],
            ['My coupon does not work.', 'Sorry about that. Please send us the code and we will check it.', 420, 88, 2010, 3],
            ['Is there a student discount?', 'Yes, students get 10% off with a valid student email.', 389, 59, 1390, 1],
        ] as [$text, $answer, $input, $output, $latency, $days]) {
            $this->runWorkflow($reply, $owner, $question($text), days: $days, answer: compact('answer', 'input', 'output', 'latency'));
        }

        foreach ([
            // The provider rejects the key, gives no answer, or cuts it off.
            [['status' => 401, 'latency' => 310], 10],
            [['status' => 500, 'latency' => 8200], 9],
            [['lost' => true, 'latency' => 60000], 6],
            [['answer' => 'Thank you for', 'input' => 402, 'output' => 2048, 'stop' => 'max_tokens', 'latency' => 21400], 4],
        ] as [$answer, $days]) {
            $this->runWorkflow($reply, $owner, $question('Can you help me?'), days: $days, answer: $answer);
        }

        // Waiting to try again after a rate limit, then cancelled.
        $waiting = $this->runWorkflow($reply, $owner, $question('Are you open today?'), days: 2, answer: ['status' => 429, 'latency' => 240]);
        app(ExecutionEngine::class)->cancel($waiting);
        $this->settleEvents($waiting);

        foreach ([['Sara Khan', 'Northwind', 9], ['Tom Lee', 'Contoso', 2]] as [$name, $companyName, $days]) {
            $this->runWorkflow($lead, $owner, ['email' => "Hi, I am {$name} from {$companyName}."], days: $days, answer: [
                'answer' => json_encode(['name' => $name, 'company' => $companyName]),
                'input' => 286, 'output' => 24, 'latency' => 1130,
            ]);
        }

        // The answer is missing a field.
        $this->runWorkflow($lead, $owner, ['email' => 'Please call me back.'], days: 5, answer: [
            'answer' => '{"name":"Unknown"}', 'input' => 251, 'output' => 11, 'latency' => 940,
        ]);

        foreach ([7, 3] as $days) {
            $this->runWorkflow($summary, $member, ['product' => 'Steel water bottle, 1 litre'], days: $days, answer: [
                'answer' => 'A one litre steel bottle that keeps drinks cold all day.',
                'input' => 164, 'output' => 22, 'latency' => 870,
            ]);
        }

        $orders = $this->workflow($company, $owner, 'Daily order import', [
            ['start', 'trigger', ['label' => 'Every morning', 'mode' => 'schedule', 'cron' => '0 9 * * *']],
            ['orders', 'http', ['label' => 'Get orders', 'method' => 'GET', 'url' => 'https://'.self::HTTP_HOST.'/orders']],
            $result,
        ], description: 'Gets new orders from the shop every morning.');
        $this->publish($orders, $owner);

        // Turned off, so the real scheduler never runs it.
        $triggers = app(TriggerManager::class);
        $triggers->configure($orders->fresh(), $owner, 'schedule', '0 9 * * *');
        $triggers->disable($orders, $owner);

        foreach ([[200, 3], [503, 2], [200, 1]] as [$status, $days]) {
            $this->runWorkflow($orders, $owner, ['scheduled_at' => now()->toIso8601String()], days: $days, answer: compact('status'), trigger: 'schedule');
        }

        $this->connectors($company, $owner, $start, $result);

        $this->showAsRunning($this->runWorkflow($summary, $member, ['product' => 'Desk lamp'], days: 0, answer: [
            'answer' => 'A lamp.', 'input' => 1, 'output' => 1, 'latency' => 1,
        ]));
    }

    private function connectors(
        Organization $company,
        User $owner,
        array $start,
        array $result
    ): void {
        $this->at(days: 15);

        $connect = fn (string $provider, string $name, array $extra = []) => IntegrationConnection::create($extra + [
            'organization_id' => $company->id,
            'created_by' => $owner->id,
            'provider' => $provider,
            'name' => $name,
            'status' => 'active',
            'secrets' => ['access_token' => self::API_KEY],
            'settings' => [],
            'scopes' => config("connectors.providers.{$provider}.scopes"),
        ]);

        $slack = $connect('slack', 'Team Slack');
        $connect('gmail', 'Support mailbox', [
            'status' => 'reconnect_required', 'secrets' => null,
        ]);

        // Already used and expired, so it can't be used to sign in.
        OAuthAttempt::create([
            'organization_id' => $company->id,
            'user_id' => $owner->id,
            'provider' => 'slack',
            'connection_name' => 'Team Slack',
            'state_hash' => hash('sha256', Str::random(40)),
            'proof_hash' => hash('sha256', Str::random(40)),
            'expires_at' => now()->addMinutes(10),
            'consumed_at' => now(),
        ]);

        $alert = $this->workflow($company, $owner, 'Slack order alert', [
            $start,
            ['alert', 'connector', [
                'label' => 'Tell the team',
                'connector_action' => 'slack.send_message',
                'connection_id' => $slack->id,
                'parameters_json' => '{"channel_id":"C0123456789"}',
            ]],
            $result,
        ], description: 'Posts a message in Slack for a new order.');
        $this->publish($alert, $owner);

        $sent = ['ok' => true, 'channel' => 'C0123456789', 'ts' => '1766900000.000100'];

        foreach ([
            [200, $sent, 11],
            [200, ['ok' => false, 'error' => 'channel_not_found'], 6],
            [503, [], 4],
            [200, $sent, 2],
        ] as [$status, $body, $days]) {
            $this->runWorkflow($alert, $owner, ['text' => 'New order: 59 USD'], days: $days, answer: compact('status', 'body'));
        }
    }

    /** A template of the first organization that the second one installed. */
    private function templates(
        Organization $company,
        Organization $agency,
        Collection $users
    ): void {
        $this->at(days: 6);

        $version = app(TemplateService::class)->create(
            Workflow::where('organization_id', $company->id)
                ->where('name', 'Urgent ticket check')->firstOrFail(),
            $users['owner'],
            [
                'name' => 'Urgent ticket check',
                'description' => 'Picks out the message of high priority tickets.',
                'category' => 'support',
            ]
        );
        app(TemplateService::class)->share(
            $version->template,
            $version->id,
            $agency->id,
            $users['owner']
        );

        $this->at(days: 5);
        app(WorkflowImportService::class)->createDraft(
            $agency->id,
            $users['agency'],
            'Urgent ticket check',
            $version->definition,
            (string) Str::uuid(),
            'template',
            $version->id
        );
    }

    private function join(
        Organization $organization,
        User $user,
        string $role,
        string $status = 'active'
    ): void {
        $organization->memberships()->create([
            'user_id' => $user->id,
            'role_id' => Role::where('slug', $role)->firstOrFail()->id,
            'status' => $status,
            'joined_at' => now(),
        ]);

        if ($status === 'active' && ! $user->current_organization_id) {
            $user->forceFill(['current_organization_id' => $organization->id])->save();
        }
    }

    /**
     * Models are shared by every organization, so existing ones stay as they are.
     */
    private function models(): void
    {
        foreach ([
            ['anthropic', 'claude-opus-5-6', 'Claude Opus 5.6', 4_000_000, 20_000_000],
            ['openai', 'gpt-4.1-mini', 'GPT-4.1 mini', 400_000, 1_600_000],
            ['gemini', 'gemini-2.5-flash-lite', 'Gemini 2.5 Flash-Lite', 100_000, 400_000],
        ] as [$provider, $model, $name, $input, $output]) {
            AiModel::firstOrCreate(compact('provider', 'model'), [
                'name' => $name.self::MARK,
                'supports_structured_output' => true,
                'max_output_tokens' => 4096,
                'input_price_micros_per_million' => $input,
                'output_price_micros_per_million' => $output,
                'enabled' => true,
            ]);
        }
    }

    private function credential(
        Organization $organization,
        User $user,
        string $provider,
        string $name
    ): AiCredential {
        return AiCredential::create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'provider' => $provider,
            'name' => $name,
            'api_key' => self::API_KEY,
            'enabled' => true,
        ]);
    }

    /**
     * Without edges, the nodes are connected one after another.
     */
    private function workflow(
        Organization $organization,
        User $user,
        string $name,
        array $nodes,
        ?array $edges = null,
        ?string $description = null
    ): Workflow {
        $ids = array_column($nodes, 0);
        $edges ??= array_map(null, array_slice($ids, 0, -1), array_slice($ids, 1));

        $workflow = $this->workflows->create(
            $organization->id,
            $user->id,
            compact('name', 'description')
        );

        return $this->workflows->updateDraft($workflow, [
            'nodes' => array_map(fn (array $node, int $index) => [
                'id' => $node[0],
                'type' => $node[1],
                'position' => ['x' => 80 + $index * 288, 'y' => $node[0] === 'pick' ? 80 : 208],
                'data' => $node[2],
            ], $nodes, array_keys($nodes)),
            'edges' => array_map(fn (array $edge, int $index) => [
                'id' => "edge-{$index}",
                'source' => $edge[0],
                'target' => $edge[1],
            ] + (isset($edge[2]) ? ['sourceHandle' => $edge[2]] : []), $edges, array_keys($edges)),
            // Kept in every published version, so remove() can recognise it.
            'settings' => ['demo' => true],
        ], 0);
    }

    private function publish(Workflow $workflow, User $user): void
    {
        $this->workflows->publish($workflow, $user->id, $workflow->revision);
    }

    private function runWorkflow(
        Workflow $workflow,
        User $user,
        array $input,
        int $days,
        array $answer = [],
        string $trigger = 'manual'
    ): WorkflowExecution {
        $this->at($days);
        $this->answer = $answer;

        $execution = app(ExecutionEngine::class)->start(
            $workflow->fresh(),
            $user,
            $input,
            (string) Str::uuid(),
            $trigger
        )['execution']->fresh();

        $this->settleEvents($execution);

        // The made-up answer came at once, so add the time it would take.
        if ($latency = $answer['latency'] ?? null) {
            $done = now()->addMilliseconds($latency);

            DB::table('ai_calls')->where('execution_id', $execution->id)
                ->update(['latency_ms' => $latency, 'finished_at' => $done]);
            $execution->nodes()->where('node_type', 'ai')
                ->whereNotNull('finished_at')->update(['finished_at' => $done]);
            $execution->nodes()->where('node_type', 'output')
                ->whereNotNull('started_at')
                ->update(['started_at' => $done, 'finished_at' => $done]);

            if ($execution->finished_at) {
                $execution->update(['finished_at' => $done]);
            }

            DB::table('execution_events')->where('execution_id', $execution->id)
                ->where('id', '>', $this->aiStarted($execution))
                ->update(['occurred_at' => $done]);
        }

        return $execution;
    }

    /**
     * The database wrote the new events with the real time. Give them the made
     * up one, and don't leave them for the worker to send.
     */
    private function settleEvents(WorkflowExecution $execution): void
    {
        $new = DB::table('execution_events')
            ->join('execution_event_deliveries', 'event_id', '=', 'execution_events.id')
            ->where('execution_id', $execution->id)
            ->where('status', 'pending')
            ->pluck('execution_events.id');

        DB::table('execution_events')->whereIn('id', $new)
            ->update(['occurred_at' => now()]);
        DB::table('execution_event_deliveries')->whereIn('event_id', $new)
            ->update([
                'status' => 'delivered', 'attempts' => 1,
                'available_at' => now(), 'delivered_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
    }

    /** The event after which everything waited for the AI answer. */
    private function aiStarted(WorkflowExecution $execution): int
    {
        return (int) DB::table('execution_events')
            ->where('execution_id', $execution->id)
            ->where('event_type', 'node.running')
            ->whereIn('node_execution_id', $execution->nodes()
                ->where('node_type', 'ai')->select('id'))
            ->min('id');
    }

    /**
     * Turn a finished run back into one that waits for its AI answer. The
     * lease never runs out, so the worker leaves it alone.
     */
    private function showAsRunning(WorkflowExecution $execution): void
    {
        $execution->update([
            'status' => 'running', 'output_data' => null, 'finished_at' => null,
        ]);
        $execution->nodes()->where('node_type', 'ai')->update([
            'status' => 'running', 'output_data' => null, 'finished_at' => null,
            'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->addYears(10),
        ]);
        $execution->nodes()->where('node_type', 'output')->update([
            'status' => 'pending', 'attempts' => 0, 'input_data' => null,
            'output_data' => null, 'available_at' => null,
            'started_at' => null, 'finished_at' => null,
        ]);
        DB::table('ai_calls')->where('execution_id', $execution->id)->update([
            'status' => 'started', 'provider_response_id' => null,
            'input_tokens' => null, 'output_tokens' => null,
            'cached_input_tokens' => null, 'cache_creation_tokens' => null,
            'estimated_cost_micros' => null, 'result_payload' => null,
            'latency_ms' => null, 'finished_at' => null,
        ]);

        // As if the answer never came.
        DB::table('execution_events')->where('execution_id', $execution->id)
            ->where('id', '>', $this->aiStarted($execution))->delete();
    }

    /** The app does this while sending events, which the demo skips. */
    private function incidents($organization): void
    {
        $failed = WorkflowExecution::where('organization_id', $organization->id)
            ->where('status', 'failed')->orderBy('finished_at')->get();

        foreach ($failed as $run) {
            app(OperationalIncidents::class)->record(
                'execution_failed', $run->error_message, $organization->id,
                $run->workflow_id, $run->id, at: $run->finished_at
            );
        }
    }

    /**
     * Laravel's own tables. The app uses Redis for the queue and cache, so
     * these rows are only there to be looked at. Nothing reads them.
     */
    private function frameworkTables(User $owner): void
    {
        $time = now()->timestamp;
        $payload = json_encode(['displayName' => 'DemoJob', 'data' => []]);

        DB::table('sessions')->insert([
            'id' => self::KEY, 'user_id' => $owner->id,
            'ip_address' => '127.0.0.1', 'user_agent' => 'Demo browser',
            'payload' => base64_encode(serialize([])), 'last_activity' => $time,
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $owner->email,
            'token' => Hash::make(Str::random(40)), 'created_at' => now(),
        ]);
        DB::table('cache')->insert([
            'key' => self::KEY, 'value' => serialize('Demo value'),
            'expiration' => $time + 86400 * 365,
        ]);
        DB::table('cache_locks')->insert([
            'key' => self::KEY, 'owner' => 'demo', 'expiration' => $time + 60,
        ]);
        DB::table('jobs')->insert([
            'queue' => self::KEY, 'payload' => $payload, 'attempts' => 0,
            'available_at' => $time, 'created_at' => $time,
        ]);
        DB::table('job_batches')->insert([
            'id' => self::KEY, 'name' => 'Demo batch', 'total_jobs' => 3,
            'pending_jobs' => 0, 'failed_jobs' => 0, 'failed_job_ids' => '[]',
            'created_at' => $time, 'finished_at' => $time,
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'database',
            'queue' => self::KEY, 'payload' => $payload,
            'exception' => 'Demo error.', 'failed_at' => now(),
        ]);
    }

    /**
     * HTTP nodes don't use Laravel's client, so they need their own fake.
     */
    private function fakeHttpNodes(): void
    {
        config(['automation.http.allowed_hosts' => [self::HTTP_HOST]]);

        $status = fn () => $this->answer['status'];

        app()->instance(HttpTransport::class, new class($status) extends HttpTransport
        {
            public function __construct(private readonly Closure $status) {}

            public function send(
                array $configuration,
                mixed $input,
                string $idempotencyKey
            ): array {
                $status = ($this->status)();

                return [
                    'status' => $status,
                    'body' => $status === 200
                        ? ['orders' => [['id' => 1042, 'total' => 59]]]
                        : null,
                ];
            }
        });

        // Build it again, now with the fake.
        app()->forgetInstance(NodeRegistry::class);
    }

    /**
     * Connectors have their own transport too.
     */
    private function fakeConnectors(): void
    {
        $answer = fn () => $this->answer;

        app()->instance(ConnectorTransport::class, new class($answer) extends ConnectorTransport
        {
            public function __construct(private readonly Closure $answer) {}

            public function send(ConnectorRequest $request): ConnectorResponse
            {
                ['status' => $status, 'body' => $body] = ($this->answer)();

                return new ConnectorResponse($status, json_encode($body));
            }
        });

        app()->forgetInstance(NodeRegistry::class);
    }

    private function respond(Request $request)
    {
        $answer = $this->answer;

        if ($answer['lost'] ?? false) {
            throw new ConnectionException('Demo connection lost.');
        }

        if (isset($answer['status'])) {
            return Http::response([], $answer['status']);
        }

        ['answer' => $text, 'input' => $input, 'output' => $output] = $answer;
        $usage = ['input_tokens' => $input, 'output_tokens' => $output];
        $host = (string) parse_url($request->url(), PHP_URL_HOST);

        return Http::response(match (true) {
            str_contains($host, 'openai') => [
                'id' => 'demo-'.Str::random(8),
                'status' => 'completed',
                'output' => [['type' => 'message', 'content' => [
                    ['type' => 'output_text', 'text' => $text],
                ]]],
                'usage' => $usage,
            ],
            str_contains($host, 'anthropic') => [
                'id' => 'demo-'.Str::random(8),
                'content' => [['type' => 'text', 'text' => $text]],
                'stop_reason' => $answer['stop'] ?? 'end_turn',
                'usage' => $usage,
            ],
            default => [
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => $text]]],
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => $input,
                    'totalTokenCount' => $input + $output,
                ],
            ],
        });
    }

    private function at(int $days): void
    {
        Carbon::setTestNow();
        Carbon::setTestNow(
            $days
                ? now()->subDays($days)->setTime(random_int(8, 17), random_int(0, 59))
                : now()
        );
    }

    /**
     * PostgreSQL protects published versions from being deleted. That is only
     * lifted for this one statement, inside the transaction of remove().
     */
    private function deleteVersions(string $table, string $column, Collection $ids): void
    {
        $protect = fn (string $action) => DB::getDriverName() === 'pgsql' &&
            DB::statement("ALTER TABLE {$table} {$action} TRIGGER {$table}_immutable");

        $protect('DISABLE');
        DB::table($table)->whereIn($column, $ids)->delete();
        $protect('ENABLE');
    }

    private function removeTemplates(Collection $organizations, Collection $workflows): void
    {
        $templates = DB::table('workflow_templates')
            ->whereIn('organization_id', $organizations)->pluck('id');

        DB::table('workflow_imports')->whereIn('workflow_id', $workflows)->delete();
        // A workflow that a real organization made from a demo template stays.
        DB::table('workflow_imports')
            ->whereIn('template_version_id', DB::table('workflow_template_versions')
                ->whereIn('template_id', $templates)->select('id'))
            ->update(['template_version_id' => null]);
        DB::table('workflow_template_shares')->whereIn('template_id', $templates)->delete();
        DB::table('workflow_templates')->whereIn('id', $templates)
            ->update(['marketplace_version_id' => null]);
        $this->deleteVersions('workflow_template_versions', 'template_id', $templates);
        DB::table('workflow_templates')->whereIn('id', $templates)->delete();
    }

    /**
     * Published versions can't change, so the mark survives edits and renames.
     */
    private function markedWorkflows(): Collection
    {
        return DB::table('workflow_versions')
            ->where('version', 1)
            ->where('definition->settings->demo', true)
            ->pluck('workflow_id');
    }

    /**
     * Keys are encrypted, so each has to be read. One that was replaced with a
     * real key is kept.
     */
    private function demoCredentials(): Collection
    {
        return AiCredential::where('name', 'like', '%'.self::MARK)->get()
            ->filter(fn (AiCredential $credential) => rescue(
                fn () => $credential->api_key === self::API_KEY,
                false,
                report: false
            ))
            ->pluck('id');
    }

    private function remove(): void
    {
        DB::transaction(function () {
            $users = DB::table('users')
                ->whereIn('email', self::USERS)->pluck('id');
            $organizations = DB::table('organizations')
                ->whereIn('owner_id', $users)->pluck('id');
            $workflows = DB::table('workflows')
                ->whereIn('organization_id', $organizations)->pluck('id')
                ->merge($marked = $this->markedWorkflows())->unique();
            $executions = DB::table('workflow_executions')
                ->whereIn('workflow_id', $workflows)->pluck('id');

            // Old counters, which the app deletes daily anyway.
            DB::table('ai_rate_windows')
                ->whereIn('organization_id', DB::table('workflows')
                    ->whereIn('id', $marked)->pluck('organization_id'))
                ->where('bucket', '<', now()->subDay())->delete();

            DB::table('ai_calls')->whereIn('execution_id', $executions)->delete();
            DB::table('http_node_calls')->whereIn('execution_id', $executions)->delete();
            DB::table('connector_calls')->whereIn('execution_id', $executions)->delete();
            DB::table('integration_connections')->whereIn('organization_id', $organizations)->delete();
            DB::table('oauth_attempts')->whereIn('organization_id', $organizations)->delete();
            DB::table('workflow_triggers')->whereIn('workflow_id', $workflows)->delete();
            DB::table('node_executions')->whereIn('execution_id', $executions)->delete();
            DB::table('workflow_executions')->whereIn('id', $executions)->delete();
            DB::table('workflows')->whereIn('id', $workflows)
                ->update(['published_version_id' => null]);
            $this->deleteVersions('workflow_versions', 'workflow_id', $workflows);
            $this->removeTemplates($organizations, $workflows);
            DB::table('workflows')->whereIn('id', $workflows)->delete();
            DB::table('ai_credentials')->whereIn('organization_id', $organizations)->delete();
            DB::table('ai_credentials')->whereIn('id', $this->demoCredentials())
                ->whereNotIn('id', DB::table('ai_calls')->select('credential_id'))
                ->delete();
            DB::table('ai_rate_windows')->whereIn('organization_id', $organizations)->delete();
            // In this order, because they refer to each other.
            foreach ([
                'billing_ai_reservations', 'billing_usage_months',
                'billing_invoices', 'billing_subscriptions', 'organization_billing',
            ] as $table) {
                DB::table($table)->whereIn('organization_id', $organizations)->delete();
            }

            DB::table('organization_members')->whereIn('organization_id', $organizations)->delete();
            DB::table('users')->whereIn('current_organization_id', $organizations)
                ->update(['current_organization_id' => null]);
            DB::table('organizations')->whereIn('id', $organizations)->delete();
            DB::table('ai_models')->where('name', 'like', '%'.self::MARK)->delete();

            DB::table('sessions')->whereIn('user_id', $users)->delete();
            DB::table('password_reset_tokens')->whereIn('email', self::USERS)->delete();
            DB::table('cache')->where('key', self::KEY)->delete();
            DB::table('cache_locks')->where('key', self::KEY)->delete();
            DB::table('jobs')->where('queue', self::KEY)->delete();
            DB::table('job_batches')->where('id', self::KEY)->delete();
            DB::table('failed_jobs')->where('queue', self::KEY)->delete();
            DB::table('users')->whereIn('id', $users)->delete();
        });
    }
}
