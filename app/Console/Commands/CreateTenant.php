<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CreateTenant extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenant:create 
                            {name : The name of the tenant}
                            {identifier : Unique app identifier}
                            {public_key : Paystack public key}
                            {secret_key : Paystack secret key}
                            {--redirect_url= : Redirect URL after payment}
                            {--webhook_url= : Webhook URL for notifications}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new tenant for the payment gateway';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $name = $this->argument('name');
        $identifier = $this->argument('identifier');
        $publicKey = $this->argument('public_key');
        $secretKey = $this->argument('secret_key');
        $redirectUrl = $this->option('redirect_url') ?? 'https://webhook.site';
        $webhookUrl = $this->option('webhook_url') ?? 'https://webhook.site';

        // Validate Paystack keys format
        if (!str_starts_with($publicKey, 'pk_')) {
            $this->error('Invalid public key format. Should start with pk_test_ or pk_live_');
            return 1;
        }

        if (!str_starts_with($secretKey, 'sk_')) {
            $this->error('Invalid secret key format. Should start with sk_test_ or pk_live_');
            return 1;
        }

        // Check if tenant already exists
        if (\App\Models\Tenant::where('app_identifier', $identifier)->exists()) {
            $this->error("Tenant with identifier '{$identifier}' already exists!");
            return 1;
        }

        try {
            $tenant = \App\Models\Tenant::create([
                'name' => $name,
                'app_identifier' => $identifier,
                'paystack_public_key' => $publicKey,
                'paystack_secret_key' => $secretKey,
                'webhook_url' => $webhookUrl,
                'redirect_url' => $redirectUrl,
                'is_active' => true,
                'is_test_mode' => str_contains($secretKey, '_test_'),
            ]);

            $this->info('✅ Tenant created successfully!');
            $this->newLine();
            $this->table(
                ['Field', 'Value'],
                [
                    ['ID', $tenant->id],
                    ['Name', $tenant->name],
                    ['App Identifier', $tenant->app_identifier],
                    ['Public Key', substr($publicKey, 0, 15) . '...'],
                    ['Secret Key', substr($secretKey, 0, 15) . '...'],
                    ['Redirect URL', $tenant->redirect_url],
                    ['Webhook URL', $tenant->webhook_url],
                    ['Test Mode', $tenant->is_test_mode ? 'Yes' : 'No'],
                    ['Active', $tenant->is_active ? 'Yes' : 'No'],
                ]
            );

            $this->newLine();
            $this->info('You can now initialize payments using app_id: ' . $tenant->app_identifier);

            return 0;
        } catch (\Exception $e) {
            $this->error('Failed to create tenant: ' . $e->getMessage());
            return 1;
        }
    }
}
