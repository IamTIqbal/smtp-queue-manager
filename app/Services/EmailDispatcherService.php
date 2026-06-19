<?php

namespace App\Services;

use App\Jobs\SendEmailJob;
use App\Models\EmailLog;
use App\Models\EmailMessage;
use App\Models\SmtpProvider;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmailDispatcherService
{
    public function __construct(
        private readonly WebhookService $webhookService,
    ) {}

    /**
     * Accept an email submission, persist it, and push to the queue.
     */
    public function submit(User $user, array $data, array $attachments = []): EmailMessage
    {
        $message = DB::transaction(function () use ($user, $data, $attachments) {
            $provider = $this->resolveProvider($user, $data['smtp_provider_id'] ?? null);

            $message = EmailMessage::create([
                'uuid'             => Str::uuid()->toString(),
                'user_id'          => $user->id,
                'smtp_provider_id' => $provider?->id,
                'to'               => $this->normalizeRecipients($data['to']),
                'cc'               => $this->normalizeRecipients($data['cc'] ?? []),
                'bcc'              => $this->normalizeRecipients($data['bcc'] ?? []),
                'reply_to'         => $data['reply_to'] ?? null,
                'from_address'     => $data['from_address'] ?? null,
                'from_name'        => $data['from_name'] ?? null,
                'subject'          => $data['subject'],
                'html_body'        => $data['html_body'] ?? null,
                'text_body'        => $data['text_body'] ?? null,
                'headers'          => $data['headers'] ?? null,
                'tags'             => $data['tags'] ?? null,
                'metadata'         => $data['metadata'] ?? null,
                'external_id'      => $data['external_id'] ?? null,
                'priority'         => $data['priority'] ?? 3,
                'max_attempts'     => $data['max_attempts'] ?? config('smtp-queue.max_attempts', 3),
                'scheduled_at'     => $data['scheduled_at'] ?? null,
                'track_opens'      => $data['track_opens'] ?? true,
                'track_clicks'     => $data['track_clicks'] ?? true,
                'status'           => EmailMessage::STATUS_QUEUED,
            ]);

            $this->storeAttachments($message, $attachments);

            EmailLog::create([
                'email_message_id' => $message->id,
                'event'            => EmailLog::EVENT_QUEUED,
                'message'          => 'Email accepted and queued.',
            ]);

            return $message;
        });

        $delay = $message->scheduled_at ? now()->diffInSeconds($message->scheduled_at, false) : 0;

        SendEmailJob::dispatch($message)
            ->onQueue($this->queueForPriority($message->priority))
            ->delay(max(0, $delay));

        return $message;
    }

    private function resolveProvider(User $user, ?int $providerId): ?SmtpProvider
    {
        if ($providerId) {
            // Scope to the authenticated user and require the provider to be active
            $provider = SmtpProvider::where('user_id', $user->id)
                ->where('is_active', true)
                ->find($providerId);

            abort_if(! $provider, 422, 'The selected SMTP provider was not found or is inactive.');

            return $provider;
        }

        return $user->availableSmtpProvider();
    }

    private function normalizeRecipients(mixed $recipients): array
    {
        if (empty($recipients)) {
            return [];
        }

        if (is_string($recipients)) {
            return [['email' => $recipients, 'name' => null]];
        }

        return array_map(function ($r) {
            if (is_string($r)) {
                return ['email' => $r, 'name' => null];
            }

            return ['email' => $r['email'], 'name' => $r['name'] ?? null];
        }, (array) $recipients);
    }

    private function storeAttachments(EmailMessage $message, array $files): void
    {
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = $file->store("attachments/{$message->uuid}", 'local');

            $message->attachments()->create([
                'filename'     => $file->getClientOriginalName(),
                'mime_type'    => $file->getMimeType(),
                'storage_path' => $path,
                'size'         => $file->getSize(),
                'is_inline'    => false,
            ]);
        }
    }

    private function queueForPriority(int $priority): string
    {
        return match (true) {
            $priority === 1 => 'emails-urgent',
            $priority <= 3  => 'emails-normal',
            default         => 'emails-bulk',
        };
    }

    public function cancel(EmailMessage $message): bool
    {
        if (! in_array($message->status, [EmailMessage::STATUS_QUEUED, EmailMessage::STATUS_FAILED])) {
            return false;
        }

        $message->update(['status' => EmailMessage::STATUS_CANCELLED]);

        EmailLog::create([
            'email_message_id' => $message->id,
            'event'            => 'cancelled',
            'message'          => 'Email cancelled by user.',
        ]);

        return true;
    }
}
