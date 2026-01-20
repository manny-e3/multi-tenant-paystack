<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWebhookJob implements ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public $backoff = [10, 30, 60]; // Exponential backoff: 10s, 30s, 60s

    /**
     * The webhook event data
     */
    protected $event;

    /**
     * The transaction
     */
    protected $transaction;

    /**
     * The tenant
     */
    protected $tenant;

    /**
     * Create a new job instance.
     */
    public function __construct(array $event, $transaction, $tenant)
    {
        $this->event = $event;
        $this->transaction = $transaction;
        $this->tenant = $tenant;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            \Log::info('Processing webhook job', [
                'event_type' => $this->event['event'],
                'reference' => $this->transaction->reference,
                'attempt' => $this->attempts(),
            ]);

            $this->processWebhookEvent();
            $this->forwardToTenant();

            \Log::info('Webhook job processed successfully', [
                'reference' => $this->transaction->reference,
            ]);

        } catch (\Exception $e) {
            \Log::error('Webhook job failed', [
                'reference' => $this->transaction->reference,
                'error' => $e->getMessage(),
                'attempt' => $this->attempts(),
            ]);

            // Re-throw to trigger retry
            throw $e;
        }
    }

    /**
     * Process the webhook event
     */
    protected function processWebhookEvent(): void
    {
        $eventType = $this->event['event'];
        $data = $this->event['data'];

        switch ($eventType) {
            case 'charge.success':
                $this->transaction->update([
                    'status' => 'successful',
                    'channel' => $data['channel'] ?? null,
                    'gateway_response' => json_encode($data),
                    'paid_at' => now(),
                    'raw_payload' => $data,
                    'webhook_processed' => true,
                ]);
                break;

            case 'charge.failed':
                $this->transaction->update([
                    'status' => 'failed',
                    'gateway_response' => json_encode($data),
                    'raw_payload' => $data,
                    'webhook_processed' => true,
                ]);
                break;

            default:
                \Log::info('Unhandled webhook event type', ['event_type' => $eventType]);
                $this->transaction->update([
                    'raw_payload' => $data,
                    'webhook_processed' => true,
                ]);
        }
    }

    /**
     * Forward webhook to tenant application
     */
    protected function forwardToTenant(): void
    {
        if (!$this->tenant->webhook_url) {
            return;
        }

        try {
            $response = \Http::timeout(10)->post($this->tenant->webhook_url, [
                'event' => $this->event['event'],
                'data' => [
                    'reference' => $this->transaction->reference,
                    'amount' => $this->transaction->amount,
                    'currency' => $this->transaction->currency,
                    'status' => $this->transaction->status,
                    'paid_at' => $this->transaction->paid_at?->toIso8601String(),
                    'channel' => $this->transaction->channel,
                    'metadata' => $this->transaction->metadata,
                ],
                'gateway_data' => $this->event['data'],
            ]);

            \Log::info('Webhook forwarded to tenant', [
                'tenant_id' => $this->tenant->id,
                'webhook_url' => $this->tenant->webhook_url,
                'status_code' => $response->status(),
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to forward webhook to tenant', [
                'tenant_id' => $this->tenant->id,
                'webhook_url' => $this->tenant->webhook_url,
                'error' => $e->getMessage(),
            ]);
            // Don't throw - forwarding failure shouldn't fail the job
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        \Log::error('Webhook job failed permanently', [
            'reference' => $this->transaction->reference,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
        ]);

        // Mark transaction as having webhook processing issues
        $this->transaction->update([
            'gateway_response' => 'Webhook processing failed: ' . $exception->getMessage(),
        ]);
    }
}
