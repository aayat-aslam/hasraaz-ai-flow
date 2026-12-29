<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\BillingCatalog;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class BillingController extends Controller
{
    private function organization(
        Request $request,
        string $ability = 'billing.view'
    ): Organization {
        $org = $request->attributes->get('organization');

        abort_unless($org instanceof Organization, 403);

        Gate::forUser($request->user())
            ->authorize($ability, $org);

        return $org;
    }

    public function plans(
        Request $request,
        BillingCatalog $catalog
    ) {
        $this->organization($request);

        return response()->json([
            'data' => $catalog->all(),
        ]);
    }

    public function show(
        Request $request,
        BillingAccounts $accounts,
        BillingUsage $usage,
        BillingService $billing
    ) {
        $org = $this->organization($request);

        $canManage = Gate::forUser($request->user())
            ->allows('billing.manage', $org);

        $result = DB::transaction(function () use (
            $org,
            $accounts,
            $usage,
            $billing,
            $canManage
        ) {
            $id = (string) $org->id;

            $account = $accounts->lock($id);

            return [
                'trial_ends_at' => $account->trial_ends_at,

                'entitlement' => $accounts->entitlement($account),

                'subscription' => $billing->serialize(
                    $accounts->currentSubscription($id),
                    $canManage
                ),

                'usage' => $usage->current($id),
            ];
        });

        return response()->json([
            'data' => $result,
        ]);
    }

    public function checkout(
        Request $request,
        BillingService $billing
    ) {
        $org = $this->organization(
            $request,
            'billing.manage'
        );

        $data = Validator::make([
            ...$request->only(['plan', 'provider']),

            'idempotency_key' => $request->header('Idempotency-Key'),
        ], [
            'plan' => [
                'required',
                'in:starter,pro,business',
            ],

            'provider' => [
                'required',
                'in:stripe,razorpay',
            ],

            'idempotency_key' => [
                'required',
                'uuid',
            ],
        ])->validate();

        $subscription = $billing->checkout(
            (string) $org->id,
            $data['plan'],
            $data['provider'],
            $data['idempotency_key']
        );

        return response()->json([
            'data' => $billing->serialize(
                $subscription,
                true
            ),
        ], 202);
    }

    public function cancel(
        Request $request,
        BillingService $billing
    ) {
        $org = $this->organization(
            $request,
            'billing.manage'
        );

        $billing->cancel((string) $org->id);

        return response()->json([
            'message' => 'Cancellation request accepted.',
        ], 202);
    }

    public function invoices(Request $request)
    {
        $org = $this->organization($request);

        $invoices = DB::table('billing_invoices')
            ->where('organization_id', $org->id)
            ->orderByDesc('period_end')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        $invoices->through($this->invoiceData(...));

        return response()->json($invoices);
    }

    /** Everything that is printed on one invoice. */
    public function invoice(Request $request, string $invoice)
    {
        $org = $this->organization($request);

        $row = DB::table('billing_invoices')
            ->where('organization_id', $org->id)
            ->where('id', $invoice)
            ->first();

        abort_unless($row, 404, 'Invoice not found.');

        $subscription = DB::table('billing_subscriptions')
            ->join('billing_plans', 'code', '=', 'plan_code')
            ->where('id', $row->subscription_id)
            ->first(['name', 'amount_minor']);

        $data = $this->invoiceData($row);

        return response()->json([
            'data' => [
                ...$data,

                'plan_name' => $subscription->name,

                // Taxes or discounts of the provider can change the amount.
                'total_minor' => $data['status'] === 'paid'
                    ? $data['amount_paid_minor']
                    : (int) $subscription->amount_minor,

                'issued_at' => $row->period_start ?? $row->created_at,

                'test' => $row->provider === 'stripe'
                    ? ! config('billing.stripe.live_mode')
                    : str_starts_with(
                        (string) config('billing.razorpay.key_id'),
                        'rzp_test_'
                    ),

                'seller' => config('billing.seller'),

                'customer' => [
                    'organization' => $org->name,
                    'name' => $org->owner?->name,
                    'email' => $org->owner?->email,
                ],
            ],
        ]);
    }

    private function invoiceData(object $invoice): array
    {
        return [
            'id' => $invoice->id,

            // Razorpay often gives no number, but always an ID.
            'number' => $invoice->number ?: $invoice->external_id,

            'provider' => $invoice->provider,
            'status' => $invoice->status,

            'currency' => $invoice->currency,

            'amount_paid_minor' => (int) $invoice->amount_paid_minor,

            'period_start' => $invoice->period_start,
            'period_end' => $invoice->period_end,

            'hosted_url' => $invoice->hosted_url
                ? Crypt::decryptString($invoice->hosted_url)
                : null,
        ];
    }
}
