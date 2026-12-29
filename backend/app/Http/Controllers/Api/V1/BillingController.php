<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Billing\BillingCatalog;
use App\Services\Billing\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class BillingController extends Controller
{
    public function __construct(
        private BillingService $billing,
        private BillingCatalog $catalog,
    ) {}

    private function organization(
        Request $request
    ): Organization {
        $organization = $request->attributes->get(
            'organization'
        );

        abort_unless(
            $organization instanceof Organization,
            403
        );

        return $organization;
    }

    public function plans(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        Gate::forUser($request->user())
            ->authorize('billing.view', $organization);

        return response()->json([
            'data' => $this->catalog->all(),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        $gate = Gate::forUser($request->user());

        $gate->authorize(
            'billing.view',
            $organization
        );

        return response()->json([
            'data' => $this->billing->summary(
                (string) $organization->id,

                $gate->allows(
                    'billing.manage',
                    $organization
                )
            ),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        Gate::forUser($request->user())
            ->authorize(
                'billing.manage',
                $organization
            );

        $validated = $request->validate([
            'plan' => [
                'required',
                'string',
                'in:starter,professional,business',
            ],

            'provider' => [
                'required',
                'string',
                'in:stripe,razorpay',
            ],
        ]);

        $header = Validator::make([
            'idempotency_key' => $request->header(
                'Idempotency-Key'
            ),
        ], [
            'idempotency_key' => ['required', 'uuid'],
        ])->validate();

        $result = $this->billing->checkout(
            (string) $organization->id,

            $validated['plan'],

            $validated['provider'],

            $header['idempotency_key']
        );

        return response()->json([
            'data' => $result,
        ], $result['status'] === 'unknown' ? 202 : 200);
    }

    public function invoices(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        Gate::forUser($request->user())
            ->authorize(
                'billing.view',
                $organization
            );

        return response()->json(
            $this->billing->invoices(
                (string) $organization->id
            )
        );
    }

    public function invoice(
        Request $request,
        string $invoice
    ): JsonResponse {
        $organization = $this->organization($request);

        Gate::forUser($request->user())
            ->authorize(
                'billing.view',
                $organization
            );

        return response()->json([
            'data' => $this->billing->invoice(
                $organization,
                $invoice
            ),
        ]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        Gate::forUser($request->user())
            ->authorize(
                'billing.manage',
                $organization
            );

        $this->billing->requestCancellation(
            (string) $organization->id
        );

        return response()->json([
            'message' => 'Cancellation requested. Awaiting provider confirmation.',
        ], 202);
    }
}
