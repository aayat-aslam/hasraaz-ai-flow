<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Automation\Triggers\TriggerManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $triggerId,
        TriggerManager $manager
    ): JsonResponse {
        abort_unless(
            $request->isJson(),
            415,
            'Content-Type must be application/json.'
        );

        $result = $manager->receiveWebhook(

            $triggerId,

            (string) $request->header(
                'X-Webhook-Timestamp',
                ''
            ),

            (string) $request->header(
                'X-Webhook-Event-Id',
                ''
            ),

            (string) $request->header(
                'X-Webhook-Signature',
                ''
            ),

            $request->getContent()
        );

        return response()->json([

            'execution_id' => $result['execution']->id,

            'replayed' => $result['replayed'],

        ], 202);
    }
}
