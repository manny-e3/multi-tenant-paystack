<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\Transaction;
use App\Services\PaystackService;
use App\Jobs\ProcessWebhookJob;

class WebhookController extends Controller
{
    /**
     * Handle Paystack webhook
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle(Request $request)
    {
        try {
            // Get raw payload
            $payload = $request->getContent();
            $signature = $request->header('x-paystack-signature');

            if (!$signature) {
                \Log::warning('Webhook received without signature');
                return response()->json(['message' => 'No signature provided'], 400);
            }

            // Parse payload
            $event = json_decode($payload, true);

            if (!$event || !isset($event['event']) || !isset($event['data'])) {
                \Log::warning('Invalid webhook payload', ['payload' => $payload]);
                return response()->json(['message' => 'Invalid payload'], 400);
            }

            // Extract transaction reference
            $reference = $event['data']['reference'] ?? null;

            if (!$reference) {
                \Log::warning('Webhook missing reference', ['event' => $event]);
                return response()->json(['message' => 'Missing reference'], 400);
            }

            // Find transaction
            $transaction = Transaction::where('reference', $reference)
                ->with('tenant')
                ->first();

            if (!$transaction) {
                \Log::warning('Transaction not found for webhook', ['reference' => $reference]);
                return response()->json(['message' => 'Transaction not found'], 404);
            }

            $tenant = $transaction->tenant;

            // Validate signature
            $paystackService = new PaystackService(
                $tenant->paystack_secret_key,
                $tenant->paystack_public_key
            );

            if (!$paystackService->validateWebhookSignature($payload, $signature)) {
                \Log::error('Invalid webhook signature', [
                    'reference' => $reference,
                    'tenant_id' => $tenant->id,
                ]);
                return response()->json(['message' => 'Invalid signature'], 401);
            }

            // Check for idempotency - prevent processing same webhook twice
            if ($transaction->webhook_processed && $transaction->status !== 'pending') {
                \Log::info('Webhook already processed', ['reference' => $reference]);
                return response()->json(['message' => 'Already processed'], 200);
            }

            // Dispatch webhook processing to queue with retry mechanism
            ProcessWebhookJob::dispatch($event, $transaction, $tenant)
                ->onQueue('webhooks');

            \Log::info('Webhook queued for processing', [
                'reference' => $reference,
                'event_type' => $event['event'],
            ]);

            return response()->json(['message' => 'Webhook processed successfully'], 200);

        } catch (\Exception $e) {
            \Log::error('Webhook processing error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['message' => 'Internal server error'], 500);
        }
    }

    /**
     * Process webhook event based on type
     *
     * @param array $event
     * @param \App\Models\Transaction $transaction
     * @return void
     */
    protected function processWebhookEvent(array $event, $transaction): void
    {
        $eventType = $event['event'];
        $data = $event['data'];

        \Log::info('Processing webhook event', [
            'event_type' => $eventType,
            'reference' => $transaction->reference,
        ]);

        switch ($eventType) {
            case 'charge.success':
                $transaction->update([
                    'status' => 'successful',
                    'channel' => $data['channel'] ?? null,
                    'gateway_response' => json_encode($data),
                    'paid_at' => now(),
                    'raw_payload' => $data,
                    'webhook_processed' => true,
                ]);
                break;

            case 'charge.failed':
                $transaction->update([
                    'status' => 'failed',
                    'gateway_response' => json_encode($data),
                    'raw_payload' => $data,
                    'webhook_processed' => true,
                ]);
                break;

            default:
                \Log::info('Unhandled webhook event type', ['event_type' => $eventType]);
                // Still mark as processed to prevent retries
                $transaction->update([
                    'raw_payload' => $data,
                    'webhook_processed' => true,
                ]);
        }
    }

    /**
     * Forward webhook event to tenant application
     *
     * @param \App\Models\Tenant $tenant
     * @param array $event
     * @param \App\Models\Transaction $transaction
     * @return void
     */
    protected function forwardToTenant($tenant, array $event, $transaction): void
    {
        try {
            $response = Http::timeout(10)->post($tenant->webhook_url, [
                'event' => $event['event'],
                'data' => [
                    'reference' => $transaction->reference,
                    'amount' => $transaction->amount,
                    'currency' => $transaction->currency,
                    'status' => $transaction->status,
                    'paid_at' => $transaction->paid_at?->toIso8601String(),
                    'channel' => $transaction->channel,
                    'metadata' => $transaction->metadata,
                ],
                'gateway_data' => $event['data'],
            ]);

            \Log::info('Webhook forwarded to tenant', [
                'tenant_id' => $tenant->id,
                'webhook_url' => $tenant->webhook_url,
                'status_code' => $response->status(),
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to forward webhook to tenant', [
                'tenant_id' => $tenant->id,
                'webhook_url' => $tenant->webhook_url,
                'error' => $e->getMessage(),
            ]);
            // Don't throw - webhook processing should still succeed
        }
    }
}
