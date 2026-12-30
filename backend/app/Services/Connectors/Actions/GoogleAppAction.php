<?php

namespace App\Services\Connectors\Actions;

use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class GoogleAppAction extends AppAction
{
    public const ACTIONS = [
        'google_drive.create_file' => 'Create file',
        'google_calendar.create_event' => 'Create event',
    ];

    public function rules(): array
    {
        return match ($this->action) {
            'google_drive.create_file' => [
                'type' => ['sometimes', 'in:document,text'],
            ],
            'google_calendar.create_event' => [
                'time_zone' => ['required', 'string', 'timezone:all'],
            ],
        };
    }

    public function example(): array
    {
        return match ($this->action) {
            'google_drive.create_file' => ['type' => 'document'],
            'google_calendar.create_event' => ['time_zone' => 'Asia/Kolkata'],
        };
    }

    protected function request(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        return $this->action === 'google_drive.create_file'
            ? $this->file($secrets, $parameters, $input)
            : $this->event($secrets, $parameters, $input);
    }

    private function file(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:200'],
            'text' => ['required', 'string', 'max:40000'],
        ]);

        // Google turns the text into a document when that is the type.
        $file = ($parameters['type'] ?? 'document') === 'document'
            ? ['name' => $data['title'], 'mimeType' => 'application/vnd.google-apps.document']
            : ['name' => preg_replace('/\.txt$/i', '', $data['title']).'.txt', 'mimeType' => 'text/plain'];

        // Random, so the text can't contain it.
        $boundary = bin2hex(random_bytes(16));

        return new ConnectorRequest(
            'POST',
            'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name,webViewLink',
            ['www.googleapis.com'],
            [
                $this->bearer($secrets),
                "Content-Type: multipart/related; boundary={$boundary}",
                'Accept: application/json',
            ],
            implode("\r\n", [
                "--{$boundary}",
                'Content-Type: application/json; charset=UTF-8',
                '',
                json_encode($file, JSON_THROW_ON_ERROR),
                "--{$boundary}",
                'Content-Type: text/plain; charset=UTF-8',
                '',
                $data['text'],
                "--{$boundary}--",
                '',
            ])
        );
    }

    private function event(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $time = [
            'required',
            'string',
            'regex:/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})?$/D',
            'date',
        ];

        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:500'],
            'text' => ['nullable', 'string', 'max:8000'],
            'start' => $time,
            'end' => $time,
        ]);

        $zone = $parameters['time_zone'];

        // A time that names its own offset keeps it.
        $start = CarbonImmutable::parse($data['start'], $zone);
        $end = CarbonImmutable::parse($data['end'], $zone);

        if ($end->lte($start)) {
            throw ValidationException::withMessages([
                'end' => ['The end must be after the start.'],
            ]);
        }

        return ConnectorRequest::json(
            'POST',
            'https://www.googleapis.com/calendar/v3/calendars/primary/events',
            ['www.googleapis.com'],
            [$this->bearer($secrets)],
            [
                'summary' => $data['title'],
                'description' => $data['text'] ?? '',
                'start' => ['dateTime' => $start->format('Y-m-d\TH:i:sP'), 'timeZone' => $zone],
                'end' => ['dateTime' => $end->format('Y-m-d\TH:i:sP'), 'timeZone' => $zone],
            ]
        );
    }

    public function normalize(ConnectorResponse $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException('Connector request failed.');
        }

        $data = $response->json();

        return [
            'id' => $this->required($data['id'] ?? null),
            'url' => $data['webViewLink'] ?? $data['htmlLink'] ?? null,
            'success' => true,
        ];
    }
}
