<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Services\PaystackService;

class PaymentController extends Controller
{
    /**
     * Initialize a payment transaction
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function initialize(Request $request)
    {
    
        try {
            // Validate request
            $validated = $request->validate([
                'app_id' => 'required|exists:tenants,app_identifier',
                'email' => 'required|email',
                'amount' => 'required|numeric|min:1',
                'currency' => 'nullable|string|size:3',
                'reference' => 'nullable|string|unique:transactions,reference',
                'metadata' => 'nullable|array',
                'callback_url' => 'nullable|url',
            ]);

            // Get tenant
            $tenant = Tenant::where('app_identifier', $validated['app_id'])
                ->where('is_active', true)
                ->firstOrFail();

            // Debug: Log tenant info (without sensitive data)
            \Log::info('Tenant found', [
                'tenant_id' => $tenant->id,
                'app_identifier' => $tenant->app_identifier,
                'secret_key_prefix' => substr($tenant->paystack_secret_key, 0, 10) . '...',
            ]);

            // Generate reference if not provided
            $reference = $validated['reference'] ?? 'TXN_' . strtoupper(uniqid());

            // Prepare Paystack payload
            $paystackData = [
                'email' => $validated['email'],
                'amount' => $validated['amount'] * 100, // Convert to kobo/cents
                'currency' => $validated['currency'] ?? 'NGN',
                'reference' => $reference,
                'callback_url' => route('gateway.callback', ['reference' => $reference]),
                'metadata' => array_merge($validated['metadata'] ?? [], [
                    'tenant_id' => $tenant->id,
                    'app_identifier' => $tenant->app_identifier,
                    'custom_callback_url' => $validated['callback_url'] ?? null,
                ]),
            ];

            // Initialize with Paystack
            $paystackService = new PaystackService(
                $tenant->paystack_secret_key,
                $tenant->paystack_public_key
            );

            $paystackResponse = $paystackService->initializeTransaction($paystackData);

            // Create transaction record
            $transaction = Transaction::create([
                'tenant_id' => $tenant->id,
                'reference' => $reference,
                'email' => $validated['email'],
                'amount' => $validated['amount'],
                'currency' => $validated['currency'] ?? 'NGN',
                'status' => 'pending',
                'metadata' => $validated['metadata'] ?? null,
                'paystack_access_code' => $paystackResponse['access_code'] ?? null,
                'authorization_url' => $paystackResponse['authorization_url'] ?? null,
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Transaction initialized successfully',
                'data' => [
                    'authorization_url' => $paystackResponse['authorization_url'],
                    'access_code' => $paystackResponse['access_code'],
                    'reference' => $reference,
                ],
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation error',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or inactive app_id',
            ], 404);

        } catch (\Exception $e) {
            \Log::error('Payment initialization error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to initialize payment: ' . $e->getMessage(),
            ], 500);
        }
    }
}
