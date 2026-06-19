<?php

namespace App\Jobs;

use App\Models\EmailMessage;
use App\Models\Webhook;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 5;
    public int $timeout = 30;

    public function __construct(
        public readonly Webhook $webhook,
        public readonly string $event,
        public readonly EmailMessage $emailMessage,
        public readonly array $extra = [],
    ) {}

    public function backoff(): array
    {
        return [30, 120, 600, 3600, 86400];
    }

    public function handle(): void
    {
        $payload = [
            'event'      => $this->event,
            'timestamp'  => now()->toIso8601String(),
            'message_id' => $this->emailMessage->uuid,
            'email'      => [
                'to'          => $this->emailMessage->to,
                'subject'     => $this->emailMessage->subject,
                'external_id' => $this->emailMessage->external_id,
                'tags'        => $this->emailMessage->tags,
                'metadata'    => $this->emailMessage->metadata,
                'status'      => $this->emailMessage->status,
                'sent_at'     => $this->emailMessage->sent_at?->toIso8601String(),
            ],
            'extra' => $this->extra,
        ];

        // Encode once so the signature is computed over the exact bytes transmitted
        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $headers = [
            'Content-Type'      => 'application/json',
            'X-Webhook-Event'   => $this->event,
            'X-Webhook-Attempt' => $this->attempts(),
        ];

        if ($this->webhook->secret) {
            $headers['X-Webhook-Signature'] = 'sha256=' . hash_hmac('sha256', $rawBody, $this->webhook->secret);
        }

        try {
            $response = Http::withHeaders($headers)
                ->withBody($rawBody, 'application/json')
                ->timeout(25)
                ->post($this->webhook->url);

            if ($response->successful()) {
                $this->webhook->update(['last_triggered_at' => now(), 'failure_count' => 0]);

                return;
            }

            throw new \RuntimeException("Webhook returned HTTP {$response->status()}");
        } catch (Throwable $e) {
            Log::warning("Webhook #{$this->webhook->id} failed: {$e->getMessage()}");

            $this->webhook->increment('failure_count');
            $this->webhook->update(['last_failed_at' => now()]);

            if ($this->webhook->failure_count >= 20) {
                $this->webhook->update(['is_active' => false]);
                Log::error("Webhook #{$this->webhook->id} auto-disabled after 20 failures.");

                return;
            }

            throw $e;
        }
    }
}
