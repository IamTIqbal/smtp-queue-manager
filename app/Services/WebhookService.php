<?php

namespace App\Services;

use App\Jobs\ProcessWebhookJob;
use App\Models\EmailMessage;
use App\Models\User;
use App\Models\Webhook;

class WebhookService
{
    public function dispatch(User $user, string $event, EmailMessage $message, array $extra = []): void
    {
        $webhooks = $user->webhooks()
            ->active()
            ->get()
            ->filter(fn (Webhook $w) => $w->listensTo($event));

        foreach ($webhooks as $webhook) {
            ProcessWebhookJob::dispatch($webhook, $event, $message, $extra)
                ->onQueue('webhooks');
        }
    }
}
