<?php

namespace Tests\Unit\Connectors;

use App\Exceptions\Execution\NodeFailedException;
use App\Models\IntegrationConnection;
use App\Services\Automation\Http\UrlPolicy;
use App\Services\Connectors\Actions\GoogleAppAction;
use App\Services\Connectors\Actions\SocialAppAction;
use App\Services\Connectors\ConnectorRegistry;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SocialAndGoogleActionTest extends TestCase
{
    private const TOKEN = 'test-token-0123456789';

    private const SID = 'ACa1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1';

    private const TO = ['to' => '+911234567890'];

    private function connection(string $provider): IntegrationConnection
    {
        return new IntegrationConnection([
            'provider' => $provider,
            'status' => 'active',
            'secrets' => match ($provider) {
                'whatsapp' => ['phone_number_id' => '106540352242922', 'token' => self::TOKEN],
                'facebook' => ['page_id' => '134895793791914', 'token' => self::TOKEN],
                'instagram' => ['account_id' => '17841405822304914', 'token' => self::TOKEN],
                'linkedin' => ['token' => self::TOKEN],
                'twilio' => ['account_sid' => self::SID, 'auth_token' => self::TOKEN],
                default => ['access_token' => self::TOKEN],
            },
            'settings' => [],
        ]);
    }

    private function request(string $key, array $parameters, array $input): ConnectorRequest
    {
        $registry = new ConnectorRegistry;
        $action = $registry->resolve($key);

        return $this->allowed($action->prepare(
            $this->connection($action->provider()),
            $registry->validateParameters($action, $parameters),
            $input
        ));
    }

    /**
     * The check that ConnectorTransport does before it sends anything.
     */
    private function allowed(ConnectorRequest $request): ConnectorRequest
    {
        app(UrlPolicy::class)->host($request->url, $request->allowedHosts);

        foreach ($request->headers as $header) {
            $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $header);
        }

        return $request;
    }

    #[DataProvider('requests')]
    public function test_request(
        string $key,
        array $parameters,
        array $input,
        string $url,
        array $body
    ): void {
        $request = $this->request($key, $parameters, $input);

        $this->assertSame('POST', $request->method);
        $this->assertSame($url, $request->url);
        $this->assertSame($body, json_decode($request->body, true));
        $this->assertContains('Authorization: Bearer '.self::TOKEN, $request->headers);
    }

    public static function requests(): array
    {
        $whatsapp = 'https://graph.facebook.com/v27.0/106540352242922/messages';
        $to = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual'] + self::TO;
        $template = self::TO + ['template' => 'order_update', 'language' => 'en_US'];

        return [
            'whatsapp message' => [
                'whatsapp.send_message', self::TO, ['text' => 'Hello'], $whatsapp,
                $to + ['type' => 'text', 'text' => ['preview_url' => false, 'body' => 'Hello']],
            ],
            'whatsapp template' => [
                'whatsapp.send_template', $template, ['values' => ['Ann', 1042]], $whatsapp,
                $to + ['type' => 'template', 'template' => [
                    'name' => 'order_update',
                    'language' => ['code' => 'en_US'],
                    'components' => [['type' => 'body', 'parameters' => [
                        ['type' => 'text', 'text' => 'Ann'],
                        ['type' => 'text', 'text' => '1042'],
                    ]]],
                ]],
            ],
            'whatsapp template without values' => [
                'whatsapp.send_template', $template, [], $whatsapp,
                $to + ['type' => 'template', 'template' => ['name' => 'order_update', 'language' => ['code' => 'en_US']]],
            ],
            'facebook' => [
                'facebook.create_post', [], ['text' => 'News', 'link' => 'https://example.com'],
                'https://graph.facebook.com/v27.0/134895793791914/feed',
                ['message' => 'News', 'link' => 'https://example.com'],
            ],
            'instagram' => [
                'instagram.create_post', [], ['image_url' => 'https://example.com/a.jpg', 'text' => 'Look'],
                'https://graph.facebook.com/v27.0/17841405822304914/media',
                ['image_url' => 'https://example.com/a.jpg', 'caption' => 'Look'],
            ],
            'x' => ['x.create_post', [], ['text' => 'Hi'], 'https://api.x.com/2/tweets', ['text' => 'Hi']],
            'linkedin organization' => [
                'linkedin.create_post', ['organization_id' => 5515715], ['text' => 'We (all) win #1 a\\b_c'],
                'https://api.linkedin.com/rest/posts',
                [
                    'author' => 'urn:li:organization:5515715',
                    'commentary' => 'We \\(all\\) win #1 a\\\\b\\_c',
                    'visibility' => 'PUBLIC',
                    'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
                    'lifecycleState' => 'PUBLISHED',
                    'isReshareDisabledByAuthor' => false,
                ],
            ],
            'calendar' => [
                'google_calendar.create_event', ['time_zone' => 'Asia/Kolkata'],
                ['title' => 'Call', 'start' => '2027-01-05 10:00', 'end' => '2027-01-05T06:00:00Z'],
                'https://www.googleapis.com/calendar/v3/calendars/primary/events',
                [
                    'summary' => 'Call',
                    'description' => '',
                    'start' => ['dateTime' => '2027-01-05T10:00:00+05:30', 'timeZone' => 'Asia/Kolkata'],
                    'end' => ['dateTime' => '2027-01-05T06:00:00+00:00', 'timeZone' => 'Asia/Kolkata'],
                ],
            ],
        ];
    }

    public function test_sms_is_sent_as_a_form(): void
    {
        foreach (['+15551234567' => 'From', 'MG'.str_repeat('a1', 16) => 'MessagingServiceSid'] as $from => $field) {
            $request = $this->request('twilio.send_sms', ['from' => $from] + self::TO, ['text' => 'A & B = é']);
            parse_str($request->body, $form);

            $this->assertSame('https://api.twilio.com/2010-04-01/Accounts/'.self::SID.'/Messages.json', $request->url);
            $this->assertSame(['To' => '+911234567890', $field => $from, 'Body' => 'A & B = é'], $form);
            $this->assertContains('Authorization: Basic '.base64_encode(self::SID.':'.self::TOKEN), $request->headers);
        }
    }

    public function test_drive_file_keeps_its_name_and_text(): void
    {
        foreach ([
            [[], 'application/vnd.google-apps.document', 'Report'],
            [['type' => 'text'], 'text/plain', 'Report.txt'],
        ] as [$parameters, $type, $name]) {
            $text = "One\r\n--x\r\nTwo é";
            $request = $this->request('google_drive.create_file', $parameters, ['title' => 'Report', 'text' => $text]);

            preg_match('/boundary=(\w+)/', implode("\n", $request->headers), $match);
            $parts = explode("--{$match[1]}", $request->body);

            $this->assertCount(4, $parts);
            $this->assertSame("--\r\n", $parts[3]);
            $this->assertSame(
                ['name' => $name, 'mimeType' => $type],
                json_decode(explode("\r\n\r\n", $parts[1], 2)[1], true)
            );
            $this->assertSame("{$text}\r\n", explode("\r\n\r\n", $parts[2], 2)[1]);
        }
    }

    #[DataProvider('refused')]
    public function test_wrong_parameters_and_input_are_refused(string $key, array $parameters, array $input): void
    {
        $this->expectException(ValidationException::class);

        $this->request($key, $parameters, $input);
    }

    public static function refused(): array
    {
        $text = ['text' => 'x'];
        $zone = ['time_zone' => 'UTC'];
        $template = self::TO + ['template' => 'a', 'language' => 'en'];

        return [
            'number without country' => ['whatsapp.send_message', ['to' => '1234567890'], $text],
            'no text' => ['whatsapp.send_message', self::TO, []],
            'template name' => ['whatsapp.send_template', ['template' => 'A b'] + $template, []],
            'values with names' => ['whatsapp.send_template', $template, ['values' => ['a' => 'x']]],
            'nested values' => ['whatsapp.send_template', $template, ['values' => [['x']]]],
            'link' => ['facebook.create_post', [], $text + ['link' => 'javascript:alert(1)']],
            'no picture' => ['instagram.create_post', [], $text],
            'long caption' => ['instagram.create_post', [], ['image_url' => 'https://example.com/a.jpg', 'text' => str_repeat('x', 2201)]],
            'organization' => ['linkedin.create_post', ['organization_id' => '1:2'], $text],
            'no linkedin text' => ['linkedin.create_post', [], []],
            'sender' => ['twilio.send_sms', ['from' => 'x@y'] + self::TO, $text],
            'file type' => ['google_drive.create_file', ['type' => 'exe'], $text + ['title' => 'x']],
            'time zone' => ['google_calendar.create_event', ['time_zone' => 'Mars'], []],
            'vague time' => ['google_calendar.create_event', $zone, ['title' => 'x', 'start' => 'tomorrow', 'end' => '2027-01-05T10:00']],
            'no such day' => ['google_calendar.create_event', $zone, ['title' => 'x', 'start' => '2027-13-45T10:00', 'end' => '2028-01-05T10:00']],
            'end before start' => ['google_calendar.create_event', $zone, ['title' => 'x', 'start' => '2027-01-05T10:00', 'end' => '2027-01-05T10:00']],
        ];
    }

    private function follow(string $key, array $input, ConnectorRequest $sent, string $answer): ?ConnectorRequest
    {
        $action = new SocialAppAction($key);
        $next = $action->followUp($this->connection($action->provider()), [], $input, $sent, new ConnectorResponse(200, $answer));

        return $next ? $this->allowed($next) : null;
    }

    public function test_instagram_publishes_the_picture_when_it_is_ready(): void
    {
        $follow = fn (ConnectorRequest $sent, string $answer) => $this->follow('instagram.create_post', [], $sent, $answer);
        $create = $this->request('instagram.create_post', [], ['image_url' => 'https://example.com/a.jpg']);

        $check = $follow($create, '{"id":"555"}');
        $this->assertSame(['GET', 'https://graph.facebook.com/v27.0/555?fields=status_code'], [$check->method, $check->url]);
        $this->assertSame($check, $follow($check, '{"status_code":"IN_PROGRESS"}'));

        $publish = $follow($check, '{"status_code":"FINISHED"}');
        $this->assertSame('https://graph.facebook.com/v27.0/17841405822304914/media_publish', $publish->url);
        $this->assertSame('{"creation_id":"555"}', $publish->body);
        $this->assertNull($follow($publish, '{"id":"777"}'));

        $this->expectExceptionObject(new NodeFailedException('Instagram could not use the picture. It must be a JPEG that everyone can open.'));
        $follow($check, '{"status_code":"ERROR"}');
    }

    public function test_linkedin_posts_as_the_owner_of_the_token(): void
    {
        $input = ['text' => 'Hi'];
        $who = $this->request('linkedin.create_post', [], $input);
        $this->assertSame(['GET', 'https://api.linkedin.com/v2/userinfo'], [$who->method, $who->url]);

        $post = $this->follow('linkedin.create_post', $input, $who, '{"sub":"782bbtaQ"}');
        $this->assertSame('urn:li:person:782bbtaQ', json_decode($post->body, true)['author']);
        $this->assertNull($this->follow('linkedin.create_post', $input, $post, ''));

        $this->expectException(NodeFailedException::class);
        $this->follow('linkedin.create_post', $input, $who, '{"sub":"a:b"}');
    }

    #[DataProvider('results')]
    public function test_result(string $key, string $answer, array $result): void
    {
        $action = (new ConnectorRegistry)->resolve($key);

        $this->assertSame($result + ['success' => true], $action->normalize(new ConnectorResponse(201, $answer)));
    }

    public static function results(): array
    {
        return [
            ['whatsapp.send_message', '{"messages":[{"id":"wamid.1"}]}', ['id' => 'wamid.1']],
            ['facebook.create_post', '{"id":"1_2"}', ['id' => '1_2', 'url' => 'https://www.facebook.com/1_2']],
            ['instagram.create_post', '{"id":"777"}', ['id' => '777']],
            ['x.create_post', '{"data":{"id":"9","text":"x"}}', ['id' => '9', 'url' => 'https://x.com/i/web/status/9']],
            ['linkedin.create_post', '', []],
            ['twilio.send_sms', '{"sid":"SM1","status":"queued"}', ['id' => 'SM1']],
            ['google_drive.create_file', '{"id":"d1","webViewLink":"https://docs.google.com/d1"}', ['id' => 'd1', 'url' => 'https://docs.google.com/d1']],
            ['google_calendar.create_event', '{"id":"e1","htmlLink":"https://calendar.google.com/e1"}', ['id' => 'e1', 'url' => 'https://calendar.google.com/e1']],
        ];
    }

    public function test_an_answer_without_a_confirmation_is_not_a_success(): void
    {
        foreach (array_keys(SocialAppAction::ACTIONS + GoogleAppAction::ACTIONS) as $key) {
            try {
                (new ConnectorRegistry)->resolve($key)->normalize(new ConnectorResponse(200, '{}'));
                $this->fail("{$key} was accepted.");
            } catch (RuntimeException $exception) {
                $this->assertSame('Connector confirmation is incomplete.', $exception->getMessage());
            }
        }
    }
}
