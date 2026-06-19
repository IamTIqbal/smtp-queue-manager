<?php

namespace App\Jobs;

use App\Models\EmailLog;
use App\Models\EmailMessage;
use App\Models\SmtpProvider;
use App\Services\SmtpProviderService;
use App\Services\WebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SendEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 1;      // Retry logic is handled internally with backoff
    public int $timeout = 120;

    public function __construct(
        public readonly EmailMessage $emailMessage,
    ) {}

    public function handle(SmtpProviderService $providerService, WebhookService $webhookService): void
    {
        $message = $this->emailMessage->fresh();

        if (! $message || $message->status === EmailMessage::STATUS_CANCELLED) {
            return;
        }

        $provider = $this->resolveProvider($message);

        if (! $provider) {
            $message->markAsFailed('No healthy SMTP provider available.');
            $webhookService->dispatch($message->user, EmailLog::EVENT_FAILED, $message);

            return;
        }

        $message->update(['status' => EmailMessage::STATUS_PROCESSING, 'smtp_provider_id' => $provider->id]);

        EmailLog::create([
            'email_message_id' => $message->id,
            'smtp_provider_id' => $provider->id,
            'event'            => EmailLog::EVENT_ATTEMPT,
            'message'          => "Attempt #{$message->attempts} via provider [{$provider->name}].",
        ]);

        try {
            $mailer    = $providerService->buildMailer($provider);
            $messageId = $this->sendViaMailer($mailer, $message, $provider);

            $provider->incrementDailySent();
            $provider->resetFailures();

            $message->markAsSent($messageId);

            EmailLog::create([
                'email_message_id' => $message->id,
                'smtp_provider_id' => $provider->id,
                'event'            => EmailLog::EVENT_SENT,
                'message'          => 'Email delivered successfully.',
                'context'          => ['message_id' => $messageId],
            ]);

            $webhookService->dispatch($message->user, EmailLog::EVENT_SENT, $message);
        } catch (Throwable $e) {
            $provider->recordFailure();

            Log::warning("SendEmailJob failed for message #{$message->id}: {$e->getMessage()}");

            $message->markAsFailed($e->getMessage());

            EmailLog::create([
                'email_message_id' => $message->id,
                'smtp_provider_id' => $provider->id,
                'event'            => EmailLog::EVENT_FAILED,
                'message'          => $e->getMessage(),
            ]);

            // Reload once after markAsFailed() has written the new status and next_retry_at
            $fresh = $message->fresh();

            if ($fresh && $fresh->status === EmailMessage::STATUS_QUEUED) {
                // Still has retries — re-queue at the scheduled delay
                self::dispatch($fresh)
                    ->onQueue($this->queue)
                    ->delay($fresh->next_retry_at);
            } else {
                $webhookService->dispatch($message->user, EmailLog::EVENT_FAILED, $message);
            }
        }
    }

    private function resolveProvider(EmailMessage $message): ?SmtpProvider
    {
        // Use pinned provider only if it is loaded, active and healthy
        $pinned = $message->smtpProvider;

        if ($pinned && $pinned->is_active && $pinned->isHealthy() && ! $pinned->isOverDailyLimit()) {
            return $pinned;
        }

        return $message->user->availableSmtpProvider();
    }

    private function sendViaMailer(\Illuminate\Mail\Mailer $mailer, EmailMessage $message, SmtpProvider $provider): string
    {
        $capturedId = '';

        $mailer->send([], [], function (Message $msg) use ($message, $provider, &$capturedId) {
            foreach ($message->to as $recipient) {
                $msg->to($recipient['email'], $recipient['name'] ?? null);
            }

            foreach ($message->cc ?? [] as $r) {
                $msg->cc($r['email'], $r['name'] ?? null);
            }

            foreach ($message->bcc ?? [] as $r) {
                $msg->bcc($r['email'], $r['name'] ?? null);
            }

            $msg->from(
                $message->from_address ?? $provider->from_address,
                $message->from_name ?? $provider->from_name,
            );

            if ($message->reply_to) {
                $msg->replyTo($message->reply_to);
            }

            $msg->subject($message->subject);

            if ($message->html_body) {
                $msg->html($message->html_body);
            }

            if ($message->text_body) {
                $msg->text($message->text_body);
            }

            foreach ($message->headers ?? [] as $key => $value) {
                $msg->getHeaders()->addTextHeader($key, $value);
            }

            foreach ($message->attachments as $attachment) {
                $path = Storage::disk('local')->path($attachment->storage_path);

                if ($attachment->is_inline) {
                    $msg->embedData(file_get_contents($path), $attachment->content_id, $attachment->mime_type);
                } else {
                    $msg->attach($path, [
                        'as'   => $attachment->filename,
                        'mime' => $attachment->mime_type,
                    ]);
                }
            }

            $capturedId = $msg->getId();
        });

        return $capturedId;
    }
}
