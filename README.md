# SMTP Queue Manager

**A self-hosted, open-source email delivery platform — built on Laravel.**

> Originally developed and battle-tested as the commercial SaaS platform at [**email.instructorium.com**](https://email.instructorium.com), this codebase is now open-source and free for everyone. Take the same infrastructure that powered a multi-user transactional email platform and run it on your own servers — no subscriptions, no vendor lock-in, no limits.

---

## What Is This?

SMTP Queue Manager is a **mini SendGrid you can self-host**. It gives your applications a single REST API to send transactional and bulk email through any SMTP provider — with automatic queuing, intelligent retry, delivery tracking, and webhook callbacks — exactly how a production email service should work.

Think of it as the back-office engine for email: your app fires a `POST /api/v1/emails` and SMTP Queue Manager handles everything else — provider selection, queueing, retries, failure handling, and delivery receipts.

---

## Why Open Source?

[email.instructorium.com](https://email.instructorium.com) was built to give teams a powerful, multi-user email infrastructure platform. Rather than let that infrastructure sit behind a paywall, we decided to open the doors. Every feature that was in the SaaS — multi-provider routing, exponential backoff retries, delivery logs, webhook events, priority queues — is in this repo, free to use.

---

## Features

### Core Delivery
- **REST API** — Submit emails via JSON. Get a UUID back. Done.
- **Priority Queues** — Separate queues for urgent (OTP, alerts), normal (notifications), and bulk (newsletters) email
- **Scheduled Delivery** — Set a future `scheduled_at` timestamp; the job dispatches on time
- **Attachments** — Up to 10 files, 25 MB each, stored server-side until delivered

### Multi-Provider SMTP
- **SMTP** — Any standard SMTP server (Gmail, Outlook, custom MTA)
- **Amazon SES** — Region-aware, uses your AWS credentials
- **Mailgun** — API-backed, region-selectable
- **SendGrid** — API key via SMTP bridge
- **Azure Communication Services** — Azure email endpoints
- Configure **unlimited providers** per user account with individual priority ordering

### Smart Routing & Failover
- Providers are ranked by priority — the system picks the healthiest, non-rate-limited provider automatically
- Daily send limits per provider with auto-reset at midnight
- **Health tracking** — consecutive failures mark a provider as unhealthy and skip it until it recovers
- Override routing by pinning a specific provider to a message

### Retry & Resilience
- **Exponential backoff** — retries at 1 min → 5 min → 15 min → 1 hour intervals
- Configurable `max_attempts` per email (default 3, override up to 10)
- `email:retry-failed` Artisan command to manually re-queue stuck messages
- All attempts, outcomes, and errors are logged to `email_logs`

### Delivery Tracking
- Full event log per email: `queued → attempt → sent / failed`
- Incoming webhook events: `opened`, `clicked`, `bounced`, `complained`, `unsubscribed`
- Filter emails by status, tag, or your own `external_id` reference

### Webhooks
- Register HTTP endpoints and subscribe to any combination of events
- **HMAC-SHA256 request signing** — verify payloads on your end with the webhook secret
- Automatic disabling after 20 consecutive failures (with re-enable via API)
- Retry with backoff: 30 s → 2 min → 10 min → 1 hr → 24 hr

### Multi-User / Multi-Tenant
- Every user has isolated SMTP providers, email queues, and webhooks
- API token authentication via Laravel Sanctum
- Per-user rate limits: 60 emails/min, 10,000 emails/day

### Operations
- Auto-prune logs and soft-deleted records (configurable retention, default 90 days)
- Laravel Scheduler runs `retry-failed` every 5 minutes automatically
- Docker-first: `docker compose up -d` and you're running in under 2 minutes
- Separate worker containers per queue priority for independent scaling

---

## Requirements

| Requirement | Version |
|---|---|
| PHP | 8.2+ |
| Laravel | 11.x |
| MySQL / MariaDB | 8.0+ |
| Composer | 2.x |
| Redis *(optional)* | 6+ — recommended for VPS; not required on shared hosting |

---

## Deployment

### cPanel / Shared Hosting

> This is the primary supported deployment target. No Docker or Redis required.

**Step 1 — Upload files**

Upload the project to your server (e.g. via Git or File Manager). Do **not** place it inside `public_html` directly. Place the full project one level above:

```
/home/username/smtp-queue-manager/   ← full project here
/home/username/public_html/          ← or your domain's document root
```

**Step 2 — Point document root to `/public`**

In cPanel → Domains → set the document root for your domain to:
```
/home/username/smtp-queue-manager/public
```

**Step 3 — Install dependencies via Terminal / SSH**

```bash
cd ~/smtp-queue-manager
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

**Step 4 — Configure `.env`**

```env
APP_URL=https://yourdomain.com
DB_HOST=localhost
DB_DATABASE=cpanel_dbname
DB_USERNAME=cpanel_dbuser
DB_PASSWORD=your_db_password

# Use database queue on shared hosting (no Redis needed)
QUEUE_CONNECTION=database
CACHE_STORE=database
```

**Step 5 — Run migrations**

```bash
php artisan migrate --force
```

**Step 6 — Set up cron job (Cron Jobs in cPanel)**

Add one cron job to run the Laravel scheduler every minute:

```
* * * * * /usr/local/bin/php /home/username/smtp-queue-manager/artisan schedule:run >> /dev/null 2>&1
```

The scheduler handles queue processing, failed retries, and log pruning automatically. No separate worker process is needed on shared hosting when using the `database` queue driver.

**Step 7 — Storage permissions**

```bash
chmod -R 775 storage bootstrap/cache
```

**Step 8 — Cache config for production**

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

### VPS / Dedicated Server (with Redis + Supervisor)

```bash
git clone https://github.com/IamTIqbal/smtp-queue-manager.git
cd smtp-queue-manager

composer install --no-dev --optimize-autoloader
cp .env.example .env
# Edit .env — set DB, QUEUE_CONNECTION=redis, REDIS_HOST
php artisan key:generate
php artisan migrate --force
php artisan config:cache && php artisan route:cache
```

Run workers via Supervisor (`/etc/supervisor/conf.d/smtpqm.conf`):

```ini
[program:smtpqm-urgent]
command=php /var/www/smtp-queue-manager/artisan queue:work redis --queue=emails-urgent --tries=1 --timeout=120
autostart=true
autorestart=true
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/smtpqm-urgent.log

[program:smtpqm-normal]
command=php /var/www/smtp-queue-manager/artisan queue:work redis --queue=emails-normal --tries=1 --timeout=120
autostart=true
autorestart=true
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/smtpqm-normal.log

[program:smtpqm-bulk]
command=php /var/www/smtp-queue-manager/artisan queue:work redis --queue=emails-bulk --tries=1 --timeout=120
autostart=true
autorestart=true
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/smtpqm-bulk.log

[program:smtpqm-webhooks]
command=php /var/www/smtp-queue-manager/artisan queue:work redis --queue=webhooks --tries=5 --timeout=30
autostart=true
autorestart=true
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/smtpqm-webhooks.log
```

Add the Laravel scheduler to crontab:
```
* * * * * php /var/www/smtp-queue-manager/artisan schedule:run >> /dev/null 2>&1
```

---

## API Reference

All endpoints are prefixed with `/api/v1`. Authenticate with a Bearer token from the auth endpoints.

### Authentication

#### `POST /api/v1/auth/register`

```json
{
  "name": "Tamim Iqbal",
  "email": "tamim@example.com",
  "password": "YourPassword1",
  "password_confirmation": "YourPassword1"
}
```

**Response:**
```json
{
  "user": { "id": 1, "name": "Tamim Iqbal", "email": "tamim@example.com" },
  "access_token": "1|abc123...",
  "token_type": "Bearer"
}
```

#### `POST /api/v1/auth/login`
```json
{ "email": "tamim@example.com", "password": "YourPassword1" }
```

#### `POST /api/v1/auth/logout`
Revokes the current token.

#### `GET /api/v1/auth/tokens`
Lists all active API tokens for the authenticated user.

#### `DELETE /api/v1/auth/tokens/{id}`
Revokes a specific token.

---

### SMTP Providers

#### `GET /api/v1/providers`
List all providers for the authenticated user.

#### `POST /api/v1/providers`

```json
{
  "name": "Gmail SMTP",
  "driver": "smtp",
  "host": "smtp.gmail.com",
  "port": 587,
  "encryption": "tls",
  "username": "you@gmail.com",
  "password": "app_password",
  "from_address": "you@gmail.com",
  "from_name": "My App",
  "daily_limit": 500,
  "priority": 10,
  "is_default": true
}
```

**Supported drivers:** `smtp` | `ses` | `mailgun` | `sendgrid` | `azure`

For `ses`, pass credentials in `settings`:
```json
{
  "driver": "ses",
  "settings": { "key": "AKIA...", "secret": "...", "region": "us-east-1" },
  "from_address": "noreply@yourdomain.com",
  "from_name": "Your App"
}
```

#### `PUT /api/v1/providers/{id}`
Update a provider.

#### `DELETE /api/v1/providers/{id}`
Soft-delete a provider.

#### `POST /api/v1/providers/{id}/test`
```json
{ "to": "test@example.com" }
```
Sends a live test email through the provider and returns success or the SMTP error.

---

### Send Email

#### `POST /api/v1/emails`

```json
{
  "to": [
    { "email": "john@example.com", "name": "John" }
  ],
  "cc": [],
  "bcc": [{ "email": "ops@company.com" }],
  "subject": "Your order has shipped",
  "html_body": "<h1>Great news!</h1><p>Your order is on the way.</p>",
  "text_body": "Great news! Your order is on the way.",
  "reply_to": "support@company.com",
  "from_address": "orders@company.com",
  "from_name": "Company Orders",
  "tags": ["transactional", "order-shipped"],
  "metadata": { "order_id": "ORD-9182", "user_id": 42 },
  "external_id": "ORD-9182-ship-notice",
  "priority": 2,
  "max_attempts": 5,
  "scheduled_at": "2025-12-25T09:00:00Z",
  "track_opens": true,
  "track_clicks": true
}
```

**Priority levels:**
| Value | Queue | Use case |
|---|---|---|
| 1 | `emails-urgent` | OTP, password reset, alerts |
| 2–3 | `emails-normal` | Transactional, notifications |
| 4–5 | `emails-bulk` | Newsletters, marketing |

**Response `202 Accepted`:**
```json
{
  "id": "550e8400-e29b-41d4-a716-446655440000",
  "status": "queued",
  "scheduled_at": null,
  "message": "Email queued successfully."
}
```

Multipart (with attachments):
```
POST /api/v1/emails
Content-Type: multipart/form-data

to[0][email]=john@example.com
subject=Invoice
html_body=<p>See attached.</p>
attachments[]=@invoice.pdf
```

---

### Email Status & Logs

#### `GET /api/v1/emails`
```
?status=sent&tag=order-shipped&external_id=ORD-9182&per_page=25
```

#### `GET /api/v1/emails/{uuid}`
Full detail: recipients, bodies, delivery provider, all event logs.

#### `POST /api/v1/emails/{uuid}/cancel`
Cancel a queued or failed email before it is sent.

#### `GET /api/v1/emails/{uuid}/logs`
Paginated event timeline for a single email.

---

### Webhooks

#### `POST /api/v1/webhooks`
```json
{
  "url": "https://yourapp.com/hooks/email",
  "events": ["sent", "failed", "bounced"],
  "is_active": true
}
```
Returns the webhook record plus a one-time `secret` — save it, it won't be shown again.

**Available events:** `sent` `failed` `opened` `clicked` `bounced` `complained` `unsubscribed` `*`

#### `POST /api/v1/webhooks/{id}/rotate-secret`
Generate a new signing secret for a webhook endpoint.

**Webhook payload signature:**
```
X-Webhook-Signature: sha256=<hmac-hex>
```
Verify on your end:
```php
hash_equals(
    'sha256=' . hash_hmac('sha256', $rawBody, $secret),
    $request->header('X-Webhook-Signature')
);
```

**Example payload:**
```json
{
  "event": "sent",
  "timestamp": "2025-12-01T10:30:00Z",
  "message_id": "550e8400-e29b-41d4-a716-446655440000",
  "email": {
    "to": [{ "email": "john@example.com", "name": "John" }],
    "subject": "Your order has shipped",
    "external_id": "ORD-9182-ship-notice",
    "tags": ["transactional"],
    "metadata": { "order_id": "ORD-9182" },
    "status": "sent",
    "sent_at": "2025-12-01T10:30:00Z"
  }
}
```

---

### Dashboard

#### `GET /api/v1/dashboard/stats?days=30`
```json
{
  "period_days": 30,
  "totals": { "sent": 14820, "queued": 12, "failed": 3, "cancelled": 1 },
  "queue": { "queued": 12, "processing": 2, "failed": 3 },
  "daily_sent": { "2025-11-01": 512, "2025-11-02": 489 },
  "providers": [
    { "id": 1, "name": "Gmail SMTP", "driver": "smtp", "is_healthy": true, "sent_count": 14820 }
  ]
}
```

---

## Artisan Commands

```bash
# Retry failed emails that still have remaining attempts
php artisan email:retry-failed
php artisan email:retry-failed --user=5 --limit=50 --force

# Prune old logs and soft-deleted records
php artisan email:prune --days=90
php artisan email:prune --dry-run   # preview without deleting
```

---

## Architecture Overview

```
API Request
    │
    ▼
EmailDispatcherService
    ├── Validate & normalise recipients
    ├── Resolve SMTP provider (default / pinned / auto)
    ├── Persist EmailMessage (status: queued)
    ├── Store attachments on disk
    └── Dispatch SendEmailJob → Redis queue (urgent/normal/bulk)
                    │
                    ▼
            SendEmailJob (worker)
                    ├── Pick healthy provider (auto-failover)
                    ├── Build Mailer via SmtpProviderService
                    ├── Send via SMTP / SES / Mailgun / SendGrid / Azure
                    ├── On success → mark sent + fire webhook
                    └── On failure → exponential backoff retry
                                        │
                                        ▼
                                ProcessWebhookJob (webhooks queue)
                                    ├── POST to endpoint with HMAC signature
                                    └── Auto-disable after 20 failures
```

---

## Configuration

All settings live in `config/smtp-queue.php` and are driven by `.env`:

| Variable | Default | Description |
|---|---|---|
| `EMAIL_MAX_ATTEMPTS` | 3 | Global default delivery attempts |
| `EMAIL_PROVIDER_FAILURE_THRESHOLD` | 5 | Failures before marking provider unhealthy |
| `EMAIL_TRACK_OPENS` | true | Enable open tracking globally |
| `EMAIL_TRACK_CLICKS` | true | Enable click tracking globally |
| `EMAIL_PRUNE_DAYS` | 90 | Retain logs for this many days |
| `EMAIL_QUEUE_URGENT` | emails-urgent | Queue name for priority 1 |
| `EMAIL_QUEUE_NORMAL` | emails-normal | Queue name for priority 2–3 |
| `EMAIL_QUEUE_BULK` | emails-bulk | Queue name for priority 4–5 |

---

## Scaling

- Run **multiple worker containers** per queue in Docker for horizontal scale
- Use **Redis Cluster** for high-throughput queue throughput
- Scale `worker-bulk` independently from `worker-urgent` to protect critical delivery
- Add more SMTP providers with lower priority as overflow capacity — the router uses them automatically when primary providers hit their daily limits

---

## Contributing

Pull requests are welcome. For significant changes please open an issue first to discuss what you'd like to change.

1. Fork the repo
2. Create a feature branch: `git checkout -b feature/your-feature`
3. Make your changes with tests
4. Push and open a pull request

---

## License

MIT — do whatever you want with it.

---

## Credits

Originally built as [email.instructorium.com](https://email.instructorium.com) — a commercial multi-user email delivery SaaS. Open-sourced to give the community a self-hosted alternative to SendGrid, Mailgun, and Postmark.
