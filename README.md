# Multi-Tenant Paystack Payment Gateway

A centralized Paystack payment gateway service built with Laravel 11/12 that supports multiple tenant applications with isolated credentials, callbacks, and advanced reliability features.

## 🚀 Features

- ✅ **Multi-tenant support** with isolated Paystack credentials per app
- ✅ **Secure Webhook Processing** with HMAC SHA512 signature validation
- ✅ **Queued Webhook Processing** for high performance and instant responses
- ✅ **Automatic Retries** with exponential backoff for failed webhooks
- ✅ **API Rate Limiting** per tenant to prevent abuse
- ✅ **Payment Initialization** via Paystack redirect URL
- ✅ **Idempotent Handling** preventing duplicate transactions
- ✅ **Dual Delivery** of payment status (Redirect + Webhook forwarding)
- ✅ **Encrypted Storage** of sensitive API keys
- ✅ **Test & Live Mode** support per tenant

## 📋 Requirements

- PHP 8.1+
- Laravel 11+
- MySQL 5.7+ / PostgreSQL 9.6+
- Composer
- Redis (optional, for production queues)

## 🛠️ Installation

### 1. Clone and Install Dependencies

```bash
git clone https://github.com/yourusername/paystack-gateway.git
cd paystack-gateway
composer install
```

### 2. Environment Configuration

Copy `.env.example` to `.env` and configure your database:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_port=3306
DB_DATABASE=paystack_gateway
DB_USERNAME=root
DB_PASSWORD=

APP_URL=http://localhost:8000
QUEUE_CONNECTION=database
```

Generate application key:
```bash
php artisan key:generate
```

### 3. Database Setup

Run migrations to create tenants, transactions, and jobs tables:
```bash
php artisan migrate
```

### 4. Start Queue Worker (Important!)

Since webhooks are processed in the background, you **must** run the queue worker:

```bash
php artisan queue:work --queue=webhooks
```

## ⚙️ Configuration & Usage

### Adding a New Tenant

The easiest way to add a tenant is using the artisan command:

```bash
php artisan tenant:create "My App Name" my-app-id pk_test_xxxx sk_test_xxxx
```

**Options:**
- `--redirect_url=...` : Custom redirect URL (default: https://webhook.site)
- `--webhook_url=...` : Custom webhook URL to forward events to

**Manual Creation (Tinker/Code):**
```php
Tenant::create([
    'name' => 'My Application',
    'app_identifier' => 'my-app',
    'paystack_public_key' => 'pk_test_xxxxx', // Auto-encrypted
    'paystack_secret_key' => 'sk_test_xxxxx', // Auto-encrypted
    'webhook_url' => 'https://my-app.com/webhook',
    'redirect_url' => 'https://my-app.com/callback',
    'rate_limit_per_minute' => 100, // Custom rate limit
    'is_active' => true,
    'is_test_mode' => true,
]);
```

## 💳 API Endpoints

### 1. Initialize Payment
**POST** `/api/gateway/pay/initialize`

Request:
```json
{
  "app_id": "my-app-id",
  "email": "customer@example.com",
  "amount": 5000,
  "currency": "NGN",
  "reference": "ORDER_123",
  "metadata": { "custom_id": 99 }
}
```

Response:
```json
{
  "status": true,
  "data": {
    "authorization_url": "https://checkout.paystack.com/...",
    "access_code": "...",
    "reference": "ORDER_123"
  }
}
```

### 2. Payment Callback
**GET** `/api/gateway/pay/callback?reference=ORDER_123`

Verifies the transaction and redirects the user to the tenant's `redirect_url` with query parameters:
`?status=successful&reference=ORDER_123&amount=5000...`

### 3. Webhook Listener
**POST** `/api/gateway/webhook/paystack`

Receives events from Paystack, verifies the signature, and queues them for processing.

## 🛡️ Security & Reliability Features

### 1. Queue & Retry Mechanism
Webhooks are dispatched to a queue (`webhooks`). If processing fails (e.g., tenant app is down), the system will:
1. **Retry immediately**
2. **Wait 10s** and retry
3. **Wait 30s** and retry
4. **Wait 60s** and retry
5. Log failure if all attempts fail

### 2. Rate Limiting
Each tenant has a configurable `rate_limit_per_minute` (default: 60).
Headers returned:
- `X-RateLimit-Limit`: 60
- `X-RateLimit-Remaining`: 59

### 3. Credential Encryption
Paystack keys are encrypted at rest using Laravel's `encrypt()` and automatically decrypted when needed.

## 🚀 Production Deployment

### Supervisor Configuration
For production, use Supervisor to keep the queue worker running. Create `/etc/supervisor/conf.d/paystack-worker.conf`:

```ini
[program:paystack-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/app/artisan queue:work --queue=webhooks --sleep=3 --tries=3
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/path/to/app/storage/logs/worker.log
```

## 🧪 Testing

### Manual Testing
1. Create a tenant with real Paystack test keys.
2. Initialize payment via API.
3. Complete payment on Paystack.
4. Verify database has `status: successful`.

### Automated Tests
Run the feature tests:
```bash
php artisan test
```

## 📊 Database Schema

### Tenants Table
- `id`: PK
- `app_identifier`: Unique ID for API calls
- `paystack_public/secret_key`: Encrypted credentials
- `webhook/redirect_url`: Tenant URLs
- `rate_limit_per_minute`: API limit (default 60)
- `is_test_mode`: Boolean

### Transactions Table
- `reference`: Unique transaction ref
- `amount/currency/email`: Payment details
- `status`: pending, successful, failed
- `metadata`: JSON payload
- `paystack_response`: Full JSON response from provider

## 🔮 Future Enhancements

- [x] Queue webhook processing
- [x] Retry mechanism for failed webhooks
- [x] API rate limiting per tenant
- [ ] Admin dashboard for analytics across tenants
- [ ] Support for Partial Payments
- [ ] Support for Subscriptions

## 📄 License
MIT License
