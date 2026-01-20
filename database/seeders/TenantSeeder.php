<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        \App\Models\Tenant::create([
            'name' => 'Test E-commerce App',
            'app_identifier' => 'test-ecommerce',
            'paystack_public_key' => 'pk_test_xxxxxxxxxxxxxxxxxxxxxx', // Replace with actual test key
            'paystack_secret_key' => 'sk_test_xxxxxxxxxxxxxxxxxxxxxx', // Replace with actual test key
            'webhook_url' => 'https://your-app.com/webhook/payment',
            'redirect_url' => 'https://your-app.com/payment/callback',
            'is_active' => true,
            'is_test_mode' => true,
        ]);

        \App\Models\Tenant::create([
            'name' => 'Subscription Service',
            'app_identifier' => 'subscription-app',
            'paystack_public_key' => 'pk_test_xxxxxxxxxxxxxxxxxxxxxx', // Replace with actual test key
            'paystack_secret_key' => 'sk_test_xxxxxxxxxxxxxxxxxxxxxx', // Replace with actual test key
            'webhook_url' => 'https://subscription-app.com/webhook/payment',
            'redirect_url' => 'https://subscription-app.com/payment/callback',
            'is_active' => true,
            'is_test_mode' => true,
        ]);
    }
}
