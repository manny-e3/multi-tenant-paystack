<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class PaystackService
{
    protected $secretKey;
    protected $publicKey;
    protected $baseUrl = 'https://api.paystack.co';

    public function __construct(?string $secretKey = null, ?string $publicKey = null)
    {
        $this->secretKey = $secretKey;
        $this->publicKey = $publicKey;
    }

    /**
     * Initialize a payment transaction
     *
     * @param array $data
     * @return array
     * @throws Exception
     */
    public function initializeTransaction(array $data): array
    {
        try {
            // Debug: Log the key format (first 10 chars only for security)
            Log::info('Paystack Initialize Request', [
                'secret_key_prefix' => substr($this->secretKey, 0, 10) . '...',
                'data' => $data,
            ]);

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->post("{$this->baseUrl}/transaction/initialize", $data);

            $result = $response->json();

            Log::info('Paystack Initialize Response', [
                'status' => $response->status(),
                'data' => $result,
            ]);

            if (!$response->successful() || !$result['status']) {
                throw new Exception(
                    $result['message'] ?? 'Failed to initialize transaction'
                );
            }

            return $result['data'];
        } catch (Exception $e) {
            Log::error('Paystack Initialize Error', [
                'error' => $e->getMessage(),
                'data' => $data,
            ]);
            throw $e;
        }
    }

    /**
     * Verify a transaction
     *
     * @param string $reference
     * @return array
     * @throws Exception
     */
    public function verifyTransaction(string $reference): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
            ])->get("{$this->baseUrl}/transaction/verify/{$reference}");

            $result = $response->json();

            Log::info('Paystack Verify Response', [
                'reference' => $reference,
                'status' => $response->status(),
                'data' => $result,
            ]);

            if (!$response->successful() || !$result['status']) {
                throw new Exception(
                    $result['message'] ?? 'Failed to verify transaction'
                );
            }

            return $result['data'];
        } catch (Exception $e) {
            Log::error('Paystack Verify Error', [
                'error' => $e->getMessage(),
                'reference' => $reference,
            ]);
            throw $e;
        }
    }

    /**
     * Validate webhook signature
     *
     * @param string $payload
     * @param string $signature
     * @return bool
     */
    public function validateWebhookSignature(string $payload, string $signature): bool
    {
        $hash = hash_hmac('sha512', $payload, $this->secretKey);
        
        return hash_equals($hash, $signature);
    }

    /**
     * Get transaction details
     *
     * @param int $transactionId
     * @return array
     * @throws Exception
     */
    public function getTransaction(int $transactionId): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
            ])->get("{$this->baseUrl}/transaction/{$transactionId}");

            $result = $response->json();

            if (!$response->successful() || !$result['status']) {
                throw new Exception(
                    $result['message'] ?? 'Failed to get transaction'
                );
            }

            return $result['data'];
        } catch (Exception $e) {
            Log::error('Paystack Get Transaction Error', [
                'error' => $e->getMessage(),
                'transaction_id' => $transactionId,
            ]);
            throw $e;
        }
    }

    /**
     * Set the secret key
     *
     * @param string $secretKey
     * @return self
     */
    public function setSecretKey(string $secretKey): self
    {
        $this->secretKey = $secretKey;
        return $this;
    }

    /**
     * Set the public key
     *
     * @param string $publicKey
     * @return self
     */
    public function setPublicKey(string $publicKey): self
    {
        $this->publicKey = $publicKey;
        return $this;
    }
}
