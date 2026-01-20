<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Services\PaystackService;


class CallbackController extends Controller
{
    /**
     * Handle Paystack redirect callback
     *
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request)
    {
        try {
            $reference = $request->query('reference') ?? $request->query('trxref');

            if (!$reference) {
                return $this->redirectWithError('No transaction reference provided');
            }

            // Find transaction
            $transaction = Transaction::where('reference', $reference)
                ->with('tenant')
                ->first();

            if (!$transaction) {
                return $this->redirectWithError('Transaction not found', $reference);
            }

            $tenant = $transaction->tenant;

            // Verify with Paystack
            $paystackService = new PaystackService(
                $tenant->paystack_secret_key,
                $tenant->paystack_public_key
            );

            try {
                $verificationData = $paystackService->verifyTransaction($reference);

                // Update transaction
                $status = strtolower($verificationData['status']) === 'success' ? 'successful' : 'failed';
                
                $transaction->update([
                    'status' => $status,
                    'channel' => $verificationData['channel'] ?? null,
                    'gateway_response' => json_encode($verificationData),
                    'paid_at' => $status === 'successful' ? now() : null,
                    'raw_payload' => $verificationData,
                ]);

                // Build redirect URL
                $redirectUrl = $this->buildRedirectUrl($tenant, $transaction, $verificationData);

                \Log::info('Payment callback processed', [
                    'reference' => $reference,
                    'status' => $status,
                    'redirect_url' => $redirectUrl,
                ]);

                return redirect($redirectUrl);

            } catch (\Exception $e) {
                \Log::error('Payment verification failed', [
                    'reference' => $reference,
                    'error' => $e->getMessage(),
                ]);

                $transaction->update([
                    'status' => 'failed',
                    'gateway_response' => $e->getMessage(),
                ]);

                return $this->redirectWithError(
                    'Payment verification failed',
                    $reference,
                    $tenant
                );
            }

        } catch (\Exception $e) {
            \Log::error('Callback handler error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->redirectWithError('An error occurred processing your payment');
        }
    }

    /**
     * Build redirect URL with payment status
     *
     * @param \App\Models\Tenant $tenant
     * @param \App\Models\Transaction $transaction
     * @param array $verificationData
     * @return string
     */
    protected function buildRedirectUrl($tenant, $transaction, $verificationData): string
    {
        // Check if custom callback URL was provided in metadata
        $customCallbackUrl = $transaction->metadata['custom_callback_url'] ?? null;
        $baseUrl = $customCallbackUrl ?? $tenant->redirect_url;

        $params = [
            'reference' => $transaction->reference,
            'status' => $transaction->status,
            'amount' => $transaction->amount,
            'currency' => $transaction->currency,
            'paid_at' => $transaction->paid_at?->toIso8601String(),
            'channel' => $transaction->channel,
        ];

        return $baseUrl . '?' . http_build_query($params);
    }

    /**
     * Redirect with error message
     *
     * @param string $message
     * @param string|null $reference
     * @param \App\Models\Tenant|null $tenant
     * @return \Illuminate\Http\RedirectResponse
     */
    protected function redirectWithError(
        string $message,
        ?string $reference = null,
        $tenant = null
    ) {
        if ($tenant) {
            $params = [
                'status' => 'failed',
                'message' => $message,
                'reference' => $reference,
            ];

            return redirect($tenant->redirect_url . '?' . http_build_query($params));
        }

        // Fallback error page (you can create a view for this)
        return response()->view('errors.payment', [
            'message' => $message,
            'reference' => $reference,
        ], 400);
    }
}
